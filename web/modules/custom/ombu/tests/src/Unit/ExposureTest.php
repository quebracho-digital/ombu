<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\StatementInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\MemoryStorage;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Drupal\ombu\Screening\Exposure;
use Drupal\Tests\UnitTestCase;
use Drupal\x402_pay\Event\PaymentEvent;
use Drupal\x402_pay\Ofac;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Quebracho\X402\ListSync;
use Symfony\Component\HttpFoundation\Request;

/**
 * One hop back from a sanctioned wallet: the walk, the minimum, the warning.
 */
#[Group('ombu')]
final class ExposureTest extends UnitTestCase {

  private const ARC = 'eip155:5042';
  private const BUYER = '0x589a2314a2E05F45e40C4823Da3Ba58D421dB3d8';
  private const DUSTED = '0x0000000000000000000000000000000000000abc';

  /**
   * The requests sent, in order.
   */
  private array $sent = [];

  /**
   * The seconds waited.
   */
  private array $slept = [];

  /**
   * The key/value collections, kept across services of one test.
   */
  private array $stores = [];

  /**
   * An Exposure over the given answers; $sales is what x402_pay's log counts.
   */
  private function exposure(array $answers, LoggerInterface $logger, int $sales = 0, array $settings = []): Exposure {
    $stack = HandlerStack::create(new MockHandler($answers));
    $stack->push(Middleware::history($this->sent));
    $keyValue = $this->createMock(KeyValueFactoryInterface::class);
    $keyValue->method('get')->willReturnCallback(fn(string $c) => $this->stores[$c] ??= new MemoryStorage($c));
    $statement = $this->createMock(StatementInterface::class);
    $statement->method('fetchField')->willReturn($sales);
    $count = $this->createMock(SelectInterface::class);
    $count->method('execute')->willReturn($statement);
    $select = $this->createMock(SelectInterface::class);
    $select->method('condition')->willReturnSelf();
    $select->method('where')->willReturnSelf();
    $select->method('countQuery')->willReturn($count);
    $database = $this->createMock(Connection::class);
    $database->method('select')->willReturn($select);
    // No snapshot of cron's: the list shipped with the library.
    $ofac = new Ofac($this->createMock(StateInterface::class), $this->createMock(TimeInterface::class), $logger, $this->createMock(ListSync::class), new Settings(['file_private_path' => '/nonexistent']), 'sites/default');
    return new Exposure(new Client(['handler' => $stack]), $keyValue, $database, $logger, new Settings($settings), $ofac, function (int $s): void {
      $this->slept[] = $s;
    });
  }

  /**
   * A JSON-RPC answer.
   */
  private static function answer(mixed $result): Response {
    return new Response(200, [], (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $result]));
  }

  /**
   * A Transfer log from $from to $to of $amount atomic units.
   */
  private static function log(string $from, string $to, int $amount, string $tx, int $index = 0): array {
    $word = static fn(string $a): string => '0x' . str_pad(strtolower(substr($a, 2)), 64, '0', STR_PAD_LEFT);
    return [
      'address' => '0x3600000000000000000000000000000000000000',
      'topics' => ['0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef', $word($from), $word($to)],
      'data' => '0x' . str_pad(dechex($amount), 64, '0', STR_PAD_LEFT),
      'blockNumber' => '0x64',
      'transactionHash' => $tx,
      'logIndex' => '0x' . dechex($index),
    ];
  }

  /**
   * The body of the n-th request.
   */
  private function body(int $n): array {
    return json_decode((string) $this->sent[$n]['request']->getBody(), TRUE);
  }

  /**
   * The walk keeps what reached each wallet from a sanctioned one.
   *
   * The first walk starts at the head and asks for the sanctioned senders on
   * the site's tokens; dust is kept apart.
   */
  public function testTheWalkRecordsWhatReachedWallets(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->never())->method('warning');
    $exposure = $this->exposure([], $logger);
    $sanctioned = $exposure->sanctioned()[0];
    $this->assertMatchesRegularExpression('/^0x[0-9a-f]{40}$/', $sanctioned);

    $exposure = $this->exposure([
      self::answer('0x64'),
      self::answer([
        self::log($sanctioned, self::BUYER, 2000000, '0xaa'),
        self::log($sanctioned, self::DUSTED, 500000, '0xbb'),
      ]),
    ], $logger);
    $result = $exposure->scan(self::ARC, 5);
    $this->assertSame(['found' => 2, 'next' => 101, 'backfill' => NULL], $result);

    $filter = $this->body(1)['params'][0];
    $this->assertSame('eth_getLogs', $this->body(1)['method']);
    $this->assertSame(['0x64', '0x64'], [$filter['fromBlock'], $filter['toBlock']]);
    $this->assertContains('0x3600000000000000000000000000000000000000', $filter['address']);
    $this->assertCount(2, $filter['address'], 'USDC and EURC on Arc.');
    $this->assertContains('0x' . str_pad(substr($sanctioned, 2), 64, '0', STR_PAD_LEFT), $filter['topics'][1]);

    $hits = $exposure->exposed(strtoupper(self::BUYER));
    $this->assertCount(1, $hits);
    $this->assertSame('2000000', reset($hits)['amount']);
    $this->assertSame([], $exposure->exposed(self::DUSTED), 'Half a USDC is under the minimum.');

    // The same log again is not a second hit; the walk goes on from 101.
    $this->sent = [];
    $again = $this->exposure([
      self::answer('0x66'),
      self::answer([self::log($sanctioned, self::BUYER, 2000000, '0xaa')]),
    ], $logger);
    $this->assertSame(0, $again->scan(self::ARC, 5)['found']);
    $filter = $this->body(1)['params'][0];
    $this->assertSame(['0x65', '0x66'], [$filter['fromBlock'], $filter['toBlock']]);
  }

  /**
   * The minimum is a setting; the dusted wallet counts when it is lower.
   */
  public function testTheMinimumIsSet(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $sanctioned = $this->exposure([], $logger)->sanctioned()[0];
    $exposure = $this->exposure([
      self::answer('0x64'),
      self::answer([self::log($sanctioned, self::DUSTED, 500000, '0xbb')]),
    ], $logger, 0, ['ombu_exposure_min' => 100000]);
    $exposure->scan(self::ARC, 1);
    $this->assertCount(1, $exposure->exposed(self::DUSTED));
  }

  /**
   * A transfer found to a wallet that paid us, and a sale from one: warned.
   */
  public function testPayersAreWarnedNeverRefused(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->exactly(2))->method('warning')
      ->with($this->stringContains('Exposure:'), $this->callback(fn(array $c) => $c['@address'] === strtolower(self::BUYER) || $c['@address'] === self::BUYER));
    $sanctioned = $this->exposure([], $this->createMock(LoggerInterface::class))->sanctioned()[0];
    $exposure = $this->exposure([
      self::answer('0x64'),
      self::answer([self::log($sanctioned, self::BUYER, 2000000, '0xaa')]),
    ], $logger, 3);
    $exposure->scan(self::ARC, 1);
    $this->assertSame([strtolower(self::BUYER)], array_keys($exposure->payers()));

    $exposure->onPayment(new PaymentEvent(['status' => 'settled', 'payer' => self::BUYER], Request::create('/')));
    // A sale that did not settle says nothing.
    $exposure->onPayment(new PaymentEvent(['status' => 'failed', 'payer' => self::BUYER], Request::create('/')));
  }

  /**
   * The history goes back from the start, newest first, a stretch a call.
   */
  public function testTheHistoryIsWalkedBackwards(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $head = self::answer('0x' . dechex(20000));
    $exposure = $this->exposure([$head, $head, self::answer([]), self::answer([]), $head, self::answer([])], $logger);
    $exposure->backfill(self::ARC, 5000);
    // One call forward (block 20000), one back: 11000 to 19999.
    $result = $exposure->scan(self::ARC, 2);
    $this->assertSame([5000, 19999 - Exposure::STEP], $result['backfill']);
    $back = $this->body(3)['params'][0];
    $this->assertSame(
      [dechex(20000 - Exposure::STEP), dechex(19999)],
      [substr($back['fromBlock'], 2), substr($back['toBlock'], 2)],
    );

    // The last stretch stops at $from and the history is done.
    $this->assertNull($exposure->scan(self::ARC, 5)['backfill']);
    $this->assertSame(dechex(5000), substr($this->body(5)['params'][0]['fromBlock'], 2));
    $this->assertCount(6, $this->sent);
  }

  /**
   * A node that answers 429 is asked again after a wait.
   *
   * One that keeps refusing stops the walk where it was.
   */
  public function testRateLimitsAreWaitedOut(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $limited = static fn() => new Response(429, [], '{"jsonrpc":"2.0","id":1,"error":{"code":-32005,"message":"rate limit exceeded"}}');
    $exposure = $this->exposure([$limited(), self::answer('0x64'), self::answer([])], $logger);
    $this->assertSame(101, $exposure->scan(self::ARC, 1)['next']);
    $this->assertSame([2], $this->slept);

    $this->slept = [];
    $stuck = $this->exposure([self::answer('0x70'), $limited(), $limited(), $limited(), $limited(), $limited()], $logger);
    try {
      $stuck->scan(self::ARC, 1);
      $this->fail('A node that keeps refusing stops the walk.');
    }
    catch (\RuntimeException $e) {
      $this->assertStringContainsString('429', $e->getMessage());
    }
    $this->assertSame([2, 4, 8, 16], $this->slept);
    $this->assertSame(101, $stuck->status(self::ARC)['next'], 'The cursor stays where the last stretch left it.');
  }

}
