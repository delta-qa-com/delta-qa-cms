<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use DeltaQa\WordPress\Tests\Support\Time;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The deletion of the plugin: its access withdrawn at Delta-QA, and nothing of it left in WordPress.
 */
final class UninstallationUnitTest extends PluginTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connected();
        // Something of all the plugin keeps: a check to judge, one launched, an update refused, one that waits.
        $this->deltaQa->checkFinishes(1);
        $this->state();
        $this->ends('admin_post_delta_qa_verify_now');
        $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
        $this->wordPressUpdates('9.5');
        $this->ends('admin_post_delta_qa_hide_notice', ['reason' => 'refused PLAN_LIMIT_REACHED']);
        $this->deltaQa->cut('POST updates');
        $this->wordPressUpdates('9.6');
        $this->happens('admin_init');
        $this->timePasses(20000);
        // What is said once is read: WordPress deletes by itself what expires, fifteen minutes later.
        $this->page();
        self::assertSame(['delta_qa_connection', 'delta_qa_declared', 'delta_qa_hidden', 'delta_qa_judgement', 'delta_qa_launch', 'delta_qa_refused', 'delta_qa_site', 'delta_qa_told', 'delta_qa_waiting'], self::ours($this->options));
        self::assertSame(['delta_qa_automatic'], self::ours($this->siteOptions));
        self::assertContains('delta_qa_late', self::ours($this->transients));
        self::assertNotSame([], $this->events);
        $this->deltaQa->calls = [];
    }

    private function wordPressUpdates(string $version): void
    {
        $this->happens('pre_auto_update', 'plugin', (object) ['plugin' => self::WOOCOMMERCE, 'new_version' => $version], ABSPATH);
        $this->updatePlugin(self::WOOCOMMERCE, $version);
        $this->updated(['action' => 'update', 'type' => 'plugin']);
        $this->told();
    }

    /**
     * @param array<string, mixed> $kept
     *
     * @return list<string> the names of what the plugin keeps there
     */
    private static function ours(array $kept): array
    {
        $names = array_values(array_filter(array_keys($kept), static fn (string $name): bool => str_contains($name, 'delta_qa')));
        sort($names);

        return $names;
    }

    private function assertNothingLeft(): void
    {
        self::assertSame([[], [], []], [self::ours($this->options), self::ours($this->siteOptions), self::ours($this->transients)]);
        self::assertSame([], $this->events);
    }

    #[Test]
    #[TestDox('the access is withdrawn at Delta-QA, and nothing of the plugin is left')]
    public function withdrawn(): void
    {
        $logged = $this->logged();

        $this->deletesThePlugin();

        self::assertSame(['description', 'revoke'], $this->deltaQa->calls);
        self::assertSame([], $this->deltaQa->grants);
        $this->assertNothingLeft();
        self::assertSame($logged, $this->logged());
    }

    #[Test]
    #[TestDox('Delta-QA out of reach: the log says it, without a token, and nothing of the plugin is left all the same')]
    public function outOfReach(): void
    {
        $this->deltaQa->cut('revoke');
        $before = count($this->logged());

        $this->deletesThePlugin();

        $this->assertNothingLeft();
        $said = array_slice($this->logged(), $before);
        self::assertCount(1, $said);
        self::assertStringContainsString('Delta-QA: The access this site no longer uses could not be withdrawn: withdraw it in Delta-QA (', $said[0]);
        self::assertDoesNotMatchRegularExpression('/refresh-|access-/', $said[0]);
    }

    #[Test]
    #[TestDox('sealed with other secret keys, the access cannot be withdrawn: the log says where to do it, nothing is left')]
    public function keysChanged(): void
    {
        $this->salt = 'other-keys';
        $before = count($this->logged());

        $this->deletesThePlugin();

        self::assertSame([], $this->deltaQa->calls);
        $this->assertNothingLeft();
        $said = array_slice($this->logged(), $before);
        self::assertCount(1, $said);
        self::assertStringEndsWith('Delta-QA: the plugin is deleted from https://gooddeal.example, whose secret keys changed since it was connected: its access could not be withdrawn. Withdraw it in Delta-QA.', $said[0]);
    }

    #[Test]
    #[TestDox('the plugin deleted from a copy of the site leaves the access of the original; the log says what to do if the site moved there')]
    public function copyOfTheSite(): void
    {
        $this->home = 'https://staging.gooddeal.example';
        $before = count($this->logged());

        $this->deletesThePlugin();

        self::assertSame([], $this->deltaQa->calls);
        self::assertCount(1, $this->deltaQa->grants);
        $this->assertNothingLeft();
        $said = array_slice($this->logged(), $before);
        self::assertCount(1, $said);
        self::assertStringEndsWith('Delta-QA: the plugin is deleted from https://staging.gooddeal.example, which was connected at another address: the access of that site was not withdrawn. If the site moved here, withdraw it in Delta-QA.', $said[0]);
    }

    #[Test]
    #[TestDox('the plugin deleted from a network leaves nothing on any of its sites')]
    public function network(): void
    {
        /** @var array<int, array{array<string, mixed>, array<string, mixed>, list<array{timestamp: int, hook: string, recurrence: string|null}>, string}> $sites */
        $sites = [
            2 => [['delta_qa_told' => ['CORE' => ['wordpress' => '7.1']], 'blogname' => 'Second'], ['delta_qa_fresh' => 1], [['timestamp' => Time::now(), 'hook' => 'delta_qa_hourly', 'recurrence' => 'hourly']], 'https://second.gooddeal.example'],
        ];
        $current = 1;
        $moveTo = function (int $site) use (&$sites, &$current): bool {
            $sites[$current] = [$this->options, $this->transients, $this->events, $this->home];
            [$this->options, $this->transients, $this->events, $this->home] = $sites[$site];
            $current = $site;

            return true;
        };
        Functions\when('is_multisite')->justReturn(true);
        Functions\when('get_sites')->alias(static function (array $query): array {
            self::assertSame(['fields' => 'ids', 'number' => 0], $query, 'all of them: WordPress lists a hundred by default');

            return [1, 2];
        });
        Functions\when('switch_to_blog')->alias($moveTo);
        Functions\when('restore_current_blog')->alias(static fn (): bool => $moveTo(1));

        $this->deletesThePlugin();

        self::assertSame(['description', 'revoke'], $this->deltaQa->calls);
        self::assertSame(1, $current, 'back to the site of the request');
        $this->assertNothingLeft();
        $moveTo(2);
        $this->assertNothingLeft();
        self::assertSame('Second', $this->options['blogname']);
    }
}
