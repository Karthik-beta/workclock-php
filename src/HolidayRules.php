<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

/** Recurring holidays. */
final class HolidayRules
{
    /**
     * Expands a schedule-v1 recurring holiday group into ascending "YYYY-MM-DD" dates.
     *
     * The group's "years" is an inclusive [first, last] range, not a list of
     * years: [2026, 2030] means five years, and one year is [2026, 2026].
     *
     * @return list<string>
     */
    public static function expand(string $groupJson): array
    {
        // The library rejects anything that is not exactly one group, so the text is embedded as is.
        $request = '{"op":"expand_holidays","input":' . $groupJson . '}';

        return Native::request(null, $request)['dates'];
    }
}
