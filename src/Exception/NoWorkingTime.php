<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock\Exception;

final class NoWorkingTime extends WorkclockException
{
    public const CODE = 'no_working_time';
}
