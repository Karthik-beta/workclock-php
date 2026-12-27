<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock\Exception;

/** The native library could not be loaded or has another ABI version. */
final class LoadError extends \RuntimeException
{
}
