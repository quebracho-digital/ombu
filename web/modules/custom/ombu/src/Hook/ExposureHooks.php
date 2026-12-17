<?php

declare(strict_types=1);

namespace Drupal\ombu\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ombu\Sales;
use Drupal\ombu\Screening\Exposure;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cron walks the chain for transfers from sanctioned wallets (Exposure).
 */
final class ExposureHooks {

  /**
   * Stretches of Exposure::STEP blocks one cron run asks for.
   *
   * Arc makes some 10,000 blocks in a cron interval of an hour or two; 40
   * stretches keep up and leave room for the history.
   */
  private const CALLS = 40;

  public function __construct(
    private readonly Exposure $exposure,
    #[Autowire(service: 'logger.channel.ombu')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * One walk on the network the site charges. Never throws: cron goes on.
   */
  #[Hook('cron')]
  public function cron(): void {
    if (!$network = Sales::network()) {
      return;
    }
    try {
      $this->exposure->scan($network, self::CALLS);
    }
    catch (\Throwable $e) {
      $this->logger->warning('Exposure: the walk stopped, it goes on next cron: @error', ['@error' => $e->getMessage()]);
    }
  }

}
