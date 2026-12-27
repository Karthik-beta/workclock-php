<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock\Exception;

final class LimitExceeded extends WorkclockException
{
    public const CODE = 'limit_exceeded';
}
