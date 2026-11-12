<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Locale metadata helpers (ADR-015).
 *
 * Direction lives in config so enabling Urdu or Pashto only flips a value —
 * no markup changes.
 */
final class Locale
{
    public static function direction(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        $direction = config("institute.supported_locales.{$locale}.dir");

        return $direction === 'rtl' ? 'rtl' : 'ltr';
    }

    public static function isRtl(?string $locale = null): bool
    {
        return self::direction($locale) === 'rtl';
    }

    /** HTML lang attribute, e.g. `en` or `en-PK`. */
    public static function htmlLang(?string $locale = null): string
    {
        return str_replace('_', '-', $locale ?? app()->getLocale());
    }

    /** @return array<string, string> */
    public static function active(): array
    {
        /** @var array<string, string> $active */
        $active = config('institute.active_locales', ['en']);

        return $active;
    }
}
