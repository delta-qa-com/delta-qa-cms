<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * A page Delta-QA visits for a site, as it holds it.
 */
final class Page {

  /**
   * Constructs a new Page object.
   *
   * @param string $url
   *   The address of the page.
   * @param string|null $pageType
   *   Its type, as the CMS named it. NULL when it has none.
   * @param string $origin
   *   Who put it in the list, as Delta-QA wrote it: the API may add a value.
   * @param \DateTimeImmutable $addedAt
   *   When it entered the list.
   */
  public function __construct(
    public readonly string $url,
    public readonly ?string $pageType,
    public readonly string $origin,
    public readonly \DateTimeImmutable $addedAt,
  ) {
  }

  /**
   * Reads what Delta-QA answered.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json): self {
    return new self(
      $json->string('url'),
      $json->optionalString('pageType'),
      $json->string('origin'),
      $json->dateTime('addedAt'),
    );
  }

  /**
   * Returns the page as a list sends it again.
   *
   * It is sent again to add another page, or to remove one.
   *
   * @return \DeltaQa\Cms\Core\Model\PageRequest
   *   The page to send.
   *
   * @throws \ValueError
   *   When this version of the core does not know its origin.
   */
  public function toRequest(): PageRequest {
    return new PageRequest($this->url, $this->pageType, PageOrigin::from($this->origin));
  }

}
