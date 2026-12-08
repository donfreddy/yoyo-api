<?php

namespace App\Http\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Uniform JSON envelope: { success, message, data, meta } on success,
 * { success: false, message, errors, error_code } on failure.
 */
trait ApiResponse
{
    /** Wraps data in the success envelope; a paginated collection moves its page numbers into meta, and empty fields are left out. */
    protected function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        if ($data instanceof ResourceCollection && $data->resource instanceof LengthAwarePaginator) {
            $paginator = $data->resource;
            $meta += [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ];
            $data = $data->collection;
        }

        if ($data instanceof JsonResource) {
            $data = $data->resolve();
        }

        return response()->json(array_filter([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta ?: null,
        ], fn ($value) => $value !== null), $status);
    }

    /** A 201 success response, with "Created successfully." when no message is given. */
    protected function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return $this->success($data, $message ?? __('Created successfully.'), 201);
    }

    /** The failure envelope: the message, plus the error code and field errors when given, with the HTTP status (400 by default). */
    protected function error(string $message, int $status = 400, ?string $errorCode = null, array $errors = []): JsonResponse
    {
        return response()->json(array_filter([
            'success' => false,
            'message' => $message,
            'error_code' => $errorCode,
            'errors' => $errors ?: null,
        ], fn ($value) => $value !== null), $status);
    }
}
