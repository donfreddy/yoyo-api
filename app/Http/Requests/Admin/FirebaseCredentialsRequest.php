<?php

namespace App\Http\Requests\Admin;

use App\Services\Realtime\FirebaseCredentials;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class FirebaseCredentialsRequest extends FormRequest
{
    private array $serviceAccount = [];

    /** Super Admin upload of the Firebase service account key: a required JSON file of at most MAX_FILE_KB kilobytes. */
    public function rules(): array
    {
        return [
            'key_file' => ['required', 'file', 'extensions:json', 'max:'.FirebaseCredentials::MAX_FILE_KB],
        ];
    }

    /** The key's content is only inspected once the upload itself passed the rules above. */
    public function after(FirebaseCredentials $credentials): array
    {
        return [function (Validator $validator) use ($credentials) {
            if ($validator->failed()) {
                return;
            }

            try {
                $this->serviceAccount = $credentials->parse($this->file('key_file')->get());
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('key_file', $e->getMessage());
            }
        }];
    }

    /** The key's fields as parsed during validation; empty until the key passed every check. */
    public function serviceAccount(): array
    {
        return $this->serviceAccount;
    }
}
