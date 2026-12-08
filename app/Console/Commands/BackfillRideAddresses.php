<?php

namespace App\Console\Commands;

use App\Models\Ride;
use App\Services\Maps\AddressResolver;
use App\Services\Maps\MapsService;
use Illuminate\Console\Command;

/**
 * Fills in addresses that past rides are missing (empty, or bare coordinates) from the server's reverse lookup, newest
 * rides first. Needs the Google Maps server key; a place Google can't name stays as it is.
 */
class BackfillRideAddresses extends Command
{
    private const DEFAULT_LIMIT = 200;

    protected $signature = 'ridex:backfill-addresses {--limit='.self::DEFAULT_LIMIT.' : Most places looked up in one run}';

    protected $description = 'Look up missing pickup, drop and stop addresses of past rides (needs the Google Maps server key)';

    /** Looks up at most --limit places and saves every address found; reports how many it filled. */
    public function handle(AddressResolver $resolver): int
    {
        if (! MapsService::serverKey()) {
            $this->warn('No Google Maps server key is set, so no addresses were looked up.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $lookups = 0;
        $filled = 0;

        foreach (Ride::withTrashed()->with('stops')->lazyByIdDesc() as $ride) {
            $places = [['pickup_address', $ride->pickup_lat, $ride->pickup_lng]];
            if ($ride->drop_lat !== null) {
                $places[] = ['drop_address', $ride->drop_lat, $ride->drop_lng];
            }

            foreach ($places as [$column, $lat, $lng]) {
                if ($lookups < $limit && ! AddressResolver::isAddress($ride->{$column})) {
                    $lookups++;
                    $filled += $this->save($ride, $column, $resolver->resolve(null, $lat, $lng));
                }
            }
            foreach ($ride->stops as $stop) {
                if ($lookups < $limit && ! AddressResolver::isAddress($stop->address)) {
                    $lookups++;
                    $filled += $this->save($stop, 'address', $resolver->resolve(null, $stop->lat, $stop->lng));
                }
            }

            if ($lookups >= $limit) {
                break;
            }
        }

        $this->info("Looked up {$lookups} place(s), filled {$filled} address(es).");

        return self::SUCCESS;
    }

    /** Saves a found address without touching timestamps; 1 when saved, 0 when Google had none. */
    private function save(object $model, string $column, ?string $address): int
    {
        if ($address === null) {
            return 0;
        }
        $model->timestamps = false;
        $model->forceFill([$column => $address])->saveQuietly();

        return 1;
    }
}
