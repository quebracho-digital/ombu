<?php

declare(strict_types=1);

namespace Drupal\ombu;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\ombu\ReviewVerifier;
use Psr\Log\LoggerInterface;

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
    private readonly \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager,
    private readonly StateInterface $state,
    private readonly CacheTagsInvalidatorInterface $invalidator,
    private readonly LoggerInterface $logger,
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
    return $this->claimable($listing) && $this->reviewVerifier->sellerOf($listing) === NULL;
  }

  /**
   * Whether anyone could claim the listing, signed in or not.
   *
   * Published, imported, and at least one payee on eip155:* or solana:*,
   * the chains a wallet can sign for.
   */
  private function claimable(ProductInterface $listing): bool {
    if (!$listing->isPublished()) {
      return FALSE;
    }
    if ($listing->get('field_source')->value === 'ours') {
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
   * Three notes, by who is looking:
   * - someone signed in who can claim it: how the claim works;
   * - an anonymous visitor, while nobody sells it: if it is theirs, sign in
   *   and claim it (they may be the seller, and see no button signed out);
   * - its seller: they sell it, and manage it from My listings. Their first
   *   look after the claim also refreshes the cached page for everyone and
   *   logs the claim, since wallet_auth links the wallet and only reloads.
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
    $cache = (new CacheableMetadata())
      ->addCacheContexts(['user'])
      ->addCacheTags(['ombu_claim:' . $listing_id, 'commerce_product:' . $listing_id]);
    $account = \Drupal::currentUser();
    $build = [];
    if ($this->canClaim($listing, $account)) {
      $build = $this->note($this->t('Sign with the wallet this listing pays to, and manage it from My listings.'));
    }
    elseif ($account->isAnonymous()) {
      if ($this->claimable($listing) && $this->reviewVerifier->sellerOf($listing) === NULL) {
        $login = Url::fromRoute('user.login', [], ['query' => ['destination' => $listing->toUrl()->toString()]])->toString(TRUE);
        $cache = $cache->merge(CacheableMetadata::createFromObject($login));
        $build = $this->note($this->t('Is this your service? <a href=":login">Sign in</a> and claim it with the wallet it pays to.', [':login' => $login->getGeneratedUrl()]));
      }
    }
    elseif ($listing->get('field_source')->value !== 'ours' && $this->reviewVerifier->sellerOf($listing) === (int) $account->id()) {
      $this->claimed($listing_id, (int) $account->id());
      $mine = Url::fromUserInput('/my-listings')->toString(TRUE);
      $cache = $cache->merge(CacheableMetadata::createFromObject($mine));
      $build = $this->note($this->t('You sell this listing. Manage it from <a href=":mine">My listings</a>.', [':mine' => $mine->getGeneratedUrl()]));
    }
    $cache->applyTo($build);
    return $build;
  }

  /**
   * The note as rendered under the claim button.
   */
  private function note(\Stringable|string $text): array {
    return [
      '#markup' => '<p class="ombu-claim-note"><small>' . $text . '</small></p>',
      '#weight' => 11.95,
    ];
  }

  /**
   * Records a claim the first time its seller sees the listing.
   *
   * Invalidates the listing so anonymous visitors stop seeing the sign-in
   * prompt, and logs who claimed it. Runs once per listing and seller.
   */
  private function claimed(int $listing_id, int $uid): void {
    $key = 'ombu.claimed.' . $listing_id;
    if ($this->state->get($key) === $uid) {
      return;
    }
    $this->state->set($key, $uid);
    $this->invalidator->invalidateTags(['commerce_product:' . $listing_id, 'ombu_claim:' . $listing_id]);
    $this->logger->notice('Listing @id claimed by user @uid.', ['@id' => $listing_id, '@uid' => $uid]);
  }

}