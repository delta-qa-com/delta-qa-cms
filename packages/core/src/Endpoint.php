<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

/**
 * Where Delta-QA answers: the CMS API and the description of its authorization server. Delta-QA's own service
 * by default; an On-Premise installation names its own address.
 */
final class Endpoint
{
    public const SAAS_URL = 'https://app.delta-qa.com';

    private const API_PATH = '/api/cms/v1';

    private const AUTHORIZATION_SERVER_METADATA_PATH = '/.well-known/oauth-authorization-server';

    public readonly string $apiBaseUrl;

    public readonly string $authorizationServerMetadataUrl;

    /**
     * @param string $apiBaseUrl                     the address of the CMS API, `…/api/cms/v1`
     * @param string $authorizationServerMetadataUrl the description of the authorization server (RFC 8414)
     *
     * @throws \InvalidArgumentException when an address is not an absolute http or https address
     */
    public function __construct(string $apiBaseUrl, string $authorizationServerMetadataUrl)
    {
        $this->apiBaseUrl = self::absolute($apiBaseUrl);
        $this->authorizationServerMetadataUrl = self::absolute($authorizationServerMetadataUrl);
    }

    /**
     * @param string $appUrl the address of Delta-QA's screens, `https://app.delta-qa.com` for the service
     */
    public static function forApp(string $appUrl): self
    {
        $app = self::absolute($appUrl);

        return new self($app . self::API_PATH, $app . self::AUTHORIZATION_SERVER_METADATA_PATH);
    }

    public static function saas(): self
    {
        return self::forApp(self::SAAS_URL);
    }

    /**
     * @return string the resource an access token is asked for (RFC 8707): the CMS API itself
     */
    public function resource(): string
    {
        return $this->apiBaseUrl;
    }

    private static function absolute(string $url): string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        if (!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '') {
            throw new \InvalidArgumentException('Not an absolute http or https address: ' . $url);
        }

        return rtrim($url, '/');
    }
}
