<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

use FFI;
use FFI\CData;
use Workclock\Exception\InternalError;
use Workclock\Exception\LoadError;
use Workclock\Exception\WorkclockException;

/** @internal */
final class Native
{
    private const ABI = 1;

    // Inputs are const char so that PHP strings pass without a copy.
    private const DECLARATIONS = <<<'C'
        typedef struct WorkclockSchedule WorkclockSchedule;
        char *workclock_schedule_new(const char *data, size_t len, WorkclockSchedule **out);
        char *workclock_call(const WorkclockSchedule *handle, const char *data, size_t len);
        void workclock_schedule_free(WorkclockSchedule *handle);
        void workclock_buffer_free(char *buffer);
        C;

    private static ?object $ffi = null;

    public static function newSchedule(string $json): CData
    {
        $ffi = self::ffi();
        $handle = $ffi->new('WorkclockSchedule *');
        self::read($ffi->workclock_schedule_new($json, strlen($json), FFI::addr($handle)));

        return $handle;
    }

    /**
     * A null handle is only valid for expand_holidays.
     *
     * @return array<string, mixed>
     */
    public static function request(?CData $handle, string $request): array
    {
        return self::read(self::ffi()->workclock_call($handle, $request, strlen($request)));
    }

    public static function free(CData $handle): void
    {
        self::ffi()->workclock_schedule_free($handle);
    }

    /** @return array<string, mixed> */
    private static function read(?CData $buffer): array
    {
        if ($buffer === null || FFI::isNull($buffer)) {
            throw new InternalError();
        }
        try {
            $text = FFI::string($buffer);
        } finally {
            self::ffi()->workclock_buffer_free($buffer);
        }
        $response = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        if (isset($response['error'])) {
            throw WorkclockException::fromCode($response['error']);
        }

        return $response;
    }

    private static function ffi(): object
    {
        return self::$ffi ??= self::load();
    }

    private static function load(): FFI
    {
        $override = getenv('WORKCLOCK_LIBRARY');
        $path = $override ?: self::packagedLibrary();
        // The system searches for a relative name, on Windows in the current directory too.
        $absolute = PHP_OS_FAMILY === 'Windows' ? '~\A(?:[a-z]:[\\\\/]|\\\\\\\\)~i' : '~\A/~';
        if ($override && preg_match($absolute, $override) !== 1) {
            throw new LoadError("workclock: WORKCLOCK_LIBRARY must be an absolute path, not $override");
        }
        try {
            // Declared alone so that another ABI is reported as such, not as a missing symbol.
            $version = FFI::cdef('uint32_t workclock_abi_version(void);', $path)->workclock_abi_version();
            if ($version !== self::ABI) {
                throw new LoadError("workclock: $path has ABI version $version; expected " . self::ABI);
            }

            return FFI::cdef(self::DECLARATIONS, $path);
        } catch (FFI\Exception $e) {
            throw new LoadError("workclock: cannot load $path: {$e->getMessage()}", 0, $e);
        }
    }

    private static function packagedLibrary(): string
    {
        $platform = PHP_OS_FAMILY . ' ' . strtolower(php_uname('m'));
        [$target, $file] = match ($platform) {
            'Linux x86_64' => ['x86_64-unknown-linux-gnu', 'libworkclock_ffi.so'],
            'Linux aarch64' => ['aarch64-unknown-linux-gnu', 'libworkclock_ffi.so'],
            'Darwin arm64' => ['aarch64-apple-darwin', 'libworkclock_ffi.dylib'],
            'Windows amd64' => ['x86_64-pc-windows-msvc', 'workclock_ffi.dll'],
            default => throw new LoadError("workclock: no packaged library for $platform; set WORKCLOCK_LIBRARY"),
        };

        return dirname(__DIR__) . "/lib/$target/$file";
    }
}
