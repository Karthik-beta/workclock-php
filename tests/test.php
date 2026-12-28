<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

use Workclock\Duration;
use Workclock\Exception\InternalError;
use Workclock\Exception\InvalidHolidayRule;
use Workclock\Exception\InvalidJson;
use Workclock\Exception\InvalidValue;
use Workclock\Exception\LimitExceeded;
use Workclock\Exception\LoadError;
use Workclock\Exception\NoWorkingTime;
use Workclock\Exception\OutOfRange;
use Workclock\Exception\UnknownZone;
use Workclock\Exception\UnsupportedOperation;
use Workclock\Exception\UnsupportedVersion;
use Workclock\Exception\WorkclockException;
use Workclock\HolidayRules;
use Workclock\Native;
use Workclock\Roll;
use Workclock\Schedule;

require __DIR__ . '/../vendor/autoload.php';

if ($argc < 3 || $argc % 2 === 0) {
    fwrite(STDERR, "usage: test.php <stream.jsonl> <transcript.jsonl> [...]\n");
    exit(2);
}

const OFFICE = '{"spec":1,"schedule":{"type":"rules","zone":"UTC","workdays":'
    . '[{"start":"09:00","end":"17:00","days":["mon","tue","wed","thu","fri"]}]}}';

$failures = 0;

function check(bool $ok, string $name): void
{
    global $failures;
    if (!$ok) {
        $failures++;
        fwrite(STDERR, "FAIL: $name\n");
    }
}

/** @param class-string<Throwable> $type */
function throws(string $type, string $name, Closure $work): void
{
    try {
        $work();
        check(false, "$name: no exception");
    } catch (Throwable $e) {
        check($e instanceof $type, "$name: " . $e::class . ": {$e->getMessage()}");
    }
}

function at(string $text): DateTimeImmutable
{
    return new DateTimeImmutable($text, new DateTimeZone('UTC'));
}

function stamp(?DateTimeImmutable $time): ?string
{
    return $time?->format('Y-m-d\TH:i:s.v\Z');
}

function errorMapping(): void
{
    $codes = [
        'invalid_argument', 'invalid_json', 'unsupported_version', 'invalid_value', 'limit_exceeded',
        'unsupported_operation', 'unknown_zone', 'invalid_holiday_rule', 'no_working_time', 'out_of_range',
        'internal_error',
    ];
    check(array_keys(WorkclockException::CLASSES) === $codes, 'codes');
    foreach ($codes as $code) {
        $error = WorkclockException::fromCode($code);
        $class = 'Workclock\\Exception\\' . str_replace('_', '', ucwords($code, '_'));
        check($error::class === $class, "class for $code");
        check($error->errorCode() === $code, "code $code");
    }
    check(WorkclockException::fromCode('other') instanceof InternalError, 'unknown code');

    $build = fn (string $json) => fn () => Schedule::fromJson($json);
    throws(InvalidJson::class, 'malformed document', $build('{'));
    throws(InvalidJson::class, 'empty document', $build(''));
    throws(UnsupportedVersion::class, 'spec 2', $build(str_replace('"spec":1', '"spec":2', OFFICE)));
    throws(InvalidValue::class, 'reversed range', $build(
        str_replace('"UTC",', '"UTC","holidays":[{"ranges":[["2026-01-02","2026-01-01"]]}],', OFFICE),
    ));
    throws(UnknownZone::class, 'zone', $build(str_replace('UTC', 'Mars/Olympus', OFFICE)));
    throws(NoWorkingTime::class, 'no rules', $build('{"spec":1,"schedule":{"type":"rules","zone":"UTC"}}'));
    throws(LimitExceeded::class, 'document limit', $build(str_repeat(' ', 65_537)));

    $office = Schedule::fromJson(OFFICE);
    throws(LimitExceeded::class, 'period limit', fn () => $office->periods(at('2000-01-01'), at('2040-01-01')));
    throws(OutOfRange::class, 'engine range', fn () => $office->add(at('9999-12-30 16:00'), 7200));
    throws(OutOfRange::class, 'input range', fn () => $office->isWorking(at('2000-01-01')->setDate(10000, 1, 1)));
    $early = at('2000-01-01')->setDate(-10000, 1, 1);
    throws(OutOfRange::class, 'instant before the first', fn () => $office->isWorking($early));
    throws(InvalidValue::class, 'date before -9999', fn () => $office->isBusinessDay('-010000-01-01'));
    throws(InvalidValue::class, 'unpadded date', fn () => $office->isBusinessDay('2026-1-5'));
    throws(InvalidValue::class, 'impossible date', fn () => $office->hoursOn('2026-02-30'));
    throws(TypeError::class, 'instant as a date', fn () => $office->isBusinessDay(at('2026-01-05')));
    throws(InvalidValue::class, 'cutoff', fn () => $office->businessDateOf(at('2026-01-05'), "\xff"));

    throws(InvalidHolidayRule::class, 'month 13', fn () => HolidayRules::expand(
        '{"years":[2026,2026],"holidays":[{"type":"fixed","month":13,"day":1}]}',
    ));
    $dates = HolidayRules::expand('{"years":[-1,-1],"holidays":[{"type":"fixed","month":1,"day":1}]}');
    check($dates === ['-000001-01-01'], 'negative year');
    $dates = HolidayRules::expand('{"years":[2026,2028],"holidays":[{"type":"fixed","month":1,"day":1}]}');
    check($dates === ['2026-01-01', '2027-01-01', '2028-01-01'], 'years is an inclusive range');

    $node = json_encode(json_decode(OFFICE)->schedule);
    $combined = Schedule::fromJson(
        '{"spec":1,"schedule":{"type":"combined","op":"union","left":' . $node . ',"right":' . $node . '}}',
    );
    throws(UnsupportedOperation::class, 'combined', fn () => $combined->hoursOn('2026-01-05'));
}

function precision(): void
{
    $office = Schedule::fromJson(OFFICE);
    $monday = at('2026-01-05 09:00');
    throws(InvalidValue::class, 'fraction of a second', fn () => $office->add($monday, 1.5));
    throws(InvalidValue::class, 'fraction of a second back', fn () => $office->sub($monday, 1.5));
    throws(InvalidValue::class, 'fraction of a day', fn () => $office->addBusinessDays('2026-01-05', 1.5));
    check(!$office->isWorking(at('9999-12-30 22:00:00.5')), 'fraction of the last second');
    throws(OutOfRange::class, 'after the last instant', fn () => $office->isWorking(at('9999-12-30 22:00:01')));
    $end = at('2026-01-05 09:00:01.5');
    $duration = new Duration(1, 500_000_000);
    check($office->between($monday, $end) == $duration, 'between keeps the fraction');
    check($office->between($end, $monday) == new Duration(-1, -500_000_000), 'negative fraction');
    check($office->add($monday, $duration) == $end, 'add a fraction');
    check($office->sub($end, $duration) == $monday, 'subtract a fraction');
    check($office->between($monday, at('2026-01-05 09:00:00.5')) == new Duration(0, 500_000_000), 'half a second');
    throws(InvalidValue::class, 'opposite signs', fn () => $office->add($monday, new Duration(1, -1)));
    throws(InvalidValue::class, 'too many nanoseconds', fn () => $office->add($monday, new Duration(0, 1_000_000_000)));
    throws(InvalidValue::class, 'float seconds', fn () => new Duration(1.5));
    $microsecond = at('2026-01-05 09:00:00.000001');
    check($office->add($microsecond, 0)->format('u') === '000001', 'microsecond round trip');

    $status = $office->status(new DateTime('2026-01-05T10:00:00+01:00'));
    check($status->isOpen && $status->opensAt === null, 'open status');
    check(stamp($status->closesAt) === '2026-01-05T17:00:00.000Z', 'offset input');
    $status = $office->status(at('2026-01-05 08:00'));
    check(!$status->isOpen && $status->closesAt === null, 'closed status');
    check(stamp($status->opensAt) === '2026-01-05T09:00:00.000Z', 'opens at');

    $moved = $office->addBusinessDays('2026-01-10', 0, Roll::Preceding);
    check($moved === '2026-01-09' && $office->isBusinessDay($moved), 'returned date');
    check($office->businessDateOf($monday) === '2026-01-05', 'business date');

    $nano = Schedule::fromJson(str_replace('09:00', '09:00:00.000000001', OFFICE));
    throws(OutOfRange::class, '1 ns result', fn () => $nano->nextPeriod(at('2026-01-05')));
}

function lifetime(): void
{
    $property = new ReflectionProperty(Native::class, 'ffi');
    $real = $property->getValue();
    $spy = new class ($real) {
        public int $freed = 0;

        public function __construct(private object $ffi)
        {
        }

        public function __call(string $name, array $arguments): mixed
        {
            $this->freed += $name === 'workclock_schedule_free' ? 1 : 0;

            return $this->ffi->$name(...$arguments);
        }
    };
    $property->setValue(null, $spy);

    $schedule = Schedule::fromJson(OFFICE);
    throws(Error::class, 'clone', fn () => clone $schedule);
    $schedule->close();
    $schedule->close();
    throws(LogicException::class, 'use after close', fn () => $schedule->isWorking(at('2026-01-05')));
    unset($schedule);
    check($spy->freed === 1, 'closed: freed once');

    $schedule = Schedule::fromJson(OFFICE);
    unset($schedule);
    check($spy->freed === 2, 'destructor frees');

    throws(InvalidJson::class, 'failed build', fn () => Schedule::fromJson('{'));
    check($spy->freed === 2, 'failed build frees nothing');

    $property->setValue(null, $real);
}

function relativeLibrary(): void
{
    $property = new ReflectionProperty(Native::class, 'ffi');
    $real = $property->getValue();
    $previous = getenv('WORKCLOCK_LIBRARY');
    $property->setValue(null, null);
    putenv('WORKCLOCK_LIBRARY=libworkclock_ffi.so');
    try {
        Schedule::fromJson(OFFICE);
        check(false, 'relative library: loaded');
    } catch (LoadError $e) {
        check(str_contains($e->getMessage(), 'absolute path'), "relative library: {$e->getMessage()}");
    } finally {
        putenv($previous === false ? 'WORKCLOCK_LIBRARY' : "WORKCLOCK_LIBRARY=$previous");
        $property->setValue(null, $real);
    }
}

/**
 * Object members are written in the lexicographic order the transcript requires.
 *
 * @return array<string, mixed>
 */
function runCase(stdClass $record): array
{
    $op = $record->op;
    $input = $record->input;
    if ($record->schedule === null) {
        $dates = HolidayRules::expand(json_encode($input, JSON_THROW_ON_ERROR, 4096));

        return ['dates' => $dates];
    }

    $t = fn () => at($input->t);
    $span = fn (array $period) => array_map(stamp(...), $period);
    $schedule = Schedule::fromJson(json_encode($record->schedule, JSON_THROW_ON_ERROR, 4096));
    switch ($op) {
        case 'build':
            return ['built' => true];
        case 'between':
            $duration = $schedule->between(at($input->a), at($input->b));
            $fraction = $duration->nanoseconds === 0 ? [] : ['nanoseconds' => $duration->nanoseconds];

            return $fraction + ['seconds' => $duration->seconds];
        case 'add':
            $amount = new Duration($input->seconds, $input->nanoseconds ?? 0);

            return ['instant' => stamp($schedule->add($t(), $amount))];
        case 'sub':
            $amount = new Duration($input->seconds, $input->nanoseconds ?? 0);

            return ['instant' => stamp($schedule->sub($t(), $amount))];
        case 'is_working':
            return ['working' => $schedule->isWorking($t())];
        case 'status':
            $status = $schedule->status($t());
            $change = $status->isOpen ? $status->closesAt : $status->opensAt;

            return ['status' => ['change' => stamp($change), 'is_open' => $status->isOpen]];
        case 'next_period':
            return ['period' => $span($schedule->nextPeriod($t()))];
        case 'previous_period':
            return ['period' => $span($schedule->previousPeriod($t()))];
        case 'next_change':
            return ['change' => stamp($schedule->nextChange($t()))];
        case 'previous_change':
            return ['change' => stamp($schedule->previousChange($t()))];
        case 'periods':
            return ['periods' => array_map($span, $schedule->periods(at($input->a), at($input->b)))];
        case 'hours_on':
            return ['periods' => array_map($span, $schedule->hoursOn($input->date))];
        case 'is_business_day':
            return ['business_day' => $schedule->isBusinessDay($input->date)];
        case 'business_days':
            return ['count' => $schedule->businessDays($input->a, $input->b)];
        case 'add_business_days':
            $roll = Roll::from($input->roll ?? 'following');

            return ['date' => $schedule->addBusinessDays($input->date, $input->n, $roll)];
        case 'business_date_of':
            return ['date' => $schedule->businessDateOf($t(), $input->cutoff ?? null)];
        default:
            throw new UnexpectedValueException("unknown operation $op");
    }
}

function replay(string $source, string $target): void
{
    $cases = 0;
    $transcript = fopen($target, 'wb');
    $stream = fopen($source, 'rb');
    while (($line = fgets($stream)) !== false) {
        $record = json_decode($line, false, 4096, JSON_THROW_ON_ERROR);
        try {
            $result = runCase($record);
        } catch (WorkclockException $e) {
            $result = ['error' => $e->errorCode()];
        } catch (Throwable $e) {
            check(false, "case {$record->id}: " . $e::class . ": {$e->getMessage()}");
            continue;
        }
        $row = ['id' => $record->id, 'result' => $result];
        fwrite($transcript, json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
        $cases++;
    }
    fclose($stream);
    fclose($transcript);
    check($cases > 0, "$source: no cases");
    echo "Replayed $cases cases from $source.\n";
}

errorMapping();
precision();
lifetime();
relativeLibrary();
foreach (array_chunk(array_slice($argv, 1), 2) as [$source, $target]) {
    replay($source, $target);
}

echo $failures === 0 ? "All checks passed.\n" : "$failures check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
