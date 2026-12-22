<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\Endpoint;

/**
 * The site at Delta-QA this one is linked to, and where it was linked.
 *
 * It keeps the address the site was linked at, and the Delta-QA it was linked
 * to.
 */
final class LinkedSite {

  /**
   * Constructs a new LinkedSite object.
   *
   * @param string $id
   *   The site at Delta-QA.
   * @param string $url
   *   Its address, as it was linked: the home page Delta-QA visits.
   * @param string $client
   *   The client its connection was given to. Each window registers one, which
   *   names this link.
   * @param string $linkedAt
   *   The fingerprint of the address this copy of the site answered at.
   * @param string $deltaQa
   *   The Delta-QA it was linked to.
   */
  private function __construct(
    public readonly string $id,
    public readonly string $url,
    private readonly string $client,
    private readonly string $linkedAt,
    private readonly string $deltaQa,
  ) {
  }

  /**
   * Returns the link of a site.
   *
   * @param string $address
   *   The address this copy of the site answers at.
   * @param \DeltaQa\Cms\Core\Endpoint $endpoint
   *   The Delta-QA it is linked to.
   * @param string $id
   *   The site at Delta-QA.
   * @param string $url
   *   The address Delta-QA holds.
   * @param string $client
   *   The client its connection was given to.
   *
   * @return self
   *   The link.
   *
   * @throws \InvalidArgumentException
   *   When the address names no host.
   */
  public static function at(string $address, Endpoint $endpoint, string $id, string $url, string $client): self {
    $linkedAt = SiteAddress::fingerprint($address);
    if ($linkedAt === NULL) {
      throw new \InvalidArgumentException('A site is linked at an address that names a host: ' . $address);
    }

    return new self($id, $url, $client, $linkedAt, $endpoint->apiBaseUrl);
  }

  /**
   * Whether this link is the same as another one.
   *
   * It is no longer the same once a person connected the site again, be it to
   * the same site of the same workspace.
   */
  public function isLinkedAs(self $before): bool {
    return $this->client === $before->client;
  }

  /**
   * Whether the site is linked to this Delta-QA.
   */
  public function isLinkedTo(Endpoint $endpoint): bool {
    return $this->deltaQa === $endpoint->apiBaseUrl;
  }

  /**
   * Whether the site was linked at this address.
   *
   * @param string|null $address
   *   The address this copy of the site answers at. NULL when this process
   *   cannot say it: it is then trusted.
   *
   * @return bool
   *   FALSE on a copy, or on a site that moved.
   */
  public function isAt(?string $address): bool {
    $here = $address === NULL ? NULL : SiteAddress::fingerprint($address);

    return $here === NULL || $here === $this->linkedAt;
  }

  /**
   * Returns what the CMS keeps of the link.
   *
   * @return array{id: string, url: string, client: string, linkedAt: string, deltaQa: string}
   *   The link, for fromArray() to read back.
   */
  public function toArray(): array {
    return [
      'id' => $this->id,
      'url' => $this->url,
      'client' => $this->client,
      'linkedAt' => $this->linkedAt,
      'deltaQa' => $this->deltaQa,
    ];
  }

  /**
   * Reads back what the CMS kept.
   *
   * @param array<array-key, mixed> $kept
   *   What toArray() gave.
   *
   * @return self|null
   *   The link. NULL when this version of the core did not keep it.
   */
  public static function fromArray(array $kept): ?self {
    $id = $kept['id'] ?? NULL;
    $url = $kept['url'] ?? NULL;
    $client = $kept['client'] ?? NULL;
    $linkedAt = $kept['linkedAt'] ?? NULL;
    $deltaQa = $kept['deltaQa'] ?? NULL;

    return is_string($id) && is_string($url) && is_string($client) && is_string($linkedAt) && is_string($deltaQa)
      ? new self($id, $url, $client, $linkedAt, $deltaQa)
      : NULL;
  }

}
