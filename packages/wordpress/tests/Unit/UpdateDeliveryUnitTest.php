<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\UpdateDelivery;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Each finished update said to Delta-QA from WP-Cron, against Delta-QA simulated: in parts, again while a
 * verification visits the pages, and given up loud.
 */
final class UpdateDeliveryUnitTest extends WordPressTestCase
{
    private const APP = 'https://app.delta-qa.test';

    private const UPDATES = self::APP . '/api/cms/v1/sites/site-1/updates';

    private FakeTransport $delta;

    private UpdateDelivery $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];
        (new OptionConnectionStore())->save(new Connection('client-1', 'dqo_access-of-the-test', 'dqr_refresh', new \DateTimeImmutable('+1 hour')));
        $this->delta = new FakeTransport();
        $this->delivery = new UpdateDelivery(new Linking(Endpoint::forApp(self::APP), $this->delta, new OptionConnectionStore()), $this->errorLog());
    }

    /**
     * @return list<UpdateItem>
     */
    private static function plugins(int $count): array
    {
        return array_map(static fn (int $i): UpdateItem => new UpdateItem('Plugin ' . $i, '1.0', '1.1'), range(1, $count));
    }

    private function cron(int $now): void
    {
        $this->runCron($this->delivery->send(...), $now);
    }

    /**
     * @return array{code: string, message: string, params: array{siteId: string}, ticket: string}
     */
    private static function refusal(string $code): array
    {
        return ['code' => $code, 'message' => 'Refused.', 'params' => ['siteId' => 'site-1'], 'ticket' => 'T-7'];
    }

    #[Test]
    #[TestDox('more than twenty plugins at once: one call per twenty, planned for WP-Cron, sent one after the other by its run')]
    public function inParts(): void
    {
        $this->delivery->plan(UpdateKind::Extension, true, self::plugins(45));

        self::assertCount(3, $this->events);
        self::assertSame([], $this->delta->requests);

        $this->delta->answer(202, ['id' => 'launch-1'])->answer(202, ['id' => 'launch-1'])->answer(202, ['id' => 'launch-1']);
        $this->cron(time());

        self::assertSame(array_fill(0, 3, 'POST ' . self::UPDATES), $this->delta->calls());
        self::assertSame([20, 20, 5], array_map(fn (int $i): int => count((array) $this->delta->json($i)['items']), [0, 1, 2]));
        self::assertTrue($this->delta->json(2)['automatic']);
        self::assertSame('Bearer dqo_access-of-the-test', $this->delta->requests[0]->headers['Authorization']);
        self::assertSame([], $this->events);
    }

    #[Test]
    #[TestDox('its box unticked: Delta-QA answers 204, nothing else happens')]
    public function unticked(): void
    {
        $this->delivery->plan(UpdateKind::Theme, false, [new UpdateItem('Twenty Twenty-Five', '1.0', '1.1')]);
        $this->delta->answer(204);

        $this->cron(time());

        self::assertSame(['POST ' . self::UPDATES], $this->delta->calls());
        self::assertSame([], $this->events);
        self::assertArrayNotHasKey(UpdateDelivery::FAILURE_OPTION, $this->options);
    }

    #[Test]
    #[TestDox('a verification visiting the pages refuses the update (409): it is planned again, later, then sent')]
    public function busyThenSent(): void
    {
        $this->delivery->plan(UpdateKind::Extension, false, self::plugins(1));
        $this->delta->answer(409, self::refusal('SITE_VERIFICATION_BUSY'));

        $this->cron(time());

        self::assertCount(1, $this->events);
        self::assertGreaterThanOrEqual(time() + UpdateDelivery::RETRY_SECONDS, $this->events[0]['timestamp']);
        self::assertSame(2, $this->events[0]['args'][1]);

        $this->delta->answer(202, ['id' => 'launch-2']);
        $this->cron(time() + UpdateDelivery::RETRY_SECONDS);

        self::assertCount(2, $this->delta->requests);
        self::assertSame($this->delta->json(0), $this->delta->json(1));
        self::assertSame([], $this->events);
        self::assertSame([], $this->logged);
    }

    #[Test]
    #[TestDox('refused busy at every attempt: given up after the last, said on the page and in the error log, never a token')]
    public function busyGivenUp(): void
    {
        $this->delivery->plan(UpdateKind::Extension, false, [new UpdateItem('WooCommerce', '9.5', '9.5.1')]);
        $now = time();
        for ($attempt = 1; $attempt <= UpdateDelivery::MAX_ATTEMPTS; $attempt++) {
            $this->delta->answer(409, self::refusal('SITE_VERIFICATION_BUSY'));
            $this->cron($now);
            $now += UpdateDelivery::RETRY_SECONDS;
        }

        self::assertCount(UpdateDelivery::MAX_ATTEMPTS, $this->delta->requests);
        self::assertSame([], $this->events);
        $failure = UpdateDelivery::failure();
        self::assertNotNull($failure);
        self::assertStringContainsString('WooCommerce 9.5 → 9.5.1', $failure);
        self::assertStringContainsString('two hours later', $failure);
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('SITE_VERIFICATION_BUSY, ticket T-7', $this->logged[0]);
        self::assertStringNotContainsString('dqo_', $this->logged[0] . $failure);
    }

    #[Test]
    #[TestDox('another refusal is given up at once, with its sentence; a call that goes through afterwards clears it')]
    public function refusedGivenUp(): void
    {
        $this->delivery->plan(UpdateKind::Extension, false, self::plugins(1));
        $this->delta->answer(402, self::refusal('PLAN_LIMIT_REACHED'));
        $this->cron(time());

        self::assertSame([], $this->events);
        $failure = UpdateDelivery::failure();
        self::assertNotNull($failure);
        self::assertStringContainsString('T-7', $failure);

        $this->delivery->plan(UpdateKind::Extension, false, [new UpdateItem('Yoast SEO', '24.0', '24.1')]);
        $this->delta->answer(202, ['id' => 'launch-3']);
        $this->cron(time());

        self::assertNull(UpdateDelivery::failure());
    }

    #[Test]
    #[TestDox('the site deleted in Delta-QA (404 SITE_NOT_FOUND): the site is forgotten, the connection kept, and no call leaves any more')]
    public function siteDeleted(): void
    {
        $this->delivery->plan(UpdateKind::Extension, false, self::plugins(25));
        $this->delta->answer(404, self::refusal('SITE_NOT_FOUND'));

        $this->cron(time());

        self::assertCount(1, $this->delta->requests);
        self::assertArrayNotHasKey(Linking::SITE_OPTION, $this->options);
        self::assertArrayHasKey(OptionConnectionStore::OPTION, $this->options);
        self::assertTrue(Linking::unlinkedByDeltaQa());
        self::assertNull(UpdateDelivery::failure());
        self::assertCount(2, $this->logged);

        $this->delivery->plan(UpdateKind::Extension, false, self::plugins(1));
        self::assertSame([], $this->events);
    }
}
