<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * A page of the list the extension sends: each check visits it.
 */
final class PageRequest {

  /**
   * The most pages a site lists.
   */
  public const MAX_LISTED = 100;

  /**
   * The longest type Delta-QA keeps: a longer one is sent cut.
   */
  public const MAX_TYPE = 100;

  /**
   * Constructs a new PageRequest object.
   *
   * @param string $url
   *   The absolute http or https address of the page.
   * @param string|null $pageType
   *   Its type, as the CMS names it: "Basic page". NULL when it has none.
   * @param \DeltaQa\Cms\Core\Model\PageOrigin $origin
   *   Who puts it in the list.
   */
  public function __construct(
    public readonly string $url,
    public readonly ?string $pageType,
    public readonly PageOrigin $origin,
  ) {
  }

  /**
   * Returns the page as Delta-QA receives it.
   *
   * @return array{url: string, origin: string, pageType?: string}
   *   Its fields, by name.
   */
  public function toJson(): array {
    $json = ['url' => $this->url, 'origin' => $this->origin->value];
    if ($this->pageType !== NULL) {
      $json['pageType'] = Text::atMost($this->pageType, self::MAX_TYPE);
    }

    return $json;
  }

}
