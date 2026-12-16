<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Kernel;

use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;

/**
 * Belgrade's operations keep their first link: Edit, on My listings.
 *
 * Belgrade's preprocess moves the first link of a dropbutton into a
 * `button` variable that only its missing template would print, so a seller
 * who claimed a listing saw Translate, Delete and View, never Edit.
 *
 * @group ombu
 */
final class DropbuttonTest extends KernelTestBase {

  /**
   * Belgrade's own settings lack a schema for two keys (contrib, not ours).
   *
   * @var bool
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product', 'commerce_order', 'commerce_cart', 'commerce_number_pattern',
    'state_machine', 'profile', 'entity_reference_revisions', 'comment', 'taxonomy',
    'text', 'filter', 'link', 'key', 'x402_pay', 'ombu', 'file', 'image', 'views', 'user', 'wallet_auth',
    'node', 'mcp_server', 'system', 'commerce', 'commerce_price', 'commerce_store', 'address', 'options', 'datetime',
  ];

  /**
   * Every operation is printed, the first one too.
   */
  public function testTheFirstOperationIsPrinted(): void {
    foreach (['user', 'commerce_store', 'commerce_product', 'commerce_product_variation', 'node'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->container->get('theme_installer')->install(['belgrade']);
    $this->config('system.theme')->set('default', 'belgrade')->save();
    $this->container->get('theme.manager')->resetActiveTheme();

    $build = [
      '#type' => 'operations',
      '#links' => [
        'edit' => ['title' => 'Edit', 'url' => Url::fromRoute('<front>', [], ['query' => ['op' => 'edit']])],
        'delete' => ['title' => 'Delete', 'url' => Url::fromRoute('<front>', [], ['query' => ['op' => 'delete']])],
      ],
    ];
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $this->assertStringContainsString('op=edit', $html);
    $this->assertStringContainsString('op=delete', $html);
  }

}
