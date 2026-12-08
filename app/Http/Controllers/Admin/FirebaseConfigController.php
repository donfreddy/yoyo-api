<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FirebaseCredentialsRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Realtime\FirebaseCredentials;
use App\Services\Realtime\FirebaseService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** Super Admin only: the service-account key the server uses for Firebase. The private key is never displayed. */
class FirebaseConfigController extends Controller
{
    /** Reads, saves and removes the key; an uploaded key is stored encrypted and takes precedence over the FIREBASE_CREDENTIALS file. */
    public function __construct(private readonly FirebaseCredentials $credentials) {}

    /** The key in use and its upload time, the database URL, setup warnings, and per app the signed-in phones and how many can get push. */
    public function edit(FirebaseService $firebase): View
    {
        $account = $this->credentials->get();
        $isUploaded = $this->credentials->uploaded() !== null;

        return view('admin.firebase.edit', [
            'account' => $account,
            'isUploaded' => $isUploaded,
            'uploadedAt' => $isUploaded ? $this->credentials->uploadedAt() : null,
            'databaseUrl' => $firebase->databaseUrl(),
            'warnings' => $account ? $this->warnings($account, $firebase) : [],
            'apps' => $this->appDevices(),
        ]);
    }

    /** Until these rules are on the database, Firebase refuses the apps' live listeners and they poll instead. */
    public function deployRules(FirebaseService $firebase): RedirectResponse
    {
        if (! $firebase->isConfigured()) {
            return redirect()->route('admin.firebase.edit')->with('error', __('Upload a service account key and set the Realtime Database URL first.'));
        }

        try {
            $firebase->deployRules();
        } catch (RequestException $e) {
            $reason = $e->response->json('error_description') ?? $e->response->json('error');

            return redirect()->route('admin.firebase.edit')
                ->with('error', __('Firebase refused the request: :reason', ['reason' => is_string($reason) ? $reason : 'HTTP '.$e->response->status()]));
        } catch (ConnectionException) {
            return redirect()->route('admin.firebase.edit')->with('error', __('Firebase could not be reached. Check the server’s internet connection and try again.'));
        }

        ActivityLog::record('updated', 'Deployed the Realtime Database security rules');

        return redirect()->route('admin.firebase.edit')->with('success', __('Rules deployed. Both apps now get live ride updates from Firebase.'));
    }

    /** Saves the uploaded key (checked by the request) encrypted, and logs its project, client email and key id but never the private key. */
    public function update(FirebaseCredentialsRequest $request): RedirectResponse
    {
        $account = $request->serviceAccount();
        $this->credentials->save($account);

        ActivityLog::record('updated', "Uploaded the Firebase service account key for project {$account['project_id']}", null,
            Arr::only($account, ['project_id', 'client_email', 'private_key_id']));

        return redirect()->route('admin.firebase.edit')->with('success', __('Firebase key saved and in use.'));
    }

    /** Removes the uploaded key and logs it; the server then uses the FIREBASE_CREDENTIALS key file, if there is one. */
    public function destroy(): RedirectResponse
    {
        $this->credentials->delete();
        ActivityLog::record('deleted', 'Removed the uploaded Firebase service account key');

        return redirect()->route('admin.firebase.edit')->with('success', __('Uploaded Firebase key removed.'));
    }

    /** Per app: accounts signed in on a phone, and how many of those phones registered for push. */
    private function appDevices(): array
    {
        $counts = User::query()->whereNotNull('device_type')->toBase()
            ->selectRaw('user_type, count(*) as devices, count(fcm_token) as push')
            ->groupBy('user_type')
            ->get()->keyBy('user_type');

        return collect(UserType::cases())->mapWithKeys(fn (UserType $type) => [$type->value => [
            'devices' => (int) ($counts[$type->value]->devices ?? 0),
            'push' => (int) ($counts[$type->value]->push ?? 0),
        ]])->all();
    }

    /** Settings that must fit the key before live updates and phone sign-in work. */
    private function warnings(array $account, FirebaseService $firebase): array
    {
        $keyProject = $account['project_id'] ?? null;
        $appProject = $firebase->projectId();

        return array_values(array_filter([
            $keyProject && ! $appProject
                ? __('No Firebase project ID is set. Set FIREBASE_PROJECT_ID=:key in .env so phone sign-in works.', ['key' => $keyProject]) : null,
            $keyProject && $appProject && $keyProject !== $appProject
                ? __('This key belongs to project :key, but the apps use project :app (FIREBASE_PROJECT_ID). Live updates and phone sign-in only work when both match.', ['key' => $keyProject, 'app' => $appProject]) : null,
            $firebase->databaseUrl()
                ? null : __('Live ride updates stay off until a Realtime Database URL is set (FIREBASE_DATABASE_URL in .env).'),
        ]));
    }
}
