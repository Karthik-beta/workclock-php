<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

// Run with WORKCLOCK_LIBRARY naming a library whose workclock_abi_version() returns 2.

require __DIR__ . '/../vendor/autoload.php';

try {
    Workclock\Schedule::fromJson('{}');
} catch (Workclock\Exception\LoadError $e) {
    if (str_contains($e->getMessage(), 'has ABI version 2; expected 1')) {
        echo "Rejected ABI version 2.\n";
        exit(0);
    }
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
fwrite(STDERR, "FAIL: another ABI version was accepted\n");
exit(1);
