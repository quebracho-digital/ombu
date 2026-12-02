<?php

declare(strict_types=1);

namespace Drupal\ombu\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Url;
use Drupal\ombu\Controller\CatalogueController;
use Drupal\x402_pay\PaymentHeaders;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Asks a crawler that walks the market's filters to slow down.
 *
 * The filtered views of the market are copies of the whole market, and
 * each one costs a search; a crawler that follows every combination can
 * ask for a few each second (one did, for hours). The views do not offer
 * those links any more, so this is the second line: a client that says it
 * is a crawler (its user agent), and asks for a filtered /market.md,
 * /market.json or /market as markdown more than "limit" times in "window"
 * seconds (ombu.crawler), is answered 429 with Retry-After, and told where
 * to read everything.
 *
 * Counted by user agent, not by address: behind Cloudflare and the proxy
 * every request comes from the same few addresses. A user agent is chosen
 * by the client, so this is courtesy, not defence: the rate limit in front
 * of the site (deploy/CRAWLERS.md) is the defence.
 *
 * Never counted: a browser (its user agent says neither "bot", "crawler"
 * nor "spider"), the unfiltered or merely paged market, anything but GET
 * and HEAD, and a request that brings a payment.
 */
final class CrawlerThrottleSubscriber implements EventSubscriberInterface {

  /**
   * The market as a machine reads it, with or without a language prefix.
   *
   * /market.md and /market.json; /market only when it is asked for markdown
   * (the same search, as /market.md).
   */
  private const PATH = '#^(/[a-z]{2}(-[a-z]+)?)?/market(\.md|\.json)?$#';

  public function __construct(
    private readonly FloodInterface $flood,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Before routing (32): the answer needs neither the router nor a search.
    return [KernelEvents::REQUEST => ['onRequest', 100]];
  }

  /**
   * Answers 429 to a crawler that went past its share.
   */
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$event->isMainRequest() || !$request->isMethodSafe() || !preg_match(self::PATH, $request->getPathInfo(), $path)
      || $request->headers->has(PaymentHeaders::SIGNATURE) || !CatalogueController::isFiltered($request->query->all())) {
      return;
    }
    // People's /market is not a machine's read of it.
    if (!isset($path[3]) && !str_contains((string) $request->headers->get('Accept'), 'text/markdown')) {
      return;
    }
    $config = $this->configFactory->get('ombu.crawler');
    $agent = (string) $request->headers->get('User-Agent');
    if ($agent === '' || !@preg_match((string) ($config->get('pattern') ?? '/bot|crawler|spider/i'), $agent)) {
      return;
    }
    $limit = (int) ($config->get('limit') ?? 20);
    $window = max(1, (int) ($config->get('window') ?? 60));
    $who = self::who($agent);
    if ($this->flood->isAllowed('ombu.crawler', $limit, $window, $who)) {
      $this->flood->register('ombu.crawler', $window, $who);
      return;
    }
    $event->setResponse($this->answer($request, $window));
  }

  /**
   * The crawler's name: its user agent without versions and contact links.
   */
  private static function who(string $agent): string {
    return strtolower(substr(preg_replace('#[/;(].*$#s', '', trim($agent)) ?: $agent, 0, 60));
  }

  /**
   * One line of markdown: what happened and where to read it all.
   */
  private function answer(Request $request, int $window): Response {
    $sitemap = Url::fromRoute('ombu.sitemap', [], ['absolute' => TRUE])->toString();
    $market = CatalogueController::marketMd();
    $response = new Response("Too many filtered requests from this crawler; try again in $window seconds. Every listing is in the sitemap ($sitemap), and the whole market pages with $market?offset=N: no filters needed.\n", 429, [
      'Content-Type' => 'text/markdown; charset=utf-8',
      'Retry-After' => (string) $window,
      'Cache-Control' => 'no-store',
    ]);
    return $response;
  }

}
