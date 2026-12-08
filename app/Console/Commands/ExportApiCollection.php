<?php

namespace App\Console\Commands;

use App\Services\Docs\ApiCollection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Writes the API reference (a Postman collection) from the routes; run it after changing routes. */
class ExportApiCollection extends Command
{
    protected $signature = 'ridex:api-collection {--path=docs/api/RideX.postman_collection.json : Output file, relative to the project root}';

    protected $description = 'Export the mobile API as a Postman collection';

    /** Writes the collection as pretty-printed JSON to --path, creating the folder when needed. */
    public function handle(ApiCollection $collection): int
    {
        $path = base_path($this->option('path'));
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($collection->build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $this->info("API collection written to {$path}");

        return self::SUCCESS;
    }
}
