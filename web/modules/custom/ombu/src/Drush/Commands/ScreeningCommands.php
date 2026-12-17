<?php

declare(strict_types=1);

namespace Drupal\ombu\Drush\Commands;

use Drupal\ombu\Sales;
use Drupal\ombu\Screening\Exposure;
use Drupal\ombu\Screening\ScreeningLists;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ombú's own lists of wallets: who buys nothing here, who is not asked.
 */
final class ScreeningCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    #[Autowire(service: 'ombu.screening_lists')]
    private readonly ScreeningLists $lists,
    #[Autowire(service: 'ombu.exposure')]
    private readonly Exposure $exposure,
  ) {
    parent::__construct();
  }

  /**
   * Lists our allow and deny lists, or puts a wallet on one (or off both).
   */
  #[CLI\Command(name: 'ombu:screen')]
  #[CLI\Argument(name: 'action', description: 'list, deny, allow, remove or check.')]
  #[CLI\Argument(name: 'address', description: 'The wallet (EVM or Solana).')]
  #[CLI\Usage(name: 'drush ombu:screen deny 0x1234…', description: 'This wallet buys nothing on Ombú from now on.')]
  #[CLI\Usage(name: 'drush ombu:screen check 0x1234…', description: 'What a sale would say of it (OFAC, our lists, Chainalysis if there is a key).')]
  public function screen(string $action = 'list', string $address = ''): void {
    if ($action === 'list') {
      foreach ($this->lists->lists() as $list => $addresses) {
        $this->io()->writeln("$list (" . count($addresses) . ')');
        foreach ($addresses as $one) {
          $this->io()->writeln("  $one");
        }
      }
      $this->io()->writeln('Lists in ' . $this->lists->dir());
      return;
    }
    if ($address === '') {
      throw new \InvalidArgumentException('Which address?');
    }
    if ($action === 'check') {
      $this->io()->writeln($this->lists->check($address) ?? 'clear');
      return;
    }
    if (!in_array($action, ['deny', 'allow', 'remove'], TRUE)) {
      throw new \InvalidArgumentException("Unknown action: $action (list, deny, allow, remove or check).");
    }
    $this->lists->place($address, $action === 'remove' ? NULL : $action);
    $this->io()->writeln($action === 'remove' ? "$address is on no list of ours." : "$address is on our $action list.");
  }

  /**
   * Payers that got money straight from a sanctioned wallet, and the walk.
   */
  #[CLI\Command(name: 'ombu:exposure')]
  #[CLI\Argument(name: 'action', description: 'list (exposed wallets that paid us), status, scan (walk now) or backfill (the history too).')]
  #[CLI\Option(name: 'calls', description: 'Stretches of 9,000 blocks to ask for (scan, backfill).')]
  #[CLI\Option(name: 'from', description: 'First block of the history (backfill).')]
  #[CLI\Usage(name: 'drush ombu:exposure', description: 'Who paid us and received USDC straight from a wallet on OFAC\'s list.')]
  #[CLI\Usage(name: 'drush ombu:exposure backfill --calls=5000', description: 'Walks the whole chain behind the start; cron goes on if it stops.')]
  public function exposure(string $action = 'list', array $options = ['calls' => 100, 'from' => 0]): void {
    $network = Sales::network() ?? throw new \RuntimeException('The site charges on no network.');
    if ($action === 'list') {
      $flagged = $this->exposure->payers();
      foreach ($flagged as $address => ['sales' => $sales, 'hits' => $hits]) {
        $this->io()->writeln("$address: $sales sales");
        foreach ($hits as $hit) {
          $this->io()->writeln("  {$hit['amount']} of {$hit['token']} from {$hit['from']}, block {$hit['block']}, {$hit['tx']}");
        }
      }
      $this->io()->writeln(count($flagged) . ' to review. `drush ombu:screen deny <address>` refuses one.');
      return;
    }
    if ($action === 'backfill') {
      $this->exposure->backfill($network, (int) $options['from']);
    }
    elseif ($action !== 'scan' && $action !== 'status') {
      throw new \InvalidArgumentException("Unknown action: $action (list, status, scan or backfill).");
    }
    if ($action !== 'status') {
      $result = $this->exposure->scan($network, max(1, (int) $options['calls']));
      $this->io()->writeln("{$result['found']} new transfers from sanctioned wallets.");
    }
    $status = $this->exposure->status($network);
    $left = $status['backfill'] ? "blocks {$status['backfill'][0]} to {$status['backfill'][1]}" : 'none';
    $this->io()->writeln("$network: next block {$status['next']}, history left: $left, {$status['recipients']} recipients known.");
  }

}
