<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!class_exists('WP_Admin_Bar')) {
    /**
     * What the tests need of the black bar of WordPress: the nodes added to it.
     */
    class WP_Admin_Bar // phpcs:ignore
    {
        /** @var array<string, array<string, mixed>> */
        public array $nodes = [];

        /**
         * @param array<string, mixed> $args
         */
        public function add_node(array $args): void // phpcs:ignore
        {
            $id = $args['id'] ?? null;
            if (!is_string($id)) {
                throw new \LogicException('A node of the black bar has no identifier');
            }
            $this->nodes[$id] = $args;
        }
    }
}
