<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\AdminPage;
use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\PendingJudgement;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\Sent;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Each link of the admin that a person opens at the service of Delta-QA says it comes from the plugin, and where.
 */
final class CampaignLinksUnitTest extends WordPressTestCase
{
    private const APP = Endpoint::SAAS_URL;

    private const CAMPAIGN = 'utm_source=wordpress&utm_medium=plugin&utm_campaign=wordpress&utm_content=';

    private const VERIFICATION = self::APP . '/workspaces/w-1/comparisons/cmp-7';

    private FakeTransport $delta;

    private AdminPage $page;

    private PendingJudgement $judgement;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(7);
        $this->delta = new FakeTransport();
        $linking = new Linking(Endpoint::forApp(self::APP), $this->delta, new OptionConnectionStore());
        $campaign = Campaign::inAdmin(Cms::Wordpress, self::APP);
        $this->judgement = new PendingJudgement($linking, $campaign, $this->errorLog());
        $this->page = new AdminPage($linking, $this->judgement, self::APP, $campaign, '/plugins/delta-qa/delta-qa.php', '0.1.0');
    }

    private function linked(): void
    {
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];
        (new OptionConnectionStore())->save(new Connection('client-1', 'dqo_access', 'dqr_refresh', new \DateTimeImmutable('+1 hour')));
    }

    /**
     * @param array<string, mixed> $more
     */
    private function deltaAnswersTheSite(array $more): void
    {
        $this->delta->answer(200, [
            'id' => 'site-1', 'url' => 'https://shop.example/', 'name' => 'Boutique', 'cms' => 'WORDPRESS',
            'cmsVersion' => '6.9', 'language' => 'fr-FR', 'timezone' => 'Europe/Paris',
            'autoVerify' => ['core' => true, 'extensions' => true, 'theme' => true],
        ] + $more);
    }

    /**
     * @return array<array-key, mixed> what the page of the plugin gives its script
     */
    private function statusAnswer(): array
    {
        Functions\when('check_ajax_referer')->justReturn(1);
        Functions\when('add_query_arg')->alias(static fn (array $args, string $url): string => $url . '?' . http_build_query($args));
        Functions\when('wp_create_nonce')->alias(static fn (string $action): string => 'nonce-of-' . $action);
        Functions\when('wp_send_json_success')->alias(static function (mixed $data): never {
            throw new Sent(is_array($data) ? $data : []);
        });
        try {
            $this->page->status();
        } catch (Sent $sent) {
            return $sent->data;
        }
        self::fail('The page sent no answer');
    }

    #[Test]
    #[TestDox('« Connect to Delta-QA »: the window opens the authorization of Delta-QA, which says it comes from the plugin')]
    public function connect(): void
    {
        $this->delta->answer(200, [
            'issuer' => self::APP,
            'authorization_endpoint' => self::APP . '/api/oauth/authorize',
            'token_endpoint' => self::APP . '/api/oauth/token',
            'registration_endpoint' => self::APP . '/api/oauth/register',
            'code_challenge_methods_supported' => ['S256'],
        ]);
        $this->delta->answer(201, ['client_id' => 'client-1']);
        Functions\when('check_admin_referer')->justReturn(1);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('wp_safe_redirect')->alias(static function (string $location): never {
            throw new Sent(['location' => $location]);
        });

        try {
            $this->page->connect();
            self::fail('The window was not sent to Delta-QA');
        } catch (Sent $sent) {
            $location = $sent->data['location'];
        }

        self::assertIsString($location);
        self::assertStringStartsWith(self::APP . '/api/oauth/authorize?response_type=code&client_id=client-1&', $location);
        self::assertStringEndsWith('&' . self::CAMPAIGN . 'connect', $location);
    }

    #[Test]
    #[TestDox('« See in Delta-QA », beside the name of the linked site')]
    public function seeSite(): void
    {
        $this->linked();
        ob_start();
        $this->page->render();

        self::assertStringContainsString('href="' . self::APP . '/sites?' . self::CAMPAIGN . 'see-site"', (string) ob_get_clean());
    }

    #[Test]
    #[TestDox('« Review the changes » once a check has finished; « See in Delta-QA » when the verification could not finish')]
    public function statusLinks(): void
    {
        $this->linked();
        $this->deltaAnswersTheSite(['lastVerification' => ['id' => 'cmp-7', 'completedAt' => '2026-12-20T02:10:00Z', 'pendingPages' => 0, 'url' => self::VERIFICATION, 'launches' => []]]);
        self::assertSame(self::VERIFICATION . '?' . self::CAMPAIGN . 'see-verification', $this->statusAnswer()['link']);

        $this->deltaAnswersTheSite(['lastFailedVerification' => ['id' => 'cmp-8', 'launchedAt' => '2026-12-20T02:10:00Z', 'ticket' => 'T-1']]);
        self::assertSame(self::APP . '/sites?' . self::CAMPAIGN . 'see-failed-verification', $this->statusAnswer()['link']);
    }

    #[Test]
    #[TestDox('the state says what to do: nothing to review, the pages to review, or a check to run again with its reference for support')]
    public function statusMessages(): void
    {
        $this->linked();
        $this->deltaAnswersTheSite(['lastVerification' => ['id' => 'cmp-7', 'completedAt' => '2026-12-20T02:10:00Z', 'pendingPages' => 0, 'url' => self::VERIFICATION, 'launches' => []]]);
        $answer = $this->statusAnswer();
        self::assertSame('Nothing to review. Delta-QA has screenshots of your pages: the next check compares your pages with them.', $answer['message']);
        self::assertSame('See the latest check', $answer['linkLabel']);

        $this->deltaAnswersTheSite(['lastVerification' => ['id' => 'cmp-7', 'completedAt' => '2026-12-20T02:10:00Z', 'pendingPages' => 2, 'url' => self::VERIFICATION, 'launches' => []]]);
        $answer = $this->statusAnswer();
        self::assertSame('2 pages changed at the latest check and wait for your review.', $answer['message']);
        self::assertSame('Review the changes', $answer['linkLabel']);

        $this->deltaAnswersTheSite(['lastFailedVerification' => ['id' => 'cmp-8', 'launchedAt' => '2026-12-20T02:10:00Z', 'ticket' => 'T-1']]);
        self::assertSame('The latest check could not finish. Choose "Check now" to run it again. If it fails again, write to support@delta-qa.com with this reference: T-1', $this->statusAnswer()['message']);
    }

    #[Test]
    #[TestDox('the notice of the admin links to the verification that waits for a judgement')]
    public function notice(): void
    {
        $this->linked();
        $this->options[PendingJudgement::OPTION] = ['pages' => 1, 'launches' => [], 'url' => self::VERIFICATION];
        ob_start();
        $this->judgement->notice();

        self::assertStringContainsString('href="' . self::VERIFICATION . '?' . self::CAMPAIGN . 'notice"', (string) ob_get_clean());
    }
}

