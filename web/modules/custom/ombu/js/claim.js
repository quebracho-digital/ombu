/**
 * @file
 * Claim button for imported listings.
 *
 * Reuses wallet_auth's behavior to link the paying wallet.
 */

((Drupal, once) => {

  /**
   * Claims a listing by linking the wallet it pays to.
   *
   * @param {HTMLElement} button
   *   The claim button element.
   */
  async function claimListing(button) {
    const listingId = button.dataset.ombuClaimListing;
    const chain = button.dataset.ombuClaimChain || 'ethereum';
    if (!listingId) {
      return;
    }

    button.disabled = true;
    button.textContent = Drupal.t('Connecting wallet…');

    try {
      // Create a hidden button that wallet_auth's behavior will handle.
      // wallet_auth looks for buttons with data-wallet-auth and data-wallet-chain.
      const fallbackButton = document.createElement('button');
      fallbackButton.dataset.walletAuth = 'link';
      fallbackButton.dataset.walletChain = chain;
      fallbackButton.style.display = 'none';
      document.body.appendChild(fallbackButton);

      // Attach wallet_auth behavior to the fallback button
      if (Drupal.behaviors.walletAuth && Drupal.behaviors.walletAuth.attach) {
        Drupal.behaviors.walletAuth.attach(document.body);
      }

      // Trigger click on the fallback button
      fallbackButton.click();

      // Wait for the redirect to happen (wallet_auth redirects on success)
      await new Promise(resolve => setTimeout(resolve, 5000));

      // If we're still here, something went wrong
      throw new Error(Drupal.t('Wallet linking did not complete.'));

    } catch (e) {
      window.alert(e.message);
      button.disabled = false;
      button.textContent = Drupal.t('Claim this listing');
    }
  }

  Drupal.behaviors.ombuClaim = {
    attach(context) {
      once('ombu-claim', '.ombu-claim-button', context).forEach((button) => {
        button.addEventListener('click', async (event) => {
          event.preventDefault();
          await claimListing(button);
        });
      });
    },
  };

})(Drupal, once);