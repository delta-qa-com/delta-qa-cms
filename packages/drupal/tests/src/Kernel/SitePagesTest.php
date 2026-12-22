<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\delta_qa\CmsCore\Model\PageRequest;
use Drupal\delta_qa\DrupalSite;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * The pages proposed: one of each type the site publishes, open to all.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class SitePagesTest extends DeltaQaKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['field', 'filter', 'text', 'node', 'taxonomy'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    // Drupal 11 makes the index with the terms; Drupal 10 declares it apart.
    if (!\Drupal::database()->schema()->tableExists('taxonomy_index')) {
      $this->installSchema('taxonomy', ['taxonomy_index']);
    }
    $this->installConfig(['filter', 'node']);
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])
      ->grantPermission('access content')
      ->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();
    NodeType::create(['type' => 'landing', 'name' => 'Landing'])->save();
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    Vocabulary::create(['vid' => 'empty', 'name' => 'Empty'])->save();
  }

  /**
   * A content of a type, created at a moment.
   */
  private function content(string $type, string $title, int $created, bool $published = TRUE): Node {
    $node = Node::create(['type' => $type, 'title' => $title, 'created' => $created, 'status' => $published ? 1 : 0]);
    $node->save();
    return $node;
  }

  /**
   * The home page, the latest of each type, the most used term of each.
   */
  public function testProposesOnePageOfEachType(): void {
    $this->content('article', 'Old article', 1000);
    $latest = $this->content('article', 'Latest article', 2000);
    $this->content('article', 'Draft', 3000, FALSE);
    $front = $this->content('page', 'Front', 5000);
    $about = $this->content('page', 'About', 4000);
    $lost = $this->content('page', 'Page not found', 6000);
    PathAlias::create(['path' => '/node/' . $lost->id(), 'alias' => '/lost'])->save();
    $closed = $this->content('page', 'Access denied', 7000);
    $this->config('system.site')
      ->set('page.front', '/node/' . $front->id())
      ->set('page.403', '/node/' . $closed->id())
      ->set('page.404', '/lost')
      ->save();
    $rare = Term::create(['vid' => 'tags', 'name' => 'Rare']);
    $rare->save();
    $used = Term::create(['vid' => 'tags', 'name' => 'Used']);
    $used->save();
    $index = \Drupal::database();
    foreach ([[$latest, $used], [$about, $used], [$latest, $rare]] as [$node, $term]) {
      $index->insert('taxonomy_index')->fields([
        'nid' => $node->id(),
        'tid' => $term->id(),
        'status' => 1,
        'sticky' => 0,
        'created' => 0,
      ])->execute();
    }

    self::assertSame([
      ['https://gooddeal.example/', 'Home page'],
      ['https://gooddeal.example/node/' . $latest->id(), 'Article'],
      ['https://gooddeal.example/node/' . $about->id(), 'Basic page'],
      ['https://gooddeal.example/taxonomy/term/' . $used->id(), 'Tags'],
    ], $this->proposed());
  }

  /**
   * A content no visitor may see is never proposed.
   */
  public function testProposesNothingClosedToVisitors(): void {
    $this->content('article', 'Public', 1000);
    Role::load(RoleInterface::ANONYMOUS_ID)?->revokePermission('access content')->save();

    self::assertSame([['https://gooddeal.example/', 'Home page']], $this->proposed());
  }

  /**
   * The pages the module proposes, on this site.
   *
   * @return list<array{string, string|null}>
   *   The address of each, and what it shows.
   */
  private function proposed(): array {
    $pages = $this->answers(Request::create(self::SITE . self::PAGE), fn (): array => $this->service('delta_qa.site', DrupalSite::class)->pages());
    return array_map(static fn (PageRequest $page): array => [$page->url, $page->pageType], $pages);
  }

}
