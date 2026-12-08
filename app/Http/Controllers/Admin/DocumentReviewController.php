<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectRequest;
use App\Models\DriverDocument;
use App\Services\Driver\DriverReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * KYC review queue: all documents awaiting a decision, oldest first
 * (first come, first served), plus expired / expiring views.
 */
class DocumentReviewController extends Controller
{
    /** Decisions go through the shared review service, which logs them and notifies the driver. */
    public function __construct(private readonly DriverReviewService $review) {}

    /** Documents on tabs: pending (oldest first), expiring soon, expired or rejected, optionally one type; deleted accounts are left out. */
    public function index(Request $request): View
    {
        $filter = $request->input('filter', 'pending');

        $documents = DriverDocument::query()
            ->with(['driver.user:id,name,phone,country_code', 'vehicle:id,plate_number,make,model'])
            ->whereHas('driver.user')
            ->when($filter === 'pending', fn ($q) => $q->where('status', DocumentStatus::Pending)->oldest())
            ->when($filter === 'expiring', fn ($q) => $q->expiringWithin(config('ridex.documents.expiry_warning_days'))->orderBy('expires_at'))
            ->when($filter === 'expired', fn ($q) => $q->where(fn ($w) => $w->where('status', DocumentStatus::Expired)
                ->orWhereDate('expires_at', '<', today()))->orderBy('expires_at'))
            ->when($filter === 'rejected', fn ($q) => $q->where('status', DocumentStatus::Rejected)->latest('reviewed_at'))
            ->when($request->filled('type'), fn ($q) => $q->where('document_type', $request->string('type')))
            ->paginate(config('ridex.admin.per_page'))
            ->withQueryString();

        return view('admin.documents.index', [
            'documents' => $documents,
            'filter' => $filter,
            'types' => DocumentType::options(),
            'pendingCount' => DriverDocument::where('status', DocumentStatus::Pending)->count(),
        ]);
    }

    /** Approves the document and notifies the driver; refuses an expired one. An approved renewal replaces the older copy. */
    public function approve(Request $request, DriverDocument $document): RedirectResponse
    {
        $this->review->reviewDocument($document, true, null, $request->user());

        return back()->with('success', __(':document approved.', ['document' => __($document->document_type->label())]));
    }

    /** Rejects the document with a reason (5 to 500 characters) shown to the driver, who is asked to upload it again. */
    public function reject(RejectRequest $request, DriverDocument $document): RedirectResponse
    {
        $this->review->reviewDocument($document, false, $request->validated('reason'), $request->user());

        return back()->with('success', __(':document rejected. The driver was asked to re-upload.', ['document' => __($document->document_type->label())]));
    }
}
