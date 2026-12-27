<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Workclock\Exception\InternalError;
use Workclock\Exception\InvalidValue;
use Workclock\Exception\OutOfRange;

/**
 * Conversions between PHP values and the JSON contract. Nothing is rounded.
 *
 * @internal
 */
final class Wire
{
    // The engine's first and last seconds, fractions of the last one included.
    private const FIRST_SECOND = -377705023201;
    private const LAST_SECOND = 253402207200;
    private const INSTANT = '/\A(-?\d+)-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)(?:\.(\d+))?Z\z/';

    public static function instant(DateTimeInterface $time): string
    {
        $utc = DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('UTC'));
        $second = $utc->getTimestamp();
        if ($second < self::FIRST_SECOND || $second > self::LAST_SECOND) {
            throw new OutOfRange("workclock: {$utc->format('Y-m-d\TH:i:s\Z')} is not a supported instant");
        }

        return self::year($utc) . $utc->format('-m-d\TH:i:s.u\Z');
    }

    public static function integer(int|float $value): int
    {
        // int parameters would let PHP truncate a float in callers without strict_types.
        if (!is_int($value)) {
            throw new InvalidValue("workclock: expected a whole number, got $value");
        }

        return $value;
    }

    public static function parseInstant(string $text): DateTimeImmutable
    {
        if (preg_match(self::INSTANT, $text, $match) !== 1) {
            throw new InternalError();
        }
        $fraction = $match[7] ?? '';
        if (rtrim(substr($fraction, 6), '0') !== '') {
            throw new OutOfRange("workclock: $text is finer than a microsecond");
        }

        return self::midnight((int) $match[1], (int) $match[2], (int) $match[3])->setTime(
            (int) $match[4],
            (int) $match[5],
            (int) $match[6],
            (int) str_pad(substr($fraction, 0, 6), 6, '0'),
        );
    }

    public static function change(?string $text): ?DateTimeImmutable
    {
        return $text === null ? null : self::parseInstant($text);
    }

    /**
     * @param array{string, string} $pair
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public static function period(array $pair): array
    {
        return [self::parseInstant($pair[0]), self::parseInstant($pair[1])];
    }

    private static function midnight(int $year, int $month, int $day): DateTimeImmutable
    {
        return (new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')))->setDate($year, $month, $day);
    }

    private static function year(DateTimeInterface $value): string
    {
        $year = (int) $value->format('Y');

        return $year < 0 ? sprintf('-%06d', -$year) : sprintf('%04d', $year);
    }
}
