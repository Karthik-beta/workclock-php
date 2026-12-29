<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

use DateTimeImmutable;
use DateTimeInterface;
use FFI\CData;

/**
 * A schedule built from a schedule-v1 document. It is immutable. A call that
 * needs more work than the C library does in one throws LimitExceeded.
 *
 * Returned instants are in UTC. Calendar dates, both arguments and results, are
 * "YYYY-MM-DD" strings ("-YYYYYY-MM-DD" before year 0), so no time zone can
 * change the day. Day-based operations need a rule schedule.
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

    /** Working time from a to b, negative if b is before a. */
    public function between(DateTimeInterface $a, DateTimeInterface $b): Duration
    {
        $result = $this->call('between', ['a' => Wire::instant($a), 'b' => Wire::instant($b)]);

        return new Duration($result['seconds'], $result['nanoseconds'] ?? 0);
    }

    /**
     * Moves t forward by working time: whole seconds, or a Duration for
     * fractions. A float throws InvalidValue.
     */
    public function add(DateTimeInterface $t, int|float|Duration $seconds): DateTimeImmutable
    {
        return $this->shift('add', $t, $seconds);
    }

    /** Like add, moving back. */
    public function sub(DateTimeInterface $t, int|float|Duration $seconds): DateTimeImmutable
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
    public function hoursOn(string $date): array
    {
        return array_map(Wire::period(...), $this->call('hours_on', ['date' => $date], 'periods'));
    }

    public function isBusinessDay(string $date): bool
    {
        return $this->call('is_business_day', ['date' => $date], 'business_day');
    }

    public function businessDays(string $a, string $b): int
    {
        return $this->call('business_days', ['a' => $a, 'b' => $b], 'count');
    }

    public function addBusinessDays(
        string $date,
        int|float $n,
        Roll $roll = Roll::Following,
    ): string {
        $input = ['date' => $date, 'n' => Wire::integer($n), 'roll' => $roll->value];

        return $this->call('add_business_days', $input, 'date');
    }

    /** cutoff is an "HH:MM[:SS]" string or null. */
    public function businessDateOf(DateTimeInterface $t, ?string $cutoff = null): string
    {
        return $this->call('business_date_of', self::at($t) + ['cutoff' => $cutoff], 'date');
    }

    /** @return array{t: string} */
    private static function at(DateTimeInterface $t): array
    {
        return ['t' => Wire::instant($t)];
    }

    private function shift(string $op, DateTimeInterface $t, int|float|Duration $seconds): DateTimeImmutable
    {
        $duration = $seconds instanceof Duration ? $seconds : new Duration($seconds);
        $input = self::at($t) + ['seconds' => $duration->seconds];
        if ($duration->nanoseconds !== 0) {
            $input['nanoseconds'] = $duration->nanoseconds;
        }

        return Wire::parseInstant($this->call($op, $input, 'instant'));
    }

    /**
     * The named member of the result, or the whole result.
     *
     * @param array<string, mixed> $input
     */
    private function call(string $op, array $input, ?string $member = null): mixed
    {
        if ($this->handle === null) {
            throw new \LogicException('closed schedule');
        }
        // Invalid UTF-8 is substituted so that the library rejects the value itself.
        $request = json_encode(['op' => $op, 'input' => $input], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        $result = Native::request($this->handle, $request);

        return $member === null ? $result : $result[$member];
    }
}
