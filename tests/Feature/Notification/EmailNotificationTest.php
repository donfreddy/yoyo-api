<?php

namespace Tests\Feature\Notification;

use App\Enums\UserStatus;
use App\Jobs\SendNotificationMail;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AccountStatusChanged;
use App\Notifications\RewardEarned;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        return User::create($attributes + ['user_type' => 'rider', 'name' => 'Ann Lee', 'country_code' => '+1', 'phone' => '5550004444', 'email' => 'ann@example.com']);
    }

    public function test_account_and_money_updates_are_emailed_off_the_request_to_users_who_allow_it(): void
    {
        Queue::fake([SendNotificationMail::class]);
        $user = $this->user();

        $user->notify(new AccountStatusChanged(UserStatus::Suspended, 'Unpaid dues'));
        Queue::assertPushed(SendNotificationMail::class, fn ($job) => $job->user->is($user));

        // Not every notification is emailed, and nobody without an email or with emails off gets one.
        $user->notify(new RewardEarned(RewardEarned::REFERRAL, 5, 'Thanks'));
        $this->user(['phone' => '5550004445', 'email' => null])->notify(new AccountStatusChanged(UserStatus::Banned));
        $this->user(['phone' => '5550004446', 'email' => 'off@example.com', 'notification_preferences' => ['email' => false]])->notify(new AccountStatusChanged(UserStatus::Banned));
        Queue::assertPushed(SendNotificationMail::class, 1);
    }

    public function test_the_email_is_sent_in_the_users_language_with_the_platform_name(): void
    {
        Setting::create(['group' => 'branding', 'key' => 'branding.app_name', 'value' => 'CityCabs', 'type' => 'string']);
        $user = $this->user();

        (new SendNotificationMail($user, new AccountStatusChanged(UserStatus::Suspended, 'Unpaid dues')))->handle();

        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $email = $sent->first()->getOriginalMessage();
        $this->assertSame('ann@example.com', $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('Account suspended', $email->getSubject());
        $this->assertStringContainsString('Reason: Unpaid dues', $email->getHtmlBody());
        $this->assertStringContainsString('CityCabs', $email->getHtmlBody());
    }
}
