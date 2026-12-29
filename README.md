# workclock for PHP

PHP binding for [workclock](https://github.com/Karthik-beta/workclock),
business-time arithmetic over working hours, breaks, holidays and time zones.
It calls the workclock
[C ABI](https://github.com/Karthik-beta/workclock/blob/v0.5.0/spec/contract-v1.md)
through PHP's FFI and has no other runtime dependency.

**Not released yet.** The package is not on Packagist and this repository
holds no native library, so build one from the workclock repository and point
`WORKCLOCK_LIBRARY` at it by its absolute path:

```sh
git clone --branch v0.5.0 https://github.com/Karthik-beta/workclock
cargo build --manifest-path workclock/Cargo.toml -p workclock-ffi --locked --release
export WORKCLOCK_LIBRARY="$PWD/workclock/target/release/libworkclock_ffi.so" # .dylib on macOS, workclock_ffi.dll on Windows
```

## Example

```php
use Workclock\Schedule;

$schedule = Schedule::fromJson(<<<'JSON'
    {"spec":1,"schedule":{"type":"rules","zone":"Europe/London","workdays":[
      {"start":"09:00","end":"17:00","days":["mon","tue","wed","thu","fri"]}]}}
    JSON);
$due = $schedule->add(new DateTimeImmutable(), 4 * 3600);
```

Schedules are built from
[schedule format v1](https://github.com/Karthik-beta/workclock/blob/v0.5.0/spec/schedule-v1.md)
documents, including combined schedules. `Workclock\HolidayRules::expand`
takes one recurring holiday group and returns its dates.

**A group's `years` is an inclusive `[first, last]` range, not a list of
years.** `"years":[2026,2030]` means 2026, 2027, 2028, 2029 and 2030, and a
single year is `[2026,2026]`. The same holds for groups inside a schedule
document. The Python and JavaScript packages' `expand` takes individual years.

A `Schedule` is freed by `close()` or when its last reference goes.

## Errors

Errors from workclock are subclasses of
`Workclock\Exception\WorkclockException`, one for each ABI error code, and a
library that cannot be loaded throws `Workclock\Exception\LoadError`.

- A value of the right type that cannot be used, such as a `float` amount, a
  malformed or impossible date or a bad cutoff, throws `InvalidValue`.
- An instant or a result outside the supported range throws `OutOfRange`.
- `InvalidArgument` is the C library's `invalid_argument` code, about misuse of
  the C call itself. It does not report bad values.
- A value of the wrong type throws PHP's `TypeError`, and using a closed
  `Schedule` throws a `LogicException`.

## Precision and range

- Instants are `DateTimeInterface` values and results are `DateTimeImmutable`
  in UTC. A result finer than a microsecond, possible only when a schedule
  has such times, throws `OutOfRange` instead of being rounded.
- The last instant is within the second `9999-12-30T22:00:00Z`, fractions
  included.
- Calendar dates, both arguments and results, are `YYYY-MM-DD` strings
  (`-YYYYYY-MM-DD` before year 0). A `DateTimeInterface` is not accepted,
  because its date depends on its time zone; write the choice out, as in
  `$schedule->isBusinessDay($t->setTimezone($zone)->format('Y-m-d'))`.
- Numeric amounts of time are in seconds, and day counts in days. Both are
  whole numbers: a `float` throws `InvalidValue`. The pinned C library does not
  support fractions of a second.
- `between` returns whole seconds, truncated toward zero.
- A cutoff is an `"HH:MM[:SS]"` string.

## Platforms and FFI

PHP 8.3 or later with `ext-ffi`. The library is the file named by
`WORKCLOCK_LIBRARY`, which must be an absolute path, else `lib/<target>/` in
this package. Neither the current directory nor the system's search path is
used, and the library's ABI version is checked before the first call.

| Platform | Target | Needs |
| --- | --- | --- |
| Linux x86_64 | `x86_64-unknown-linux-gnu` | glibc 2.35 or later for released libraries |
| Linux arm64 | `aarch64-unknown-linux-gnu` | glibc 2.35 or later for released libraries |
| macOS arm64 | `aarch64-apple-darwin` | macOS 11 or later |
| Windows x86_64 | `x86_64-pc-windows-msvc` | the Visual C++ runtime |

Alpine and other musl systems, Intel Macs and Windows on Arm are not covered.

FFI works on the command line by default. Under a web server PHP's default,
`ffi.enable=preload`, allows it only in preloaded files, so either preload
this package's `src/` files or set `ffi.enable=true`.

## Test

The test script reads pairs of conformance stream and transcript paths. With
`WORKCLOCK_LIBRARY` set as above:

```sh
composer install
python3 workclock/tests/fixtures/conformance.py flatten build
php tests/test.php build/workclock-conformance.jsonl build/php.jsonl
python3 workclock/tests/fixtures/conformance.py check \
  build/workclock-conformance.jsonl build/php.jsonl
```

## Package

A release is a tag on this repository, which Packagist reads. The tagged commit
has to contain the four libraries under `lib/<target>/`, which no commit does yet.

## Author

Made by [Karthik Parameshwara](https://github.com/Karthik-beta) ([karthik.nz](https://karthik.nz)). [Follow on GitHub](https://github.com/Karthik-beta) for more tools like this.
