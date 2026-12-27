<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock\Exception;

final class OutOfRange extends WorkclockException
{
    public const CODE = 'out_of_range';
}
