<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Install\EnvironmentFile;
use App\Services\Install\Installer;
use Database\Seeders\AdminRolePermissionSeeder;
use Database\Seeders\AdminSeeder;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use RefreshDatabase;

    private const DB_PASSWORD = 'p@ss "word" $HOME \\x';

    private string $envPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envPath = sys_get_temp_dir().'/ridex-install-'.uniqid().'.env';
    }

    protected function tearDown(): void
    {
        File::delete($this->envPath);
        parent::tearDown();
    }

    /** Built while APP_KEY is empty, as on a fresh upload. */
    private function pending(callable $build): Installer|MockInterface
    {
        $key = config('app.key');
        config(['app.key' => '']);
        $installer = $build();
        config(['app.key' => $key]);
        $this->app->instance(Installer::class, $installer);

        return $installer;
    }

    /** @param  array<int, string>  $methods */
    private function pendingWithMocked(array $methods): MockInterface
    {
        $installer = $this->pending(fn () => Mockery::mock(Installer::class.'['.implode(',', ['meetsRequirements', ...$methods]).']', [$this->envPath]));
        $installer->shouldReceive('meetsRequirements')->andReturnTrue();

        return $installer;
    }

    private function form(array $overrides = []): array
    {
        return [
            'app_name' => 'CabGo', 'app_url' => 'https://api.cabgo.test',
            'db_host' => '127.0.0.1', 'db_port' => 3306, 'db_database' => 'cabgo', 'db_username' => 'cabgo', 'db_password' => self::DB_PASSWORD,
            'admin_name' => 'Owner', 'admin_email' => 'owner@cabgo.test', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'demo_mode' => '0',
            ...$overrides,
        ];
    }

    public function test_an_installed_platform_hides_the_installer(): void
    {
        $this->get('/install')->assertNotFound();
        $this->post('/install', $this->form())->assertNotFound();
    }

    public function test_before_installation_the_panel_and_api_lead_to_the_installer(): void
    {
        $this->pending(fn () => new Installer($this->envPath));

        $this->get('/admin/login')->assertRedirect(route('install.show'));
        $this->getJson('/api/v1/config')->assertStatus(503)->assertJsonPath('error_code', 'not_installed');
        $this->get('/install')->assertOk()->assertSee(__('Server requirements'))->assertSee('pdo_mysql');
    }

    public function test_the_runtime_before_installation_needs_no_database_or_key(): void
    {
        $this->pending(fn () => new Installer($this->envPath))->prepareRuntime();

        try {
            $this->assertNotEmpty(config('app.key'));
            $this->assertSame('file', config('session.driver'));
            DB::enableQueryLog();
            $this->assertSame(config('ridex.branding.app_name'), setting('branding.app_name'));
            $this->assertSame([], DB::getQueryLog());
        } finally {
            File::delete(storage_path('framework/installer.key'));
        }
    }

    public function test_install_migrates_before_writing_env_and_every_value_reads_back(): void
    {
        $installer = $this->pendingWithMocked(['useDatabase', 'migrate', 'linkStorage']);
        $installer->shouldReceive('useDatabase')->once();
        $installer->shouldReceive('migrate')->once()->andReturnUsing(fn () => $this->assertFileDoesNotExist($this->envPath));
        $installer->shouldReceive('linkStorage')->once()->andReturn([]);

        $this->post('/install', $this->form())->assertOk()
            ->assertSee('CabGo is installed')->assertSee('owner@cabgo.test')->assertSee('https://api.cabgo.test/admin');

        $env = Dotenv::parse(file_get_contents($this->envPath));
        $this->assertSame(config('app.key'), $env['APP_KEY']); // the key the seeders used is the one kept
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);
        $this->assertSame(self::DB_PASSWORD, $env['DB_PASSWORD']);
        $this->assertSame(['CabGo', 'https://api.cabgo.test', 'owner@cabgo.test', '', 'false', 'production'],
            [$env['APP_NAME'], $env['APP_URL'], $env['ADMIN_EMAIL'], $env['ADMIN_PASSWORD'], $env['RIDEX_DEMO_MODE'], $env['APP_ENV']]);
        $this->assertSame(['owner@cabgo.test', 'secret123'], [config('ridex.admin.email'), config('ridex.admin.password')]);
    }

    public function test_a_failed_step_leaves_no_env_so_the_install_can_be_retried(): void
    {
        $installer = $this->pendingWithMocked(['useDatabase', 'migrate']);
        $installer->shouldReceive('useDatabase')->once();
        $installer->shouldReceive('migrate')->once()->andThrow(new RuntimeException('CREATE command denied'));

        $this->from('/install')->post('/install', $this->form())
            ->assertRedirect('/install')->assertSessionHas('error', __('The installation stopped: :error', ['error' => 'CREATE command denied']));

        $this->assertFileDoesNotExist($this->envPath);
        $this->assertSame('CabGo', session()->getOldInput('app_name'));
        $this->assertNull(session()->getOldInput('db_password'));
    }

    public function test_an_unreachable_database_is_reported_on_the_form(): void
    {
        $this->pendingWithMocked([]);

        $this->from('/install')->post('/install', $this->form(['db_port' => 1]))
            ->assertRedirect('/install')->assertSessionHasErrors('db_host');

        $this->assertFileDoesNotExist($this->envPath);
    }

    public function test_environment_values_round_trip_whatever_they_contain(): void
    {
        $values = ['A' => 'plain', 'B' => 'space # and = sign', 'C' => 'quote " and \\ backslash', 'D' => '${APP_NAME} $dollar', 'E' => "two\nlines", 'F' => ''];

        $content = EnvironmentFile::set("A=old\nKEEP=1\n", $values);
        $parsed = Dotenv::parse($content);

        foreach ($values as $key => $value) {
            $this->assertSame($value, $parsed[$key], $key);
        }
        $this->assertSame('1', $parsed['KEEP']);
        $this->assertSame(1, preg_match_all('/^A=/m', $content));
    }

    public function test_re_seeding_never_resets_the_admin_password(): void
    {
        $this->seed(AdminRolePermissionSeeder::class);
        config(['ridex.admin.email' => 'owner@cabgo.test', 'ridex.admin.password' => 'first-pass1']);
        $this->seed(AdminSeeder::class);

        config(['ridex.admin.password' => '']);
        $this->seed(AdminSeeder::class);

        $this->assertTrue(Hash::check('first-pass1', Admin::where('email', 'owner@cabgo.test')->value('password')));
    }
}
