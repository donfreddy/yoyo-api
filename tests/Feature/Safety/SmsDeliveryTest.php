<?php

namespace Tests\Feature\Safety;

use App\Services\Sms\SmsService;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Ride\RideTestCase;

class SmsDeliveryTest extends RideTestCase
{
    private function withoutTwilioInProduction(): void
    {
        config(['services.twilio' => ['sid' => null, 'token' => null, 'from' => null]]);
        $this->app->instance('env', 'production');
    }

    public function test_production_without_twilio_never_writes_the_text_to_the_log(): void
    {
        $this->withoutTwilioInProduction();
        Log::spy();

        $this->assertFalse(app(SmsService::class)->send('+15550000099', 'Live location: https://example.test/trip/secret'));

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => ! str_contains($message, 'secret') && ! str_contains($message, '5550000099'));
        Log::shouldNotHaveReceived('info');
    }

    public function test_sos_does_not_claim_contacts_were_texted_when_no_sms_can_go_out(): void
    {
        $this->withoutTwilioInProduction();
        $this->actingAsUser($this->rider);
        $this->api()->postJson('/api/v1/rider/emergency-contacts', ['name' => 'Mom', 'country_code' => '+1', 'phone' => '5550000099'])->assertCreated();

        $this->api()->postJson('/api/v1/sos', ['lat' => 40.75, 'lng' => -73.98])
            ->assertCreated()
            ->assertJsonPath('message', 'Our safety team has been alerted.');
    }
}
