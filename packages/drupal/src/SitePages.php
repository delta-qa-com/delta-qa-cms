<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\delta_qa\CmsCore\Model\PageOrigin;
use Drupal\delta_qa\CmsCore\Model\PageRequest;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The pages the module proposes: one page of each type the site publishes.
 *
 * In this order: the home page; for each content type, its latest published
 * content a visitor may see; for each vocabulary, its published term with the
 * most published contents; with Commerce, for each product type its latest
 * published product, and the cart. The front page, and the pages Drupal shows
 * for 403 and 404, are never proposed as a content. An address proposed twice
 * is proposed once, under its first type. Each page is named by its type, as
 * the site names it.
 */
final class SitePages {

  use StringTranslationTrait;

  /**
   * How many contents of a type are read to find one a visitor may see.
   */
  private const CANDIDATES = 10;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypes,
    private readonly Connection $database,
    private readonly BasicSiteSettings $settings,
    private readonly RouteProviderInterface $routes,
    private readonly LanguageManagerInterface $languages,
  ) {
  }

  /**
   * The pages, proposed by the module.
   *
   * @param string $home
   *   The address of the home page.
   *
   * @return list<\Drupal\delta_qa\CmsCore\Model\PageRequest>
   *   The pages, in their order.
   */
  public function proposed(string $home): array {
    /** @var array<string, \Drupal\delta_qa\CmsCore\Model\PageRequest> $pages */
    $pages = [];
    $this->propose($pages, $home, (string) $this->t('Home page'));
    if ($this->entityTypes->hasDefinition('node')) {
      $special = $this->specialContents();
      foreach ($this->bundles('node_type') as $type => $label) {
        $this->proposeLatest($pages, 'node', ['type' => $type], $special, $label);
      }
    }
    if ($this->entityTypes->hasDefinition('taxonomy_term') && $this->database->schema()->tableExists('taxonomy_index')) {
      foreach ($this->bundles('taxonomy_vocabulary') as $vocabulary => $label) {
        $this->proposeMostUsedTerm($pages, $vocabulary, $label);
      }
    }
    if ($this->entityTypes->hasDefinition('commerce_product')) {
      foreach (array_keys($this->bundles('commerce_product_type')) as $type) {
        $this->proposeLatest($pages, 'commerce_product', ['type' => $type], [], (string) $this->t('Product page'));
      }
      if ($this->routeExists('commerce_cart.page')) {
        // In the language of the site, not in the one of the person.
        $cart = Url::fromRoute('commerce_cart.page', [], ['language' => $this->languages->getDefaultLanguage()]);
        $this->propose($pages, self::address($cart), (string) $this->t('Cart'));
      }
    }
    return array_values($pages);
  }

  /**
   * Proposes a page, unless its address is proposed already.
   *
   * @param array<string, \Drupal\delta_qa\CmsCore\Model\PageRequest> $pages
   *   The pages proposed so far, by address.
   * @param string $url
   *   The address of the page.
   * @param string|null $type
   *   What the page shows, if known.
   */
  private function propose(array &$pages, string $url, ?string $type): void {
    if (!isset($pages[$url])) {
      $pages[$url] = new PageRequest($url, $type, PageOrigin::Extension);
    }
  }

  /**
   * Proposes the latest published entity of a bundle a visitor may see.
   *
   * @param array<string, \Drupal\delta_qa\CmsCore\Model\PageRequest> $pages
   *   The pages proposed so far, by address.
   * @param string $entityType
   *   The entity type.
   * @param array<string, string> $conditions
   *   The fields the entity has.
   * @param list<int> $special
   *   The entities never proposed.
   * @param string $label
   *   The type of the page.
   */
  private function proposeLatest(array &$pages, string $entityType, array $conditions, array $special, string $label): void {
    $storage = $this->entityTypes->getStorage($entityType);
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->sort($storage->getEntityType()->getKey('id') ?: throw new \LogicException($entityType . ' has no id'), 'DESC')
      ->range(0, count($special) + self::CANDIDATES);
    foreach ($conditions as $field => $value) {
      $query->condition($field, $value);
    }
    /** @var array<int|string, int|string> $ids */
    $ids = $query->execute();
    foreach ($ids as $id) {
      if (in_array((int) $id, $special, TRUE)) {
        continue;
      }
      $entity = $storage->load($id);
      if ($entity instanceof ContentEntityInterface && $entity->access('view', new AnonymousUserSession())) {
        $this->propose($pages, self::address($entity->toUrl()), self::named($label));
        return;
      }
    }
  }

  /**
   * Proposes the published term of a vocabulary with the most contents.
   *
   * @param array<string, \Drupal\delta_qa\CmsCore\Model\PageRequest> $pages
   *   The pages proposed so far, by address.
   * @param string $vocabulary
   *   The vocabulary.
   * @param string $label
   *   What the page shows.
   */
  private function proposeMostUsedTerm(array &$pages, string $vocabulary, string $label): void {
    $query = $this->database->select('taxonomy_index', 'ti');
    $query->join('taxonomy_term_field_data', 'td', 'td.tid = ti.tid AND td.default_langcode = 1');
    $query->condition('td.vid', $vocabulary)->condition('td.status', 1);
    $query->addField('ti', 'tid');
    $query->addExpression('COUNT(ti.nid)', 'uses');
    $query->groupBy('ti.tid');
    $query->orderBy('uses', 'DESC')->orderBy('ti.tid', 'ASC');
    foreach ($query->range(0, self::CANDIDATES)->execute()?->fetchCol() ?? [] as $tid) {
      if (!is_int($tid) && !is_string($tid)) {
        throw new \UnexpectedValueException('The index of the terms holds a term that is no identifier');
      }
      $term = $this->entityTypes->getStorage('taxonomy_term')->load($tid);
      if ($term instanceof ContentEntityInterface && $term->access('view', new AnonymousUserSession())) {
        $this->propose($pages, self::address($term->toUrl()), self::named($label));
        return;
      }
    }
  }

  /**
   * The bundles of a type, by their machine name, with their label.
   *
   * @return array<string, string>
   *   The label of each bundle, by its machine name, in that order.
   */
  private function bundles(string $bundleEntityType): array {
    if (!$this->entityTypes->hasDefinition($bundleEntityType)) {
      return [];
    }
    $labels = [];
    foreach ($this->entityTypes->getStorage($bundleEntityType)->loadMultiple() as $id => $bundle) {
      $labels[(string) $id] = (string) $bundle->label();
    }
    ksort($labels);
    return $labels;
  }

  /**
   * The contents that are the front page, or the page of 403 or 404.
   *
   * @return list<int>
   *   Their identifiers.
   */
  private function specialContents(): array {
    $special = [];
    foreach (['page.front', 'page.403', 'page.404'] as $page) {
      if (preg_match('#^/node/(\d+)$#', $this->settings->pathOf($page), $match) === 1) {
        $special[] = (int) $match[1];
      }
    }
    return $special;
  }

  /**
   * Whether a route exists on this site.
   */
  private function routeExists(string $name): bool {
    try {
      $this->routes->getRouteByName($name);
      return TRUE;
    }
    catch (RouteNotFoundException) {
      return FALSE;
    }
  }

  /**
   * The absolute address of a page.
   */
  private static function address(Url $url): string {
    return $url->setAbsolute()->toString(TRUE)->getGeneratedUrl();
  }

  /**
   * The label, or null when the type has none: Delta-QA names it by its path.
   */
  private static function named(string $label): ?string {
    $label = trim(strip_tags($label));
    return $label === '' ? NULL : $label;
  }

}
