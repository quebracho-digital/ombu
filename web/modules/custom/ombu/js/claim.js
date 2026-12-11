/**
 * @file
 * Claim button for imported listings.
 *
 * Reuses wallet_auth's sign function to link the paying wallet.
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
    if (!listingId) {
      return;
    }

    button.disabled = true;
    button.textContent = Drupal.t('Connecting wallet…');

    try {
      // First, we need to know which wallet address to link.
      // We fetch the listing's payees from the API or data attributes.
      // For now, we'll use wallet_auth's sign function which handles
      // nonce, signing, and posting to /wallet/link.
      // The sign function expects 'link' action and a chain (ethereum/solana).
      // But we need to know which chain the listing pays on.
      // Since we don't have that in the button, we'll try to infer from
      // data attributes or make the backend tell us which chain.

      // For now, we'll use wallet_auth's existing sign function which
      // handles both chains. The user will select their wallet.
      // We need to call wallet_auth's sign function with action='link'.

      // wallet_auth exposes its sign function through its behavior.
      // We can call it directly if available, or reimplement the logic.

      // Check if wallet_auth's sign function is globally available
      if (typeof Drupal.walletAuthSign === 'function') {
        const result = await Drupal.walletAuthSign('link');
        if (result && result.uid) {
          window.location.href = Drupal.url('view.my_listings.page_1');
          return;
        }
      }

      // Fallback: implement the link flow here
      await linkWallet(listingId);

    } catch (e) {
      window.alert(e.message);
      button.disabled = false;
      button.textContent = Drupal.t('Claim this listing');
    }
  }

  /**
   * Links a wallet by signing a SIWE/Solana message.
   *
   * @param {string} listingId
   *   The listing ID (for context, not sent to server).
   */
  async function linkWallet(listingId) {
    // Get nonce from wallet_auth
    const nonceResponse = await fetch(Drupal.url('wallet/nonce'));
    if (!nonceResponse.ok) {
      throw new Error(Drupal.t('Could not get nonce from server.'));
    }
    const { nonce, domain, uri } = await nonceResponse.json();

    // Detect available wallets
    let wallet;
    try {
      wallet = await getEthereumWallet();
    } catch (e) {
      try {
        wallet = await getSolanaWallet();
      } catch (e2) {
        throw new Error(Drupal.t('No wallet found: install MetaMask or Phantom.'));
      }
    }

    // Build SIWE message
    const message = [
      `${domain} wants you to sign in with your ${wallet.account} account:`,
      wallet.address,
      '',
      Drupal.t('Sign in to @site.', { '@site': document.title.split('|').pop().trim() }),
      '',
      `URI: ${uri}`,
      'Version: 1',
      `Chain ID: ${wallet.chainId}`,
      `Nonce: ${nonce}`,
      `Issued At: ${new Date().toISOString()}`,
    ].join('\n');

    // Sign message
    const signature = await wallet.sign(message);

    // Post to /wallet/link with CSRF token
    const csrfResponse = await fetch(Drupal.url('session/token'));
    const csrfToken = await csrfResponse.text();

    const response = await fetch(Drupal.url('wallet/link'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify({ message, signature }),
    });

    const body = await response.json();
    if (!response.ok) {
      throw new Error(body.error || Drupal.t('Failed to link wallet.'));
    }

    // Success: redirect to My listings
    window.location.href = Drupal.url('view.my_listings.page_1');
  }

  /**
   * Gets an Ethereum wallet (MetaMask, etc.).
   */
  async function getEthereumWallet() {
    const { ethereum } = window;
    if (!ethereum) {
      throw new Error(Drupal.t('No wallet in this browser: install MetaMask.'));
    }
    await ethereum.request({ method: 'wallet_requestPermissions', params: [{ eth_accounts: {} }] });
    const [address] = await ethereum.request({ method: 'eth_requestAccounts' });
    const chainId = parseInt(await ethereum.request({ method: 'eth_chainId' }), 16);
    const hex = (text) => `0x${Array.from(new TextEncoder().encode(text), (b) => b.toString(16).padStart(2, '0')).join('')}`;
    return {
      account: 'Ethereum',
      address,
      chainId,
      sign: (message) => ethereum.request({ method: 'personal_sign', params: [hex(message), address] }),
    };
  }

  /**
   * Gets a Solana wallet (Phantom, Solflare, Backpack).
   */
  async function getSolanaWallet() {
    const provider = window.phantom?.solana ?? window.solflare ?? window.backpack ?? window.solana;
    if (!provider) {
      throw new Error(Drupal.t('No Solana wallet in this browser: install Phantom or Solflare.'));
    }
    await provider.connect();
    // cspell:disable-next-line
    const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    const base58 = (bytes) => {
      let n = bytes.reduce((acc, b) => acc * 256n + BigInt(b), 0n);
      let out = '';
      for (; n > 0n; n /= 58n) {
        out = ALPHABET[Number(n % 58n)] + out;
      }
      const zeros = bytes.findIndex((b) => b !== 0);
      return '1'.repeat(zeros === -1 ? bytes.length : zeros) + out;
    };
    return {
      account: 'Solana',
      address: provider.publicKey.toBase58(),
      chainId: 'mainnet',
      sign: async (message) => {
        const signed = await provider.signMessage(new TextEncoder().encode(message), 'utf8');
        return base58(Array.from(signed.signature ?? signed));
      },
    };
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