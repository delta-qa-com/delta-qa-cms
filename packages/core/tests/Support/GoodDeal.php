<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Link\SiteDescriptionInterface;
use DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\Cms\Core\Model\PageOrigin;
use DeltaQa\Cms\Core\Model\PageRequest;
use DeltaQa\Cms\Core\Model\SiteDeclarations;
use DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\Cms\Core\Updates\Software;
use DeltaQa\Cms\Core\Updates\SoftwareInventoryInterface;

/**
 * GoodDeal, a shop made with WordPress: what its CMS says of it, and the software it runs.
 */
final class GoodDeal implements SiteDescriptionInterface, SoftwareInventoryInterface {

  public const URL = 'https://gooddeal.example/';

  public ?string $address = 'https://gooddeal.example';

  public string $url = self::URL;

  public string $name = 'GoodDeal';

  /** The pages it proposes, the home page included. */
  public int $pageCount = 2;

  public ?\Throwable $pagesFailure = NULL;

  /** @var array<string, Software> by key */
  private array $software = [];

  public function __construct() {
    $this->install(new Software(UpdateKind::Core, 'wordpress', 'WordPress', '7.1'));
    $this->install(new Software(UpdateKind::Extension, 'woocommerce/woocommerce.php', 'WooCommerce', '9.4'));
    $this->install(new Software(UpdateKind::Extension, 'yoast/yoast.php', 'Yoast SEO', '24.0'));
    $this->install(new Software(UpdateKind::Theme, 'storefront', 'Storefront', '4.6'));
  }

  public function address(): ?string {
    return $this->address;
  }

  public function url(): string {
    return $this->url;
  }

  public function declarations(): SiteDeclarations {
    return new SiteDeclarations($this->name, Cms::Wordpress, $this->software['wordpress']->version ?? '', 'fr-FR', 'Europe/Paris');
  }

  public function pages(): array {
    if ($this->pagesFailure !== NULL) {
      throw $this->pagesFailure;
    }

    $pages = [new PageRequest(self::URL, 'Home page', PageOrigin::Extension)];
    for ($page = 2; $page <= $this->pageCount; ++$page) {
      $pages[] = new PageRequest(self::URL . 'page-' . $page . '/', 'Type ' . $page, PageOrigin::Extension);
    }

    return $pages;
  }

  public function installed(): array {
    return array_values($this->software);
  }

  public function install(Software $software): void {
    $this->software[$software->key] = $software;
  }

  public function remove(string $key): void {
    unset($this->software[$key]);
  }

  /**
   * The files of a piece of software now say this version.
   *
   * @param string|null $version null while an update replaces them
   */
  public function moves(string $key, ?string $version, bool $automatic = FALSE, bool $active = TRUE): void {
    $software = $this->software[$key];
    $this->install(new Software($software->kind, $key, $software->name, $version, $active, $automatic));
  }

}
