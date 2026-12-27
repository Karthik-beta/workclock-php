<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock\Exception;

/** Base class for workclock errors, one subclass for each C ABI error code. */
abstract class WorkclockException extends \RuntimeException
{
    public const CODE = 'internal_error';

    public const CLASSES = [
        'invalid_argument' => InvalidArgument::class,
        'invalid_json' => InvalidJson::class,
        'unsupported_version' => UnsupportedVersion::class,
        'invalid_value' => InvalidValue::class,
        'limit_exceeded' => LimitExceeded::class,
        'unsupported_operation' => UnsupportedOperation::class,
        'unknown_zone' => UnknownZone::class,
        'invalid_holiday_rule' => InvalidHolidayRule::class,
        'no_working_time' => NoWorkingTime::class,
        'out_of_range' => OutOfRange::class,
        'internal_error' => InternalError::class,
    ];

    final public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'workclock: ' . static::CODE);
    }

    public static function fromCode(string $code): self
    {
        $class = self::CLASSES[$code] ?? InternalError::class;

        return new $class();
    }

    /** The C ABI error code. getCode() is PHP's integer code and is always 0. */
    public function errorCode(): string
    {
        return static::CODE;
    }
}
