<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpTransport;

/**
 * Sends the requests of the core through the HTTP API of WordPress (`wp_remote_request`): the headers as they
 * are, no redirect followed, every status answered. Only a request that got no answer at all raises.
 */
final class WpHttpTransport implements HttpTransport
{
    /** Seconds a call may last: the core calls from a gesture of the admin or from a background task. */
    private const TIMEOUT_SECONDS = 20;

    public function send(HttpRequest $request): HttpResponse
    {
        $args = [
            'method' => $request->method,
            'headers' => $request->headers,
            'timeout' => self::TIMEOUT_SECONDS,
            'redirection' => 0,
        ];
        if ($request->body !== null) {
            $args['body'] = $request->body;
        }
        $response = wp_remote_request($request->url, $args);
        if (is_wp_error($response)) {
            // The message of WordPress names the failure and the address, never a header: no token in it.
            throw new TransportException(esc_html(sprintf(
                'No answer from %s %s: %s',
                $request->method,
                $request->url,
                $response->get_error_message(),
            )));
        }

        return new HttpResponse(
            (int) wp_remote_retrieve_response_code($response),
            self::headers(wp_remote_retrieve_headers($response)),
            wp_remote_retrieve_body($response),
        );
    }

    /**
     * @param iterable<mixed, mixed> $headers the headers WordPress received, one value or a list per name
     *
     * @return array<string, string> one value per header, repeated values joined as HTTP joins them
     */
    private static function headers(iterable $headers): array
    {
        $flat = [];
        foreach ($headers as $name => $value) {
            if (!is_string($name)) {
                throw new \UnexpectedValueException('WordPress gave a header without a name');
            }
            $texts = [];
            foreach (is_array($value) ? $value : [$value] as $one) {
                if (!is_string($one)) {
                    throw new \UnexpectedValueException(esc_html('WordPress gave the header ' . $name . ' a value that is not text'));
                }
                $texts[] = $one;
            }
            $flat[$name] = implode(', ', $texts);
        }

        return $flat;
    }
}
