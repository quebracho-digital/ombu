<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Kernel;

use Drupal\commerce_product\Entity\Product;
use Drupal\Core\Session\AccountInterface;
use Drupal\ombu\ClaimCheck;
use Drupal\Tests\commerce\Kernel\CommerceKernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests ClaimCheck::canClaim() and its lazy builders.
 */
#[Group('ombu')]
#[RunTestsInSeparateProcesses]
final class ClaimCheckTest extends CommerceKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product', 'commerce_order', 'commerce_cart', 'commerce_number_pattern',
    'state_machine', 'profile', 'entity_reference_revisions', 'comment', 'taxonomy',
    'link', 'text', 'filter', 'options', 'key', 'x402_pay', 'ombu', 'file', 'image', 'wallet_auth',
    'views', 'search_api', 'search_api_db', 'facets', 'better_exposed_filters', 'facets_exposed_filters', 'language', 'mcp_server',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_product');
    $this->installEntitySchema('commerce_product_variation');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('search_api_task');
    $this->installSchema('wallet_auth', ['wallet_auth_wallet']);
    $this->installSchema('search_api', ['search_api_item']);
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['commerce_product', 'comment', 'search_api', 'ombu']);
    \Drupal::moduleHandler()->loadInclude('ombu', 'install');
    _ombu_config('optional', ['search_api.server.market_db', 'search_api.index.listings', 'views.view.market']);
    \Drupal::service('router.builder')->rebuild();
    Role::create(['id' => AccountInterface::ANONYMOUS_ROLE, 'label' => 'Anonymous'])
      ->grantPermission('view commerce_product')
      ->save();
  }

  /**
   * Creates a test listing with given accepts.
   */
  private function createListing(array $accepts, string $source = 'circle', bool $published = TRUE): Product {
    $listing = Product::create([
      'type' => 'listing',
      'title' => 'Test Listing',
      'stores' => [$this->store],
      'field_source' => $source,
      'field_accepts' => json_encode($accepts),
    ]);
    if (!$published) {
      $listing->setUnpublished();
    }
    $listing->save();
    return $listing;
  }

  /**
   * Creates a user with optional wallet.
   */
  private function createUserWithWallet(?string $address = NULL, string $namespace = 'eip155'): User {
    $user = $this->createUser();
    if ($address) {
      \Drupal::database()->insert('wallet_auth_wallet')->fields([
        'namespace' => $namespace,
        'address' => $address,
        'uid' => $user->id(),
        'created' => time(),
      ])->execute();
    }
    return $user;
  }

  /**
   * Tests canClaim returns TRUE when all conditions are met (EVM).
   *
   * The user does NOT have the wallet linked yet - that's the point of
   * the claim button: they click it to link the wallet the listing pays to.
   */
  public function testCanClaimTrueEvm(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    // User does NOT have the wallet linked - that's why they can claim.
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertTrue($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests canClaim returns TRUE when all conditions are met (Solana).
   *
   * The user does NOT have the wallet linked yet - that's the point of
   * the claim button: they click it to link the wallet the listing pays to.
   */
  public function testCanClaimTrueSolana(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp',
        'asset' => 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v',
        'payTo' => 'SoLanaAddress123456789',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts, 'bazaar');
    // User does NOT have the wallet linked - that's why they can claim.
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertTrue($claimCheck->canClaim($listing, $user));
  }

  /**
   * An anonymous visitor can claim: signing in with the wallet creates
   * their account if it has none.
   */
  public function testCanClaimTrueAnonymous(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    $anonymous = $this->container->get('current_user');

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertTrue($claimCheck->canClaim($listing, $anonymous));
  }

  /**
   * Tests canClaim returns FALSE when listing is unpublished.
   */
  public function testCanClaimFalseUnpublished(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts, published: FALSE);
    $user = $this->createUserWithWallet('0x1234567890123456789012345678901234567890');
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertFalse($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests canClaim returns FALSE when listing source is 'ours'.
   */
  public function testCanClaimFalseOurs(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts, source: 'ours');
    $user = $this->createUserWithWallet('0x1234567890123456789012345678901234567890');
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertFalse($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests canClaim returns FALSE when sellerOf returns a uid (already claimed).
   */
  public function testCanClaimFalseAlreadyClaimed(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    // Another user already has the wallet linked.
    $other = $this->createUserWithWallet('0x1234567890123456789012345678901234567890');
    $this->setCurrentUser($other);
    // The current user doesn't have the wallet.
    $user = $this->createUser();

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertFalse($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests canClaim returns FALSE when no payee is on supported network.
   */
  public function testCanClaimFalseUnsupportedNetwork(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'unsupported:network',
        'asset' => 'some-asset',
        'payTo' => 'some-address',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertFalse($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests canClaim returns FALSE when payees is empty.
   */
  public function testCanClaimFalseEmptyPayees(): void {
    $listing = $this->createListing([], 'circle');
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertFalse($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests canClaim returns TRUE when multiple networks, one supported.
   *
   * The user does NOT have the wallet linked yet - that's the point of
   * the claim button: they click it to link the wallet the listing pays to.
   */
  public function testCanClaimTrueMixedNetworks(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'unsupported:network',
        'asset' => 'some-asset',
        'payTo' => 'addr1',
        'amount' => '1000',
      ],
      [
        'scheme' => 'exact',
        'network' => 'eip155:1',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts, 'payai');
    // User does NOT have the wallet linked - that's why they can claim.
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $this->assertTrue($claimCheck->canClaim($listing, $user));
  }

  /**
   * Tests buildClaimButton returns button when can claim.
   *
   * The user does NOT have the wallet linked yet - that's the point of
   * the claim button: they click it to link the wallet the listing pays to.
   */
  public function testBuildClaimButtonReturnsButton(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    // User does NOT have the wallet linked - that's why they can claim.
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $button = $claimCheck->buildClaimButton($listing->id());

    $this->assertNotEmpty($button);
    $this->assertSame('html_tag', $button['#type']);
    $this->assertSame('button', $button['#tag']);
    $this->assertSame('Claim this listing', (string) $button['#value']);
    $this->assertSame(['btn', 'btn-primary', 'ombu-claim-button'], $button['#attributes']['class']);
    // wallet_auth's own button: its behavior signs, links and reloads.
    $this->assertSame('link', $button['#attributes']['data-wallet-auth']);
    $this->assertSame('ethereum', $button['#attributes']['data-wallet-chain']);
    $this->assertSame(['wallet_auth/sign'], $button['#attached']['library']);
    // Every library attached exists: a missing one drops the button's script.
    $discovery = $this->container->get('library.discovery');
    foreach ($button['#attached']['library'] as $library) {
      [$extension, $name] = explode('/', $library);
      $this->assertNotFalse($discovery->getLibraryByName($extension, $name), "Library $library exists.");
    }
    $this->assertSame(['user'], $button['#cache']['contexts']);
    $this->assertContains('ombu_claim:' . $listing->id(), $button['#cache']['tags']);
  }

  /**
   * Tests buildClaimButton returns empty when cannot claim.
   */
  public function testAnonymousGetsTheLoginButton(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    // Signed out, the button signs in with the wallet and stays on the page.
    $this->setCurrentUser(new \Drupal\Core\Session\AnonymousUserSession());

    $claimCheck = $this->container->get('ombu.claim_check');
    $button = $claimCheck->buildClaimButton($listing->id());

    $this->assertSame('login', $button['#attributes']['data-wallet-auth']);
    $this->assertSame('stay', $button['#attributes']['data-wallet-return']);
  }

  /**
   * Tests buildClaimNote returns note when can claim.
   *
   * The user does NOT have the wallet linked yet - that's the point of
   * the claim button: they click it to link the wallet the listing pays to.
   */
  public function testBuildClaimNoteReturnsNote(): void {
    $accepts = [
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ];
    $listing = $this->createListing($accepts);
    // User does NOT have the wallet linked - that's why they can claim.
    $user = $this->createUser();
    $this->setCurrentUser($user);

    $claimCheck = $this->container->get('ombu.claim_check');
    $note = $claimCheck->buildClaimNote($listing->id());

    $this->assertNotEmpty($note);
    $this->assertStringContainsString('Sign with the wallet this listing pays to', $note['#markup']);
    $this->assertSame(['user'], $note['#cache']['contexts']);
    $this->assertContains('ombu_claim:' . $listing->id(), $note['#cache']['tags']);
  }

  /**
   * Tests buildClaimButton returns empty for non-existent listing.
   */
  public function testBuildClaimButtonEmptyForNonExistentListing(): void {
    $claimCheck = $this->container->get('ombu.claim_check');
    $button = $claimCheck->buildClaimButton(999999);

    $this->assertEmpty($button);
  }

  /**
   * The EVM sale the claim tests use.
   */
  private function evmListing(): Product {
    return $this->createListing([
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ]);
  }

  /**
   * An anonymous visitor, who may be the seller, is told how the claim
   * works: no account needed first.
   */
  public function testAnonymousSeesTheClaimNote(): void {
    $listing = $this->evmListing();
    $this->setCurrentUser(new \Drupal\Core\Session\AnonymousUserSession());

    $note = $this->container->get('ombu.claim_check')->buildClaimNote($listing->id());

    $this->assertStringContainsString('Sign with the wallet this listing pays to', (string) $note['#markup']);
    $this->assertContains('ombu_claim:' . $listing->id(), $note['#cache']['tags']);
    $this->assertContains('commerce_product:' . $listing->id(), $note['#cache']['tags']);
  }

  /**
   * Once someone sells it, anonymous visitors see no prompt.
   */
  public function testAnonymousSeesNothingOnceClaimed(): void {
    $listing = $this->evmListing();
    $this->createUserWithWallet('0x1234567890123456789012345678901234567890');
    $this->setCurrentUser(new \Drupal\Core\Session\AnonymousUserSession());

    $note = $this->container->get('ombu.claim_check')->buildClaimNote($listing->id());

    $this->assertArrayNotHasKey('#markup', $note);
    $this->assertContains('ombu_claim:' . $listing->id(), $note['#cache']['tags']);
  }

  /**
   * Our own listings are nobody's to claim, so no prompt either.
   */
  public function testAnonymousSeesNothingOnOurListings(): void {
    $listing = $this->createListing([
      [
        'scheme' => 'exact',
        'network' => 'eip155:5042',
        'asset' => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
        'payTo' => '0x1234567890123456789012345678901234567890',
        'amount' => '1000',
      ],
    ], 'ours');
    $this->setCurrentUser(new \Drupal\Core\Session\AnonymousUserSession());

    $note = $this->container->get('ombu.claim_check')->buildClaimNote($listing->id());

    $this->assertArrayNotHasKey('#markup', $note);
  }

  /**
   * Its seller is told they sell it; the first look refreshes the page for
   * everyone and logs the claim once.
   */
  public function testTheSellerIsToldAndTheClaimIsRecordedOnce(): void {
    $listing = $this->evmListing();
    $seller = $this->createUserWithWallet('0x1234567890123456789012345678901234567890');
    $this->setCurrentUser($seller);
    $claimCheck = $this->container->get('ombu.claim_check');

    $note = $claimCheck->buildClaimNote($listing->id());

    $this->assertStringContainsString('You sell this listing.', (string) $note['#markup']);
    $this->assertStringContainsString('my-listings', (string) $note['#markup']);
    $this->assertSame((int) $seller->id(), \Drupal::state()->get('ombu.claimed.' . $listing->id()));

    // The second look shows the same note and keeps the same record.
    $again = $claimCheck->buildClaimNote($listing->id());
    $this->assertSame($note['#markup'], $again['#markup']);
  }

  /**
   * Someone else signed in, with the listing already sold, sees no note.
   */
  public function testAnotherAccountSeesNothingOnceClaimed(): void {
    $listing = $this->evmListing();
    $this->createUserWithWallet('0x1234567890123456789012345678901234567890');
    $this->setCurrentUser($this->createUser());

    $note = $this->container->get('ombu.claim_check')->buildClaimNote($listing->id());

    $this->assertArrayNotHasKey('#markup', $note);
    $this->assertNull(\Drupal::state()->get('ombu.claimed.' . $listing->id()));
  }

}
