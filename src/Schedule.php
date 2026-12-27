<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

use DateTimeImmutable;
use DateTimeInterface;
use FFI\CData;

/**
 * A schedule built from a schedule-v1 document. It is immutable.
 *
 * Returned instants are in UTC and returned dates are midnight UTC. Date
 * arguments mean their calendar date in their own time zone. Day-based
 * operations need a rule schedule.
 */
final class Schedule
{
    private function __construct(private ?CData $handle)
    {
    }

    public static function fromJson(string $json): self
    {
        return new self(Native::newSchedule($json));
    }

    public function __destruct()
    {
        $this->close();
    }

    // A copy would share the handle and free it a second time.
    private function __clone()
    {
    }

    /** Frees the native handle. Later calls throw a LogicException. */
    public function close(): void
    {
        if ($this->handle !== null) {
            Native::free($this->handle);
            $this->handle = null;
        }
    }

    /** Working seconds from a to b, truncated toward zero. */
    public function between(DateTimeInterface $a, DateTimeInterface $b): int
    {
        return $this->call('between', ['a' => Wire::instant($a), 'b' => Wire::instant($b)], 'seconds');
    }

    public function add(DateTimeInterface $t, int|float $seconds): DateTimeImmutable
    {
        return $this->shift('add', $t, $seconds);
    }

    public function sub(DateTimeInterface $t, int|float $seconds): DateTimeImmutable
    {
        return $this->shift('sub', $t, $seconds);
    }

    public function isWorking(DateTimeInterface $t): bool
    {
        return $this->call('is_working', self::at($t), 'working');
    }

    public function status(DateTimeInterface $t): Status
    {
        $status = $this->call('status', self::at($t), 'status');
        $open = $status['is_open'];
        $change = Wire::change($status['change']);

        return new Status($open, $open ? $change : null, $open ? null : $change);
    }

    /** @return array{DateTimeImmutable, DateTimeImmutable} */
    public function nextPeriod(DateTimeInterface $t): array
    {
        return Wire::period($this->call('next_period', self::at($t), 'period'));
    }

    /** @return array{DateTimeImmutable, DateTimeImmutable} */
    public function previousPeriod(DateTimeInterface $t): array
    {
        return Wire::period($this->call('previous_period', self::at($t), 'period'));
    }

    public function nextChange(DateTimeInterface $t): ?DateTimeImmutable
    {
        return Wire::change($this->call('next_change', self::at($t), 'change'));
    }

    public function previousChange(DateTimeInterface $t): ?DateTimeImmutable
    {
        return Wire::change($this->call('previous_change', self::at($t), 'change'));
    }

    /** @return list<array{DateTimeImmutable, DateTimeImmutable}> */
    public function periods(DateTimeInterface $a, DateTimeInterface $b): array
    {
        $input = ['a' => Wire::instant($a), 'b' => Wire::instant($b)];

        return array_map(Wire::period(...), $this->call('periods', $input, 'periods'));
    }

    /** @return list<array{DateTimeImmutable, DateTimeImmutable}> */
    public function hoursOn(DateTimeInterface $date): array
    {
        return array_map(Wire::period(...), $this->call('hours_on', self::on($date), 'periods'));
    }

    public function isBusinessDay(DateTimeInterface $date): bool
    {
        return $this->call('is_business_day', self::on($date), 'business_day');
    }

    public function businessDays(DateTimeInterface $a, DateTimeInterface $b): int
    {
        return $this->call('business_days', ['a' => Wire::date($a), 'b' => Wire::date($b)], 'count');
    }

    public function addBusinessDays(
        DateTimeInterface $date,
        int|float $n,
        Roll $roll = Roll::Following,
    ): DateTimeImmutable {
        $input = ['date' => Wire::date($date), 'n' => Wire::integer($n), 'roll' => $roll->value];

        return Wire::parseDate($this->call('add_business_days', $input, 'date'));
    }

    /** cutoff is an "HH:MM[:SS]" string or null. */
    public function businessDateOf(DateTimeInterface $t, ?string $cutoff = null): DateTimeImmutable
    {
        return Wire::parseDate($this->call('business_date_of', self::at($t) + ['cutoff' => $cutoff], 'date'));
    }

    /** @return array{t: string} */
    private static function at(DateTimeInterface $t): array
    {
        return ['t' => Wire::instant($t)];
    }

    /** @return array{date: string} */
    private static function on(DateTimeInterface $date): array
    {
        return ['date' => Wire::date($date)];
    }

    private function shift(string $op, DateTimeInterface $t, int|float $seconds): DateTimeImmutable
    {
        $input = self::at($t) + ['seconds' => Wire::integer($seconds)];

        return Wire::parseInstant($this->call($op, $input, 'instant'));
    }

    /** @param array<string, mixed> $input */
    private function call(string $op, array $input, string $result): mixed
    {
        if ($this->handle === null) {
            throw new \LogicException('closed schedule');
        }
        // Invalid UTF-8 is substituted so that the library rejects the value itself.
        $request = json_encode(['op' => $op, 'input' => $input], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        return Native::request($this->handle, $request)[$result];
    }
}
