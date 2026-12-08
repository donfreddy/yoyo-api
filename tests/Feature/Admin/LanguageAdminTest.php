<?php

namespace Tests\Feature\Admin;

use App\Models\Language;

class LanguageAdminTest extends AdminTestCase
{
    public function test_admins_add_a_language_the_apps_then_offer(): void
    {
        $this->actingAsAdmin();
        $this->get('/admin/languages')->assertOk()->assertSee('Bengali')->assertSee('বাংলা');
        $this->get('/admin')->assertSee(route('admin.languages.index'));

        $this->post('/admin/languages', ['name' => 'German', 'code' => 'GER', 'direction' => 'ltr', 'sort_order' => 9])->assertSessionHasErrors('code');
        $this->post('/admin/languages', ['name' => 'Arabic again', 'code' => 'ar', 'direction' => 'rtl', 'sort_order' => 9])->assertSessionHasErrors('code');
        $this->post('/admin/languages', ['name' => 'German', 'native_name' => 'Deutsch', 'code' => 'de', 'direction' => 'ltr', 'sort_order' => 9, 'is_active' => 1])
            ->assertRedirect(route('admin.languages.index'));

        $this->assertContains('de', Language::activeCodes());
        $codes = collect($this->getJson('/api/v1/config')->json('data.localization.languages'))->pluck('code');
        $this->assertContains('de', $codes);
        $this->get('/admin/languages')->assertSee('Deutsch')->assertSee(__('English for now'));
    }

    public function test_the_default_language_drives_the_setting_and_stays_offered(): void
    {
        $this->actingAsAdmin();
        $arabic = Language::where('code', 'ar')->sole();

        $this->post(route('admin.languages.default', $arabic))->assertRedirect(route('admin.languages.index'));

        $this->assertTrue($arabic->fresh()->is_default);
        $this->assertFalse(Language::where('code', 'en')->sole()->is_default);
        $this->assertSame('ar', setting('localization.default_language'));

        $payload = ['name' => 'Arabic', 'code' => 'ar', 'direction' => 'rtl', 'sort_order' => 1];
        $this->put(route('admin.languages.update', $arabic), $payload + ['is_active' => 0])->assertSessionHas('error');
        $this->put(route('admin.languages.update', $arabic), ['code' => 'ara'] + $payload + ['is_active' => 1])->assertSessionHas('error');
        $this->assertTrue($arabic->fresh()->is_active);
    }

    public function test_languages_need_their_own_permission(): void
    {
        $this->actingAsAdmin('support');
        $this->get('/admin/languages')->assertForbidden();
        $this->post('/admin/languages', ['name' => 'German', 'code' => 'de', 'direction' => 'ltr', 'sort_order' => 9])->assertForbidden();
    }
}
