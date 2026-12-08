<?php

namespace App\Http\Resources;

use App\Models\Ride;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WalletTransaction */
class WalletTransactionResource extends JsonResource
{
    /** A wallet entry: type, source and its translated title, description, amount (plain and signed), balance after, currency and ride. */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type->value,
            'source' => $this->source->value,
            'title' => __($this->source->label()),
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'signed_amount' => $this->signed_amount,
            'balance_after' => (float) $this->balance_after,
            'currency' => $this->currency,
            'ride_uuid' => $this->reference instanceof Ride ? $this->reference->uuid : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
