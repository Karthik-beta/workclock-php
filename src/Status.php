<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

use DateTimeImmutable;

/** Whether a schedule is open, and when that next changes, if it ever does. */
final readonly class Status
{
    public function __construct(
        public bool $isOpen,
        public ?DateTimeImmutable $closesAt,
        public ?DateTimeImmutable $opensAt,
    ) {
    }
}
