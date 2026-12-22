<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\WordPress\WpHttpTransport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

final class WpHttpTransportUnitTest extends WordPressTestCase
{
    /** @var list<array{string, array<array-key, mixed>}> */
    private array $sent = [];

    /**
     * @param array{response: array{code: int}, headers: array<string, string|list<string>>, body: string}|\WP_Error $answer
     */
    private function wordpressAnswers(array|\WP_Error $answer): void
    {
        Functions\when('wp_remote_request')->alias(function (string $url, array $args) use ($answer): array|\WP_Error {
            $this->sent[] = [$url, $args];

            return $answer;
        });
        Functions\when('is_wp_error')->alias(static fn (mixed $thing): bool => $thing instanceof \WP_Error);
        if ($answer instanceof \WP_Error) {
            return;
        }
        Functions\when('wp_remote_retrieve_response_code')->justReturn($answer['response']['code']);
        Functions\when('wp_remote_retrieve_headers')->justReturn($answer['headers']);
        Functions\when('wp_remote_retrieve_body')->justReturn($answer['body']);
    }

    #[Test]
    #[TestDox('sends the request as it is — headers, length, body — and follows no redirect')]
    public function sendsAsItIs(): void
    {
        $this->wordpressAnswers(['response' => ['code' => 201], 'headers' => ['content-type' => 'application/json'], 'body' => '{"id":"site-1"}']);
        $body = '{"url":"https://gooddeal.example/","name":"Tout pour la fête"}';

        $response = (new WpHttpTransport())->send(new HttpRequest('POST', 'https://app.delta-qa.test/api/cms/v1/sites', [
            'Authorization' => 'Bearer dqo_x',
            'Content-Type' => 'application/json',
        ], $body));

        [$url, $args] = $this->sent[0];
        self::assertSame('https://app.delta-qa.test/api/cms/v1/sites', $url);
        self::assertSame('POST', $args['method']);
        self::assertSame(0, $args['redirection']);
        self::assertSame($body, $args['body']);
        self::assertSame(['Authorization' => 'Bearer dqo_x', 'Content-Type' => 'application/json', 'Content-Length' => '63'], $args['headers']);
        self::assertSame(201, $response->status);
        self::assertSame('application/json', $response->header('Content-Type'));
        self::assertSame('{"id":"site-1"}', $response->body);
    }

    #[Test]
    #[TestDox('a refusal of Delta-QA is an answer, never a transport failure; repeated headers are joined')]
    public function refusalIsAnAnswer(): void
    {
        $this->wordpressAnswers(['response' => ['code' => 401], 'headers' => ['www-authenticate' => ['Bearer realm="a"', 'x']], 'body' => '{}']);

        $response = (new WpHttpTransport())->send(new HttpRequest('GET', 'https://app.delta-qa.test/api/cms/v1/sites/s', []));

        self::assertSame(401, $response->status);
        self::assertSame('Bearer realm="a", x', $response->header('WWW-Authenticate'));
        self::assertArrayNotHasKey('body', $this->sent[0][1]);
    }

    #[Test]
    #[TestDox('no answer at all raises, naming the address, never a header')]
    public function noAnswer(): void
    {
        $this->wordpressAnswers(new \WP_Error('http_request_failed', 'cURL error 28: timed out'));

        try {
            (new WpHttpTransport())->send(new HttpRequest('GET', 'https://app.delta-qa.test/x', ['Authorization' => 'Bearer dqo_secret']));
            self::fail('no answer is a failure');
        } catch (TransportException $failure) {
            self::assertStringContainsString('cURL error 28', $failure->getMessage());
            self::assertStringNotContainsString('dqo_secret', $failure->getMessage());
        }
    }
}
