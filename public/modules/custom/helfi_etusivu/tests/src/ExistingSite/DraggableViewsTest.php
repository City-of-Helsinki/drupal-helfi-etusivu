<?php

declare(strict_types=1);

namespace Drupal\Tests\helfi_etusivu\ExistingSite;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\Tests\helfi_api_base\Functional\ExistingSiteTestBase;

/**
 * Test the draggable views customizations.
 *
 * @group helfi_etusivu
 */
class DraggableViewsTest extends ExistingSiteTestBase {

  /**
   * The test nodes.
   *
   * @var \Drupal\node\NodeInterface[]
   */
  private array $nodes = [];

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->nodes = [
      'first' => $this->createNews('First test news'),
      'second' => $this->createNews('Second one for the tests'),
    ];

    $weight = -1000;
    foreach ($this->nodes as $node) {
      foreach (['fi', 'en'] as $langcode) {
        \Drupal::database()->insert('draggableviews_structure')
          ->fields([
            'view_name' => 'ordered_news_list',
            'view_display' => 'ordered_news',
            'args' => '[]',
            'entity_id' => $node->id(),
            'weight' => $weight,
            'parent' => 0,
            'langcode' => $langcode,
          ])
          ->execute();
      }
      $weight++;
    }

    $this->drupalLogin($this->createUser(admin: TRUE));
  }

  /**
   * {@inheritDoc}
   */
  public function teardown(): void {
    \Drupal::database()->delete('draggableviews_structure')
      ->condition('view_name', 'ordered_news_list')
      ->condition('entity_id', array_map(static fn (NodeInterface $node) => $node->id(), $this->nodes), 'IN')
      ->execute();
    parent::tearDown();
  }

  /**
   * Test save order per language.
   */
  public function testSaveOrderPerLanguage(): void {
    $this->changePage();
    $expected = ['First test news', 'Second one for the tests'];

    // No "en" node on "fi" page.
    $this->assertSession()->pageTextNotContains('First test news en');

    $titles = array_map(
      static fn ($cell) => trim($cell->getText()),
      $this->getSession()->getPage()->findAll('css', 'td.views-field-title'),
    );
    $this->assertTrue(array_all($expected, fn ($title) => in_array($title, $titles)), 'Assert that all the expected titles exist.');

    // Find the positions on table and compare to expected positions.
    $positions = array_map(static fn (string $title) => array_search($title, $titles, TRUE), $expected);
    $sorted = $positions;
    sort($sorted);
    $this->assertSame($sorted, $positions, 'The titles are in the expected order.');

    $this->setRowWeight('First test news', -999);
    $this->setRowWeight('Second one for the tests', -1000);
    $this->getSession()->getPage()->pressButton('Tallenna järjestys');

    $this->changePage();

    $titles = array_map(
      static fn ($cell) => trim($cell->getText()),
      $this->getSession()->getPage()->findAll('css', 'td.views-field-title'),
    );

    // Reversed the original expected array.
    $positions = array_map(static fn (string $title) => array_search($title, $titles, TRUE), array_reverse($expected));
    $sorted = $positions;
    sort($sorted);
    $this->assertSame($sorted, $positions, 'The order should have changed.');

    $this->changePage('en');
    $expected = ['First test news en', 'Second one for the tests en'];

    $this->assertSession()->pageTextNotContains('First test news' . "\n");

    $titles = array_map(
      static fn ($cell) => trim($cell->getText()),
      $this->getSession()->getPage()->findAll('css', 'td.views-field-title'),
    );
    $this->assertTrue(array_all($expected, fn ($title) => in_array($title, $titles)), 'Assert that en page titles are still in original order.');
  }

  /**
   * Change the page.
   *
   * @param string $langcode
   *   The langcode.
   */
  private function changePage(string $langcode = 'fi') {
    $this->drupalGet(Url::fromRoute('view.ordered_news_list.ordered_news', options: [
      'language' => \Drupal::languageManager()->getLanguage($langcode),
    ]));
  }

  /**
   * Create the news node and translation.
   *
   * @param string $title
   *   The title.
   *
   * @return \Drupal\node\NodeInterface
   *   The node.
   */
  private function createNews(string $title): NodeInterface {
    $node = $this->createNode([
      'type' => 'news_item',
      'title' => $title,
      'langcode' => 'fi',
      'status' => 1,
      'promote' => 1,
    ]);
    $node->addTranslation('en', [
      'title' => "$title en",
      'status' => 1,
      'promote' => 1,
    ])->save();

    return $node;
  }

  /**
   * Update the view item weight.
   *
   * @param string $title
   *   The title of the item.
   * @param int $weight
   *   The weight.
   */
  private function setRowWeight(string $title, int $weight): void {
    $row = $this->assertSession()->elementExists('xpath', sprintf(
      '//tr[td[contains(@class, "views-field-title") and normalize-space() = "%s"]]',
      $title,
    ));
    $row->find('css', 'input.draggableviews-weight')->setValue((string) $weight);
  }

}
