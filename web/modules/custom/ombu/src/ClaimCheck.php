<?php

declare(strict_types=1);

namespace Drupal\ombu;

use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\ombu\ReviewVerifier;

/**
 * Determines whether an account can claim an imported listing.
 */
final class ClaimCheck implements TrustedCallbackInterface {

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['buildClaimButton', 'buildClaimNote'];
  }


  use StringTranslationTrait;

  public function __construct(
    private readonly ReviewVerifier $reviewVerifier,
    private readonly \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
  ) {}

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

  /**
   * Lazy builder for the claim button.
   *
   * Returns the button render array if the current user can claim the listing,
   * otherwise returns an empty array. The cache tag 'ombu_claim:LISTING_ID'
   * ensures the placeholder is invalidated when the listing changes.
   *
   * @param string|int $listing_id
   *   The listing ID. #lazy_builder arguments are always passed as strings.
   */
  public function buildClaimButton(string|int $listing_id): array {
    $listing_id = (int) $listing_id;
    $listing = $this->entityTypeManager->getStorage('commerce_product')->load($listing_id);
    if (!$listing) {
      return [];
    }
    $account = \Drupal::currentUser();
    if (!$this->canClaim($listing, $account)) {
      return [];
    }
    // Determine which chain(s) the listing pays to.
    $payees = $this->reviewVerifier->payees($listing);
    $chain = 'ethereum';
    foreach ($payees as $network => $pairs) {
      if (str_starts_with($network, 'solana:')) {
        $chain = 'solana';
        break;
      }
    }
    return [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $this->t('Claim this listing'),
      '#attributes' => [
        'class' => ['btn', 'btn-primary', 'ombu-claim-button'],
        // wallet_auth's button: it signs with the wallet, links it to this
        // account and reloads the page, where the listing is now yours.
        'data-wallet-auth' => 'link',
        'data-wallet-chain' => $chain,
      ],
      '#weight' => 11.9,
      '#attached' => [
        'library' => ['wallet_auth/sign'],
      ],
      '#cache' => [
        'contexts' => ['user'],
        'tags' => ['ombu_claim:' . $listing_id],
      ],
    ];
  }

  /**
   * Lazy builder for the claim note.
   *
   * @param string|int $listing_id
   *   The listing ID. #lazy_builder arguments are always passed as strings.
   */
  public function buildClaimNote(string|int $listing_id): array {
    $listing_id = (int) $listing_id;
    $listing = $this->entityTypeManager->getStorage('commerce_product')->load($listing_id);
    if (!$listing) {
      return [];
    }
    $account = \Drupal::currentUser();
    if (!$this->canClaim($listing, $account)) {
      return [];
    }
    return [
      '#markup' => '<p class="ombu-claim-note"><small>' . $this->t('Sign with the wallet this listing pays to, and manage it from My listings.') . '</small></p>',
      '#weight' => 11.95,
      '#cache' => [
        'contexts' => ['user'],
        'tags' => ['ombu_claim:' . $listing_id],
      ],
    ];
  }

}