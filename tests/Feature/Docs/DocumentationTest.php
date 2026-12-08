<?php

namespace Tests\Feature\Docs;

use App\Services\Docs\Documentation;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DocumentationTest extends TestCase
{
    public function test_every_section_is_built_and_internal_links_resolve(): void
    {
        $html = app(Documentation::class)->render();

        foreach (['introduction', 'backend', 'deployment', 'mobile-setup', 'api', 'troubleshooting', 'support'] as $section) {
            $this->assertStringContainsString("<section id=\"{$section}\">", $html);
        }
        // Each section's heading and contents entry start with its icon, and a section's topics fold under an arrow.
        $this->assertStringContainsString('<h2><span aria-hidden="true">📧</span> Support &amp; Contact</h2>', $html);
        $this->assertStringContainsString('<a href="#support" class="nav-section"><span class="nav-icon" aria-hidden="true">📧</span>Support &amp; Contact</a>', $html);
        $this->assertStringContainsString('aria-controls="nav-mobile-setup"', $html);
        $this->assertStringContainsString('<ul id="nav-mobile-setup">', $html);
        // The hosted copy gets a search description and the brand logo as its tab icon.
        $this->assertStringContainsString('<meta name="description" content="', $html);
        $this->assertStringContainsString('<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg', $html);

        preg_match_all('/\sid="([^"]+)"/', $html, $ids);
        preg_match_all('/href="#([^"]+)"/', $html, $anchors);
        $this->assertSame([], array_values(array_diff(array_unique($anchors[1]), $ids[1])), 'links to missing headings');
        $this->assertDoesNotMatchRegularExpression('/href="[^"#]*\.md[#"]/', $html);
        // A link to a heading in another file lands on that heading (the app READMEs link to guide sections).
        $this->assertStringContainsString('href="#mobile-setup-103-app-check"', $html);
        $this->assertStringContainsString('href="#deployment-5-third-party-services"', $html);
        // Screenshots referenced from the backend root load from the page's own assets/ folder.
        $this->assertStringContainsString('src="assets/screenshots/installation/05-admin-login.png"', $html);
        $this->assertDoesNotMatchRegularExpression('#src="(\.\./ridex_backend/)?docs/#', $html);
    }

    public function test_every_screenshot_in_the_page_exists(): void
    {
        preg_match_all('#src="(assets/[^"]+)"#', app(Documentation::class)->render(), $images);

        $this->assertNotEmpty($images[1]);
        foreach (array_unique($images[1]) as $image) {
            $this->assertFileExists(base_path("docs/{$image}"));
        }
    }

    public function test_screenshots_become_numbered_figures_and_missing_ones_are_left_out(): void
    {
        $documentation = app(Documentation::class);
        $html = $documentation->render();

        preg_match_all('#<figure><img src="assets/[^"]+" alt="([^"]+)" /><figcaption>Figure (\d+): \1</figcaption></figure>#', $html, $figures);
        $this->assertNotEmpty($figures[2]);
        $this->assertSame(range(1, count($figures[2])), array_map('intval', $figures[2]));
        $this->assertStringContainsString('src="assets/screenshots/mobile/08-ios-simulator.png"', $html);

        // Screenshots still to be taken (e.g. of Xcode) are reported instead of showing as broken images.
        foreach ($documentation->missingScreenshots() as $screenshot) {
            $this->assertFileDoesNotExist(base_path("docs/{$screenshot}"));
            $this->assertStringNotContainsString("src=\"{$screenshot}\"", $html);
        }
    }

    public function test_the_api_reference_lists_the_endpoints(): void
    {
        $html = app(Documentation::class)->render();

        $this->assertStringContainsString('<code>/api/v1/rider/rides/:ride/tip</code>', $html);
        $this->assertStringContainsString('id="api-rider-rides"', $html);
        $this->assertStringContainsString('href="api/RideX.postman_collection.json"', $html);
    }

    public function test_the_command_writes_the_page(): void
    {
        $path = 'storage/framework/testing/docs.html';

        try {
            // No package folder there, so only the page is written.
            $this->artisan('ridex:docs', ['--path' => $path, '--package' => 'storage/framework/testing/no-package'])->assertSuccessful();
            $this->assertStringStartsWith('<!DOCTYPE html>', ltrim(File::get(base_path($path))));
            $this->assertDirectoryDoesNotExist(base_path('storage/framework/testing/no-package'));
        } finally {
            File::delete(base_path($path));
        }
    }

    public function test_the_command_refreshes_the_packages_documentation_folder(): void
    {
        $path = 'storage/framework/testing/docs.html';
        $package = base_path('storage/framework/testing/Documentation');
        File::ensureDirectoryExists($package);

        try {
            $this->artisan('ridex:docs', ['--path' => $path, '--package' => 'storage/framework/testing/Documentation'])->assertSuccessful();
            $this->assertFileEquals(base_path($path), "{$package}/index.html");
            $this->assertFileExists("{$package}/api/RideX.postman_collection.json");
            $this->assertFileExists("{$package}/assets/screenshots/installation/05-admin-login.png");
        } finally {
            File::delete(base_path($path));
            File::deleteDirectory($package);
        }
    }
}
