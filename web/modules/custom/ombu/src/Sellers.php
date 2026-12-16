<?php

declare(strict_types=1);

namespace Drupal\ombu;

use Drupal\ai_provider_universal_factcheck\Exception\PageFetchException;
use Drupal\ai_provider_universal_factcheck\Service\FactChecker;
use Drupal\ai_provider_universal_factcheck\Service\PageFetcher;
use Drupal\ai_provider_universal_terms\Service\TermsAnalyzer;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Site\Settings;
use Drupal\key\KeyRepositoryInterface;
use Drupal\x402_pay\Eip712;
use Drupal\x402_pay\Plugin\Field\FieldType\X402PriceItem;
use Drupal\x402_pay\Signer;
use GuzzleHttp\ClientInterface;
use League\HTMLToMarkdown\HtmlConverter;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Our sellers. Each answers a paid call with JSON.
 *
 * Input is the request's JSON body. Anything but a 2xx is never charged:
 * 400 for input the service cannot use, 422 for a page it may not or
 * cannot fetch, 502 when the model fails, 503 when it is not set up.
 */
class Sellers {

  /**
   * Characters past which a terms analysis goes to the long-documents model.
   *
   * Ponytail: a fixed size, ~45 s on the local model; measure if it misses.
   */
  public const LONG_TERMS = 20000;

  /**
   * An example call of each service, as the JSON body a buyer sends.
   *
   * The listing's "try it" form starts from it, and the 402 shows it as the
   * bazaar extension's example (SellerSubscriber): it must fit the service's
   * input schema (field_input_schema), or the 402 leaves both out.
   */
  public const EXAMPLES = [
    'ping' => '{}',
    'markdown' => '{"url": "https://www.arc.io"}',
    'terms' => '{"url": "https://www.circle.com/legal/privacy-policy"}',
    'factcheck' => '{"claim": "USDC is issued by Circle."}',
    'sellercheck' => '{"listing": 1, "budget": 0.05}',
    'aitext' => '{"text": "In today\'s fast-paced world, it is important to note that innovation plays a pivotal role."}',
    'plagiarism' => '{"text": "We hold these truths to be self-evident, that all men are created equal, that they are endowed by their Creator with certain unalienable Rights."}',
    'names' => '{"name": "acme"}',
  ];

  /**
   * The input schema of each service, as JSON: the listing's
   * field_input_schema (scripts/seed-listings.php writes it from here).
   *
   * Each example in EXAMPLES fits its schema (SellersTest).
   */
  public const SCHEMAS = [
    'ping' => '{"type":"object","properties":{}}',
    'terms' => '{"type":"object","properties":{"url":{"type":"string","format":"uri"},"text":{"type":"string"}}}',
    'factcheck' => '{"type":"object","properties":{"claim":{"type":"string"},"text":{"type":"string"}}}',
    'aitext' => '{"type":"object","required":["text"],"properties":{"text":{"type":"string"}}}',
    'plagiarism' => '{"type":"object","required":["text"],"properties":{"text":{"type":"string"}}}',
    'sellercheck' => '{"type":"object","required":["listing"],"properties":{"listing":{"type":["string","integer"],"description":"A listing\'s id, or the URL of its endpoint"},"budget":{"type":"number","exclusiveMinimum":0,"description":"The most you would pay for one call, in USDC"}}}',
    'markdown' => '{"type":"object","required":["url"],"properties":{"url":{"type":"string","format":"uri"}}}',
    'names' => '{"type":"object","required":["name"],"properties":{"name":{"type":"string","description":"One word, no TLD: acme"},"tlds":{"type":"array","items":{"type":"string"},"maxItems":8,"description":"Default: com, com.ar, io, ar"},"countries":{"type":"array","items":{"type":"string","enum":["ar","us"]}},"classes":{"type":"array","items":{"type":"integer","minimum":1,"maximum":45}}}}',
  ];

  /**
   * The model a long terms analysis runs on, while it runs (SellerSubscriber).
   */
  public ?string $longModel = NULL;

  public function __construct(
    private readonly KeyRepositoryInterface $keys,
    private readonly LoggerInterface $logger,
    private readonly ?PageFetcher $fetcher = NULL,
    private readonly ?TermsAnalyzer $terms = NULL,
    private readonly ?FactChecker $factChecker = NULL,
    private readonly ?ClientInterface $http = NULL,
    private readonly ?CacheBackendInterface $cache = NULL,
    private readonly ?EntityTypeManagerInterface $entities = NULL,
  ) {}

  /**
   * The listing's own seller, from the key it names; NULL if unusable.
   */
  public function seller(ProductInterface $listing): ?Signer {
    $key = $this->keys->getKey((string) $listing->get('field_seller_key')->value);
    try {
      return $key ? new Signer(trim((string) $key->getKeyValue())) : NULL;
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

  /**
   * The listing's seller address when it has no key here; NULL if none.
   *
   * An EVM address needs a Circle API key or our facilitator; a Solana one
   * (base58) sells on Solana, through its facilitator (x402_pay's settings).
   */
  public function address(ProductInterface $listing): ?string {
    $address = trim((string) $listing->get('field_seller_address')->value);
    return preg_match('/^0x[0-9a-fA-F]{40}$/', $address) || X402PriceItem::isSolanaAddress($address) ? $address : NULL;
  }

  /**
   * The network a listing sells on: its price field's, Solana's when its
   * seller address is on Solana (mainnet; devnet where settings.php says).
   */
  public static function network(ProductInterface $listing): string {
    return X402PriceItem::isSolanaAddress(trim((string) $listing->get('field_seller_address')->value))
      ? self::solanaNetwork()
      : (string) $listing->get('field_x402_price')->getFieldDefinition()->getSetting('network');
  }

  /**
   * The Solana network sold on: mainnet, devnet where settings.php says.
   */
  public static function solanaNetwork(): string {
    // cspell:disable-next-line
    return Settings::get('ombu_solana_network', 'solana:5eykt4UsFv8P8NJdTREpY1vzqKqZKvdp');
  }

  /**
   * Who the listing's sales pay: its cold address first, else its key's.
   *
   * The key stays for what it signs (ping), not for the money.
   */
  public function payTo(ProductInterface $listing): ?string {
    return $this->address($listing) ?? $this->seller($listing)?->address();
  }

  /**
   * Runs a paid seller and returns what it answers.
   */
  /**
   * Whether a model-backed service would run on this request: its model or
   * API is set up and the input has what it needs. Only then does the payment
   * settle before the delivery (SellerSubscriber): a buyer is never charged
   * for a 400 or a 503.
   */
  public function ready(string $service, Request $request): bool {
    $input = json_decode($request->getContent(), TRUE);
    $input = is_array($input) ? $input : [];
    $has = fn(string ...$keys) => (bool) array_filter($keys, fn($k) => is_string($input[$k] ?? NULL) && trim($input[$k]) !== '');
    $api = Settings::get('ombu_factcheck_api') && $this->http;
    return match ($service) {
      'terms' => $has('text') && $this->terms?->isConfigured() || $has('url') && $this->terms?->isConfigured() && $this->fetcher,
      'factcheck' => $has('text', 'claim') && ($api || $this->factChecker?->isConfigured()),
      'aitext', 'plagiarism' => $has('text') && $api,
      default => FALSE,
    };
  }

  public function deliver(string $service, ProductInterface $listing, Request $request): Response {
    $input = json_decode($request->getContent(), TRUE);
    $input = is_array($input) ? $input : [];
    try {
      return match ($service) {
        'ping' => $this->ping($listing),
        'markdown' => $this->markdown($input),
        'names' => $this->names($input),
        'terms' => $this->terms($input),
        'factcheck' => $this->factcheck($input),
        'sellercheck' => $this->sellerCheck($input),
        'aitext' => $this->remote('ai', $this->text($input)),
        'plagiarism' => $this->remote('plagiarism', $this->text($input)),
        default => new JsonResponse(['error' => "Unknown service: $service"], 503),
      };
    }
    catch (PageFetchException $e) {
      return new JsonResponse(['error' => (string) $e->getMessage()], 422);
    }
    catch (\RuntimeException $e) {
      $this->logger->error('Seller @service failed: @message', ['@service' => $service, '@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 'The seller failed; nothing was charged.'], 502);
    }
  }

  /**
   * Whether to hire a listing: the market's check, with its A2UI card.
   *
   * 400 (no charge) for a listing it cannot find or a budget that is not a
   * positive number.
   */
  private function sellerCheck(array $input): Response {
    $budget = $input['budget'] ?? NULL;
    if ($budget !== NULL && (!is_numeric($budget) || (float) $budget <= 0)) {
      return new JsonResponse(['error' => 'The budget must be a positive number of USDC.'], 400);
    }
    $listing = $this->listing($input['listing'] ?? NULL);
    if (!$listing) {
      return new JsonResponse(['error' => 'No listing for sale with that id or endpoint URL.'], 400);
    }
    $facts = SellerCheck::facts($listing);
    $answer = SellerCheck::decide($facts, $budget === NULL ? NULL : (float) $budget);
    $result = [
      'verdict' => $answer['verdict'],
      'verdictLabel' => $answer['verdictLabel'],
      'listing' => ['id' => $facts['id'], 'title' => $facts['title'], 'price' => $facts['price']],
      'budget' => $budget === NULL ? NULL : (float) $budget,
      'reasons' => $answer['reasons'],
    ];
    return new JsonResponse($result + ['a2ui' => SellerCheckSurface::result($result)]);
  }

  /**
   * A published listing by its id, or by the URL of its endpoint.
   */
  private function listing(mixed $reference): ?ProductInterface {
    if (!is_int($reference) && !is_string($reference)) {
      return NULL;
    }
    $reference = trim((string) $reference);
    if (!$this->entities) {
      return NULL;
    }
    $storage = $this->entities->getStorage('commerce_product');
    if (ctype_digit($reference)) {
      $found = [$storage->load((int) $reference)];
    }
    elseif (preg_match('#^https?://#i', $reference)) {
      $found = $storage->loadByProperties(['type' => 'listing', 'field_endpoint' => $reference]);
    }
    else {
      return NULL;
    }
    $listing = reset($found);
    return $listing instanceof ProductInterface && $listing->bundle() === 'listing' && $listing->isPublished() ? $listing : NULL;
  }

  /**
   * The time now, signed by the seller: proves the call reached it.
   */
  private function ping(ProductInterface $listing): Response {
    $seller = $this->seller($listing) ?? throw new \RuntimeException('No seller key.');
    $time = gmdate('Y-m-d\TH:i:s\Z');
    return new JsonResponse([
      'time' => $time,
      'signer' => $seller->address(),
      'signature' => $seller->sign(Eip712::keccak($time)),
    ]);
  }

  /**
   * A public page's main content as markdown: no navigation, no scripts.
   */
  private function markdown(array $input): Response {
    if (!is_string($input['url'] ?? NULL)) {
      return new JsonResponse(['error' => 'Send {"url": "https://…"}.'], 400);
    }
    if (!$this->fetcher) {
      return new JsonResponse(['error' => 'Not available right now.'], 503);
    }
    return new JsonResponse(['url' => $input['url']] + self::pageToMarkdown($this->fetcher->fetch($input['url']), $input['url']));
  }

  /**
   * A page's title, its content as markdown, and the links around it.
   *
   * The navigation is dropped from the markdown but its links are kept
   * apart: a site's terms and privacy policy are usually only linked from
   * its footer. Absolute URLs, at most 100.
   *
   * @return array{title: ?string, markdown: string, links: list<array{text: string, url: string}>}
   */
  public static function pageToMarkdown(string $html, string $base = ''): array {
    $title = preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5)) : NULL;
    $converter = new HtmlConverter([
      'strip_tags' => TRUE,
      'remove_nodes' => 'head script style nav header footer aside form noscript iframe svg',
      'hard_break' => TRUE,
      'header_style' => 'atx',
    ]);
    return [
      'title' => $title ?: NULL,
      'markdown' => trim($converter->convert($html)),
      'links' => self::navigationLinks($html, $base),
    ];
  }

  /**
   * The links in a page's nav, header and footer, made absolute.
   *
   * @return list<array{text: string, url: string}>
   */
  private static function navigationLinks(string $html, string $base): array {
    $document = new \DOMDocument();
    if (!@$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NONET)) {
      return [];
    }
    $origin = preg_match('~^https?://[^/]+~i', $base, $m) ? $m[0] : '';
    $links = [];
    foreach ((new \DOMXPath($document))->query('//nav//a[@href] | //header//a[@href] | //footer//a[@href]') as $a) {
      $href = trim($a->getAttribute('href'));
      // ponytail: page-relative hrefs ("terms.html") are skipped, sites link root-relative.
      $url = match (TRUE) {
        (bool) preg_match('~^https?://~i', $href) => $href,
        str_starts_with($href, '//') => 'https:' . $href,
        str_starts_with($href, '/') && $origin !== '' => $origin . $href,
        default => NULL,
      };
      $text = trim(preg_replace('/\s+/u', ' ', $a->textContent));
      if ($url !== NULL && !isset($links[$url])) {
        $links[$url] = ['text' => $text, 'url' => $url];
      }
    }
    return array_slice(array_values($links), 0, 100);
  }

  /**
   * A name's domains and the live trademarks that contain it (NameCheck).
   *
   * Input: name (one label: letters, digits, hyphens), and optionally tlds
   * (at most 8), countries (ar, us) and Nice classes.
   */
  private function names(array $input): Response {
    $usage = 'Send {"name": "acme", "tlds": ["com", "com.ar"], "countries": ["ar", "us"], "classes": [35, 42]}; only name is required.';
    $name = is_string($input['name'] ?? NULL) ? strtolower(trim($input['name'])) : '';
    $tlds = $input['tlds'] ?? NameCheck::DEFAULT_TLDS;
    $countries = $input['countries'] ?? NameCheck::COUNTRIES;
    $classes = $input['classes'] ?? [];
    $ok = preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $name) && strlen($name) >= 2
      && is_array($tlds) && $tlds && count($tlds) <= 8
      && array_filter($tlds, fn($t) => is_string($t) && preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/', ltrim(strtolower($t), '.'))) === $tlds
      && is_array($countries) && $countries && !array_diff($countries, NameCheck::COUNTRIES)
      && is_array($classes) && array_filter($classes, fn($c) => is_int($c) && $c >= 1 && $c <= 45) === $classes;
    if (!$ok) {
      return new JsonResponse(['error' => $usage], 400);
    }
    if (!$this->http) {
      return new JsonResponse(['error' => 'Not available right now.'], 503);
    }
    $tlds = array_values(array_unique(array_map(fn($t) => ltrim(strtolower($t), '.'), $tlds)));
    $result = (new NameCheck($this->http, $this->cache))->check($name, $tlds, array_values(array_unique($countries)), $classes);
    // Nothing answered: not worth paying for.
    $answered = array_filter($result['domains'], fn($d) => $d['status'] !== 'unknown') || array_filter($result['trademarks'], fn($t) => !isset($t['error']));
    return $answered ? new JsonResponse($result) : new JsonResponse(['error' => 'No registry answered; nothing was charged.'] + $result, 502);
  }

  /**
   * What matters in a terms of service or privacy policy, each point quoting
   * the clause it comes from. Input: url or text.
   */
  private function terms(array $input): Response {
    if (!is_string($input['url'] ?? NULL) && !is_string($input['text'] ?? NULL)) {
      return new JsonResponse(['error' => 'Send {"url": "https://…"} or {"text": "…"}.'], 400);
    }
    if (!$this->terms?->isConfigured() || (isset($input['url']) && !$this->fetcher)) {
      return new JsonResponse(['error' => 'Not available right now.'], 503);
    }
    $text = isset($input['url']) ? $this->fetcher->fetchText($input['url']) : $input['text'];
    if (mb_strlen($text) > $this->terms->maxChars()) {
      return new JsonResponse(['error' => sprintf('Longer than %d characters.', $this->terms->maxChars())], 413);
    }
    // A long document on the local model outlives Cloudflare's 100 s: a
    // faster remote one, set in settings.php ($settings['ombu_long_terms_model']).
    if (mb_strlen($text) > self::LONG_TERMS) {
      $this->longModel = Settings::get('ombu_long_terms_model');
    }
    try {
      return new JsonResponse($this->terms->analyze($text));
    }
    finally {
      $this->longModel = NULL;
    }
  }

  /**
   * Verdicts on a claim, or on every claim in a text. On the fact-check API
   * (with web search) when one is set, else the local model on its own.
   */
  private function factcheck(array $input): Response {
    $text = $this->text($input + ['text' => $input['claim'] ?? NULL]);
    if ($text === NULL) {
      return new JsonResponse(['error' => 'Send {"claim": "…"} or {"text": "…"}.'], 400);
    }
    if (Settings::get('ombu_factcheck_api')) {
      $response = $this->remote('claims', $text);
      return $response->isSuccessful() ? new JsonResponse(self::factcheckAnswer(json_decode((string) $response->getContent(), TRUE) ?: [])) : $response;
    }
    if (!$this->factChecker?->isConfigured()) {
      return new JsonResponse(['error' => 'Not available right now.'], 503);
    }
    $result = isset($input['claim']) ? $this->factChecker->verifyClaims([$text]) : $this->factChecker->verify('', $text);
    return new JsonResponse(self::factcheckAnswer($result));
  }

  /**
   * The input's non-empty "text", or NULL.
   */
  private function text(array $input): ?string {
    return is_string($input['text'] ?? NULL) && trim($input['text']) !== '' ? trim($input['text']) : NULL;
  }

  /**
   * One check on the fact-check API (ai_provider_universal_factcheck's
   * /api/factcheck/{check}), its status and body passed through.
   */
  private function remote(string $check, ?string $text): Response {
    if ($text === NULL) {
      return new JsonResponse(['error' => 'Send {"text": "…"}.'], 400);
    }
    $api = Settings::get('ombu_factcheck_api');
    if (!$api || !$this->http) {
      return new JsonResponse(['error' => 'Not available right now.'], 503);
    }
    $response = $this->http->request('POST', rtrim($api['url'], '/') . "/api/factcheck/$check?_format=json", [
      'auth' => $api['auth'],
      'json' => ['text' => $text],
      'http_errors' => FALSE,
      'timeout' => 900,
    ]);
    return new JsonResponse(json_decode((string) $response->getBody(), TRUE), $response->getStatusCode());
  }

  /**
   * The checker's result, saying whether web evidence was behind it.
   */
  public static function factcheckAnswer(array $result): array {
    $sourced = array_filter($result['claims'] ?? [], fn($claim) => !empty($claim['coverage']));
    return ['evidence' => $sourced ? 'web' : 'model_only'] + $result;
  }

}
