<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransport;

/**
 * A transport over cURL, for the contract tests only: the core imposes no client, each CMS brings its own.
 */
final class CurlTransport implements HttpTransport
{
    public function send(HttpRequest $request): HttpResponse
    {
        $headers = [];
        foreach ($request->headers as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }
        $responseHeaders = [];
        $curl = curl_init($request->url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[trim($parts[0])] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($request->body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $request->body);
        }
        $body = curl_exec($curl);
        if (!is_string($body)) {
            throw new TransportException($request->method . ' ' . $request->url . ' failed: ' . curl_error($curl));
        }

        /** @var array<string, string> $responseHeaders */
        return new HttpResponse(curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
    }
}
