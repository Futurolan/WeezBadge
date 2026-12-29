<?php

namespace App\Weezevent\Dto;

/** L'API renvoie tantôt des nombres, tantôt des chaînes : on normalise ici. */
final class Value
{
    /** @param array<mixed> $data */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return \is_scalar($value) ? trim((string) $value) : '';
    }

    /** @param array<mixed> $data */
    public static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param array<mixed> $data */
    public static function date(array $data, string $key): ?\DateTimeImmutable
    {
        $value = self::string($data, $key);
        if ('' === $value || str_starts_with($value, '0000')) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\DateMalformedStringException) {
            return null;
        }
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    public static function rows(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return \is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
