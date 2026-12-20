<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Launch;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Photo;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Site;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Update;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\OAuthTokenSource;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\PendingAuthorization;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Http\HttpTransport;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\SystemClock;

/**
 * Links this site to a workspace of Delta-QA in one window, without a key to copy.
 *
 * {@see start()} registers the site as a client of Delta-QA (once) and gives the address the window opens; the
 * person signs in — or creates an account — and says yes; {@see complete()} reads the return of the window, keeps
 * the connection, and creates the site in Delta-QA (`POST /sites`, which finds the site again when the plugin is
 * installed again). A site without page — created now, or emptied — receives one page of each type the site
 * publishes ({@see SitePages}) and is verified at once: its first photos follow. A site that has pages keeps them:
 * the plugin never writes over the pages a person added or removed in Delta-QA.
 */
final class Linking
{
    /** The page of the plugin in the admin: the return address of the window. */
    public const PAGE = 'delta-qa';

    /** How long the window may stay open before its return is refused. */
    public const PENDING_SECONDS = 900;

    public const CLIENT_OPTION = 'delta_qa_client';

    public const SITE_OPTION = 'delta_qa_site';

    /** Set when Delta-QA no longer holds the linked site — deleted there —, until the site is linked again. */
    public const UNLINKED_OPTION = 'delta_qa_unlinked';

    private const PENDING_TRANSIENT = 'delta_qa_pending_';

    /** The latest photo of the home page, kept a moment: the page of the plugin shows it more than once. */
    private const PHOTO_TRANSIENT = 'delta_qa_photo';

    private const PHOTO_SECONDS = 60;

    /** The only image served from this admin: another type could carry a script. */
    public const PHOTO_TYPE = 'image/jpeg';

    private readonly OAuthClient $oauth;

    public function __construct(
        private readonly Endpoint $endpoint,
        private readonly HttpTransport $transport,
        private readonly OptionConnectionStore $store,
    ) {
        $this->oauth = new OAuthClient($endpoint, $transport, new SystemClock());
    }

    /**
     * @return string where the window comes back: the page of the plugin in this admin
     */
    public static function returnAddress(): string
    {
        return admin_url('admin.php?page=' . self::PAGE);
    }

    /**
     * Starts a connection for this person: the address the window opens, at Delta-QA.
     *
     * @throws ReturnAddressRefusedException when the admin cannot receive the return ({@see ReturnAddressPolicy})
     * @throws DeltaQaException
     */
    public function start(int $userId): string
    {
        $return = self::returnAddress();
        if (!ReturnAddressPolicy::accepts($return)) {
            throw new ReturnAddressRefusedException(esc_html('The admin of this site is not served in https: ' . $return));
        }
        $pending = $this->oauth->startAuthorization($this->clientId($return), $return);
        set_transient(
            self::PENDING_TRANSIENT . $userId,
            // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- JSON_THROW_ON_ERROR raises where wp_json_encode() would answer false.
            SecretBox::seal(json_encode($pending->toArray(), JSON_THROW_ON_ERROR)),
            self::PENDING_SECONDS,
        );

        return $pending->authorizationUrl;
    }

    /**
     * Reads the return of the window: keeps the connection, creates the site in Delta-QA, and — for a site without
     * page — lists one page of each type and verifies it.
     *
     * @param array<array-key, mixed> $query the query of the return address
     *
     * @throws NoAuthorizationUnderWayException when this person started no connection, or it expired
     * @throws DeltaQaException                 when the person refused, or Delta-QA refused the code or the site
     * @throws UnnamedTimezoneException         when the time zone of the site is an offset no IANA zone keeps all year
     * @throws \UnexpectedValueException        when WordPress gives no address for a page it publishes
     */
    public function complete(int $userId, #[\SensitiveParameter] array $query): void
    {
        $pending = $this->takePending($userId);
        $connection = $this->oauth->completeAuthorization($pending, $query);
        $this->store->save($connection);
        update_option(self::CLIENT_OPTION, [
            'clientId' => $pending->clientId,
            'redirectUri' => $pending->redirectUri,
            'api' => $this->endpoint->apiBaseUrl,
        ], false);

        $api = $this->api();
        $url = WordPressSite::url();
        $declarations = WordPressSite::declarations();
        $pages = SitePages::ofThisSite()->proposed();
        $site = $api->createSite($url, $declarations);
        update_option(self::SITE_OPTION, ['id' => $site->id, 'url' => $url, 'api' => $this->endpoint->apiBaseUrl], false);
        delete_option(self::UNLINKED_OPTION);
        // The list is written only to a site without page: the pages a person added, or removed, stay as they are.
        if ($site->created || $api->readPages($site->id) === []) {
            $api->listPages($site->id, $pages);
            $api->verifyNow($site->id);
        }
    }

    /**
     * @return array{id: string, url: string}|null the site Delta-QA holds for this one, null when it is not linked
     *                                              to the Delta-QA this plugin talks to
     */
    public function linkedSite(): ?array
    {
        $site = get_option(self::SITE_OPTION, null);
        if (
            !is_array($site) || ($site['api'] ?? null) !== $this->endpoint->apiBaseUrl
            || !is_string($site['id'] ?? null) || !is_string($site['url'] ?? null)
        ) {
            return null;
        }

        return ['id' => $site['id'], 'url' => $site['url']];
    }

    /**
     * Reads the state of the site at Delta-QA. Called by the page of the plugin once it is shown, never while it
     * loads.
     *
     * @throws SiteNotLinkedException when the site is not linked
     * @throws DeltaQaException
     */
    public function readSite(): Site
    {
        return $this->onTheSite(fn (CmsApiClient $api, string $id): Site => $api->readSite($id));
    }

    /**
     * Sets the three boxes of the site at Delta-QA: which updates launch a verification by themselves. Called when
     * the person saves the settings of the plugin.
     *
     * @throws SiteNotLinkedException when the site is not linked
     * @throws DeltaQaException
     */
    public function setAutoVerify(AutoVerify $boxes): void
    {
        $this->onTheSite(static fn (CmsApiClient $api, string $id) => $api->setAutoVerify($id, $boxes));
    }

    /**
     * « Verify now »: Delta-QA verifies this site, whatever its boxes.
     *
     * @throws SiteNotLinkedException when the site is not linked
     * @throws DeltaQaException
     */
    public function verifyNow(): Launch
    {
        return $this->onTheSite(static fn (CmsApiClient $api, string $id): Launch => $api->verifyNow($id));
    }

    /**
     * Says an update of this site has just finished; Delta-QA decides, by its boxes, whether to verify it. Called
     * by a deferred task of WordPress, never while a page loads.
     *
     * @return Launch|null the verification launched, null when the box of its kind is unticked
     *
     * @throws SiteNotLinkedException when the site is not linked
     * @throws DeltaQaException a {@see \DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteVerificationBusyException}
     *                          while a verification visits the pages
     */
    public function updateFinished(Update $update): ?Launch
    {
        return $this->onTheSite(static fn (CmsApiClient $api, string $id): ?Launch => $api->updateFinished($id, $update));
    }

    /**
     * The latest photo of the home page of this site, in small: read by the server of this site, so that the
     * access to Delta-QA never reaches the browser. Kept a minute.
     *
     * @throws SiteNotLinkedException when the site is not linked
     * @throws \UnexpectedValueException when Delta-QA sends another image than a JPEG
     * @throws DeltaQaException a {@see \DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SitePhotoNotFoundException}
     *                          when no verification has taken a photo of it yet
     */
    public function homePhoto(): Photo
    {
        $kept = get_transient(self::PHOTO_TRANSIENT);
        if (is_string($kept)) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a JPEG, kept as text in a transient.
            $bytes = base64_decode($kept, true);
            if ($bytes === false) {
                throw new \UnexpectedValueException('The photo kept for the page of the plugin is no base64');
            }

            return new Photo($bytes, self::PHOTO_TYPE);
        }
        $photo = $this->onTheSite(static fn (CmsApiClient $api, string $id): Photo => $api->readPhoto($id, WordPressSite::url()));
        if ($photo->contentType !== self::PHOTO_TYPE) {
            throw new \UnexpectedValueException('The photo of the home page is no JPEG: ' . esc_html($photo->contentType));
        }
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a JPEG, kept as text in a transient.
        set_transient(self::PHOTO_TRANSIENT, base64_encode($photo->bytes), self::PHOTO_SECONDS);

        return $photo;
    }

    /**
     * Calls Delta-QA on the linked site. A site Delta-QA no longer holds — deleted there — is forgotten: the page of
     * the plugin offers to connect again, the connection kept, and no call leaves for it any more.
     *
     * @template T
     *
     * @param \Closure(CmsApiClient, string): T $call
     *
     * @return T
     *
     * @throws SiteNotLinkedException when the site is not linked
     * @throws DeltaQaException       a {@see SiteNotFoundException} once the site is forgotten
     */
    private function onTheSite(\Closure $call): mixed
    {
        $site = $this->linkedSite();
        if ($site === null) {
            throw new SiteNotLinkedException('The site is not linked to Delta-QA');
        }
        try {
            return $call($this->api(), $site['id']);
        } catch (SiteNotFoundException $deleted) {
            delete_option(self::SITE_OPTION);
            delete_transient(self::PHOTO_TRANSIENT);
            // A boolean comes back from the database as '1' or '': the site that was linked is kept instead.
            update_option(self::UNLINKED_OPTION, $site['id'], false);

            throw $deleted;
        }
    }

    /**
     * @return bool whether Delta-QA said it no longer holds the site this one was linked to, since the last link
     */
    public static function unlinkedByDeltaQa(): bool
    {
        return is_string(get_option(self::UNLINKED_OPTION, null));
    }

    private function api(): CmsApiClient
    {
        return new CmsApiClient(
            $this->endpoint,
            new OAuthTokenSource($this->store, $this->oauth, new SystemClock()),
            $this->transport,
        );
    }

    /**
     * The client this site registered at Delta-QA for this return address: the one a connection already used, or a
     * new one — an address that never connected is registered at each window, Delta-QA forgets it after a few days.
     */
    private function clientId(string $returnAddress): string
    {
        $client = get_option(self::CLIENT_OPTION, null);
        if (
            is_array($client) && ($client['redirectUri'] ?? null) === $returnAddress
            && ($client['api'] ?? null) === $this->endpoint->apiBaseUrl && is_string($client['clientId'] ?? null)
        ) {
            return $client['clientId'];
        }

        return $this->oauth->register(WordPressSite::declarations()->name, $returnAddress);
    }

    private function takePending(int $userId): PendingAuthorization
    {
        $key = self::PENDING_TRANSIENT . $userId;
        $sealed = get_transient($key);
        delete_transient($key);
        if (!is_string($sealed)) {
            throw new NoAuthorizationUnderWayException(esc_html('No connection under way for user ' . $userId));
        }
        $stored = json_decode(SecretBox::open($sealed), true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($stored)) {
            throw new NoAuthorizationUnderWayException(esc_html('The connection under way for user ' . $userId . ' is unreadable'));
        }

        return PendingAuthorization::fromArray($stored);
    }
}
