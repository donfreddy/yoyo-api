<?php

namespace App\Services\Install;

use App\Models\Setting;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Browser installer for hosts without a terminal. The app counts as not installed while APP_KEY is empty.
 * .env is written last, so a failed attempt leaves nothing behind and can simply be retried.
 */
class Installer
{
    private const WRITABLE_PATHS = ['storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache'];

    private const RUNTIME_DIRECTORIES = ['framework/cache', 'framework/sessions', 'framework/views', 'logs'];

    private const TEMPORARY_KEY_FILE = 'framework/installer.key';

    private const TIME_LIMIT_SECONDS = 300;

    private readonly bool $pending;

    /** Takes the .env path and notes, once per request, whether APP_KEY is empty (the app still needs installing). */
    public function __construct(private readonly string $environmentPath)
    {
        $this->pending = blank(config('app.key'));
    }

    /** Whether the app still needs installing: until then pages redirect to the installer, afterwards the installer answers 404. */
    public function pending(): bool
    {
        return $this->pending;
    }

    /** Web requests before installation: a temporary key, file sessions and settings from config only (no database yet). */
    public function prepareRuntime(): void
    {
        if (! $this->pending) {
            return;
        }

        if (is_writable(storage_path())) {
            foreach (self::RUNTIME_DIRECTORIES as $directory) {
                File::ensureDirectoryExists(storage_path($directory));
            }
        }

        config([
            'app.key' => $this->temporaryKey(),
            'session.driver' => 'file',
            'cache.default' => 'array',
        ]);
        Setting::useConfigDefaults();
    }

    /** @return array<int, array{label: string, passed: bool}> */
    public function requirements(): array
    {
        [$minPhpVersion, $extensions] = $this->platformRequirements();
        $checks = [[
            'label' => __('PHP :version or newer (this server runs :current)', ['version' => $minPhpVersion, 'current' => PHP_VERSION]),
            'passed' => version_compare(PHP_VERSION, $minPhpVersion, '>='),
        ]];

        foreach ($extensions as $extension) {
            $checks[] = ['label' => __('PHP extension: :name', ['name' => $extension]), 'passed' => extension_loaded($extension)];
        }

        foreach (self::WRITABLE_PATHS as $path) {
            $checks[] = ['label' => __(':path is writable', ['path' => $path]), 'passed' => is_writable(base_path($path))];
        }

        $checks[] = [
            'label' => __(':path is writable', ['path' => basename($this->environmentPath)]),
            'passed' => file_exists($this->environmentPath) ? is_writable($this->environmentPath) : is_writable(dirname($this->environmentPath)),
        ];

        return $checks;
    }

    /** Whether every server check passes; installing is refused until it does. */
    public function meetsRequirements(): bool
    {
        return collect($this->requirements())->every('passed');
    }

    /**
     * composer.json is the one list of what the server needs, so the installer can't drift from it.
     *
     * @return array{0: string, 1: array<int, string>} minimum PHP version, required extensions
     */
    private function platformRequirements(): array
    {
        $require = json_decode((string) file_get_contents(base_path('composer.json')), true)['require'] ?? [];
        $extensions = array_filter(array_keys($require), fn (string $package) => str_starts_with($package, 'ext-'));

        return [ltrim((string) ($require['php'] ?? ''), '^~>=v'), array_map(fn (string $package) => substr($package, strlen('ext-')), array_values($extensions))];
    }

    /**
     * @param  array{app_name: string, app_url: string, db_host: string, db_port: int, db_database: string, db_username: string, db_password: ?string, admin_name: string, admin_email: string, admin_password: string, demo_mode: bool}  $data
     * @return array<int, string> warnings for the finish page
     */
    public function install(array $data): array
    {
        set_time_limit(self::TIME_LIMIT_SECONDS);

        $this->useDatabase($data);
        $key = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
        $this->useInstalledRuntime($data, $key);
        $this->migrate();
        $warnings = $this->linkStorage();
        $this->writeEnvironment($data, $key);
        File::delete(storage_path(self::TEMPORARY_KEY_FILE));

        return $warnings;
    }

    /** Points the mysql connection at the given database and makes it the default; throws when it can't be reached. */
    public function useDatabase(array $data): void
    {
        config(['database.connections.mysql' => [
            ...config('database.connections.mysql'),
            'url' => null,
            'host' => $data['db_host'],
            'port' => $data['db_port'],
            'database' => $data['db_database'],
            'username' => $data['db_username'],
            'password' => $data['db_password'] ?? '',
        ]]);
        DB::purge('mysql');

        try {
            DB::connection('mysql')->getPdo();
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['db_host' => __('Could not connect to the database: :error', ['error' => $e->getMessage()])]);
        }

        config(['database.default' => 'mysql']);
    }

    /** Runs the migrations and seeders without the production prompt; throws with Artisan's output when they fail. */
    public function migrate(): void
    {
        if (Artisan::call('migrate', ['--force' => true, '--seed' => true]) !== 0) {
            throw new RuntimeException(trim(Artisan::output()));
        }
    }

    /** @return array<int, string> a warning when public/storage could not be created (some hosts disable symlinks) */
    public function linkStorage(): array
    {
        if (! file_exists(public_path('storage'))) {
            try {
                Artisan::call('storage:link');
            } catch (Throwable $e) {
                report($e);
            }
        }

        return file_exists(public_path('storage')) ? [] : [__('public/storage could not be created. Run "php artisan storage:link" or ask your host to create it, otherwise uploaded photos can\'t be shown.')];
    }

    /** Values used by this request's seeders; .env gets them at the end. */
    private function useInstalledRuntime(array $data, string $key): void
    {
        config([
            'app.key' => $key,
            'app.name' => $data['app_name'],
            'app.url' => $data['app_url'],
            'ridex.branding.app_name' => $data['app_name'],
            'ridex.auth.demo_mode' => $data['demo_mode'],
            'ridex.admin.name' => $data['admin_name'],
            'ridex.admin.email' => $data['admin_email'],
            'ridex.admin.password' => $data['admin_password'],
        ]);

        // Secrets seeded below must be encrypted with the new key, not the temporary one.
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        Setting::flushCache();
    }

    /** Fills .env (or a copy of .env.example) with the app, database and admin values; throws when it can't be written. */
    private function writeEnvironment(array $data, string $key): void
    {
        $template = file_exists($this->environmentPath) ? $this->environmentPath : base_path('.env.example');

        $content = EnvironmentFile::set((string) file_get_contents($template), [
            'APP_NAME' => $data['app_name'],
            'APP_URL' => rtrim($data['app_url'], '/'),
            'APP_KEY' => $key,
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $data['db_host'],
            'DB_PORT' => (string) $data['db_port'],
            'DB_DATABASE' => $data['db_database'],
            'DB_USERNAME' => $data['db_username'],
            'DB_PASSWORD' => $data['db_password'] ?? '',
            'RIDEX_APP_NAME' => $data['app_name'],
            'RIDEX_DEMO_MODE' => $data['demo_mode'] ? 'true' : 'false',
            'ADMIN_NAME' => $data['admin_name'],
            'ADMIN_EMAIL' => $data['admin_email'],
            'ADMIN_PASSWORD' => '', // the password lives hashed in the database only
        ]);

        // Swapped in by rename, so a failure never leaves a half-written .env.
        $temporary = $this->environmentPath.'.tmp';
        if (file_put_contents($temporary, $content) === false || ! rename($temporary, $this->environmentPath)) {
            throw new RuntimeException(__('Could not write :path.', ['path' => $this->environmentPath]));
        }
    }

    /** Kept in storage/ so sessions (and CSRF) survive between installer requests. */
    private function temporaryKey(): string
    {
        $path = storage_path(self::TEMPORARY_KEY_FILE);
        if (is_file($path) && filled($key = trim((string) file_get_contents($path)))) {
            return $key;
        }

        $key = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
        if (is_writable(dirname($path))) {
            file_put_contents($path, $key);
        }

        return $key;
    }
}
