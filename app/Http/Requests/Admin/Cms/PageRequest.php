<?php

namespace App\Http\Requests\Admin\Cms;

use App\Enums\AppTarget;
use App\Models\Page;
use App\Support\SafeHtml;
use App\Support\Translations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PageRequest extends FormRequest
{
    private const MAX_CONTENT = 100000;

    /** Content is cleaned first, so "required" also rejects an editor holding only empty markup. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug($this->input('slug') ?: $this->input('title')),
            'content' => SafeHtml::clean($this->input('content')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** Admin page form: title, unique slug, target app, content up to MAX_CONTENT characters, active flag and translations. */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:100', Rule::unique('pages', 'slug')->ignore($this->route('page'))],
            'app' => ['required', Rule::enum(AppTarget::class)],
            'content' => ['required', 'string', 'max:'.self::MAX_CONTENT],
            'is_active' => ['boolean'],
        ] + Translations::rules(['title' => ['max:150'], 'content' => ['max:'.self::MAX_CONTENT]]);
    }

    /** Asks for content when the editor is empty or holds only empty markup. */
    public function messages(): array
    {
        return ['content.required' => __('Write the page content.')];
    }

    /** The validated fields plus the form's translations, with translated content cleaned of unsafe HTML like the main content. */
    public function pageData(?Page $page = null): array
    {
        return $this->safe()->only(['title', 'slug', 'app', 'content', 'is_active']) + [
            'translations' => Translations::fromRequest($this, ['title', 'content'], $page?->translations,
                fn (string $field, string $value) => $field === 'content' ? SafeHtml::clean($value) : $value),
        ];
    }
}
