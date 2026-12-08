<?php

namespace App\Http\Requests\Api\Rider;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavedPlaceRequest extends FormRequest
{
    /** Rider's saved place: label (at most one home and one work), name, address (empty: looked up from the point) and coordinates. */
    public function rules(): array
    {
        $place = $this->route('saved_place');

        return [
            // A rider has at most one "home" and one "work"; "other" is unlimited.
            'label' => ['required', Rule::in(['home', 'work', 'other']), Rule::when(
                in_array($this->input('label'), ['home', 'work'], true),
                Rule::unique('saved_places', 'label')->where('user_id', $this->user()->id)->ignore($place?->id)
            )],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['present', 'nullable', 'string', 'max:500'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /** Suggests editing the existing home or work place, or saving this one as Other. */
    public function messages(): array
    {
        return ['label.unique' => __('You already have a place saved as :label. Edit that one, or save this as Other.', ['label' => __(ucfirst((string) $this->input('label')))])];
    }
}
