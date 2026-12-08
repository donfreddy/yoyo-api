<?php

namespace Tests\Feature\Admin;

use App\Models\Banner;
use App\Models\CancellationReason;
use App\Models\Faq;
use App\Models\Page;
use App\Models\PromoCode;
use App\Models\QuickMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class CmsAdminTest extends AdminTestCase
{
    public function test_pages_render(): void
    {
        $this->actingAsAdmin();
        $page = Page::create(['slug' => 'about-us', 'title' => 'About', 'content' => '<p>Hi</p>']);
        $faq = Faq::create(['question' => 'How?', 'answer' => 'Like this.']);
        $banner = Banner::create(['title' => 'Spring', 'image' => 'banners/spring.png']);
        $message = QuickMessage::create(['message' => 'On my way']);
        $reason = CancellationReason::create(['reason' => 'Driver too far']);

        foreach ([
            route('admin.cms.pages.index'), route('admin.cms.pages.create'), route('admin.cms.pages.edit', $page),
            route('admin.cms.faqs.index'), route('admin.cms.faqs.create'), route('admin.cms.faqs.edit', $faq),
            route('admin.cms.banners.index'), route('admin.cms.banners.create'), route('admin.cms.banners.edit', $banner),
            route('admin.cms.quick-messages.index'), route('admin.cms.quick-messages.create'), route('admin.cms.quick-messages.edit', $message->id),
            route('admin.cms.cancellation-reasons.index'), route('admin.cms.cancellation-reasons.create'), route('admin.cms.cancellation-reasons.edit', $reason->id),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('admin.cms.pages.edit', $page))->assertSee('Arabic')->assertSee('translations[ar][content]', false);
    }

    public function test_page_content_is_cleaned_and_translations_reach_the_api(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.cms.pages.store'), [
            'title' => 'Refund Policy', 'app' => 'both', 'is_active' => 1,
            'content' => '<div>Refunds within <strong>7 days</strong><script>steal()</script></div>',
            'translations' => ['ar' => ['title' => 'سياسة الاسترداد', 'content' => '<div onclick="x()">نص</div>'], 'es' => ['title' => '', 'content' => '']],
        ])->assertRedirect(route('admin.cms.pages.index'))->assertSessionHasNoErrors();

        $page = Page::firstWhere('slug', 'refund-policy');
        $this->assertSame('<div>Refunds within <strong>7 days</strong></div>', $page->content);
        $this->assertSame(['ar' => ['title' => 'سياسة الاسترداد', 'content' => '<div>نص</div>']], $page->translations);
        $this->assertDatabaseHas('activity_logs', ['action' => 'created', 'subject_type' => 'page', 'subject_id' => $page->id]);

        $this->withHeaders(['X-Locale' => 'ar'])->getJson('/api/v1/content/pages/refund-policy')
            ->assertOk()->assertJsonPath('data.title', 'سياسة الاسترداد')->assertJsonPath('data.content', '<div>نص</div>');
    }

    public function test_page_rules(): void
    {
        $this->actingAsAdmin();
        Page::create(['slug' => 'terms', 'title' => 'Terms', 'content' => '<p>x</p>']);

        $this->post(route('admin.cms.pages.store'), ['title' => 'Empty', 'app' => 'both', 'content' => '<div><br></div>'])->assertSessionHasErrors('content');
        $this->post(route('admin.cms.pages.store'), ['title' => 'Terms', 'app' => 'both', 'content' => '<p>Dup</p>'])->assertSessionHasErrors('slug');
    }

    public function test_translations_of_languages_not_on_the_form_are_kept(): void
    {
        $this->actingAsAdmin();
        $faq = Faq::create(['question' => 'How?', 'answer' => 'Like this.', 'translations' => ['de' => ['question' => 'Wie?'], 'ar' => ['question' => 'كيف؟']]]);

        $this->put(route('admin.cms.faqs.update', $faq), [
            'category' => 'Getting Started', 'app' => 'rider', 'question' => 'How?', 'answer' => 'Like this.', 'is_active' => 1,
            'translations' => ['ar' => ['question' => '', 'answer' => ''], 'fr' => ['question' => 'Comment ?', 'answer' => '']],
        ])->assertSessionHasNoErrors();

        $faq->refresh();
        $this->assertSame('getting_started', $faq->category);
        $this->assertSame(['de' => ['question' => 'Wie?'], 'fr' => ['question' => 'Comment ?']], $faq->translations); // de is not an active language
    }

    public function test_banner_image_upload_and_actions(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();
        PromoCode::create(['code' => 'SPRING', 'title' => 'Spring', 'discount_type' => 'fixed', 'discount_value' => 2]);
        $input = ['title' => 'Spring deals', 'app' => 'rider', 'is_active' => 1, 'image' => UploadedFile::fake()->image('spring.png', 1200, 400)];

        $this->post(route('admin.cms.banners.store'), $input + ['action_type' => 'promo', 'action_value' => 'nope'])->assertSessionHasErrors('action_value');
        $this->post(route('admin.cms.banners.store'), $input + ['action_type' => 'url', 'action_value' => 'javascript:alert(1)'])->assertSessionHasErrors('action_value');
        $this->post(route('admin.cms.banners.store'), array_diff_key($input, ['image' => 1]))->assertSessionHasErrors('image');

        $this->post(route('admin.cms.banners.store'), $input + ['action_type' => 'promo', 'action_value' => 'spring'])->assertSessionHasNoErrors();
        $banner = Banner::firstWhere('title', 'Spring deals');
        $this->assertSame('SPRING', $banner->action_value);
        Storage::disk('public')->assertExists($banner->image);

        $old = $banner->image;
        $this->put(route('admin.cms.banners.update', $banner), ['title' => 'Spring deals', 'app' => 'both', 'image' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($old);
        $this->assertNull($banner->fresh()->action_type);

        $this->delete(route('admin.cms.banners.destroy', $banner));
        Storage::disk('public')->assertMissing($banner->fresh()?->image ?? $banner->getOriginal('image'));
        $this->assertModelMissing($banner);
    }

    public function test_banner_actions_must_fit_the_app(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();
        PromoCode::create(['code' => 'SPRING', 'title' => 'Spring', 'discount_type' => 'fixed', 'discount_value' => 2]);
        $store = fn (string $title, array $data) => $this->post(route('admin.cms.banners.store'),
            $data + ['title' => $title, 'is_active' => 1, 'image' => UploadedFile::fake()->image('banner.png', 1200, 400)]);

        $store('Promo for all', ['app' => 'both', 'action_type' => 'promo', 'action_value' => 'SPRING'])->assertSessionHasErrors('app'); // riders only
        $store('Driver screen for all', ['app' => 'both', 'action_type' => 'screen', 'action_value' => 'earnings'])->assertSessionHasErrors('action_value');
        $store('Unknown screen', ['app' => 'rider', 'action_type' => 'screen', 'action_value' => 'dashboard'])->assertSessionHasErrors('action_value');
        $store('Earnings', ['app' => 'driver', 'action_type' => 'screen', 'action_value' => 'earnings'])->assertSessionHasNoErrors();
        $store('No action', ['app' => 'rider', 'action_type' => '', 'action_value' => 'left over'])->assertSessionHasNoErrors();

        $this->assertNull(Banner::firstWhere('title', 'No action')->action_value);
        $this->get(route('admin.cms.banners.index'))->assertSee('Open an app screen')->assertDontSee('>earnings<', false); // the label, not the key
        $this->get(route('admin.cms.banners.create'))->assertSee('<optgroup label="Driver app only">', false);
    }

    /** The apps map these keys to their screens (ridex_core CoreRoutes.bannerScreens and each app's Routes.bannerScreens). */
    public function test_banner_screen_keys_match_the_apps(): void
    {
        $this->assertSame(['wallet', 'referrals', 'history', 'notifications', 'support', 'settings'], array_keys(Banner::SCREENS['both']));
        $this->assertSame(['promotions', 'payment_methods', 'saved_places', 'safety'], array_keys(Banner::SCREENS['rider']));
        $this->assertSame(['earnings', 'incentives', 'payouts', 'vehicles'], array_keys(Banner::SCREENS['driver']));
    }

    public function test_quick_messages_and_cancellation_reasons_share_one_list_manager(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.cms.quick-messages.store'), ['message' => 'Running 5 minutes late', 'app' => 'driver', 'sort_order' => '2', 'is_active' => 1, 'translations' => ['ar' => ['message' => 'سأتأخر 5 دقائق']]])
            ->assertRedirect(route('admin.cms.quick-messages.index'));
        $message = QuickMessage::firstWhere('message', 'Running 5 minutes late');
        $this->assertSame(['ar' => ['message' => 'سأتأخر 5 دقائق']], $message->translations);
        $this->get(route('admin.cms.quick-messages.index', ['app' => 'rider']))->assertDontSee('Running 5 minutes late');

        $this->post(route('admin.cms.cancellation-reasons.store'), ['reason' => '', 'app' => 'rider'])->assertSessionHasErrors('reason');
        $this->post(route('admin.cms.cancellation-reasons.store'), ['reason' => 'Changed my plans', 'app' => 'rider', 'is_active' => 1])->assertSessionHasNoErrors();
        $reason = CancellationReason::firstWhere('reason', 'Changed my plans');
        $this->put(route('admin.cms.cancellation-reasons.update', $reason->id), ['reason' => 'Plans changed', 'app' => 'rider', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['Plans changed', false], [$reason->fresh()->reason, $reason->fresh()->is_active]);

        $this->delete(route('admin.cms.quick-messages.destroy', $message->id))->assertRedirect(route('admin.cms.quick-messages.index'));
        $this->assertModelMissing($message);
        $this->assertDatabaseHas('activity_logs', ['action' => 'deleted', 'subject_type' => 'quick_message', 'subject_id' => $message->id]);
    }

    public function test_only_roles_with_cms_access_edit_content(): void
    {
        $this->actingAsAdmin('operations');

        $this->get(route('admin.cms.pages.index'))->assertForbidden();
        $this->post(route('admin.cms.faqs.store'), [])->assertForbidden();
    }
}
