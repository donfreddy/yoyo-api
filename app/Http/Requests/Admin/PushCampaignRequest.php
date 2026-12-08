<?php

namespace App\Http\Requests\Admin;

use App\Enums\PushAudience;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PushCampaignRequest extends FormRequest
{
    /** Push titles and bodies are cut off on lock screens well before these limits. */
    private const MAX_TITLE_LENGTH = 65;

    private const MAX_BODY_LENGTH = 240;

    /** Admin push campaign form: title, body, optional image, audience, optional zone and, when sent later, a future send time. */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.self::MAX_TITLE_LENGTH],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY_LENGTH],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.(int) config('ridex.uploads.max_size_kb')],
            'audience' => ['required', Rule::enum(PushAudience::class)],
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')->whereNull('deleted_at')],
            'send_later' => ['boolean'],
            'scheduled_at' => ['exclude_unless:send_later,1', 'required', 'date', 'after:now'],
        ];
    }
}
