<?php

namespace App\Http\Controllers;

use App\Http\Requests\InstallRequest;
use App\Services\Install\Installer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** Browser installer; every page answers 404 once the platform is installed. */
class InstallController extends Controller
{
    /** Installer runs the server checks and the setup steps. */
    public function __construct(private readonly Installer $installer) {}

    /** The installer form with the server checks, the site address starting at this URL; 404 once installed. */
    public function show(Request $request): View
    {
        abort_unless($this->installer->pending(), 404);

        return view('install.index', [
            'requirements' => $this->installer->requirements(),
            'ready' => $this->installer->meetsRequirements(),
            'defaultUrl' => $request->root(),
        ]);
    }

    /** Sets up the database, admin account and .env, then shows the finish page; on failure it returns to the form with the error. */
    public function store(InstallRequest $request): View|RedirectResponse
    {
        abort_unless($this->installer->pending(), 404);

        if (! $this->installer->meetsRequirements()) {
            return back()->withInput()->with('error', __('Fix the failed server requirements first.'));
        }

        $data = $request->installData();

        try {
            $warnings = $this->installer->install($data);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return back()->withInput($request->except(['db_password', 'password', 'password_confirmation']))
                ->with('error', __('The installation stopped: :error', ['error' => $e->getMessage()]));
        }

        return view('install.done', [
            'warnings' => $warnings,
            'adminUrl' => rtrim($data['app_url'], '/').'/admin',
            'adminEmail' => $data['admin_email'],
        ]);
    }
}
