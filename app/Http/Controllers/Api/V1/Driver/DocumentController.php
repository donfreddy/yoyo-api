<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\DocumentType;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Driver\ReuploadDocumentRequest;
use App\Http\Requests\Api\Driver\StoreDocumentRequest;
use App\Http\Resources\DriverDocumentResource;
use App\Models\DriverDocument;
use App\Services\Driver\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** KYC document upload, listing and re-upload (multipart/form-data). */
class DocumentController extends ApiController
{
    /** DocumentService stores the scans on the private disk and keeps one current copy per document type. */
    public function __construct(private readonly DocumentService $documents) {}

    /** Which documents exist and their rules – lets the app build upload forms dynamically. */
    public function requirements(): JsonResponse
    {
        $describe = fn (DocumentType $type, string $scope) => [
            'type' => $type->value,
            'label' => __($type->label()),
            'scope' => $scope, // "driver" or "vehicle" (vehicle docs need vehicle_id)
            'has_back_side' => $type->hasBackSide(),
            'requires_expiry' => $type->expires(),
        ];

        return $this->success([
            ...array_map(fn ($t) => $describe($t, 'driver'), DocumentType::requiredForDriver()),
            ...array_map(fn ($t) => $describe($t, 'vehicle'), DocumentType::requiredForVehicle()),
        ]);
    }

    /** The driver's current documents, newest first; ?vehicle_id narrows them to one vehicle. */
    public function index(Request $request): JsonResponse
    {
        $documents = $this->currentDriver()->documents()
            ->when($request->filled('vehicle_id'), fn ($q) => $q->where('vehicle_id', $request->integer('vehicle_id')))
            ->latest()
            ->get();

        return $this->success(DriverDocumentResource::collection($documents));
    }

    /** Uploads a document for review; it replaces older copies of that type, except an approved one still in force. */
    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $document = $this->documents->upload(
            $this->currentDriver(),
            $request->documentType(),
            $request->file('file_front'),
            $request->file('file_back'),
            $request->validated('vehicle_id'),
            $request->safe()->only(['document_number', 'expires_at'])
        );

        return $this->created(new DriverDocumentResource($document), __('Document uploaded. It will be reviewed shortly.'));
    }

    /** One of the driver's own documents with its review status; 404 for anyone else's. */
    public function show(DriverDocument $document): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($document);

        return $this->success(new DriverDocumentResource($document));
    }

    /** A new copy of the driver's own document (same type and vehicle) for review, e.g. after a rejection or before it expires. */
    public function reupload(ReuploadDocumentRequest $request, DriverDocument $document): JsonResponse
    {
        $this->abortUnlessOwnedByCurrentDriver($document);

        $new = $this->documents->reupload(
            $document,
            $request->file('file_front'),
            $request->file('file_back'),
            $request->safe()->only(['document_number', 'expires_at'])
        );

        return $this->created(new DriverDocumentResource($new), __('Document re-uploaded. It will be reviewed shortly.'));
    }
}
