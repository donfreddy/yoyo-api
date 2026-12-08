<?php

namespace App\Services\Realtime;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use JsonException;

/**
 * Firebase service-account key. A key uploaded in the admin panel is stored encrypted with APP_KEY
 * (kept out of the settings cache) and takes precedence over the FIREBASE_CREDENTIALS file.
 */
class FirebaseCredentials
{
    public const MAX_FILE_KB = 16;

    private const DISK = 'local';

    private const PATH = 'firebase/service-account.json.enc';

    private const REQUIRED_FIELDS = ['project_id', 'private_key_id', 'private_key', 'client_email'];

    // Google Cloud project IDs: 6–30 lowercase letters, digits or hyphens, starting with a letter.
    private const PROJECT_ID_PATTERN = '/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/';

    /** The key in use: the one uploaded in the admin panel, else the FIREBASE_CREDENTIALS file, else null. */
    public function get(): ?array
    {
        return $this->uploaded() ?? $this->fromFile();
    }

    /** The uploaded key, decrypted; null when none was uploaded or it no longer decrypts (APP_KEY changed), which is logged. */
    public function uploaded(): ?array
    {
        $encrypted = Storage::disk(self::DISK)->get(self::PATH);
        if ($encrypted === null) {
            return null;
        }

        try {
            return json_decode(Crypt::decryptString($encrypted), true);
        } catch (DecryptException) {
            Log::warning('The uploaded Firebase key cannot be decrypted (APP_KEY changed?) – upload it again in Admin → Firebase Configuration.');

            return null;
        }
    }

    /** When the key was uploaded (the stored file's modified time), or null when there is none. */
    public function uploadedAt(): ?Carbon
    {
        $disk = Storage::disk(self::DISK);

        return $disk->exists(self::PATH) ? Carbon::createFromTimestamp($disk->lastModified(self::PATH), config('app.timezone')) : null;
    }

    /**
     * Validates a service-account key file and returns its fields.
     *
     * @throws InvalidArgumentException with a message that is safe to show the admin
     */
    public function parse(string $json): array
    {
        try {
            $account = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException(__('The file is not valid JSON.'));
        }

        if (! is_array($account) || ($account['type'] ?? null) !== 'service_account') {
            throw new InvalidArgumentException(__('This is not a service account key. In the Firebase console open Project settings → Service accounts and click “Generate new private key”.'));
        }

        $missing = array_filter(self::REQUIRED_FIELDS, fn (string $field) => ! is_string($account[$field] ?? null) || trim($account[$field]) === '');
        if ($missing) {
            throw new InvalidArgumentException(__('The key file is missing: :fields.', ['fields' => implode(', ', $missing)]));
        }

        if (! preg_match(self::PROJECT_ID_PATTERN, $account['project_id'])) {
            throw new InvalidArgumentException(__('The project ID in the key file is not valid.'));
        }

        if (! filter_var($account['client_email'], FILTER_VALIDATE_EMAIL) || ! str_ends_with($account['client_email'], '.gserviceaccount.com')) {
            throw new InvalidArgumentException(__('The service account email in the key file is not valid.'));
        }

        if (! $this->isRsaPrivateKey($account['private_key'])) {
            throw new InvalidArgumentException(__('The private key in the key file is not a valid RSA private key.'));
        }

        return $account;
    }

    /** Stores a key returned by parse(). */
    public function save(array $account): void
    {
        Storage::disk(self::DISK)->put(self::PATH, Crypt::encryptString(json_encode($account, JSON_THROW_ON_ERROR)), 'private');
    }

    /** Removes the uploaded key, so the FIREBASE_CREDENTIALS file (if any) is used again. */
    public function delete(): void
    {
        Storage::disk(self::DISK)->delete(self::PATH);
    }

    /** Key file placed on the server by hand (FIREBASE_CREDENTIALS, relative to the project root). */
    private function fromFile(): ?array
    {
        $path = config('services.firebase.credentials');
        $path = $path && ! str_starts_with($path, '/') ? base_path($path) : $path;

        if (! $path || ! is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        return isset($json['client_email'], $json['private_key']) ? $json : null;
    }

    /** PEM text only: OpenSSL treats a "file://..." value as a path and would read that server file. */
    private function isRsaPrivateKey(string $pem): bool
    {
        if (! str_starts_with(trim($pem), '-----BEGIN ')) {
            return false;
        }

        $key = openssl_pkey_get_private($pem);

        return $key !== false && openssl_pkey_get_details($key)['type'] === OPENSSL_KEYTYPE_RSA;
    }
}
