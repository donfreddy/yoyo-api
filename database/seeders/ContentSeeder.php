<?php

namespace Database\Seeders;

use App\Models\CancellationReason;
use App\Models\DriverIncentive;
use App\Models\Faq;
use App\Models\Page;
use App\Models\PromoCode;
use App\Models\QuickMessage;
use Illuminate\Database\Seeder;

/**
 * CMS pages, FAQs, predefined chat/cancel lists, a welcome promo and a
 * sample driver incentive.
 */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $appName = setting('branding.app_name', 'RideX');

        foreach ([
            'about-us' => ['About Us', "<p>{$appName} connects riders with reliable drivers in minutes.</p>"],
            'terms-and-conditions' => ['Terms & Conditions', '<p>Replace this text with your Terms & Conditions.</p>'],
            'privacy-policy' => ['Privacy Policy', '<p>Replace this text with your Privacy Policy.</p>'],
            'refund-policy' => ['Refund Policy', '<p>Replace this text with your Refund Policy.</p>'],
        ] as $slug => [$title, $content]) {
            Page::updateOrCreate(['slug' => $slug], ['title' => $title, 'content' => $content, 'app' => 'both', 'is_active' => true]);
        }

        $faqs = [
            ['rider', 'booking', 'How do I book a ride?', 'Enter your destination, choose a vehicle type, review the fare and tap "Book".'],
            ['rider', 'payment', 'Which payment methods are accepted?', 'Cash, card, wallet and the online gateways enabled in your region.'],
            ['rider', 'safety', 'What is the ride PIN?', 'A 4-digit code you share with your driver so they can start the trip. It ensures you are in the right car.'],
            ['driver', 'account', 'How long does approval take?', 'Our team usually verifies documents within 24–48 hours.'],
            ['driver', 'earnings', 'When can I withdraw my earnings?', 'Any time your wallet balance is above the minimum withdrawal amount.'],
        ];
        foreach ($faqs as $i => [$app, $category, $question, $answer]) {
            Faq::updateOrCreate(['question' => $question], compact('app', 'category', 'answer') + ['sort_order' => $i, 'is_active' => true]);
        }

        foreach ([
            ['rider', "I'm on my way"], ['rider', "I'm at the pickup point"], ['rider', 'Please wait 2 minutes'],
            ['driver', "I've arrived"], ['driver', "I'm stuck in traffic"], ['driver', 'Please come to the main gate'],
            ['both', 'OK, thank you'],
        ] as $i => [$app, $message]) {
            QuickMessage::updateOrCreate(['message' => $message], ['app' => $app, 'sort_order' => $i, 'is_active' => true]);
        }

        foreach ([
            ['rider', 'Driver is taking too long'], ['rider', 'Changed my mind'], ['rider', 'Booked by mistake'],
            ['rider', 'Driver asked me to cancel'], ['rider', 'Other'],
            ['driver', 'Rider not at pickup'], ['driver', 'Rider asked me to cancel'], ['driver', 'Vehicle problem'],
            ['driver', 'Too many passengers / luggage'], ['driver', 'Other'],
        ] as $i => [$app, $reason]) {
            CancellationReason::updateOrCreate(['app' => $app, 'reason' => $reason], ['sort_order' => $i, 'is_active' => true]);
        }

        PromoCode::updateOrCreate(['code' => 'WELCOME50'], [
            'title' => '50% off your first ride',
            // No amounts in the texts: the apps show the cap and the reward in the platform currency.
            'description' => 'New riders get 50% off their first trip.',
            'discount_type' => 'percentage', 'discount_value' => 50, 'max_discount' => 10,
            'usage_limit_per_user' => 1, 'first_ride_only' => true, 'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);

        DriverIncentive::updateOrCreate(['title' => 'Daily Hero'], [
            'description' => 'Complete 10 trips today to earn a bonus.',
            'period' => 'daily', 'target_type' => 'trips', 'target_value' => 10, 'reward_amount' => 15,
            'starts_on' => today(), 'is_active' => true,
        ]);
    }
}
