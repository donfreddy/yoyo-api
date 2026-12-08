<?php

namespace App\Services\Docs;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use ReflectionMethod;

/** The mobile API (every api/v1 route) as a Postman v2.1 collection, built from the routes and their validation rules. */
class ApiCollection
{
    private const SCHEMA = 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json';

    private const API_PREFIX = 'api/v1/';

    private const DEFAULT_BASE_URL = 'http://127.0.0.1:8000/api/v1';

    // App areas large enough to get a folder per resource.
    private const NESTED_FOLDERS = ['rider', 'driver'];

    // Folder titles that aren't just the capitalised path segment.
    private const FOLDER_TITLES = ['sos' => 'SOS'];

    private const UPLOAD_RULES = ['file', 'image', 'mimes', 'mimetypes', 'extensions'];

    /** Validated fields a request fills from a header (see BookRideRequest), shown as that optional header instead of a body field. */
    private const HEADER_FIELDS = ['idempotency_key' => 'Idempotency-Key'];

    // Rules that say nothing about the value, left out of field descriptions.
    private const MODIFIER_RULES = ['required', 'nullable', 'sometimes', 'bail'];

    // Example values that work against the demo data (demo rider +1 5550000001, OTP 123456, Times Square).
    private const FIELD_EXAMPLES = [
        'country_code' => '+1', 'phone' => '5550000001', 'code' => '123456', 'user_type' => 'rider',
        'lat' => 40.758, 'lng' => -73.9855, 'latitude' => 40.758, 'longitude' => -73.9855,
    ];

    private const TYPE_EXAMPLES = [
        'boolean' => true, 'integer' => 1, 'numeric' => 1, 'array' => [],
        'email' => 'user@example.com', 'uuid' => '00000000-0000-0000-0000-000000000000', 'date' => '2030-01-01',
    ];

    /** The router lists the routes; RuleExtractor reads each action's validation rules. */
    public function __construct(private readonly Router $router, private readonly RuleExtractor $rules) {}

    /** The whole collection: requests foldered by area, bearer auth from {{token}}, and the baseUrl, token and locale variables. */
    public function build(): array
    {
        $tree = [];
        foreach ($this->router->getRoutes() as $route) {
            if (str_starts_with($route->uri(), self::API_PREFIX)) {
                $path = Str::after($route->uri(), self::API_PREFIX);
                $tree = $this->addToFolder($tree, $this->folderOf($path), $this->item($route, $path));
            }
        }

        return [
            'info' => ['name' => config('app.name').' API v1', 'schema' => self::SCHEMA, 'description' => $this->introduction()],
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
            'variable' => [
                ['key' => 'baseUrl', 'value' => self::DEFAULT_BASE_URL],
                ['key' => 'token', 'value' => ''],
                ['key' => 'locale', 'value' => config('ridex.localization.default_language', 'en')],
            ],
            'item' => $this->folders($tree),
        ];
    }

    /** @return array<int, string> */
    private function folderOf(string $path): array
    {
        $segments = explode('/', $path);

        return in_array($segments[0], self::NESTED_FOLDERS, true) && count($segments) > 1 ? [$segments[0], $segments[1]] : [$segments[0]];
    }

    /** Appends the request to its folder path in the nested tree, creating the folders as needed. */
    private function addToFolder(array $tree, array $folder, array $item): array
    {
        $key = implode('.', array_map(fn (string $name) => "folders.{$name}", $folder)).'.items';
        Arr::set($tree, $key, [...Arr::get($tree, $key, []), $item]);

        return $tree;
    }

    /** Turns the tree into Postman folders with readable titles, each listing its subfolders before its own requests. */
    private function folders(array $tree): array
    {
        return collect($tree['folders'] ?? [])->map(fn (array $folder, string $name) => [
            'name' => self::FOLDER_TITLES[$name] ?? Str::ucfirst(str_replace('-', ' ', $name)),
            'item' => [...$this->folders($folder), ...($folder['items'] ?? [])],
        ])->values()->all();
    }

    /** One request: method, path variables, Accept and X-Locale headers (plus optional ones), example query or body, and no auth on public routes. */
    private function item(Route $route, string $path): array
    {
        $method = collect($route->methods())->first(fn (string $verb) => $verb !== 'HEAD');
        $action = $this->action($route);
        $fields = $action ? $this->rules->for($action) : [];
        $optionalHeaders = [];
        foreach (array_intersect_key(self::HEADER_FIELDS, $fields) as $field => $header) {
            unset($fields[$field]);
            $optionalHeaders[] = ['key' => $header, 'value' => '{{$guid}}', 'disabled' => true];
        }
        $segments = array_map(fn (string $segment) => preg_replace('/^\{(\w+)\??\}$/', ':$1', $segment), explode('/', $path));
        $variables = collect($segments)->filter(fn (string $segment) => str_starts_with($segment, ':'))
            ->map(fn (string $segment) => ['key' => ltrim($segment, ':'), 'value' => ''])->values()->all();

        $request = [
            'method' => $method,
            'header' => [['key' => 'Accept', 'value' => 'application/json'], ['key' => 'X-Locale', 'value' => '{{locale}}'], ...$optionalHeaders],
            'url' => array_filter([
                'raw' => '{{baseUrl}}/'.implode('/', $segments),
                'host' => ['{{baseUrl}}'],
                'path' => $segments,
                'variable' => $variables,
                'query' => $method === 'GET' ? $this->query($fields) : [],
            ]),
            'description' => $this->description($action, $fields),
        ];

        if (! in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
            $request['auth'] = ['type' => 'noauth'];
        }
        if ($method !== 'GET' && $fields) {
            $request['body'] = $this->body($fields);
        }

        return ['name' => Str::after((string) $route->getName(), 'api.v1.'), 'request' => $request];
    }

    /** The controller method behind the route, or null for closures and missing methods. */
    private function action(Route $route): ?ReflectionMethod
    {
        $uses = $route->getAction('uses');
        if (! is_string($uses)) {
            return null;
        }
        [$class, $method] = str_contains($uses, '@') ? explode('@', $uses) : [$uses, '__invoke'];

        return method_exists($class, $method) ? new ReflectionMethod($class, $method) : null;
    }

    /** GET fields as query parameters with example values; optional ones start disabled. */
    private function query(array $fields): array
    {
        return collect($fields)->map(fn (array $rules, string $field) => [
            'key' => $field,
            'value' => $this->text($this->example($field, $rules)),
            'disabled' => ! in_array('required', $rules, true),
        ])->values()->all();
    }

    /** Example body: form-data when any field takes a file, otherwise raw JSON nested by the dotted field names. */
    private function body(array $fields): array
    {
        $isUpload = collect($fields)->flatten()->contains(fn (string $rule) => in_array(Str::before($rule, ':'), self::UPLOAD_RULES, true));

        if ($isUpload) {
            return ['mode' => 'formdata', 'formdata' => collect($fields)->map(fn (array $rules, string $field) => array_filter([
                'key' => $field,
                'type' => array_intersect(array_map(fn ($rule) => Str::before($rule, ':'), $rules), self::UPLOAD_RULES) ? 'file' : 'text',
                'value' => $this->text($this->example($field, $rules)),
            ]))->values()->all()];
        }

        $example = [];
        foreach ($fields as $field => $rules) {
            Arr::set($example, str_replace('*', '0', $field), $this->example($field, $rules));
        }

        return [
            'mode' => 'raw',
            'raw' => json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'options' => ['raw' => ['language' => 'json']],
        ];
    }

    /** @param  array<int, string>  $rules */
    private function example(string $field, array $rules): mixed
    {
        foreach ($rules as $rule) {
            if (str_starts_with($rule, 'in:')) {
                return trim(Str::before(Str::after($rule, 'in:'), ','), '"');
            }
        }

        $name = Str::afterLast($field, '.');
        if (array_key_exists($name, self::FIELD_EXAMPLES)) {
            return self::FIELD_EXAMPLES[$name];
        }

        $types = array_map(fn (string $rule) => Str::before($rule, ':'), $rules);
        foreach (self::TYPE_EXAMPLES as $type => $example) {
            if (in_array($type, $types, true)) {
                return $example;
            }
        }

        return '';
    }

    /** An example as a query-string or form-data value. */
    private function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => '',
            default => (string) $value,
        };
    }

    /** The action's docblock summary, then one Markdown line per field saying whether it is required and listing its rules. */
    private function description(?ReflectionMethod $action, array $fields): string
    {
        $summary = $action ? $this->summary((string) $action->getDocComment()) : '';
        $lines = collect($fields)->map(function (array $rules, string $field) {
            $details = array_values(array_diff($rules, self::MODIFIER_RULES));

            return "- `{$field}`".(in_array('required', $rules, true) ? ' **required**' : '').($details ? ' · '.implode(', ', $details) : '');
        });

        return trim($summary.($lines->isNotEmpty() ? "\n\n".$lines->implode("\n") : ''));
    }

    /** First paragraph of a docblock, without the comment markers. */
    private function summary(string $docComment): string
    {
        $text = collect(preg_split('/\R/', preg_replace('#\s*\*/\s*$#', '', $docComment)))
            ->map(fn (string $line) => trim(preg_replace('#^\s*(/\*\*|\*/|\*)\s?#', '', $line)))
            ->takeUntil(fn (string $line) => str_starts_with($line, '@'))
            ->implode("\n");

        return trim(Str::before(trim($text), "\n\n"));
    }

    /** Collection overview: setting baseUrl, signing in with the demo rider and the shared response envelope. */
    private function introduction(): string
    {
        return implode("\n\n", [
            'The mobile API used by the Rider and Driver apps. Regenerate this file after changing routes: `php artisan ridex:api-collection`.',
            '1. Set the `baseUrl` variable to `{APP_URL}/api/v1`.',
            '2. Sign in with **auth.otp.send**, then **auth.otp.verify** (in demo mode: +1 5550000001 with code 123456), and copy `data.token` into the `token` variable.',
            '3. Every response uses the same envelope: `{success, message, data, meta, errors, error_code}`. Send `X-Locale` (`en`, `ar`, …) for translated messages.',
        ]);
    }
}
