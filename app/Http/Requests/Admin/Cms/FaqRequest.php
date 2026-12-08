<?php

namespace App\Http\Requests\Admin\Cms;

use App\Enums\AppTarget;
use App\Models\Faq;
use App\Support\Translations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FaqRequest extends FormRequest
{
    /** Turns the category into a snake_case key, defaults the order to 0 and reads an unticked "active" as false. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'category' => Str::slug((string) $this->input('category'), '_'),
            'sort_order' => $this->input('sort_order') ?: 0,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** Admin FAQ form: category, target app, question, answer, order, active flag and per-language translations. */
    public function rules(): array
    {
        return [
            'category' => ['required', 'string', 'max:50'],
            'app' => ['required', Rule::enum(AppTarget::class)],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:2000'],
            'sort_order' => ['integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ] + Translations::rules(['question' => ['max:255'], 'answer' => ['max:2000']]);
    }

    /** The validated fields plus the form's translations; saved ones for languages the form does not show are kept. */
    public function faqData(?Faq $faq = null): array
    {
        return $this->safe()->only(['category', 'app', 'question', 'answer', 'sort_order', 'is_active']) + [
            'translations' => Translations::fromRequest($this, ['question', 'answer'], $faq?->translations),
        ];
    }
}
