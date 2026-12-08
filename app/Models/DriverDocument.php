<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DriverDocument extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'driver_id', 'vehicle_id', 'document_type', 'document_number', 'file_front', 'file_back',
        'expires_at', 'status', 'rejection_reason', 'reviewed_by', 'reviewed_at', 'expiry_reminder_sent_at',
    ];

    protected $appends = ['file_front_url', 'file_back_url'];

    /** document_type and status read as enums, expires_at as a plain date, reviewed_at and expiry_reminder_sent_at as date-times. */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'expires_at' => 'date',
            'reviewed_at' => 'datetime',
            'expiry_reminder_sent_at' => 'datetime',
        ];
    }

    /** The driver who uploaded the document. */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** The vehicle a vehicle document (registration, insurance, fitness) belongs to; null for personal documents. */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** The admin who last approved or rejected the document, or null while it awaits review. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    /** Approved documents expiring within $days – used by the daily reminder job. */
    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->where('status', DocumentStatus::Approved)
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now()->startOfDay(), now()->addDays($days)->endOfDay()]);
    }

    /** Whether the expiry date has been reached; a document without an expiry date never expires. */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Approved and not expired: the copy that lets the driver work. */
    public function isInForce(): bool
    {
        return $this->status === DocumentStatus::Approved && ! $this->isExpired();
    }

    /** Still valid, but expires within $days (the reminder window). */
    public function isExpiringWithin(int $days): bool
    {
        return $this->expires_at !== null && ! $this->isExpired() && $this->expires_at->lte(today()->addDays($days));
    }

    /** Signed, expiring URL – KYC files live on the private disk. */
    public function getFileFrontUrlAttribute(): ?string
    {
        return private_file_url($this->file_front);
    }

    /** Signed, expiring URL of the back side, or null when none was uploaded (only national IDs and driving licences ask for one). */
    public function getFileBackUrlAttribute(): ?string
    {
        return private_file_url($this->file_back);
    }
}
