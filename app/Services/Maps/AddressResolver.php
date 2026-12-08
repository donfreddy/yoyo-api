<?php

namespace App\Services\Maps;

/**
 * The address stored for a booked place: the text the app sent when it is a real address, otherwise the server's
 * reverse lookup when a Maps key is set. Never invents one: an unknown address stays empty (null).
 */
class AddressResolver
{
    /** "23.81,90.41" style text: what the apps show while no address is known, not an address. */
    private const COORDINATES_PATTERN = '/^\s*-?\d{1,3}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?\s*$/';

    /** Receives the Places service that holds the cached reverse lookup. */
    public function __construct(private readonly PlacesService $places) {}

    /** The given address when meaningful, else the looked-up one; null when neither is known. */
    public function resolve(?string $given, float $lat, float $lng): ?string
    {
        $given = trim((string) $given);
        if (self::isAddress($given)) {
            return $given;
        }

        return MapsService::serverKey() ? $this->places->reverseAddress(new GeoPoint($lat, $lng)) : null;
    }

    /** Whether stored text is a real address (not empty and not bare coordinates). */
    public static function isAddress(?string $text): bool
    {
        return trim((string) $text) !== '' && ! preg_match(self::COORDINATES_PATTERN, (string) $text);
    }
}
