<?php

namespace App\Services\Install;

use Dotenv\Dotenv;
use RuntimeException;

/** Sets values in .env content so phpdotenv reads them back exactly, whatever characters they contain. */
final class EnvironmentFile
{
    /** @param  array<string, string>  $values */
    public static function set(string $content, array $values): string
    {
        foreach ($values as $key => $value) {
            $line = $key.'='.self::format($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $content = preg_match($pattern, $content)
                ? preg_replace_callback($pattern, fn () => $line, $content, 1)
                : rtrim($content, "\n")."\n".$line."\n";
        }

        self::assertReadsBack($content, $values);

        return $content;
    }

    /** Double-quoted, with the only characters phpdotenv treats specially inside quotes escaped. */
    public static function format(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return '"'.str_replace(['\\', '"', '$', "\n", "\r"], ['\\\\', '\\"', '\\$', '\\n', '\\r'], $value).'"';
    }

    /** @param  array<string, string>  $values */
    private static function assertReadsBack(string $content, array $values): void
    {
        $parsed = Dotenv::parse($content);

        foreach ($values as $key => $value) {
            if (($parsed[$key] ?? null) !== $value) {
                throw new RuntimeException(__('The value for :key could not be written to .env.', ['key' => $key]));
            }
        }
    }
}
