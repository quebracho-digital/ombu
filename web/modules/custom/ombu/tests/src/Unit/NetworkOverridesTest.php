<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Unit;

use Drupal\ombu\NetworkOverrides;
use Drupal\Tests\UnitTestCase;

/**
 * The same config sells on mainnet in production and on testnet on staging.
 *
 * @group ombu
 */
final class NetworkOverridesTest extends UnitTestCase {

  private const NAMES = [
    'field.field.commerce_product.listing.field_x402_price',
    'field.field.node.article.field_x402_price',
    'field.field.node.article.field_x402_summary',
    'x402_pay.settings',
    'system.site',
  ];

  /**
   * Production reads the config as it is.
   */
  public function testProductionChangesNothing(): void {
    $this->assertSame([], (new NetworkOverrides(FALSE))->loadOverrides(self::NAMES));
  }

  /**
   * The testnet site sells listings and articles on testnet.
   */
  public function testTestnetPutsListingsAndArticlesOnTestnet(): void {
    $o = (new NetworkOverrides(TRUE))->loadOverrides(self::NAMES);
    $this->assertSame('eip155:5042002', $o[self::NAMES[0]]['settings']['network']);
    $this->assertArrayNotHasKey('key_id', $o[self::NAMES[0]]['settings']);
    foreach ([1, 2] as $i) {
      $this->assertSame('eip155:5042002', $o[self::NAMES[$i]]['settings']['network']);
      $this->assertSame('arc_testnet_seller', $o[self::NAMES[$i]]['settings']['key_id']);
      $this->assertSame('', $o[self::NAMES[$i]]['settings']['pay_to']);
    }
    $this->assertSame(['eip155:5042002'], $o['x402_pay.settings']['facilitator']['own_networks']);
    $this->assertArrayNotHasKey('system.site', $o);
  }

  /**
   * Only the config names asked for are overridden.
   */
  public function testOnlyTheNamesAskedForAreOverridden(): void {
    $this->assertSame(['x402_pay.settings'], array_keys((new NetworkOverrides(TRUE))->loadOverrides(['x402_pay.settings'])));
  }

}
