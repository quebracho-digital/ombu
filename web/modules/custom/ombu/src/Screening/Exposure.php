<?php

declare(strict_types=1);

namespace Drupal\ombu\Screening;

use Drupal\Core\Database\Connection;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Drupal\Core\Site\Settings;
use Drupal\x402_pay\Event\PaymentEvent;
use Drupal\x402_pay\Ofac;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ClientException;
use Psr\Log\LoggerInterface;
use Quebracho\X402\Networks;
use Quebracho\X402\OfacSdn;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Wallets that got money straight from a sanctioned one: one hop, for review.
 *
 * A sale only asks about the payer itself (OFAC, our lists, Chainalysis).
 * This looks one step back: cron walks the chain the site charges on for
 * Transfer events of its tokens (USDC, EURC) sent by an address on OFAC's
 * SDN list, and keeps who got them. A payer among them is logged as a
 * warning, at the sale and when the transfer is found later; it is never
 * refused here: an admin looks and, if it is so, puts it on our deny list
 * (`drush ombu:screen deny`).
 *
 * Why not more: USDC is fungible, so "this token's history" has no meaning,
 * and any wallet can be sent dust from a tainted one by anyone. Only the
 * first hop, and only above a minimum ($settings['ombu_exposure_min'], in
 * atomic units, 1 USDC by default), so a few cents sent on purpose do not
 * mark a buyer.
 *
 * What it does not know: the date each address went on the list (OFAC's
 * CSV has none), so a transfer from before the listing counts too, and the
 * reviewer judges it; and the addresses OFAC lists only for other chains.
 *
 * The walk: forward from where it stopped (it starts at the chain's head the
 * first time), then, with what is left of the run, the history behind that
 * start when `drush ombu:exposure backfill` asked for it. Arc's public node
 * answers eth_getLogs for 10,000 blocks at most; a call asks for STEP.
 */
final class Exposure implements EventSubscriberInterface {

  /**
   * Blocks one eth_getLogs asks for.
   */
  public const STEP = 9000;

  /**
   * The Transfer event's topic: keccak256 of its signature.
   */
  private const TRANSFER = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

  /**
   * Atomic units below which a transfer is not counted: 1 USDC.
   */
  private const MIN = 1000000;

  /**
   * Recipient => [hit key => hit]: what was found.
   */
  private readonly KeyValueStoreInterface $hits;

  /**
   * Where the walks are: "next:<network>" and "backfill:<network>".
   */
  private readonly KeyValueStoreInterface $cursors;

  /**
   * Waits seconds; a test passes one that does not.
   */
  private readonly \Closure $sleep;

  public function __construct(
    private readonly ClientInterface $http,
    KeyValueFactoryInterface $keyValue,
    private readonly Connection $database,
    private readonly LoggerInterface $logger,
    private readonly Settings $settings,
    private readonly Ofac $ofac,
    ?\Closure $sleep = NULL,
  ) {
    $this->sleep = $sleep ?? sleep(...);
    $this->hits = $keyValue->get('ombu.exposure');
    $this->cursors = $keyValue->get('ombu.exposure_cursor');
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [PaymentEvent::class => 'onPayment'];
  }

  /**
   * A settled sale from an exposed wallet: a warning, for review.
   */
  public function onPayment(PaymentEvent $event): void {
    $payer = (string) ($event->entry['payer'] ?? '');
    if ($event->status() === 'settled' && $payer !== '' && ($hits = $this->exposed($payer))) {
      $this->warn($payer, $hits, 'paid us');
    }
  }

  /**
   * Walks up to $calls stretches of STEP blocks; what it found and where.
   *
   * @return array{found: int, next: int, backfill: ?array{0: int, 1: int}}
   *   Hits recorded now, the next block forward, the history left (from,
   *   to), NULL when none was asked or it is done.
   *
   * @throws \RuntimeException
   *   When the node cannot be asked; the cursors stay where the last
   *   stretch that worked left them.
   */
  public function scan(string $network, int $calls): array {
    $rpc = $this->rpcUrl($network);
    $head = $this->blockNumber($rpc);
    $next = $this->cursors->get("next:$network");
    if ($next === NULL) {
      $next = $head;
      $this->cursors->set("next:$network", $next);
    }
    $found = 0;
    while ($calls > 0 && $next <= $head) {
      $to = min($next + self::STEP - 1, $head);
      $found += $this->stretch($network, $rpc, $next, $to);
      $next = $to + 1;
      $this->cursors->set("next:$network", $next);
      $calls--;
    }
    $backfill = $this->cursors->get("backfill:$network");
    while ($calls > 0 && $backfill) {
      [$from, $to] = $backfill;
      $start = max($from, $to - self::STEP + 1);
      $found += $this->stretch($network, $rpc, $start, $to);
      $backfill = $start > $from ? [$from, $start - 1] : NULL;
      $backfill ? $this->cursors->set("backfill:$network", $backfill) : $this->cursors->delete("backfill:$network");
      $calls--;
    }
    return ['found' => $found, 'next' => $next, 'backfill' => $backfill];
  }

  /**
   * Asks for the history from $from up to where the forward walk started.
   *
   * Newest first, so the recent past is known soonest. Cron goes on with it
   * when one run does not finish it.
   */
  public function backfill(string $network, int $from = 0): void {
    $next = $this->cursors->get("next:$network") ?? $this->blockNumber($this->rpcUrl($network));
    $this->cursors->set("next:$network", $next);
    if ($next > $from) {
      $this->cursors->set("backfill:$network", [$from, $next - 1]);
    }
  }

  /**
   * What reached $address from sanctioned wallets, above the minimum.
   *
   * @return array<string, array{from: string, token: string, amount: string, block: int, tx: string}>
   *   Empty when nothing did.
   */
  public function exposed(string $address): array {
    $hits = $this->hits->get(strtolower($address), []);
    return $hits && gmp_cmp(self::total($hits), $this->min()) >= 0 ? $hits : [];
  }

  /**
   * Every exposed wallet that paid us, with its settled sales.
   *
   * @return array<string, array{sales: int, hits: array}>
   *   Recipient => what it bought and what reached it.
   */
  public function payers(): array {
    $flagged = [];
    foreach (array_keys($this->hits->getAll()) as $address) {
      $hits = $this->exposed($address);
      $sales = $hits ? $this->sales($address) : 0;
      if ($sales > 0) {
        $flagged[$address] = ['sales' => $sales, 'hits' => $hits];
      }
    }
    return $flagged;
  }

  /**
   * Where the walks are, for the command.
   *
   * @return array{next: ?int, backfill: ?array{0: int, 1: int}, recipients: int}
   *   The next block forward, the history left, how many recipients.
   */
  public function status(string $network): array {
    return [
      'next' => $this->cursors->get("next:$network"),
      'backfill' => $this->cursors->get("backfill:$network"),
      'recipients' => count($this->hits->getAll()),
    ];
  }

  /**
   * The EVM addresses on the SDN list in use.
   *
   * The newer of cron's copy and the library's, as x402_pay reads it.
   *
   * @return list<string>
   *   Lower case.
   */
  public function sanctioned(): array {
    $bundled = dirname((string) (new \ReflectionClass(OfacSdn::class))->getFileName()) . '/../resources/ofac-sdn.json';
    $data = self::read($bundled);
    $own = is_file($this->ofac->snapshot()) ? self::read($this->ofac->snapshot()) : NULL;
    if ($own && $own['published'] >= $data['published']) {
      $data = $own;
    }
    $evm = [];
    foreach ($data['addresses'] as $list) {
      foreach ((array) $list as $address) {
        if (is_string($address) && preg_match('/^0x[0-9a-f]{40}$/i', $address)) {
          $evm[strtolower($address)] = TRUE;
        }
      }
    }
    return array_keys($evm);
  }

  /**
   * One eth_getLogs: the Transfers from sanctioned wallets in [$from, $to].
   *
   * @return int
   *   The hits that were new.
   */
  private function stretch(string $network, string $rpc, int $from, int $to): int {
    $senders = array_map(static fn(string $a): string => '0x' . str_pad(substr($a, 2), 64, '0', STR_PAD_LEFT), $this->sanctioned());
    if (!$senders) {
      return 0;
    }
    $logs = $this->rpc($rpc, 'eth_getLogs', [[
      'fromBlock' => '0x' . dechex($from),
      'toBlock' => '0x' . dechex($to),
      'address' => $this->tokens($network),
      'topics' => [self::TRANSFER, $senders],
    ],
    ]);
    $new = 0;
    foreach ((array) $logs as $log) {
      $topics = $log['topics'] ?? [];
      if (count($topics) < 3 || !preg_match('/^0x[0-9a-f]+$/i', (string) ($log['data'] ?? ''))) {
        continue;
      }
      $hit = [
        'from' => '0x' . substr((string) $topics[1], -40),
        'token' => strtolower((string) $log['address']),
        'amount' => self::decimal((string) $log['data']),
        'block' => hexdec((string) $log['blockNumber']),
        'tx' => (string) $log['transactionHash'],
      ];
      $to = strtolower('0x' . substr((string) $topics[2], -40));
      $hits = $this->hits->get($to, []);
      $key = $hit['tx'] . ':' . hexdec((string) ($log['logIndex'] ?? '0x0'));
      if (isset($hits[$key])) {
        continue;
      }
      $hits[$key] = $hit;
      $this->hits->set($to, $hits);
      $new++;
      if (($exposed = $this->exposed($to)) && $this->sales($to) > 0) {
        $this->warn($to, $exposed, 'had paid us before');
      }
    }
    return $new;
  }

  /**
   * The tokens the site takes on $network: its USD one and the extra ones.
   *
   * @return list<string>
   *   Contract addresses.
   */
  private function tokens(string $network): array {
    $tokens = [(string) (Networks::find($network)['asset'] ?? '')];
    foreach (Networks::EXTRA_TOKENS[$network] ?? [] as $token) {
      $tokens[] = (string) $token['asset'];
    }
    return array_values(array_filter($tokens));
  }

  /**
   * The settled sales $address paid, on any network.
   */
  private function sales(string $address): int {
    $query = $this->database->select('x402_pay_log', 'l')
      ->condition('status', 'settled')
      ->where('LOWER(l.payer) = :payer', [':payer' => strtolower($address)]);
    return (int) $query->countQuery()->execute()->fetchField();
  }

  /**
   * One warning line, with the transactions, for the review.
   */
  private function warn(string $address, array $hits, string $what): void {
    $this->logger->warning('Exposure: @address @what and received @total atomic units straight from wallets on OFAC\'s SDN list (@tx). Review it; `drush ombu:screen deny @address` refuses it from now on.', [
      '@address' => $address,
      '@what' => $what,
      '@total' => gmp_strval(self::total($hits)),
      '@tx' => implode(', ', array_column($hits, 'tx')),
    ]);
  }

  /**
   * The minimum, from settings.
   */
  private function min(): int {
    $min = $this->settings->get('ombu_exposure_min', self::MIN);
    return is_numeric($min) ? max(0, (int) $min) : self::MIN;
  }

  /**
   * The node for $network.
   *
   * $settings['ombu_exposure_rpc'][$network], or the library's.
   */
  private function rpcUrl(string $network): string {
    $url = $this->settings->get('ombu_exposure_rpc', [])[$network] ?? Networks::find($network)['rpc'] ?? NULL;
    return is_string($url) && str_starts_with($url, 'https://') ? $url : throw new \RuntimeException("Exposure: no node for $network.");
  }

  /**
   * The chain's head.
   */
  private function blockNumber(string $rpc): int {
    return (int) hexdec((string) $this->rpc($rpc, 'eth_blockNumber', []));
  }

  /**
   * One JSON-RPC call.
   *
   * @throws \RuntimeException
   *   On an error or no answer.
   */
  private function rpc(string $url, string $method, array $params): mixed {
    // A public node answers 429 to a walk that asks fast: it waits 2, 4,
    // 8, 16 seconds before giving up (the cursors keep what was done).
    for ($try = 0;; $try++) {
      try {
        $response = $this->http->request('POST', $url, [
          'timeout' => 30,
          'json' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
        ]);
        break;
      }
      catch (ClientException $e) {
        if ($e->getResponse()->getStatusCode() !== 429 || $try >= 4) {
          throw new \RuntimeException("Exposure: $method: " . $e->getMessage(), 0, $e);
        }
        ($this->sleep)(2 ** ($try + 1));
      }
      catch (\Throwable $e) {
        throw new \RuntimeException("Exposure: $method: " . $e->getMessage(), 0, $e);
      }
    }
    $body = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($body) || isset($body['error']) || !array_key_exists('result', $body)) {
      throw new \RuntimeException("Exposure: $method: " . (string) ($body['error']['message'] ?? 'no answer'));
    }
    return $body['result'];
  }

  /**
   * What the hits add up to, in atomic units.
   */
  private static function total(array $hits): \GMP {
    $total = gmp_init(0);
    foreach ($hits as $hit) {
      $total = gmp_add($total, gmp_init((string) $hit['amount'], 10));
    }
    return $total;
  }

  /**
   * A 0x-hex uint256 as a decimal string.
   */
  private static function decimal(string $hex): string {
    return gmp_strval(gmp_init(ltrim(substr($hex, 2), '0') ?: '0', 16));
  }

  /**
   * An SDN snapshot file.
   *
   * @return array{published: string, addresses: array}
   *   As the library writes it.
   */
  private static function read(string $file): array {
    $data = json_decode((string) @file_get_contents($file), TRUE);
    if (!is_array($data) || !is_string($data['published'] ?? NULL) || !is_array($data['addresses'] ?? NULL)) {
      throw new \RuntimeException("Exposure: $file is not an SDN snapshot.");
    }
    return $data;
  }

}
