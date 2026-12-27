<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock\Exception;

final class InternalError extends WorkclockException
{
    public const CODE = 'internal_error';
}
