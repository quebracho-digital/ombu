<?php

declare(strict_types=1);

namespace Drupal\ombu\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Every page worth reading once, for the crawlers that ask for it.
 *
 * /sitemap.xml lists the market's own pages and every public listing (its
 * address, when it last changed, and the same page as markdown). A crawler
 * that reads this needs no filter to find a listing, which is the point:
 * the filtered views of the market are copies of it (see
 * CatalogueController::markdown()).
 *
 * Up to sitemap_chunk URLs (ombu.crawler, 10,000 by default) it is one
 * file; beyond that /sitemap.xml is an index of /sitemap/N.xml files, the
 * first with the market's pages and each with its share of the listings
 * (the protocol allows 50,000 each).
 *
 * The listings come from one query on the tables, not from loading each
 * product: the file is rebuilt whenever a listing changes, and the importers
 * change them all the time. It does not depend on who asks, but its
 * addresses carry the host that was asked for, so it is cached as one page
 * per host (url.site), tagged with the products and the aliases it was built
 * from.
 */
final class SitemapController implements ContainerInjectionInterface {

  use AutowireTrait;

  /**
   * How long Drupal's page cache may keep a sitemap, without a change.
   */
  private const MAX_AGE = 3600;

  /**
   * Pages of the site, besides the market's, that agents may want.
   */
  private const STATIC_PAGES = ['/terms', '/privacy'];

  /**
   * The market's pages, once per request.
   *
   * @var string[]|null
   */
  private ?array $static = NULL;

  public function __construct(
    private readonly Connection $database,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
    private readonly PathValidatorInterface $pathValidator,
  ) {}

  /**
   * The sitemap: the file, or the index of them.
   */
  public function index(): CacheableResponse {
    $total = $this->count();
    $chunk = $this->chunk();
    if ($total + count($this->staticUrls()) <= $chunk) {
      return $this->urlset(1);
    }
    $pages = $this->files($total);
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
      . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    for ($page = 1; $page <= $pages; $page++) {
      $out .= '  <sitemap><loc>' . $this->escape(Url::fromRoute('ombu.sitemap_page', ['file' => $page . '.xml'], ['absolute' => TRUE])->toString()) . "</loc></sitemap>\n";
    }
    return $this->response($out . "</sitemapindex>\n");
  }

  /**
   * The Nth file of the index: /sitemap/N.xml.
   */
  public function page(string $file): CacheableResponse {
    $page = (int) $file;
    $pages = $this->files($this->count());
    if ($page < 1 || $page > $pages) {
      throw new NotFoundHttpException();
    }
    return $this->urlset($page);
  }

  /**
   * How many files hold the market's pages and this many listings.
   */
  private function files(int $listings): int {
    return max(1, (int) ceil(($listings + count($this->staticUrls())) / $this->chunk()));
  }

  /**
   * One file: the market's pages (in the first) and a share of the listings.
   */
  private function urlset(int $page): CacheableResponse {
    $chunk = $this->chunk();
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
      . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    // In a single file the market's pages and all the listings share it; in
    // an index the first file holds the pages and then fills up with listings.
    $static = $page === 1 ? $this->staticUrls() : [];
    foreach ($static as $url) {
      $out .= '  <url><loc>' . $this->escape($url) . "</loc></url>\n";
    }
    $first = $page === 1 ? 0 : ($page - 1) * $chunk - count($this->staticUrls());
    $length = $page === 1 ? $chunk - count($static) : $chunk;
    $base = rtrim(Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(), '/');
    foreach ($this->listings($first, $length) as [$path, $changed]) {
      $url = $base . $this->encode($path);
      $out .= '  <url><loc>' . $this->escape($url) . '</loc><lastmod>' . gmdate('c', (int) $changed) . '</lastmod>'
        . '<xhtml:link rel="alternate" type="text/markdown" href="' . $this->escape($url . '.md') . '"/></url>' . "\n";
    }
    return $this->response($out . "</urlset>\n");
  }

  /**
   * The market's own pages, and the terms and privacy if the site has them.
   *
   * @return string[]
   *   Absolute addresses.
   */
  private function staticUrls(): array {
    return $this->static ??= $this->buildStaticUrls();
  }

  /**
   * The market's own pages, asked of the router.
   *
   * @return string[]
   *   Absolute addresses.
   */
  private function buildStaticUrls(): array {
    $urls = [
      Url::fromRoute('view.market.page_1', [], ['absolute' => TRUE])->toString(),
      CatalogueController::marketMd(),
      Url::fromRoute('ombu.catalogue', [], ['absolute' => TRUE])->toString(),
    ];
    if ($this->pathValidator->isValid('/llms.txt')) {
      $urls[] = Url::fromUri('base:llms.txt', ['absolute' => TRUE])->toString();
    }
    foreach (self::STATIC_PAGES as $path) {
      if ($url = $this->pathValidator->getUrlIfValid($path)) {
        $url->setAbsolute();
        $urls[] = $url->toString();
        $urls[] = $url->toString() . '.md';
      }
    }
    return $urls;
  }

  /**
   * The listings anyone may see: published and not retired.
   *
   * Retirement is not translatable: one row per listing, whatever language
   * it was written in.
   */
  private function listingQuery(): SelectInterface {
    $query = $this->database->select('commerce_product_field_data', 'p')
      ->condition('p.type', 'listing')
      ->condition('p.status', 1)
      ->condition('p.default_langcode', 1);
    $query->leftJoin('commerce_product__field_retired', 'r', 'r.entity_id = p.product_id AND r.deleted = 0');
    $query->condition($query->orConditionGroup()->isNull('r.field_retired_value')->condition('r.field_retired_value', 0));
    return $query;
  }

  /**
   * How many listings there are.
   */
  private function count(): int {
    return (int) $this->listingQuery()->countQuery()->execute()->fetchField();
  }

  /**
   * A share of the listings: [path, changed], in the order they were made.
   *
   * @return array<int, array{string, int}>
   *   The path is the listing's alias, or /product/ID without one.
   */
  private function listings(int $offset, int $length): array {
    if ($length < 1) {
      return [];
    }
    $query = $this->listingQuery()->fields('p', ['product_id', 'changed'])->orderBy('p.product_id')->range($offset, $length);
    $rows = $query->execute()->fetchAllKeyed();
    if (!$rows) {
      return [];
    }
    $paths = array_map(fn($id) => "/product/$id", array_keys($rows));
    // The aliases of this share, in the language the site answers in.
    $aliases = [];
    $default = $this->languageManager->getDefaultLanguage()->getId();
    foreach (array_chunk($paths, 500) as $some) {
      $found = $this->database->select('path_alias', 'a')
        ->fields('a', ['path', 'alias'])
        ->condition('a.path', $some, 'IN')
        ->condition('a.status', 1)
        ->condition('a.langcode', [$default, 'und'], 'IN')
        ->orderBy('a.id')
        ->execute()->fetchAllKeyed();
      $aliases += $found;
    }
    $out = [];
    foreach ($rows as $id => $changed) {
      $out[] = [$aliases["/product/$id"] ?? "/product/$id", (int) $changed];
    }
    return $out;
  }

  /**
   * A path as an address: each part percent-encoded, the slashes kept.
   *
   * An alias is whatever the title was (spaces, accents), and a sitemap with
   * an address that is not valid is refused whole.
   */
  private function encode(string $path): string {
    return implode('/', array_map('rawurlencode', explode('/', $path)));
  }

  /**
   * The URLs a file may hold (ombu.crawler: sitemap_chunk).
   */
  private function chunk(): int {
    return max(10, min(50000, (int) ($this->configFactory->get('ombu.crawler')->get('sitemap_chunk') ?? 10000)));
  }

  /**
   * The same for everyone: cached as a page until a listing or alias changes.
   */
  private function response(string $xml): CacheableResponse {
    // Drupal's page cache keeps it for MAX_AGE or until a tag is invalidated;
    // what browsers and proxies keep is the site's page cache max age
    // (Cache-Control comes from system.performance, not from here).
    $response = new CacheableResponse($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    $response->addCacheableDependency((new CacheableMetadata())
      ->setCacheContexts(['url.site'])
      ->setCacheTags(['commerce_product_list', 'path_alias_list', 'config:ombu.crawler', 'config:system.site'])
      ->setCacheMaxAge(self::MAX_AGE));
    return $response;
  }

  /**
   * Text for an XML element or attribute.
   */
  private function escape(string $text): string {
    return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

}
