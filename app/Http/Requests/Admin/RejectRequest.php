<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Shared by driver / document / vehicle rejection – the reason is shown to the driver. */
class RejectRequest extends FormRequest
{
    /** A required reason of 5 to 500 characters, for rejecting a driver, document or vehicle, or for cancelling a ride. */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }
}
