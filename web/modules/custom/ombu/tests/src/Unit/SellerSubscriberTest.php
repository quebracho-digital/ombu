<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Unit;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\key\KeyRepositoryInterface;
use Drupal\ombu\EventSubscriber\SellerSubscriber;
use Drupal\ombu\Sellers;
use Drupal\x402_pay\Event\PriceEvent;
use Drupal\x402_pay\Plugin\Field\FieldType\X402PriceItem;
use Drupal\x402_pay\Signer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Quebracho\X402\Networks;
use Symfony\Component\HttpFoundation\Request;

/**
 * SellerSubscriber: the four model services settle upfront (x402 `upfront`).
 */
#[Group('ombu')]
final class SellerSubscriberTest extends TestCase {

  use ProphecyTrait;

  private SellerSubscriber $subscriber;

  /**
   * The input schema of the services that take a text.
   */
  private const TEXT = ['type' => 'object', 'required' => ['text'], 'properties' => ['text' => ['type' => 'string']]];

  protected function setUp(): void {
    $sellers = $this->prophesize(Sellers::class);
    // address() returns a valid EVM address
    $sellers->address(Argument::any())->willReturn('0x1234567890123456789012345678901234567890');
    $sellers->ready(Argument::any(), Argument::any())->willReturn(TRUE);
    // seller() returns null for these tests (cold wallet path)
    $sellers->seller(Argument::any())->willReturn(NULL);
    $this->subscriber = new SellerSubscriber($sellers->reveal());
    new Settings(['ombu_solana_network' => 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp']);
  }

  /**
   * Creates a PriceEvent with a mocked listing.
   */
  private function createPriceEvent(string $service, bool $published = TRUE): PriceEvent {
    $entity = $this->prophesize(ProductInterface::class);
    $entity->isPublished()->willReturn($published);
    $entity->hasField('field_service')->willReturn(TRUE);
    $entity->get('field_service')->willReturn((object) ['value' => $service]);
    $entity->hasField('field_input_schema')->willReturn(TRUE);
    $entity->get('field_input_schema')->willReturn((object) ['value' => json_encode(self::TEXT)]);
    $entity->get('field_seller_address')->willReturn((object) ['value' => '0x1234567890123456789012345678901234567890']);
    $entity->get('field_seller_key')->willReturn(['value' => 'seller_key']);
    $definition = $this->prophesize(\Drupal\Core\Field\FieldDefinitionInterface::class);
    $definition->getSetting('network')->willReturn('eip155:5042002');
    $price = $this->prophesize(\Drupal\Core\Field\FieldItemListInterface::class);
    $price->getFieldDefinition()->willReturn($definition->reveal());
    $entity->get('field_x402_price')->willReturn($price->reveal());

    $item = $this->prophesize(X402PriceItem::class);
    $item->getSetting('network')->willReturn('ethereum');

    $request = Request::create('/', 'POST', content: json_encode([]));
    $account = $this->prophesize(AccountInterface::class)->reveal();

    return new PriceEvent($entity->reveal(), $item->reveal(), 'default', $request, $account, '0.01', FALSE);
  }

  /**
   * Tests that SLOW services call settleFirst().
   *
   * @param string $service
   *   The service name.
   */
  #[TestWith(['terms'])]
  #[TestWith(['factcheck'])]
  #[TestWith(['aitext'])]
  #[TestWith(['plagiarism'])]
  public function testSlowServicesSettleFirst(string $service): void {
    $event = $this->createPriceEvent($service);

    $this->subscriber->onPrice($event);

    $this->assertTrue($event->settlesFirst(), "Service '$service' should call settleFirst()");
    $this->assertSame(Networks::TIMEOUT, $event->timeout(), "Settled first: the default window");
  }

  /**
   * Tests that non-SLOW services do NOT call settleFirst().
   *
   * @param string $service
   *   The service name.
   */
  #[TestWith(['ping'])]
  #[TestWith(['markdown'])]
  #[TestWith(['names'])]
  #[TestWith(['sellercheck'])]
  public function testFastServicesDoNotSettleFirst(string $service): void {
    $event = $this->createPriceEvent($service);

    $this->subscriber->onPrice($event);

    $this->assertFalse($event->settlesFirst(), "Service '$service' should NOT call settleFirst()");
    $this->assertSame(Networks::TIMEOUT, $event->timeout(), "Fast services keep default timeout");
  }

  /**
   * Our services are announced as called with POST.
   */
  public function testServicesAreCalledWithPost(): void {
    $event = $this->createPriceEvent('terms');

    $this->subscriber->onPrice($event);

    $this->assertSame('POST', $event->method());
  }

  /**
   * The 402 says what the body is: the listing's schema and the example.
   */
  public function testTheInputSchemaAndTheExampleAreAnnounced(): void {
    if (!method_exists(PriceEvent::class, 'setInput')) {
      $this->markTestSkipped('This release of x402_pay takes no input schema.');
    }
    $event = $this->createPriceEvent('aitext');

    $this->subscriber->onPrice($event);

    $this->assertSame(self::TEXT, $event->input());
    // Decoded as objects (74e90ef), so an empty object prints back as {}.
    $this->assertIsObject($event->inputExample());
    $this->assertEquals(json_decode(Sellers::EXAMPLES['aitext']), $event->inputExample());
  }

  /**
   * Every service's example is valid JSON: the try-it form and the 402 use it.
   */
  public function testEveryExampleIsAJsonObject(): void {
    foreach (Sellers::EXAMPLES as $service => $json) {
      $this->assertIsArray(json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR), $service);
    }
  }

  /**
   * Tests that unpublished listings are denied.
   */
  public function testUnpublishedListingIsDenied(): void {
    $event = $this->createPriceEvent('terms', FALSE);

    $this->subscriber->onPrice($event);

    $this->assertTrue($event->isDenied(), 'Unpublished listing should be denied');
  }

  /**
   * Tests that listings without field_service are skipped.
   */
  public function testListingWithoutFieldServiceIsSkipped(): void {
    $entity = $this->prophesize(ProductInterface::class);
    $entity->isPublished()->willReturn(TRUE);
    $entity->hasField('field_service')->willReturn(FALSE);

    $item = $this->prophesize(X402PriceItem::class);
    $item->getSetting('network')->willReturn('ethereum');

    $request = Request::create('/', 'POST', content: json_encode([]));
    $account = $this->prophesize(AccountInterface::class)->reveal();

    $event = new PriceEvent($entity->reveal(), $item->reveal(), 'default', $request, $account, '0.01', FALSE);

    $this->subscriber->onPrice($event);

    $this->assertFalse($event->isDenied(), 'Should not deny');
    $this->assertFalse($event->settlesFirst(), 'Should not settle first');
  }

}