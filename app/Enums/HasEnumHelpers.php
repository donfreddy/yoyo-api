<?php

namespace App\Enums;

/**
 * Statuses are stored as plain strings (not MySQL ENUMs) so new states need no
 * ALTER TABLE; integrity is enforced by model enum casts.
 */
trait HasEnumHelpers
{
    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Human-readable label, e.g. "no_driver_found" => "No Driver Found". */
    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /** @return array<string, string> value => label, handy for <select> inputs. */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
