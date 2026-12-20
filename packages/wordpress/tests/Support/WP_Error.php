<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!class_exists('WP_Error')) {
    /**
     * What the tests need of the error of WordPress: its message.
     */
    final class WP_Error // phpcs:ignore
    {
        public function __construct(private readonly string $code = '', private readonly string $message = '')
        {
        }

        public function get_error_code(): string // phpcs:ignore
        {
            return $this->code;
        }

        public function get_error_message(): string // phpcs:ignore
        {
            return $this->message;
        }
    }
}
