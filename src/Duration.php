<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

/**
 * An exact amount of working time, $seconds + $nanoseconds / 1,000,000,000.
 *
 * Schedule::between returns one, and add and sub take one. The two parts never
 * have opposite signs, so -1.5 s is -1 and -500000000. add and sub throw
 * InvalidValue for parts that do, or for more than 999999999 nanoseconds.
 */
final readonly class Duration
{
    public int $seconds;
    public int $nanoseconds;

    public function __construct(int|float $seconds, int|float $nanoseconds = 0)
    {
        $this->seconds = Wire::integer($seconds);
        $this->nanoseconds = Wire::integer($nanoseconds);
    }
}
