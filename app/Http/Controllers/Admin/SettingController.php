<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\AdminRole;
use App\Services\Admin\SettingsForm;
use App\Support\SettingsCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Settings sections from SettingsCatalog. The Settings page lists the general ones; dispatch
 * (operations) and Maps & SMS keys (Super Admin) are separate pages with their own permissions.
 */
class SettingController extends Controller
{
    /** Permission to save a section; the Settings page sections need settings.edit. */
    private const EDIT_PERMISSIONS = ['dispatch' => 'dispatch.manage', 'integrations' => AdminRole::SUPER_ADMIN];

    /** The shared form that shows and saves one SettingsCatalog section. */
    public function __construct(private readonly SettingsForm $form) {}

    /** Opens the Settings page on its first section (General). */
    public function index(): RedirectResponse
    {
        return redirect()->route('admin.settings.edit', SettingsCatalog::SETTINGS_PAGE[0]);
    }

    /**
     * One section's fields with their current values; the general sections also get the Settings page's tabs.
     * Read-only for admins without the section's save permission (see EDIT_PERMISSIONS).
     */
    public function edit(string $section): View
    {
        $sections = SettingsCatalog::all();

        return view('admin.settings.edit', [
            'section' => $sections[$section],
            'groups' => $this->form->groups($section),
            'nav' => in_array($section, SettingsCatalog::SETTINGS_PAGE, true) ? Arr::only($sections, SettingsCatalog::SETTINGS_PAGE) : [],
            'current' => $section,
            'action' => $this->url($section, 'update'),
            'canEdit' => Gate::allows(self::EDIT_PERMISSIONS[$section] ?? 'settings.edit'),
        ]);
    }

    /** Saves the section and logs what changed (never secret or file values); the apps use the new values right away. */
    public function update(SettingsRequest $request, string $section): RedirectResponse
    {
        $this->form->save($section, $request);

        return redirect($this->url($section, 'edit'))->with('success', __('Settings saved. The apps use them right away.'));
    }

    /** A section's edit or update URL: dispatch and integrations have their own pages, the rest live under Settings. */
    private function url(string $section, string $action): string
    {
        return match ($section) {
            'dispatch' => route("admin.dispatch-settings.{$action}"),
            'integrations' => route("admin.integrations.{$action}"),
            default => route("admin.settings.{$action}", $section),
        };
    }
}
