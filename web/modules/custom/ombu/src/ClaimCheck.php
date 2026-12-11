<?php

declare(strict_types=1);

namespace Drupal\ombu;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\ombu\ReviewVerifier;

/**
 * Determines whether an account can claim an imported listing.
 */
final class ClaimCheck {

  public function __construct(private readonly ReviewVerifier $reviewVerifier) {}

  /**
   * Checks if the account can claim the listing.
   *
   * TRUE only when:
   * - The account is signed in (not anonymous)
   * - The listing is published and imported (field_source is not 'ours')
   * - No account currently sells it (ReviewVerifier::sellerOf() is NULL)
   * - At least one payee from ReviewVerifier::payees() is on eip155:* or solana:*
   */
  public function canClaim(ProductInterface $listing, AccountInterface $account): bool {
    if (!$account->id() || $account->isAnonymous()) {
      return FALSE;
    }
    if (!$listing->isPublished()) {
      return FALSE;
    }
    if ($listing->get('field_source')->value === 'ours') {
      return FALSE;
    }
    if ($this->reviewVerifier->sellerOf($listing) !== NULL) {
      return FALSE;
    }
    $payees = $this->reviewVerifier->payees($listing);
    foreach ($payees as $network => $pairs) {
      if (str_starts_with($network, 'eip155:') || str_starts_with($network, 'solana:')) {
        return TRUE;
      }
    }
    return FALSE;
  }

}