<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransport;
use DeltaQa\Cms\Core\Json\JsonObject;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\CreatedSite;
use DeltaQa\Cms\Core\Model\Launch;
use DeltaQa\Cms\Core\Model\Page;
use DeltaQa\Cms\Core\Model\PageRequest;
use DeltaQa\Cms\Core\Model\Photo;
use DeltaQa\Cms\Core\Model\Site;
use DeltaQa\Cms\Core\Model\SiteDeclarations;
use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Token\TokenSource;

/**
 * The CMS API of Delta-QA, `/api/cms/v1`: one method per operation of its contract.
 *
 * Every method raises a {@see DeltaQaException} when it cannot do what it says: an {@see ApiException} subclass
 * per error code Delta-QA answers, {@see UnexpectedResponseException} for an answer the contract does not
 * describe, {@see Exception\TransportException} when no answer arrives. It never answers a default value in
 * place of a failure. Call it from a deferred task of the CMS, never while a page of the admin loads.
 */
final class CmsApiClient
{
    public function __construct(
        private readonly Endpoint $endpoint,
        private readonly TokenSource $tokens,
        private readonly HttpTransport $transport,
    ) {
    }

    /**
     * Links the site at this address to the workspace of the token. An address the workspace already holds
     * answers that site, its declarations recorded, its boxes and pages kept.
     *
     * @param string $url the absolute http or https address of the site, as the CMS names it
     *
     * @throws DeltaQaException
     */
    public function createSite(string $url, SiteDeclarations $declarations): CreatedSite
    {
        $response = $this->call('POST', '/sites', ['url' => $url] + $declarations->toJson(), [200, 201]);

        return new CreatedSite(JsonObject::fromBody($response)->string('id'), $response->status === 201);
    }

    /**
     * @throws DeltaQaException
     */
    public function readSite(string $siteId): Site
    {
        return Site::fromJson(JsonObject::fromBody($this->call('GET', self::site($siteId), null, [200])));
    }

    /**
     * Records what the CMS declares now: after its update, a change of name, of language or of time zone.
     *
     * @throws DeltaQaException
     */
    public function declareSite(string $siteId, SiteDeclarations $declarations): void
    {
        $this->call('PUT', self::site($siteId), $declarations->toJson(), [204]);
    }

    /**
     * @return list<Page> the pages the site visits, in the order of its list
     *
     * @throws DeltaQaException
     */
    public function readPages(string $siteId): array
    {
        return array_map(
            static fn (JsonObject $page): Page => Page::fromJson($page),
            JsonObject::listFromBody($this->call('GET', self::site($siteId) . '/pages', null, [200])),
        );
    }

    /**
     * Makes the list sent the list of the site: the pages absent from it leave, the new ones enter at the end.
     *
     * @param list<PageRequest> $pages
     *
     * @throws DeltaQaException
     */
    public function listPages(string $siteId, array $pages): void
    {
        $this->call(
            'PUT',
            self::site($siteId) . '/pages',
            array_map(static fn (PageRequest $page): array => $page->toJson(), $pages),
            [204],
        );
    }

    /**
     * The latest photo of a page of the site, in small: what the admin of the CMS shows.
     *
     * @param string $url the address of the page, as the list of the pages names it
     *
     * @throws Exception\SitePhotoNotFoundException when no verification has visited the page yet
     * @throws DeltaQaException
     */
    public function readPhoto(string $siteId, string $url): Photo
    {
        $response = $this->call('GET', self::site($siteId) . '/photo?url=' . rawurlencode($url), null, [200], 'image/jpeg, application/json');
        $type = $response->header('Content-Type');
        if ($type === null || !str_starts_with(strtolower($type), 'image/')) {
            throw new UnexpectedResponseException('The photo of a page is no image: ' . ($type ?? 'no Content-Type'), $response->status);
        }

        return new Photo($response->body, strtolower(trim(explode(';', $type)[0])));
    }

    /**
     * @throws DeltaQaException
     */
    public function readAutoVerify(string $siteId): AutoVerify
    {
        return AutoVerify::fromJson(JsonObject::fromBody($this->call('GET', self::site($siteId) . '/auto-verify', null, [200])));
    }

    /**
     * @throws DeltaQaException
     */
    public function setAutoVerify(string $siteId, AutoVerify $boxes): void
    {
        $this->call('PUT', self::site($siteId) . '/auto-verify', $boxes->toJson(), [204]);
    }

    /**
     * Says an update of the site has just finished. Delta-QA decides, by the box of its kind, whether to
     * verify the site.
     *
     * @return Launch|null the launched verification; null when the box of its kind is unticked and nothing
     *                     happens
     *
     * @throws Exception\SiteVerificationBusyException when a verification is visiting the pages: send the update
     *                                                 again once it is over
     * @throws DeltaQaException
     */
    public function updateFinished(string $siteId, Update $update): ?Launch
    {
        $response = $this->call('POST', self::site($siteId) . '/updates', $update->toJson(), [202, 204]);

        return $response->status === 204 ? null : Launch::fromJson(JsonObject::fromBody($response));
    }

    /**
     * « Vérifier maintenant »: verifies the site, whatever its boxes.
     *
     * @throws DeltaQaException
     */
    public function verifyNow(string $siteId): Launch
    {
        return Launch::fromJson(JsonObject::fromBody($this->call('POST', self::site($siteId) . '/verifications', null, [202])));
    }

    private static function site(string $siteId): string
    {
        if ($siteId === '') {
            throw new \InvalidArgumentException('A site identifier is not empty');
        }

        return '/sites/' . rawurlencode($siteId);
    }

    /**
     * @param non-empty-string             $method
     * @param array<array-key, mixed>|null $body
     * @param list<int>                    $expected the statuses the contract answers on success
     * @param string                       $accept   what the operation answers on success; a refusal is JSON
     */
    private function call(string $method, string $path, ?array $body, array $expected, string $accept = 'application/json'): HttpResponse
    {
        $headers = [
            'Accept' => $accept,
            'Authorization' => 'Bearer ' . $this->tokens->accessToken(),
        ];
        $encoded = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $encoded = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $response = $this->transport->send(new HttpRequest($method, $this->endpoint->apiBaseUrl . $path, $headers, $encoded));
        if (in_array($response->status, $expected, true)) {
            return $response;
        }
        if ($response->status >= 400) {
            throw self::refusal($response);
        }

        throw new UnexpectedResponseException(
            sprintf('%s %s answered %d, which the contract does not list', $method, $path, $response->status),
            $response->status,
        );
    }

    private static function refusal(HttpResponse $response): ApiException
    {
        $error = JsonObject::fromBody($response);
        $retryAfter = $response->header('Retry-After');

        return ApiException::of(
            $response->status,
            $error->string('code'),
            $error->string('message'),
            $error->object('params')->toArray(),
            $error->string('ticket'),
            $retryAfter !== null && ctype_digit($retryAfter) ? (int) $retryAfter : null,
        );
    }
}
