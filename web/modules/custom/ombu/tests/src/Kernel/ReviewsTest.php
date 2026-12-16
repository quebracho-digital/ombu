<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Kernel;

use Drupal\ombu\Rating;
use Drupal\comment\Entity\Comment;
use Drupal\commerce_product\Entity\Product;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Tests\commerce\Kernel\CommerceKernelTestBase;
use Drupal\Core\Url;
use Drupal\user\Entity\User;
use Drupal\x402_pay\Solana;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\RequestInterface;

/**
 * A review counts only with a purchase on chain from the reviewer's wallet.
 */
#[Group('ombu')]
#[RunTestsInSeparateProcesses]
final class ReviewsTest extends CommerceKernelTestBase {

  private const ASSET = '0x3600000000000000000000000000000000000000';
  private const SELLER = '0x263ce7c77aae2bbb7c3d6c45bb0137edf9321cdf';
  private const OTHER = '0x941d7505c14102e0b40c49e3eb0be68230366e8a';
  private const BUYER = '0xcb2d7f50d917fed02b82ef08cefbf9827463b794';
  private const STRANGER = '0x70997970c51812dc3a010c7d01b50e0d17dc79c8';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product', 'commerce_order', 'commerce_cart', 'commerce_number_pattern',
    'state_machine', 'profile', 'entity_reference_revisions', 'comment', 'taxonomy',
    'link', 'text', 'filter', 'options', 'key', 'x402_pay', 'ombu', 'file', 'image', 'wallet_auth',
    'language',
  ];

  /**
   * Receipts the chain knows, by tx hash.
   */
  private static array $chain = [];

  private ProductInterface $listing;

  private User $buyer;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // The chain is this test's, in every container the kernel builds.
    $container->register('http_client', Client::class)->setFactory([self::class, 'chain']);
  }

  /**
   * An HTTP client that answers eth_getTransactionReceipt from self::$chain.
   */
  public static function chain(): Client {
    return new Client([
      'handler' => function (RequestInterface $request) {
        $tx = json_decode((string) $request->getBody(), TRUE)['params'][0];
        return Create::promiseFor(new Response(200, [], json_encode([
          'jsonrpc' => '2.0',
          'id' => 1,
          'result' => self::$chain[$tx] ?? NULL,
        ])));
      },
    ]);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_product');
    $this->installEntitySchema('commerce_product_variation');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installSchema('wallet_auth', ['wallet_auth_wallet']);
    $this->installConfig(['commerce_product', 'comment', 'ombu']);

    $this->listing = Product::create([
      'type' => 'listing',
      'title' => 'Markdown',
      'stores' => [$this->store],
      'field_source' => 'circle',
      'field_accepts' => json_encode([
        [
          'scheme' => 'exact',
          'network' => 'eip155:5042002',
          'asset' => self::ASSET,
          'payTo' => self::SELLER,
          'amount' => '1000',
        ],
      ]),
    ]);
    $this->listing->save();
    $this->buyer = $this->createUser(['post comments', 'skip comment approval', 'view commerce_product']);
    // Reviews are written signed in: the listing is checked as theirs to see.
    $this->setCurrentUser($this->buyer);
    \Drupal::database()->insert('wallet_auth_wallet')->fields([
      'namespace' => 'eip155',
      'address' => self::BUYER,
      'uid' => $this->buyer->id(),
      'created' => time(),
    ])->execute();
  }

  /**
   * Tests that a purchase from the reviewers wallet is accepted and counted.
   */
  public function testPurchaseFromTheReviewersWalletIsAcceptedAndCounted(): void {
    $tx = $this->paid(self::BUYER, self::SELLER);
    $review = $this->review($tx, 4);
    $this->assertCount(0, $review->validate());
    $review->save();
    $this->assertSame(self::BUYER, $review->get('field_wallet')->value);
    $this->assertSame(['average' => 4.0, 'count' => 1], Rating::of($this->listing));
    $this->assertSame("https://testnet.arcscan.app/tx/$tx", $this->container->get('ombu.review_verifier')->explorerUrl($this->listing, $tx));
  }

  /**
   * Tests that a solana purchase is checked on solana.
   */
  public function testSolanaPurchaseIsCheckedOnSolana(): void {
    // cspell:disable
    [
      $devnet,
      $usdc,
      $seller,
      $buyer,
    ] = ['solana:EtWTRABZaYq6iMfeYKouRu166VU2xqa1', '4zMMC9srt5Ri5X14GAgXhaHii3GnPAEERYPJgZJDncDU', '6PJNCqXycHy7qsPPsz1wj9REkZxnJQFutEgfKqyZpuGU', 'E89CVpe2pUDYGDk1EzK4oYrubi419Vb5WAEfxuAuTqCL'];
    $tx = '5VERv8NMvzbJMEkV8xnrLkEaWRtSz9CosKDYjCJjBRnbJLgp8uirBgmQpjKhoR4tjF3ZpRzrFmBV6UjKdiSZkQUW';
    // cspell:enable
    $this->listing->set('field_accepts', json_encode([
      ['scheme' => 'exact', 'network' => $devnet, 'asset' => $usdc, 'payTo' => $seller, 'amount' => '1000'],
    ]))->save();
    \Drupal::database()->insert('wallet_auth_wallet')->fields([
      'namespace' => 'solana',
      'address' => $buyer,
      'uid' => $this->buyer->id(),
      'created' => time(),
    ])->execute();
    // getTransaction, jsonParsed: the buyer's TransferChecked into the
    // seller's USDC account.
    self::$chain[$tx] = [
      'meta' => ['err' => NULL],
      'transaction' => [
        'message' => [
          'instructions' => [
      ['program' => 'spl-memo', 'parsed' => 'a nonce'],
      [
        'program' => 'spl-token',
        'parsed' => [
          'type' => 'transferChecked',
          'info' => [
            'authority' => $buyer,
            'destination' => Solana::ata($seller, $usdc),
            'mint' => $usdc,
            'source' => Solana::ata($buyer, $usdc),
            'tokenAmount' => ['amount' => '1000', 'decimals' => 6],
          ],
        ],
      ],
          ],
        ],
      ],
    ];

    $review = $this->review($tx, 5);
    $this->assertCount(0, $review->validate());
    $review->save();
    // Base58 keeps its case: the signature and the wallet as they were.
    $this->assertSame([$tx, $buyer], [$review->get('field_tx_hash')->value, $review->get('field_wallet')->value]);
    $this->assertSame("https://explorer.solana.com/tx/$tx?cluster=devnet", $this->container->get('ombu.review_verifier')->explorerUrl($this->listing, $tx));
    // A signature the chain does not know.
    $this->assertRefused(strrev($tx), 'No such transaction on Solana devnet');
  }

  /**
   * Tests that a purchase is judged by the wallet and the price of its day.
   *
   * The listing keeps what it offered before each change: a purchase paid
   * to the wallet of then, at the price of then, still backs a review, and
   * one that mixes the days does not. The old wallet no longer sells it.
   */
  public function testPurchaseIsJudgedByTheWalletAndThePriceOfItsDay(): void {
    $then = time() - 1000;
    $later = time() + 1000;
    $seller = $this->seller();
    $verifier = $this->container->get('ombu.review_verifier');
    $this->assertTrue($verifier->sells($this->listing, (int) $seller->id()));
    $old = $this->paid(self::BUYER, self::SELLER, time: $then);

    // Saved with nothing changed: no history.
    $this->listing->save();
    $this->assertTrue($this->listing->get('field_past_accepts')->isEmpty());
    // Another wallet and another price.
    $offer = json_decode($this->listing->get('field_accepts')->value, TRUE);
    $offer[0]['payTo'] = self::OTHER;
    $offer[0]['amount'] = '5000';
    $this->listing->set('field_accepts', json_encode($offer))->save();
    $past = json_decode((string) $this->listing->get('field_past_accepts')->value, TRUE);
    $this->assertCount(1, $past);
    $this->assertSame([strtolower(self::SELLER), '1000'], [$past[0]['payTo'], $past[0]['amount']]);
    $this->assertFalse($verifier->sells($this->listing, (int) $seller->id()), 'The old wallet no longer manages the listing.');

    $this->assertCount(0, $this->review($old, 5)->validate(), 'The wallet and the price of then.');
    $this->assertCount(0, $this->review($this->paid(self::BUYER, self::OTHER, amount: 5000, time: $later), 4)->validate(), 'The wallet and the price of now.');
    $why = 'pays no USDC from your wallets to this listing';
    $this->assertRefused($this->paid(self::BUYER, self::OTHER, amount: 1000, time: $later), $why);
    $this->assertRefused($this->paid(self::BUYER, self::SELLER, amount: 5000, time: $later), $why);
    $this->assertRefused($this->paid(self::BUYER, self::OTHER, amount: 5000, time: $then), $why);
    $this->assertRefused($this->paid(self::BUYER, self::SELLER), $why);
  }

  /**
   * Tests that a purchase that backs a review backs no other, on any listing.
   */
  public function testPurchaseThatBacksReviewBacksNoneOnAnotherListing(): void {
    $twin = $this->listing->createDuplicate();
    $twin->save();
    $tx = $this->paid(self::BUYER, self::SELLER);
    $on = fn(Product $listing) => Comment::create([
      'comment_type' => 'review',
      'entity_type' => 'commerce_product',
      'entity_id' => $listing->id(),
      'field_name' => 'field_reviews',
      'uid' => $this->buyer->id(),
      'comment_body' => 'Clean markdown.',
      'field_rating' => 5,
      'field_tx_hash' => $tx,
    ]);
    $this->assertCount(0, $on($twin)->validate(), 'It pays the same wallet and price: it could back either.');
    $on($this->listing)->save();
    $messages = implode(' | ', array_map(fn($v) => (string) $v->getMessage(), iterator_to_array($on($twin)->validate())));
    $this->assertStringContainsString('already backs a review', $messages);
    // Written with other capitals, it is the same purchase.
    $tx = '0x' . strtoupper(substr($tx, 2));
    $messages = implode(' | ', array_map(fn($v) => (string) $v->getMessage(), iterator_to_array($on($twin)->validate())));
    $this->assertStringContainsString('already backs a review', $messages);
  }

  /**
   * Tests that a payment to another wallet is refused.
   */
  public function testPaymentToAnotherWalletIsRefused(): void {
    $this->assertRefused($this->paid(self::BUYER, self::OTHER), 'pays no USDC from your wallets to this listing');
  }

  /**
   * Tests that someone elses purchase is refused.
   */
  public function testSomeoneElsesPurchaseIsRefused(): void {
    $this->assertRefused($this->paid(self::STRANGER, self::SELLER), 'pays no USDC from your wallets to this listing');
  }

  /**
   * Tests that a saved review is not editable even by an admin.
   */
  public function testSavedReviewIsNotEditableEvenByAnAdmin(): void {
    $review = $this->review($this->paid(self::BUYER, self::SELLER), 4);
    $this->assertTrue($review->get('comment_body')->access('edit', $this->buyer));
    $review->save();
    $admin = $this->createUser([], NULL, TRUE);
    foreach (['comment_body', 'field_rating', 'field_tx_hash'] as $field) {
      $this->assertFalse($review->get($field)->access('edit', $admin), $field);
    }
    $this->assertTrue($review->get('status')->access('edit', $admin));
  }

  /**
   * Tests that less than the price is refused.
   */
  public function testLessThanThePriceIsRefused(): void {
    $this->assertRefused($this->paid(self::BUYER, self::SELLER, amount: 1), 'less than its price');
  }

  /**
   * Tests that a failed or unknown transaction is refused.
   */
  public function testFailedOrUnknownTransactionIsRefused(): void {
    $failed = $this->paid(self::BUYER, self::SELLER, status: '0x0');
    $this->assertRefused($failed, 'failed on chain');
    $this->assertRefused('0x' . str_repeat('ab', 32), 'No such transaction');
    $this->assertRefused('', 'needs a purchase');
  }

  /**
   * Tests that one purchase backs one review.
   */
  public function testOnePurchaseBacksOneReview(): void {
    $tx = $this->paid(self::BUYER, self::SELLER);
    $this->review($tx, 5)->save();
    $this->assertRefused($tx, 'already backs a review');
  }

  /**
   * Tests that a review saved without the check is not counted.
   */
  public function testReviewSavedWithoutTheCheckIsNotCounted(): void {
    $this->review($this->paid(self::BUYER, self::SELLER), 5)->save();
    // Programmatic saves skip validation: the wallet stays empty and the
    // review is kept, but the average ignores it.
    $this->review($this->paid(self::BUYER, self::OTHER), 1)->save();
    $this->assertSame(['average' => 5.0, 'count' => 1], Rating::of($this->listing));
  }

  /**
   * Tests that the seller edits only their fields of their listing.
   */
  public function testTheSellerEditsOnlyTheirFieldsOfTheirListing(): void {
    $seller = $this->seller();
    $this->assertTrue($this->listing->access('update', $seller));
    $this->assertFalse($this->listing->access('update', $this->createUser(['view commerce_product'])));
    foreach (['images', 'field_videos', 'field_files', 'field_seller_note', 'body'] as $field) {
      $this->assertTrue($this->listing->get($field)->access('edit', $seller), $field);
    }
    foreach (['title', 'field_pay_to', 'field_accepts', 'status'] as $field) {
      $this->assertFalse($this->listing->get($field)->access('edit', $seller), $field);
    }
  }

  /**
   * The seller's description outlives the catalogue sync.
   *
   * Before a claim the sync still writes it.
   */
  public function testTheCatalogueSyncKeepsTheSellersDescription(): void {
    // Unclaimed: the sync (anonymous, as on cron) updates it.
    $this->setCurrentUser(User::getAnonymousUser());
    $this->listing->set('body', ['value' => 'From the catalogue', 'format' => 'plain_text'])->save();
    $this->assertSame('From the catalogue', Product::load($this->listing->id())->get('body')->value);

    $seller = $this->seller();
    $this->setCurrentUser($seller);
    Product::load($this->listing->id())->set('body', ['value' => 'Mine', 'format' => 'plain_text'])->save();
    $this->assertSame('Mine', Product::load($this->listing->id())->get('body')->value);

    // The next sync brings the catalogue's text and saves: the seller's stays.
    $this->setCurrentUser(User::getAnonymousUser());
    Product::load($this->listing->id())->set('body', ['value' => 'From the catalogue, again', 'format' => 'plain_text'])
      ->set('title', 'Markdown v2')->save();
    $listing = Product::load($this->listing->id());
    $this->assertSame('Mine', $listing->get('body')->value);
    $this->assertSame('Markdown v2', $listing->label());
  }

  /**
   * A seller reaches the form from the listing's page, and only theirs.
   */
  public function testTheSellerSeesEditOnTheirListingOnly(): void {
    $seller = $this->seller();
    $other = Product::create([
      'type' => 'listing',
      'title' => 'Someone else',
      'stores' => [$this->store],
      'field_source' => 'circle',
      'field_accepts' => json_encode([
        [
          'scheme' => 'exact',
          'network' => 'eip155:5042002',
          'asset' => self::ASSET,
          'payTo' => '0x' . str_repeat('1', 40),
          'amount' => '1000',
        ],
      ]),
    ]);
    $other->save();
    $edit = fn(Product $p) => Url::fromRoute('entity.commerce_product.edit_form', ['commerce_product' => $p->id()]);
    $this->assertTrue($edit($this->listing)->access($seller));
    $this->assertFalse($edit($other)->access($seller));
    $this->assertFalse($other->get('body')->access('edit', $seller) && $other->access('update', $seller));
  }

  /**
   * Tests that the seller finds their listing by the wallet of any chain.
   */
  public function testTheSellerFindsTheirListingByTheWalletOfAnyChain(): void {
    // cspell:disable-next-line
    $solana = '6PJNCqXycHy7qsPPsz1wj9REkZxnJQFutEgfKqyZpuGU';
    $accepts = json_decode($this->listing->get('field_accepts')->value, TRUE);
    $accepts[] = [
      'scheme' => 'exact',
      'network' => 'solana:EtWTRABZaYq6iMfeYKouRu166VU2xqa1',
      'asset' => 'x',
      'payTo' => $solana,
      'amount' => '1000',
    ];
    $this->listing->set('field_accepts', json_encode($accepts))->save();
    $verifier = $this->container->get('ombu.review_verifier');
    foreach ([$solana => [(int) $this->listing->id()], strtolower($solana) => []] as $wallet => $expected) {
      $seller = $this->createUser();
      \Drupal::database()->insert('wallet_auth_wallet')->fields([
        'namespace' => 'solana',
        'address' => $wallet,
        'uid' => $seller->id(),
        'created' => time(),
      ])->execute();
      // Base58 is exact: another case is someone else.
      $this->assertSame($expected, $verifier->listingsOf((int) $seller->id()), $wallet);
      // The table's key ignores case: one of the two at a time.
      \Drupal::database()->delete('wallet_auth_wallet')->condition('uid', $seller->id())->execute();
    }
  }

  /**
   * Tests that in a translation the seller also words title and description.
   */
  public function testInTranslationTheSellerAlsoWordsTitleAndDescription(): void {
    $seller = $this->seller();
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('es')->save();
    $this->container->get('language_manager')->reset();
    $translation = Product::load($this->listing->id())->addTranslation('es', ['title' => 'Markdown']);
    foreach (['title', 'body', 'field_seller_note'] as $field) {
      $this->assertTrue($translation->get($field)->access('edit', $seller), $field);
    }
    foreach (['field_pay_to', 'field_accepts', 'status'] as $field) {
      $this->assertFalse($translation->get($field)->access('edit', $seller), $field);
    }
    // The original title stays as the catalogue sync writes it.
    $this->assertFalse($this->listing->get('title')->access('edit', $seller));
  }

  /**
   * Tests that only the seller replies and a reply is not counted.
   */
  public function testOnlyTheSellerRepliesAndReplyIsNotCounted(): void {
    $review = $this->review($this->paid(self::BUYER, self::SELLER), 2);
    $review->save();
    $reply = fn($uid) => Comment::create([
      'comment_type' => 'review',
      'entity_type' => 'commerce_product',
      'entity_id' => $this->listing->id(),
      'field_name' => 'field_reviews',
      'pid' => $review->id(),
      'uid' => $uid,
      'comment_body' => 'Fixed in the new version: try again.',
    ]);
    $messages = array_map(fn($v) => (string) $v->getMessage(), iterator_to_array($reply($this->buyer->id())->validate()));
    $this->assertContains('Only the listing\'s seller replies to reviews; to review it, buy it.', $messages);

    $seller = $this->seller();
    $this->setCurrentUser($seller);
    $answer = $reply($seller->id());
    $this->assertCount(0, $answer->validate());
    $answer->save();
    $this->assertSame('seller', $answer->get('field_reviewer_kind')->value);
    $this->assertSame(['average' => 2.0, 'count' => 1], Rating::of($this->listing));
  }

  /**
   * The account that signs in with the wallet the listing pays.
   */
  private function seller(): User {
    $seller = $this->createUser(['post comments', 'skip comment approval', 'view commerce_product']);
    \Drupal::database()->insert('wallet_auth_wallet')->fields([
      'namespace' => 'eip155',
      'address' => self::SELLER,
      'uid' => $seller->id(),
      'created' => time(),
    ])->execute();
    return $seller;
  }

  /**
   * A transaction with one USDC Transfer, known to the chain.
   */
  private function paid(string $from, string $to, string $status = '0x1', int $amount = 1000, ?int $time = NULL): string {
    $tx = '0x' . bin2hex(random_bytes(32));
    // Its block and the block's time, when the test gives one.
    $block = '0x' . bin2hex(random_bytes(4));
    if ($time) {
      self::$chain[$block] = ['timestamp' => '0x' . dechex($time)];
    }
    $topic = fn(string $address) => '0x' . str_repeat('0', 24) . substr($address, 2);
    self::$chain[$tx] = [
      'blockNumber' => $block,
      'status' => $status,
      'logs' => [[
        'address' => self::ASSET,
        'topics' => ['0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef', $topic($from), $topic($to)],
        'data' => '0x' . str_pad(dechex($amount), 64, '0', STR_PAD_LEFT),
      ],
      ],
    ];
    return $tx;
  }

  /**
   * An unsaved review of the listing by the buyer.
   */
  private function review(string $tx, int $rating): Comment {
    return Comment::create([
      'comment_type' => 'review',
      'entity_type' => 'commerce_product',
      'entity_id' => $this->listing->id(),
      'field_name' => 'field_reviews',
      'uid' => $this->buyer->id(),
      'comment_body' => 'Clean markdown.',
      'field_rating' => $rating,
      'field_tx_hash' => $tx,
    ]);
  }

  /**
   * Assert refused.
   */
  private function assertRefused(string $tx, string $why): void {
    $messages = array_map(fn($v) => $v->getPropertyPath() . ': ' . $v->getMessage(), iterator_to_array($this->review($tx, 1)->validate()));
    $this->assertNotEmpty(array_filter($messages, fn($m) => str_contains($m, $why)), implode(' | ', $messages));
  }

}
