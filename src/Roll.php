<?php

// SPDX-FileCopyrightText: 2026 Karthik P
// SPDX-License-Identifier: MIT

declare(strict_types=1);

namespace Workclock;

/** How to move a date that is not a business day. */
enum Roll: string
{
    case Following = 'following';
    case Preceding = 'preceding';
    case ModifiedFollowing = 'modified_following';
    case ModifiedPreceding = 'modified_preceding';
}
