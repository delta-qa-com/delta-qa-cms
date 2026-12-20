<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpTransport;

/**
 * Delta-QA simulated: answers the responses it was given, in order, and keeps the requests it received.
 */
final class FakeTransport implements HttpTransport
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @var list<HttpResponse> */
    private array $answers = [];

    /**
     * @param array<array-key, mixed>|null $json
     */
    public function answer(int $status, ?array $json = null): self
    {
        $this->answers[] = new HttpResponse(
            $status,
            ['Content-Type' => 'application/json'],
            $json === null ? '' : json_encode($json, JSON_THROW_ON_ERROR),
        );

        return $this;
    }

    /**
     * @param array<string, string> $headers
     */
    public function answerRaw(int $status, array $headers, string $body): self
    {
        $this->answers[] = new HttpResponse($status, $headers, $body);

        return $this;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $answer = array_shift($this->answers);
        if ($answer === null) {
            throw new \LogicException('The test gave no answer for ' . $request->method . ' ' . $request->url);
        }

        return $answer;
    }

    /**
     * @return list<string> each request, `METHOD url`
     */
    public function calls(): array
    {
        return array_map(static fn (HttpRequest $request): string => $request->method . ' ' . $request->url, $this->requests);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function json(int $index): array
    {
        $decoded = json_decode($this->requests[$index]->body ?? '', true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \LogicException('The body of request ' . $index . ' is not JSON');
        }

        return $decoded;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function form(int $index): array
    {
        parse_str($this->requests[$index]->body ?? '', $form);

        return $form;
    }
}
