<?php

declare(strict_types=1);

namespace Drupal\ombu;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryOverrideInterface;
use Drupal\Core\Config\StorageInterface;

/**
 * Puts a testnet site on Arc testnet, with the same config as production.
 *
 * Config/sync says mainnet (`eip155:5042`), paid to the cold wallet. A site
 * started with OMBU_TESTNET (staging) reads the same config with every sale
 * on Arc testnet, paid by the testnet seller key. Nothing is set by hand in
 * settings.php, so both sites cannot drift apart again.
 */
final class NetworkOverrides implements ConfigFactoryOverrideInterface {

  public const TESTNET = 'eip155:5042002';

  /**
   * The fields that sell on the site's network, besides each listing's key.
   */
  private const FIELDS = [
    'field.field.commerce_product.listing.field_x402_price' => [],
    'field.field.node.article.field_x402_price' => ['key_id' => 'arc_testnet_seller', 'pay_to' => ''],
    'field.field.node.article.field_x402_summary' => ['key_id' => 'arc_testnet_seller', 'pay_to' => ''],
  ];

  /**
   * Builds the overrides.
   *
   * @param bool|null $testnet
   *   Whether this is a testnet site; NULL reads OMBU_TESTNET.
   */
  public function __construct(private readonly ?bool $testnet = NULL) {}

  /**
   * {@inheritdoc}
   */
  public function loadOverrides($names): array {
    $testnet = $this->testnet ?? filter_var(getenv('OMBU_TESTNET'), FILTER_VALIDATE_BOOLEAN);
    if (!$testnet) {
      return [];
    }
    $overrides = [];
    foreach ($names as $name) {
      if (isset(self::FIELDS[$name])) {
        $overrides[$name] = ['settings' => ['network' => self::TESTNET] + self::FIELDS[$name]];
      }
    }
    if (in_array('x402_pay.settings', $names, TRUE)) {
      $overrides['x402_pay.settings'] = ['facilitator' => ['own_networks' => [self::TESTNET]]];
    }
    return $overrides;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheSuffix(): string {
    return 'ombu_network';
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheableMetadata($name): CacheableMetadata {
    return new CacheableMetadata();
  }

  /**
   * {@inheritdoc}
   */
  public function createConfigObject($name, $collection = StorageInterface::DEFAULT_COLLECTION) {
    return NULL;
  }

}
