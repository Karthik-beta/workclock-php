<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

use DateTimeImmutable;

/** Recurring holidays. */
final class HolidayRules
{
    /**
     * Expands a schedule-v1 recurring holiday group into ascending dates at midnight UTC.
     *
     * @return list<DateTimeImmutable>
     */
    public static function expand(string $groupJson): array
    {
        // The library rejects anything that is not exactly one group, so the text is embedded as is.
        $request = '{"op":"expand_holidays","input":' . $groupJson . '}';

        return array_map(Wire::parseDate(...), Native::request(null, $request)['dates']);
    }
}
