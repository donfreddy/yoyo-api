<?php

namespace App\Console\Commands;

use App\Services\Docs\Documentation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Builds the one-page HTML documentation from the Markdown files; run it after editing any of them. When the
 * CodeCanyon package's top-level Documentation folder sits next to the project, it gets the page and its files too.
 */
class ExportDocumentation extends Command
{
    protected $signature = 'ridex:docs
        {--path=docs/index.html : Output file, relative to the project root}
        {--package=../Documentation : The package\'s Documentation folder, refreshed only when it exists}';

    protected $description = 'Build the HTML documentation from the README, DEPLOYMENT and app guides';

    /** Copied next to the page in the package: the Postman collection and the screenshots. */
    private const PACKAGE_FOLDERS = ['api', 'assets'];

    /** Writes the page, lists screenshots still missing, then copies the page, API collection and assets into the package folder if present. */
    public function handle(Documentation $documentation): int
    {
        $path = base_path($this->option('path'));
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $documentation->render());

        $this->info("Documentation written to {$path}");
        if ($missing = $documentation->missingScreenshots()) {
            $this->warn('Left out until their files are added (then run this again):');
            foreach ($missing as $screenshot) {
                $this->line("  docs/{$screenshot}");
            }
        }

        $package = base_path($this->option('package'));
        if (is_dir($package)) {
            File::copy($path, "{$package}/index.html");
            foreach (self::PACKAGE_FOLDERS as $folder) {
                if (is_dir($source = base_path("docs/{$folder}"))) {
                    File::copyDirectory($source, "{$package}/{$folder}");
                }
            }
            $this->info("Package documentation refreshed in {$package}");
        }

        return self::SUCCESS;
    }
}
