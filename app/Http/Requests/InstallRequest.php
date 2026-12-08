<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class InstallRequest extends FormRequest
{
    /** Web installer form (before installation only): app name and URL, database connection, first admin account and demo mode. */
    public function rules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:60'],
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_database' => ['required', 'string', 'max:64'],
            'db_username' => ['required', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'demo_mode' => ['boolean'],
        ];
    }

    /** The shape Installer::install() expects. */
    public function installData(): array
    {
        return [
            ...$this->safe()->except(['password', 'db_port', 'demo_mode']),
            'db_port' => $this->integer('db_port'),
            'db_password' => $this->validated('db_password'),
            'admin_password' => $this->validated('password'),
            'demo_mode' => $this->boolean('demo_mode'),
        ];
    }
}
