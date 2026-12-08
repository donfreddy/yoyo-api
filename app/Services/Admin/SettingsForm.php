<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Media\FileUploadService;
use App\Support\SettingsCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Shows and saves one SettingsCatalog section. For secrets and files an empty input keeps
 * the saved value and the "clear" box removes it; neither value is ever logged.
 */
class SettingsForm
{
    /** Takes the upload service that stores and replaces file settings such as the logo and favicon. */
    public function __construct(private readonly FileUploadService $files) {}

    /** The section's groups, each field with its current value (secrets as a "saved" hint only). */
    public function groups(string $section): array
    {
        return array_map(fn (array $group) => [
            'title' => $group['title'],
            'configured' => isset($group['configured']) ? $group['configured']() : null,
            'note' => $group['note'] ?? null,
            'fields' => collect($group['fields'])->map(fn (array $field, string $key) => $field + $this->current($key, $field))->all(),
        ], SettingsCatalog::section($section)['groups']);
    }

    /** Saves every field of the section in one transaction and logs the changed keys; old and new values of secrets and files stay out of the log. */
    public function save(string $section, Request $request): void
    {
        $changed = [];
        $old = [];
        $new = [];

        DB::transaction(function () use ($section, $request, &$changed, &$old, &$new) {
            foreach (SettingsCatalog::fields($section) as $key => $field) {
                $setting = $this->saveField($key, $field, $request);
                if (! $setting?->wasChanged('value') && ! $setting?->wasRecentlyCreated) {
                    continue;
                }
                $changed[] = $key;
                if (! ($field['secret'] ?? false) && $field['type'] !== 'file') {
                    $old[$key] = $setting->getPrevious()['value'] ?? null;
                    $new[$key] = $setting->value;
                }
            }
        });

        if ($changed) {
            ActivityLog::record('updated', 'Updated settings: '.SettingsCatalog::section($section)['title'], null, compact('changed', 'old', 'new'));
        }
    }

    /** Returns the stored setting, or null when the input leaves it untouched. */
    private function saveField(string $key, array $field, Request $request): ?Setting
    {
        $input = "settings.{$key}";
        $secret = $field['secret'] ?? false;
        $clear = $request->boolean("clear.{$key}");

        if ($field['type'] === 'file') {
            if ($request->hasFile($input)) {
                return $this->store($key, $field, $this->files->storePublic($request->file($input), strtok($key, '.'), Setting::getValue($key)));
            }
            if ($clear) {
                $this->files->deletePublic(Setting::getValue($key));

                return $this->store($key, $field, null);
            }

            return null;
        }

        $value = $field['type'] === 'boolean' ? $request->boolean($input) : trim((string) $request->input($input));
        if ($secret && ! $clear && $value === '') {
            return null;
        }

        return $this->store($key, $field, $clear || $value === '' ? null : $value);
    }

    /** Saves one value; a new row is grouped by the key's first segment, typed by the field and encrypted when the field is secret. */
    private function store(string $key, array $field, mixed $value): Setting
    {
        return Setting::setValue($key, $value, strtok($key, '.'), $field['type'], encrypted: $field['secret'] ?? false);
    }

    /** What the form shows: for secrets only a hint with the last four characters, for files the URL and an uploaded flag, otherwise the value. */
    private function current(string $key, array $field): array
    {
        return match (true) {
            $field['secret'] ?? false => ['saved_hint' => secret_hint((string) setting($key))],
            $field['type'] === 'file' => ['value' => setting_file_url($key), 'uploaded' => filled(Setting::getValue($key))],
            default => ['value' => setting($key)],
        };
    }
}
