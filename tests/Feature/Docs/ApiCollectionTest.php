<?php

namespace Tests\Feature\Docs;

use App\Services\Docs\ApiCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiCollectionTest extends TestCase
{
    /** @return Collection<string, array> request name => Postman request */
    private function requests(): Collection
    {
        $requests = collect();
        $walk = function (array $items) use (&$walk, $requests) {
            foreach ($items as $item) {
                isset($item['request']) ? $requests->put($item['name'], $item['request']) : $walk($item['item']);
            }
        };
        $walk(app(ApiCollection::class)->build()['item']);

        return $requests;
    }

    public function test_every_api_route_is_documented_once(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->map(fn ($route) => Str::after($route->getName(), 'api.v1.'));

        $this->assertEqualsCanonicalizing($routes->values()->all(), $this->requests()->keys()->all());
    }

    public function test_public_routes_skip_auth_and_bodies_come_from_form_requests(): void
    {
        $otp = $this->requests()['auth.otp.send'];

        $this->assertSame('noauth', $otp['auth']['type']);
        $this->assertSame(['country_code' => '+1', 'phone' => '5550000001', 'purpose' => 'login'], json_decode($otp['body']['raw'], true));
        $this->assertArrayNotHasKey('auth', $this->requests()['auth.me']); // inherits the collection's bearer token
    }

    public function test_inline_validation_enums_and_path_variables(): void
    {
        $tip = $this->requests()['rider.rides.tip'];

        $this->assertSame('{{baseUrl}}/rider/rides/:ride/tip', $tip['url']['raw']);
        $this->assertSame([['key' => 'ride', 'value' => '']], $tip['url']['variable']);
        $this->assertSame('wallet', json_decode($tip['body']['raw'], true)['method']); // Rule::enum()->only([...])
        $this->assertStringContainsString('in:"wallet","card","online"', $tip['description']);
    }

    public function test_dates_computed_from_now_read_as_relative_times(): void
    {
        $estimate = $this->requests()['rider.fare-estimate']['description'];

        $this->assertMatchesRegularExpression('/after_or_equal:\d+ minutes from now, before_or_equal:\d+ \w+ from now/', $estimate);
        $this->assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}T/', $estimate);
    }

    public function test_get_fields_become_query_parameters_and_uploads_use_form_data(): void
    {
        $search = $this->requests()['rider.places.autocomplete'];
        $this->assertSame(['q', 'lat', 'lng', 'session_token'], array_column($search['url']['query'], 'key'));
        $this->assertArrayNotHasKey('body', $search);

        $upload = $this->requests()['driver.documents.store'];
        $this->assertSame('formdata', $upload['body']['mode']);
        $this->assertContains(['key' => 'file_front', 'type' => 'file'], $upload['body']['formdata']);
    }

    public function test_the_command_writes_the_collection(): void
    {
        $path = 'storage/framework/testing/api-collection.json';

        try {
            $this->artisan('ridex:api-collection', ['--path' => $path])->assertSuccessful();
            $this->assertStringContainsString('v2.1.0', json_decode(File::get(base_path($path)), true)['info']['schema']);
        } finally {
            File::delete(base_path($path));
        }
    }
}
