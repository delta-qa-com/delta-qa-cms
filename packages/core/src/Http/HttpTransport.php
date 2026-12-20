<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Http;

use DeltaQa\Cms\Core\Exception\TransportException;

/**
 * Sends one HTTP request. Each CMS brings its own: WordPress through `wp_remote_request`, Drupal through its
 * Guzzle client. The core never picks a client.
 *
 * An implementation sends the headers of the request as they are — `Content-Length` included, never a body
 * in chunks — follows no redirect, and answers every status it receives, 4xx and 5xx included.
 */
interface HttpTransport
{
    /**
     * @throws TransportException when no answer arrives: name resolution, connection, TLS, timeout
     */
    public function send(HttpRequest $request): HttpResponse;
}
