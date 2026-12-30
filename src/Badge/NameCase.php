<?php

namespace App\Badge;

/** Casse des noms : « Jean-Pierre DUPONT ». Pour changer la règle, adapter aussi son aperçu dans assets/app.js. */
final class NameCase
{
    public static function lastName(string $name): string
    {
        return mb_strtoupper(self::trimSpaces($name));
    }

    /** Une majuscule au début de chaque partie : « jean-pierre » → « Jean-Pierre », « n'golo » → « N'Golo ». */
    public static function firstName(string $name): string
    {
        return (string) preg_replace_callback(
            "/(?<![^\s\-'’.])\p{L}/u",
            static fn (array $match) => mb_strtoupper($match[0]),
            mb_strtolower(self::trimSpaces($name)),
        );
    }

    private static function trimSpaces(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
