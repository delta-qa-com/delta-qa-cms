<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

// The clock of the server, as the plugin and its core read it: the one of the tests.

namespace DeltaQa\WordPress {
    use DeltaQa\WordPress\Tests\Support\Time;

    function time(): int
    {
        return Time::now();
    }
}

namespace DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core {
    use DeltaQa\WordPress\Tests\Support\Time;

    function time(): int
    {
        return Time::now();
    }

    function sleep(int $seconds): int
    {
        Time::waits($seconds);

        return 0;
    }
}
