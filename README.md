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
takes one recurring holiday group. Errors are subclasses of
`Workclock\Exception\WorkclockException`, one for each ABI error code, and a
library that cannot be loaded throws `Workclock\Exception\LoadError`. A
`Schedule` is freed by `close()` or when its last reference goes; using a
closed one throws a `LogicException`.

## Precision and range

- Instants are `DateTimeInterface` values and results are `DateTimeImmutable`
  in UTC. A result finer than a microsecond, possible only when a schedule
  has such times, throws `OutOfRange` instead of being rounded.
- A date argument means its calendar date in its own time zone. Returned
  dates are midnight UTC.
- Durations and day counts are whole numbers of seconds or days. A `float`
  throws `InvalidArgumentException`.
- `between` truncates toward zero to whole seconds.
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
