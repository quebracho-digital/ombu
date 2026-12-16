<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Kernel;

use Drupal\commerce_product\Entity\ProductType;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\Tests\commerce\Kernel\CommerceKernelTestBase;

/**
 * One config, two sites: mainnet in production, testnet where OMBU_TESTNET is.
 */
#[Group('ombu')]
#[RunTestsInSeparateProcesses]
final class NetworkTest extends CommerceKernelTestBase {

  private const COLD = '0x5b6A5611A91305f6b468491467b1244521fe73Bb';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product', 'commerce_order', 'commerce_cart', 'commerce_number_pattern',
    'state_machine', 'profile', 'entity_reference_revisions', 'comment', 'taxonomy',
    'link', 'text', 'filter', 'options', 'key', 'x402_pay', 'ombu', 'file', 'image', 'views',
    'search_api', 'search_api_db', 'facets', 'better_exposed_filters', 'facets_exposed_filters',
    'language', 'mcp_server', 'node', 'datetime', 'path', 'path_alias',
    'contact', 'contact_storage', 'dblog', 'user', 'system', 'wallet_auth',
    'ai', 'ai_provider_universal', 'ai_provider_universal_factcheck',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('contact_message');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('commerce_product');
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installSchema('x402_pay', ['x402_pay_log']);
    $this->installSchema('dblog', ['watchdog']);
    $this->installConfig(['node', 'filter', 'x402_pay']);
    if (!ProductType::load('listing')) {
      ProductType::create(['id' => 'listing', 'label' => 'Listing'])->save();
    }
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    // The config as config/sync has it: mainnet, paid to the cold wallet.
    $mainnet = [
      'enabled' => TRUE,
      'amount' => '0.01',
      'network' => 'eip155:5042',
      'key_id' => '',
      'pay_to' => self::COLD,
    ];
    $this->field('commerce_product', 'listing', 'field_x402_price', $mainnet);
    $this->field('node', 'article', 'field_x402_price', $mainnet);
    $this->field('node', 'article', 'field_x402_summary', ['view_mode' => 'teaser', 'canonical' => FALSE] + $mainnet);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    putenv('OMBU_TESTNET');
    parent::tearDown();
  }

  /**
   * Without OMBU_TESTNET, listings and articles sell on mainnet.
   */
  public function testProductionSellsOnMainnetToTheColdWallet(): void {
    $fields = [
      ['commerce_product', 'listing', 'field_x402_price'],
      ['node', 'article', 'field_x402_price'],
      ['node', 'article', 'field_x402_summary'],
    ];
    foreach ($fields as [$type, $bundle, $name]) {
      $settings = FieldConfig::loadByName($type, $bundle, $name)->getSettings();
      $this->assertSame('eip155:5042', $settings['network'], $name);
      $this->assertSame(self::COLD, $settings['pay_to'], $name);
    }
  }

  /**
   * With OMBU_TESTNET, the same config sells on testnet, paid by its key.
   */
  public function testTestnetSiteSellsOnTestnetWithoutChangingTheStoredConfig(): void {
    putenv('OMBU_TESTNET=1');
    $this->container->get('config.factory')->reset();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();
    $this->assertSame('eip155:5042002', FieldConfig::loadByName('commerce_product', 'listing', 'field_x402_price')->getSetting('network'));
    foreach (['field_x402_price', 'field_x402_summary'] as $name) {
      $settings = FieldConfig::loadByName('node', 'article', $name)->getSettings();
      $this->assertSame('eip155:5042002', $settings['network'], $name);
      $this->assertSame('arc_testnet_seller', $settings['key_id'], $name);
      $this->assertSame('', $settings['pay_to'], $name);
    }
    $this->assertSame(['eip155:5042002'], $this->container->get('config.factory')->get('x402_pay.settings')->get('facilitator.own_networks'));
    // What is stored stays production's: the override is not saved.
    $stored = $this->container->get('config.factory')->getEditable('field.field.node.article.field_x402_price');
    $this->assertSame('eip155:5042', $stored->get('settings.network'));
    $this->assertSame(self::COLD, $stored->get('settings.pay_to'));
  }

  /**
   * The dashboard counts only the sales on the network the site charges.
   */
  public function testTheDashboardCountsOnlyTheSitesNetwork(): void {
    $now = $this->container->get('datetime.time')->getCurrentTime();
    foreach (['eip155:5042' => 2, 'eip155:5042002' => 3] as $network => $rows) {
      for ($i = 0; $i < $rows; $i++) {
        $this->sale($now - 60, 'settled', $network);
      }
    }
    $this->sale($now - 60, 'failed', 'eip155:5042002');
    $this->assertSame('2', $this->fact('sales.settled_24h'));
    $this->assertSame('0', $this->fact('sales.refused_24h'));
    putenv('OMBU_TESTNET=1');
    $this->container->get('config.factory')->reset();
    $this->container->get('entity_field.manager')->clearCachedFieldDefinitions();
    $this->assertSame('3', $this->fact('sales.settled_24h'));
    $this->assertSame('1', $this->fact('sales.refused_24h'));
  }

  /**
   * Creates a field of the x402 price type with these settings.
   *
   * @param string $type
   *   The entity type.
   * @param string $bundle
   *   The bundle.
   * @param string $name
   *   The field name.
   * @param array<string, mixed> $settings
   *   The settings.
   */
  private function field(string $type, string $bundle, string $name, array $settings): void {
    if (!FieldStorageConfig::loadByName($type, $name)) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => $type, 'type' => 'x402_price'])->save();
    }
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $type,
      'bundle' => $bundle,
      'label' => $name,
      'settings' => $settings,
    ])->save();
  }

  /**
   * Adds a row to x402_pay's log.
   */
  private function sale(int $created, string $status, string $network): void {
    $this->container->get('database')->insert('x402_pay_log')->fields([
      'created' => $created,
      'resource' => 'https://example.com/x402/resource',
      'network' => $network,
      'amount' => '5000',
      'pay_to' => self::COLD,
      'payer' => self::COLD,
      'status' => $status,
      'handler_status' => 200,
      'transaction' => '0x' . str_repeat('a', 64),
    ])->execute();
  }

  /**
   * The value of one dashboard fact, "block.key".
   */
  private function fact(string $id): string {
    foreach ($this->container->get('ombu.dashboard')->blocks() as $block) {
      foreach ($block['facts'] ?? [] as $fact) {
        if ($block['id'] . '.' . $fact['key'] === $id) {
          return (string) $fact['value'];
        }
      }
    }
    throw new \LogicException("No fact $id.");
  }

}
