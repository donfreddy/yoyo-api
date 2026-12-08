<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Banner;
use App\Models\CancellationReason;
use App\Models\City;
use App\Models\Country;
use App\Models\Driver;
use App\Models\DriverIncentive;
use App\Models\DriverIncentiveProgress;
use App\Models\Faq;
use App\Models\FarePlan;
use App\Models\Language;
use App\Models\LostItem;
use App\Models\NoShowReport;
use App\Models\Page;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\PushCampaign;
use App\Models\QuickMessage;
use App\Models\Referral;
use App\Models\Ride;
use App\Models\SosAlert;
use App\Models\SupportTicket;
use App\Models\SurgeSetting;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Withdrawal;
use App\Models\Zone;
use App\Models\ZoneFare;
use App\Services\Install\Installer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** Shares one Installer and, for web requests before installation, switches to its temporary runtime. */
    public function register(): void
    {
        $installer = new Installer($this->app->environmentFilePath());
        $this->app->instance(Installer::class, $installer);

        // Console commands (key:generate, migrate) must see the real, empty APP_KEY.
        if (! $this->app->runningInConsole()) {
            $installer->prepareRuntime();
        }
    }

    /** Sets up strict models outside production, the morph map, the {rider} binding, password rules, proxies, rate limits and admin gates. */
    public function boot(): void
    {
        // Catch lazy-loading (N+1) and silently discarded attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        /**
         * Short, stable names in polymorphic columns instead of PHP class names,
         * so renaming a class never breaks stored data.
         */
        Relation::enforceMorphMap([
            'user' => User::class,
            'vehicle_type' => VehicleType::class,
            'fare_plan' => FarePlan::class,
            'surge_setting' => SurgeSetting::class,
            'admin' => Admin::class,
            'admin_role' => AdminRole::class,
            'driver' => Driver::class,
            'ride' => Ride::class,
            'payment' => Payment::class,
            'withdrawal' => Withdrawal::class,
            'referral' => Referral::class,
            'driver_incentive' => DriverIncentive::class,
            'driver_incentive_progress' => DriverIncentiveProgress::class,
            'sos_alert' => SosAlert::class,
            'support_ticket' => SupportTicket::class,
            'lost_item' => LostItem::class,
            'push_campaign' => PushCampaign::class,
            'language' => Language::class,
            'promo_code' => PromoCode::class,
            'page' => Page::class,
            'faq' => Faq::class,
            'banner' => Banner::class,
            'quick_message' => QuickMessage::class,
            'cancellation_reason' => CancellationReason::class,
            'zone' => Zone::class,
            'city' => City::class,
            'country' => Country::class,
            'no_show_report' => NoShowReport::class,
            'zone_fare' => ZoneFare::class,
        ]);

        // {rider} in admin routes only ever resolves to rider accounts (incl. soft-deleted for viewing).
        Route::bind('rider', fn (string $value) => User::riders()->withTrashed()->findOrFail($value));

        // Admin passwords (profile page and installer).
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Behind a load balancer or CDN, read the visitor's real IP and scheme from the forwarded headers.
        if ($proxies = config('ridex.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        $this->configureRateLimiting();
        $this->configureAdminPermissions();
    }

    /** Named limiters referenced in routes/api.php. */
    protected function configureRateLimiting(): void
    {
        // General API traffic, per user or per IP for guests.
        $limits = config('ridex.rate_limits');

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute($limits['api'])->by($request->user()?->id ?: $request->ip()));

        // Keyed on the normalised number, so "017 1234" and "171234" count as the same phone.
        $phone = fn (Request $request) => full_phone((string) $request->input('country_code'), (string) $request->input('phone'));

        // OTP sending: stops SMS-pumping fraud (per phone AND per IP).
        RateLimiter::for('otp', fn (Request $request) => [
            Limit::perMinute($limits['otp_per_phone'])->by('otp-phone:'.$phone($request)),
            Limit::perHour($limits['otp_per_phone_hourly'])->by('otp-phone-hour:'.$phone($request)),
            Limit::perHour($limits['otp_per_ip_hourly'])->by('otp-ip:'.$request->ip()),
        ]);

        // Code verification: a few typos are fine; brute force is not (OtpService also caps attempts per code).
        RateLimiter::for('otp-verify', fn (Request $request) => [
            Limit::perMinute($limits['otp_verify_per_phone'])->by('otp-verify-phone:'.$phone($request)),
            Limit::perMinute($limits['otp_verify_per_ip'])->by('otp-verify-ip:'.$request->ip()),
        ]);

        // Firebase and Google/Apple sign-in: each attempt verifies a token (and may fetch the issuer's keys).
        RateLimiter::for('sign-in', fn (Request $request) => Limit::perMinute($limits['sign_in_per_ip'])->by('sign-in:'.$request->ip()));

        // Payment webhooks and hosted-checkout return pages, which ask the gateway for the result.
        RateLimiter::for('gateway-callbacks', fn (Request $request) => Limit::perMinute($limits['gateway_callbacks_per_ip'])->by('gateway:'.$request->ip()));

        // Admin login brute-force protection (per email + IP, and per IP).
        RateLimiter::for('admin-login', fn (Request $request) => [
            Limit::perMinute($limits['admin_login_per_email'])->by('admin-login:'.strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute($limits['admin_login_per_ip'])->by('admin-login-ip:'.$request->ip()),
        ]);

        // Driver GPS pings arrive every few seconds while online.
        RateLimiter::for('location', fn (Request $request) => Limit::perMinute($limits['location'])->by($request->user()?->id ?: $request->ip()));
    }

    /**
     * Admin RBAC: every permission slug (e.g. "rides.view") is a Gate ability,
     * so Blade can use @can('rides.view') and routes can use ->can('rides.view').
     */
    protected function configureAdminPermissions(): void
    {
        Gate::before(function ($user, string $ability) {
            if ($user instanceof Admin && str_contains($ability, '.')) {
                return $user->hasPermission($ability) ?: null;
            }

            return null;
        });

        // Not a permission slug, so no role can be granted it (e.g. server credentials).
        Gate::define(AdminRole::SUPER_ADMIN, fn ($user) => $user instanceof Admin && $user->isSuperAdmin());
    }
}
