<?php

namespace App\Support;

class PersonName
{
    public static function collapse(?string $part): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $part) ?? '');
    }

    /**
     * Normalize optional middle names consistently across the system:
     * - Trims & collapses spaces (empty / "." / "-" becomes null)
     * - Single-letter initials (e.g. "m", "M", "m.") become "M."
     * - Full middle names are preserved cleanly as entered
     */
    public static function normalizeMiddle(?string $middle): ?string
    {
        $clean = self::collapse($middle);

        if ($clean === '' || $clean === '.' || $clean === '-') {
            return null;
        }

        if (preg_match('/^([A-Za-z])\.?$/', $clean, $matches) === 1) {
            return strtoupper($matches[1]).'.';
        }

        return $clean;
    }

    /**
     * Convert any middle name or initial to a single uppercase initial with period (e.g. "Santos" -> "S.").
     * Used on printed PDF documents so long middle names do not overflow fixed template lines.
     */
    public static function toInitial(?string $middle): ?string
    {
        $normalized = self::normalizeMiddle($middle);
        if ($normalized === null) {
            return null;
        }

        if (preg_match('/[A-Za-z]/', $normalized, $matches) === 1) {
            return strtoupper($matches[0]).'.';
        }

        return mb_strtoupper(mb_substr($normalized, 0, 1, 'UTF-8'), 'UTF-8').'.';
    }

    public static function compose(?string $first, ?string $middle, ?string $last): string
    {
        return collect([
            self::collapse($first),
            self::normalizeMiddle($middle),
            self::collapse($last),
        ])
            ->filter(fn (?string $part) => $part !== null && $part !== '')
            ->implode(' ');
    }

    public static function composeWithInitial(?string $first, ?string $middle, ?string $last): string
    {
        return collect([
            self::collapse($first),
            self::toInitial($middle),
            self::collapse($last),
        ])
            ->filter(fn (?string $part) => $part !== null && $part !== '')
            ->implode(' ');
    }

    public static function formatLastFirst(?string $first, ?string $middle, ?string $last): string
    {
        $lastClean = self::collapse($last);
        $firstClean = self::collapse($first);
        $middleClean = self::normalizeMiddle($middle);

        $given = collect([$firstClean, $middleClean])
            ->filter(fn (?string $part) => $part !== null && $part !== '')
            ->implode(' ');

        if ($lastClean === '') {
            return $given;
        }

        return $given !== '' ? "{$lastClean}, {$given}" : $lastClean;
    }

    /** @return array{first_name: string, middle_name: ?string, last_name: string} */
    public static function split(string $full): array
    {
        $full = self::collapse($full);

        if ($full === '') {
            return ['first_name' => '', 'middle_name' => null, 'last_name' => ''];
        }

        if (str_contains($full, ',')) {
            [$last, $rest] = array_pad(array_map('trim', explode(',', $full, 2)), 2, '');
            $parts = $rest === '' ? [] : explode(' ', $rest);
            $first = array_shift($parts) ?? '';
            $middle = $parts !== [] ? implode(' ', $parts) : null;

            return [
                'first_name' => $first,
                'middle_name' => self::normalizeMiddle($middle),
                'last_name' => $last,
            ];
        }

        $parts = explode(' ', $full);
        if (count($parts) === 1) {
            return ['first_name' => $parts[0], 'middle_name' => null, 'last_name' => $parts[0]];
        }

        $last = array_pop($parts) ?: '';
        $first = array_shift($parts) ?: '';
        $middle = $parts !== [] ? implode(' ', $parts) : null;

        return [
            'first_name' => $first,
            'middle_name' => self::normalizeMiddle($middle),
            'last_name' => $last,
        ];
    }
}
