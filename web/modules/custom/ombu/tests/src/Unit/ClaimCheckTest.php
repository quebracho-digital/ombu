<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Unit;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\ombu\ClaimCheck;
use Drupal\ombu\ReviewVerifier;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Tests ClaimCheck::canClaim().
 */
#[Group('ombu')]
final class ClaimCheckTest extends TestCase {

  use ProphecyTrait;

  private ClaimCheck $claimCheck;

  protected function setUp(): void {
    $reviewVerifier = $this->prophesize(ReviewVerifier::class);
    $this->claimCheck = new ClaimCheck($reviewVerifier->reveal());
    $this->reviewVerifier = $reviewVerifier;
  }

  /**
   * Creates a mock listing with given properties.
   */
  private function createListing(array $overrides = []): ProductInterface {
    $listing = $this->prophesize(ProductInterface::class);
    $listing->isPublished()->willReturn($overrides['published'] ?? TRUE);
    $listing->get('field_source')->willReturn(['value' => $overrides['source'] ?? 'circle']);
    $listing->id()->willReturn($overrides['id'] ?? 1);
    return $listing->reveal();
  }

  /**
   * Creates a mock account with given properties.
   */
  private function createAccount(array $overrides = []): AccountInterface {
    $account = $this->prophesize(AccountInterface::class);
    $account->id()->willReturn($overrides['uid'] ?? 1);
    $account->isAnonymous()->willReturn($overrides['anonymous'] ?? FALSE);
    return $account->reveal();
  }

  /**
   * Tests canClaim returns TRUE when all conditions are met.
   */
  public function testCanClaimTrue(): void {
    $listing = $this->createListing(['source' => 'circle', 'published' => TRUE, 'id' => 42]);
    $account = $this->createAccount(['uid' => 5, 'anonymous' => FALSE]);

    $this->reviewVerifier->sellerOf($listing)->willReturn(NULL);
    $this->reviewVerifier->payees($listing)->willReturn([
      'eip155:5042' => [['USDC', '0x1234567890123456789012345678901234567890']],
    ]);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertTrue($result);
  }

  /**
   * Tests canClaim returns FALSE when account is anonymous.
   */
  public function testCanClaimFalseAnonymous(): void {
    $listing = $this->createListing();
    $account = $this->createAccount(['uid' => 0, 'anonymous' => TRUE]);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertFalse($result);
  }

  /**
   * Tests canClaim returns FALSE when listing is unpublished.
   */
  public function testCanClaimFalseUnpublished(): void {
    $listing = $this->createListing(['published' => FALSE]);
    $account = $this->createAccount();

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertFalse($result);
  }

  /**
   * Tests canClaim returns FALSE when listing source is 'ours'.
   */
  public function testCanClaimFalseOurs(): void {
    $listing = $this->createListing(['source' => 'ours']);
    $account = $this->createAccount();

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertFalse($result);
  }

  /**
   * Tests canClaim returns FALSE when sellerOf returns a uid.
   */
  public function testCanClaimFalseAlreadyClaimed(): void {
    $listing = $this->createListing(['source' => 'circle']);
    $account = $this->createAccount(['uid' => 5]);

    $this->reviewVerifier->sellerOf($listing)->willReturn(99);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertFalse($result);
  }

  /**
   * Tests canClaim returns FALSE when no payee is on supported network.
   */
  public function testCanClaimFalseUnsupportedNetwork(): void {
    $listing = $this->createListing(['source' => 'circle']);
    $account = $this->createAccount();

    $this->reviewVerifier->sellerOf($listing)->willReturn(NULL);
    // Unsupported network (not eip155:* or solana:*)
    $this->reviewVerifier->payees($listing)->willReturn([
      'unsupported:network' => [['USDC', 'some_address']],
    ]);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertFalse($result);
  }

  /**
   * Tests canClaim returns FALSE when payees is empty.
   */
  public function testCanClaimFalseEmptyPayees(): void {
    $listing = $this->createListing(['source' => 'circle']);
    $account = $this->createAccount();

    $this->reviewVerifier->sellerOf($listing)->willReturn(NULL);
    $this->reviewVerifier->payees($listing)->willReturn([]);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertFalse($result);
  }

  /**
   * Tests canClaim returns TRUE for Solana network.
   */
  public function testCanClaimTrueSolana(): void {
    $listing = $this->createListing(['source' => 'bazaar', 'published' => TRUE]);
    $account = $this->createAccount(['uid' => 5]);

    $this->reviewVerifier->sellerOf($listing)->willReturn(NULL);
    $this->reviewVerifier->payees($listing)->willReturn([
      'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp' => [['USDC', 'SoLanaAddress123456789']],
    ]);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertTrue($result);
  }

  /**
   * Tests canClaim returns TRUE when multiple networks, one supported.
   */
  public function testCanClaimTrueMixedNetworks(): void {
    $listing = $this->createListing(['source' => 'payai', 'published' => TRUE]);
    $account = $this->createAccount(['uid' => 5]);

    $this->reviewVerifier->sellerOf($listing)->willReturn(NULL);
    $this->reviewVerifier->payees($listing)->willReturn([
      'unsupported:network' => [['USDC', 'addr1']],
      'eip155:1' => [['USDC', '0x1234567890123456789012345678901234567890']],
    ]);

    $result = $this->claimCheck->canClaim($listing, $account);

    $this->assertTrue($result);
  }

}