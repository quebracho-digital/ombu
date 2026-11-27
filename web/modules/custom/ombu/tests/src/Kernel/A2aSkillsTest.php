<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Kernel;

use Drupal\commerce_product\Entity\Product;
use Drupal\Core\Session\AccountInterface;
use Drupal\key\Entity\Key;
use Drupal\Tests\commerce\Kernel\CommerceKernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\x402_pay\Facilitators;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Quebracho\X402\A2a;
use Quebracho\X402\EvmExact;
use Quebracho\X402\Facilitator;
use Quebracho\X402\Signer;
use Symfony\Component\HttpFoundation\Request;

/**
 * Ombú over A2A: each seller's service is a skill on the agent card.
 *
 * Ombú adds no protocol code: x402_pay_a2a serves the card and /a2a, and
 * Ombú's ListingSkills service (tagged x402_pay_a2a.skill) announces one
 * skill per service with a listing for sale, and sells that listing through
 * the module's ProductSkill. The price, the seller paid and the delivery are
 * the listing's own, as over HTTP.
 */
#[Group('ombu')]
#[RunTestsInSeparateProcesses]
final class A2aSkillsTest extends CommerceKernelTestBase {

  // Hardhat's public test accounts #2 and #4, never real wallets.
  private const SELLER_KEY = '0x5de4111afa1a4b94908f83103eb1f1706367c2e68ca870fc3fb9a804cdab365a';
  private const BUYER_KEY = '0x47e179ec197488593b187f80a00eb0da91f1b9d0b13f8733639f19c30a34926a';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product', 'commerce_order', 'commerce_cart', 'commerce_number_pattern',
    'state_machine', 'profile', 'entity_reference_revisions', 'comment', 'taxonomy',
    'text', 'filter', 'link', 'key', 'x402_pay', 'x402_pay_a2a', 'ombu', 'file', 'image', 'views', 'user', 'wallet_auth',
    'node', 'ai', 'ai_provider_universal', 'ai_provider_universal_factcheck', 'mcp_server',
  ];

  /**
   * How many settles the facilitator did.
   */
  private int $settles = 0;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_product');
    $this->installEntitySchema('commerce_product_variation');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('x402_pay', ['x402_pay_log', 'x402_pay_claim']);
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['commerce_product', 'comment', 'x402_pay', 'x402_pay_a2a', 'ombu']);
    Role::create(['id' => AccountInterface::ANONYMOUS_ROLE, 'label' => 'Anonymous'])
      ->grantPermission('view commerce_product')
      ->save();
    Key::create([
      'id' => 'seller_ping',
      'label' => 'seller_ping',
      'key_type' => 'authentication',
      'key_provider' => 'config',
      'key_provider_settings' => ['key_value' => self::SELLER_KEY],
    ])->save();
    $facilitator = $this->createMock(Facilitator::class);
    $payer = '0x857b06519E91e3A54538791bDbb0E22373e36b66';
    $facilitator->method('verify')->willReturn(['isValid' => TRUE, 'payer' => $payer]);
    // Counts the settles and answers a settled payment.
    $facilitator->method('settle')->willReturnCallback(function (array $payment, array $req) use ($payer): array {
      ++$this->settles;
      return [
        'success' => TRUE,
        'transaction' => '0x' . str_repeat('ab', 32),
        'network' => $req['network'],
        'payer' => $payer,
      ];
    });
    $facilitators = $this->createMock(Facilitators::class);
    $facilitators->method('for')->willReturn($facilitator);
    $this->container->set('x402_pay.facilitators', $facilitators);
  }

  /**
   * A listing selling a service.
   */
  private function listing(string $service, string $price, bool $retired = FALSE): Product {
    $listing = Product::create([
      'type' => 'listing',
      'title' => ucfirst($service),
      'stores' => [$this->store],
      'field_service' => $service,
      'field_seller_key' => 'seller_ping',
      'field_x402_price' => ['enabled' => 1, 'amount' => $price],
      'field_retired' => $retired,
    ]);
    $listing->save();
    return $listing;
  }

  /**
   * The agent card's skill ids.
   */
  private function skills(): array {
    $response = $this->container->get('http_kernel')->handle(Request::create('/.well-known/agent-card.json'));
    $this->assertSame(200, $response->getStatusCode());
    return array_column(json_decode($response->getContent(), TRUE)['skills'], NULL, 'id');
  }

  /**
   * A message/send with the x402 extension; returns the decoded answer.
   */
  private function send(array $message): array {
    $message += [
      'kind' => 'message',
      'role' => 'user',
      'messageId' => 'm-' . bin2hex(random_bytes(4)),
    ];
    $request = Request::create('/a2a', 'POST', content: json_encode([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'message/send',
      'params' => ['message' => $message],
    ]));
    $request->headers->set('Content-Type', 'application/json');
    $request->headers->set('X-A2A-Extensions', A2a::EXTENSION_V02);
    return json_decode($this->container->get('http_kernel')->handle($request)->getContent(), TRUE);
  }

  /**
   * Asks for a skill with input.
   */
  private function ask(string $skill, array $input = []): array {
    return $this->send(['parts' => [['kind' => 'data', 'data' => ['skill' => $skill, 'input' => $input]]]]);
  }

  /**
   * Pays a task's first offer.
   */
  private function pay(array $task): array {
    $required = $task['status']['message']['metadata'][A2a::REQUIRED];
    $payment = (new EvmExact(new Signer(self::BUYER_KEY)))->pay($required, $required['accepts'][0]);
    return $this->send([
      'taskId' => $task['id'],
      'contextId' => $task['contextId'],
      'parts' => [['kind' => 'text', 'text' => 'paying']],
      'metadata' => [A2a::STATUS => A2a::PAYMENT_SUBMITTED, A2a::PAYLOAD => $payment],
    ]);
  }

  /**
   * Each service with a listing for sale is a skill; a retired one is not.
   */
  public function testEachServiceForSaleIsSkill(): void {
    $this->listing('ping', '0.02');
    $this->listing('sellercheck', '0.005');
    $this->listing('names', '0.01', TRUE);
    $skills = $this->skills();
    $this->assertArrayHasKey('ombu.ping', $skills);
    $this->assertArrayHasKey('ombu.sellercheck', $skills);
    $this->assertArrayNotHasKey('ombu.names', $skills);
    $this->assertNotSame('', $skills['ombu.sellercheck']['description']);
    $this->assertContains('x402', $skills['ombu.sellercheck']['tags']);
  }

  /**
   * The module's own skills stay beside Ombú's.
   */
  public function testTheModulesSkillsStay(): void {
    $this->listing('ping', '0.02');
    $this->assertArrayHasKey('x402.catalog', $this->skills());
  }

  /**
   * The seller check over A2A: the listing's price, its seller, its verdict.
   */
  public function testTheSellerCheckIsSoldOverA2a(): void {
    $target = $this->listing('ping', '0.02');
    $check = $this->listing('sellercheck', '0.005');
    $task = $this->ask('ombu.sellercheck', ['listing' => (string) $target->id(), 'budget' => 0.05])['result'];
    $this->assertSame('input-required', $task['status']['state']);
    $offer = $task['status']['message']['metadata'][A2a::REQUIRED]['accepts'][0];
    $this->assertSame('5000', $offer['amount']);
    $this->assertSame((new Signer(self::SELLER_KEY))->address(), $offer['payTo']);
    $this->assertStringEndsWith('/commerce_product/' . $check->id() . '/full', $task['status']['message']['metadata'][A2a::REQUIRED]['resource']['url']);

    $done = $this->pay($task)['result'];
    $this->assertSame('completed', $done['status']['state']);
    $answer = $done['artifacts'][0]['parts'][0]['data'];
    $this->assertSame('ask_human', $answer['verdict']);
    $this->assertSame(1, $this->settles);
  }

  /**
   * Bad input costs nothing, as over HTTP.
   */
  public function testBadInputCostsNothing(): void {
    $this->listing('sellercheck', '0.005');
    $task = $this->ask('ombu.sellercheck', ['listing' => 'not an id'])['result'];
    $done = $this->pay($task)['result'];
    $this->assertSame('failed', $done['status']['state']);
    $this->assertSame(0, $this->settles);
  }

  /**
   * A service with no listing for sale is not a skill one can ask for.
   */
  public function testServiceWithoutListingIsNotForSale(): void {
    $this->listing('names', '0.01', TRUE);
    $this->assertSame(A2a::INVALID_PARAMS, $this->ask('ombu.names')['error']['code'] ?? NULL);
    $this->assertSame(A2a::INVALID_PARAMS, $this->ask('ombu.nope')['error']['code'] ?? NULL);
  }

  /**
   * A new or retired listing changes the card: its cache knows listings.
   */
  public function testTheCardFollowsTheListings(): void {
    $this->listing('ping', '0.02');
    $response = $this->container->get('http_kernel')->handle(Request::create('/.well-known/agent-card.json'));
    $this->assertContains('commerce_product_list', $response->getCacheableMetadata()->getCacheTags());
  }

  /**
   * Retiring the only listing of a service takes its skill off the card.
   *
   * Two requests in one process, as a long-running worker serves them:
   * nothing kept from the first may survive into the second.
   */
  public function testRetiringTheListingRemovesTheSkill(): void {
    $listing = $this->listing('ping', '0.02');
    $this->assertArrayHasKey('ombu.ping', $this->skills());
    $listing->set('field_retired', TRUE)->save();
    $this->assertArrayNotHasKey('ombu.ping', $this->skills());
    $this->assertSame(A2a::INVALID_PARAMS, $this->ask('ombu.ping')['error']['code'] ?? NULL);
  }

  /**
   * The card is the same for every visitor: it lists published listings.
   */
  public function testTheCardDoesNotDependOnTheVisitor(): void {
    $this->listing('ping', '0.02');
    $response = $this->container->get('http_kernel')->handle(Request::create('/.well-known/agent-card.json'));
    $contexts = $response->getCacheableMetadata()->getCacheContexts();
    $this->assertNotContains('user', $contexts);
    $this->assertNotContains('user.permissions', $contexts);
  }

}
