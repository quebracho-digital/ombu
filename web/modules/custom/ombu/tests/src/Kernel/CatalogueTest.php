<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Kernel;

use Mcp\Exception\ToolCallException;
use Mcp\Server\ClientGateway;
use Drupal\commerce_product\Entity\Product;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\ombu\Controller\CatalogueController;
use Drupal\ombu\EventSubscriber\CrawlerThrottleSubscriber;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\taxonomy\Entity\Term;
use Drupal\Tests\commerce\Kernel\CommerceKernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\x402_pay\PaymentHeaders;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Drupal\ombu\Mcp\McpGuide;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * /market.json: the facets people get on /market, for agents.
 */
#[Group('ombu')]
#[RunTestsInSeparateProcesses]
final class CatalogueTest extends CommerceKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_product', 'commerce_order', 'commerce_cart', 'commerce_number_pattern',
    'state_machine', 'profile', 'entity_reference_revisions', 'comment', 'taxonomy',
    'link', 'text', 'filter', 'options', 'key', 'x402_pay', 'ombu', 'file', 'image', 'views',
    'search_api', 'search_api_db', 'facets', 'better_exposed_filters', 'facets_exposed_filters', 'language', 'mcp_server',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('commerce_product');
    $this->installEntitySchema('commerce_product_variation');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('search_api_task');
    $this->installSchema('search_api', ['search_api_item']);
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['commerce_product', 'comment', 'search_api', 'ombu']);
    \Drupal::moduleHandler()->loadInclude('ombu', 'install');
    _ombu_config('optional', ['search_api.server.market_db', 'search_api.index.listings', 'views.view.market']);
    \Drupal::service('router.builder')->rebuild();
    Role::create(['id' => AccountInterface::ANONYMOUS_ROLE, 'label' => 'Anonymous'])
      ->grantPermission('view commerce_product')
      ->save();

    $this->listing('Weather', 'Web search research', 'Example', ['vanilla'], 'eip155:5042');
    $this->listing('Captcha', 'Infrastructure', 'Sponge', ['gateway'], 'eip155:8453');
    $this->listing('Gas', 'Infrastructure', 'Example', ['vanilla', 'gateway'], 'eip155:8453');
    $this->listing('Gone', 'Infrastructure', 'Example', ['vanilla'], 'eip155:8453', retired: TRUE);
    \Drupal::entityTypeManager()->getStorage('search_api_index')->load('listings')->indexItems();
  }

  /**
   * Tests that filters by name like market and counts every facet.
   */
  public function testFiltersByNameLikeMarketAndCountsEveryFacet(): void {
    $page = $this->get('/market.json?category=INFRASTRUCTURE&payment[]=vanilla');
    $this->assertSame(['Gas'], $this->titles($page));
    // A facet counts its other values as if it were not filtered: picking
    // one more widens the search.
    $this->assertSame(['gateway' => 2, 'vanilla' => 1], $this->counts($page, 'payment'));
    $this->assertSame(['Infrastructure' => 1, 'Web search research' => 1], $this->counts($page, 'category'));
  }

  /**
   * An imported listing's bazaar schema is in the catalogue, as an object.
   */
  public function testTheCatalogueCarriesTheBazaarSchema(): void {
    $weather = Product::loadMultiple(\Drupal::entityQuery('commerce_product')->accessCheck(FALSE)->condition('title', 'Weather')->execute());
    $weather = reset($weather);
    $weather->set('field_bazaar_schema', '{"type":"object","properties":{"city":{"type":"string"},"extra":{}}}')->save();

    $items = $this->get('/market.json?limit=100')['items'];
    $schemas = array_column(array_column($items, 'metadata'), 'inputSchema', 'description');
    $this->assertSame('string', $schemas['Weather']['properties']['city']['type']);
    $this->assertNull($schemas['Gas']);
    $response = $this->container->get('http_kernel')->handle(Request::create('/market.json?limit=100'));
    $this->assertStringContainsString('"extra":{}', $response->getContent());
  }

  /**
   * Tests that mcp tools answer like the catalogue.
   */
  public function testMcpToolsAnswerLikeTheCatalogue(): void {
    $manager = \Drupal::service('plugin.manager.mcp_server.tool');
    $gateway = $this->createMock(ClientGateway::class);
    $search = $manager->createInstance('ombu_search_services')
      ->execute(['search' => 'Captcha', 'category' => 'INFRASTRUCTURE'], $gateway);
    $this->assertSame(['Captcha'], array_column(array_column($search["items"], "metadata"), "description"));
    $this->assertSame(1, $search['pagination']['total']);

    $one = $manager->createInstance('ombu_get_service')->execute(['id' => 2], $gateway);
    $this->assertSame('Captcha', $one['metadata']['description']);
    $this->expectException(ToolCallException::class);
    $manager->createInstance('ombu_get_service')->execute(['id' => 999], $gateway);
  }

  /**
   * Tests that a role that cannot view listings does not find them.
   */
  public function testRoleThatCannotViewListingsDoesNotFindThem(): void {
    $this->assertNotEmpty($this->titles($this->get('/market.json')));
    // The index keeps who may view each item (role_access): take the
    // permission away, index again, and the search finds nothing.
    Role::load(AccountInterface::ANONYMOUS_ROLE)->revokePermission('view commerce_product')->save();
    // This process remembers who could view before; a new one would not.
    \Drupal::entityTypeManager()->getAccessControlHandler('commerce_product')->resetCache();
    $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load('listings');
    $index->reindex();
    $index->indexItems();
    $this->assertSame([], $this->titles($this->get('/market.json')));
  }

  /**
   * Tests that the market is filtered by the wallet a listing pays.
   */
  public function testTheMarketIsFilteredByTheWalletListingPays(): void {
    $wallet = '0x00000000000000000000000000000000000000AA';
    $accepts = fn(string $payTo) => json_encode([
      ['scheme' => 'exact', 'network' => 'eip155:8453', 'asset' => '0x833589fcd6edb6e08f4c7c32d4f71b54bda02913', 'payTo' => $payTo, 'amount' => '1000'],
    ]);
    foreach (['Quote' => $wallet, 'Rates' => $wallet, 'Other' => '0x00000000000000000000000000000000000000bb'] as $title => $payTo) {
      Product::create([
        'type' => 'listing',
        'title' => $title,
        'stores' => [$this->store],
        'field_network' => ['eip155:8453'],
        'field_source' => 'bazaar',
        'field_accepts' => $accepts($payTo),
      ])->save();
    }
    \Drupal::entityTypeManager()->getStorage('search_api_index')->load('listings')->indexItems();

    // However the address is written.
    foreach ([$wallet, strtolower($wallet)] as $asked) {
      $page = $this->get("/market.json?wallet=$asked");
      $this->assertSame(['Quote', 'Rates'], $this->titles($page));
    }
    $this->assertSame(2, $this->counts($this->get('/market.json'), 'wallet')[strtolower($wallet)], 'A facet: each wallet with its listings.');
    $this->assertSame([], $this->titles($this->get('/market.json?wallet=0x' . str_repeat('c', 40))));
  }

  /**
   * Tests that several values match any of them.
   */
  public function testSeveralValuesMatchAnyOfThem(): void {
    $this->assertSame(['Captcha', 'Gas', 'Weather'], $this->titles($this->get('/market.json?provider=Example,Sponge')));
    $this->assertSame(['Captcha', 'Gas', 'Weather'], $this->titles($this->get('/market.json?provider[]=Example&provider[]=Sponge')));
  }

  /**
   * Tests that each facet value links to the narrower search.
   */
  public function testEachFacetValueLinksToTheNarrowerSearch(): void {
    $page = $this->get('/market.json?payment=vanilla');
    $arc = array_values(array_filter($page['facets']['network'], fn($v) => $v['value'] === 'eip155:5042'))[0];
    $this->assertSame('Arc', $arc['label']);
    $this->assertSame(['Weather'], $this->titles($this->get(substr($arc['url'], strpos($arc['url'], '/market.json')))));
    $this->assertStringContainsString('/market?payment=vanilla', urldecode($page['links']['html']));
  }

  /**
   * Tests that the open api lists what the filters hold.
   */
  public function testTheOpenApiListsWhatTheFiltersHold(): void {
    $spec = $this->get('/openapi.json');
    $parameters = array_column($spec['paths']['/market.json']['get']['parameters'], NULL, 'name');
    $this->assertSame(['Infrastructure', 'Web search research'], $parameters['category']['schema']['items']['enum']);
    $this->assertSame(['Example', 'Sponge'], $parameters['provider']['schema']['items']['enum']);
    $this->assertContains('eip155:5042', $parameters['network']['schema']['items']['enum']);
  }

  /**
   * Tests that well known x402 lists only our paid operations.
   */
  public function testWellKnownX402ListsOnlyOurPaidOperations(): void {
    $ours = Product::create([
      'type' => 'listing',
      'title' => 'Mine',
      'stores' => [$this->store],
      'field_source' => 'ours',
      'field_x402_price' => ['enabled' => 1, 'amount' => '0.01'],
    ]);
    $ours->save();
    $page = $this->get('/.well-known/x402');
    $this->assertSame(1, $page['version']);
    $this->assertCount(1, $page['resources']);
    $this->assertStringEndsWith("/x402/commerce_product/{$ours->id()}/full", $page['resources'][0]);
  }

  /**
   * Tests that a retired (unpublished) listing is never listed.
   */
  public function testRetiredIsNotListed(): void {
    $this->assertNotContains('Gone', $this->titles($this->get('/market.json')));
    $this->assertNotContains('Gone', $this->titles($this->get('/market.json?retired=1')));
  }

  /**
   * Tests that the same search as markdown for agents that read pages.
   */
  public function testTheSameSearchAsMarkdownForAgentsThatReadPages(): void {
    $this->listing('Evil](https://evil.example) <b>\\', 'Infrastructure', 'https://evil.example/x', ['vanilla'], 'eip155:8453');
    \Drupal::entityTypeManager()->getStorage('search_api_index')->load('listings')->indexItems();
    foreach (['/market?category=Infrastructure' => 'text/markdown', '/market.md?category=Infrastructure' => '*/*'] as $path => $accept) {
      $request = Request::create($path);
      $request->headers->set('Accept', $accept);
      $response = $this->container->get('http_kernel')->handle($request);
      $this->assertSame(200, $response->getStatusCode(), $path);
      $this->assertStringStartsWith('text/markdown', $response->headers->get('Content-Type'));
      $md = $response->getContent();
      $this->assertMatchesRegularExpression('#^- \[Captcha\]\(http[^)]+\)#m', $md);
      $this->assertStringContainsString('[Gas](', $md);
      $this->assertStringNotContainsString('[Weather]', $md);
      // A seller's title cannot close the link or bring HTML.
      $this->assertStringContainsString('[Evil)(https://evil.example) ‹b›/](', $md);
      // Nor a provider named like a URL become a link: it is in a code span.
      $this->assertStringContainsString(': `https://evil.example/x', $md);
      // It says how to keep reading as markdown, and its links already do.
      $this->assertStringStartsWith('> ', $md);
      $this->assertMatchesRegularExpression('#^- \[Gas\]\(http[^)]+/product/\d+\.md\)#m', $md);
      // A filtered view offers no more filters: the unfiltered market does.
      $this->assertStringNotContainsString("## category\n", $md);
    }
    $md = $this->markdown('/market.md');
    $this->assertMatchesRegularExpression('#\[Web search research\]\(http[^)]*/market\.md\?category[^)&]*Web[^)&]*\)#', $md);
  }

  /**
   * Tests that links go to markdown only where the reader may go.
   */
  public function testLinksGoToMarkdownOnlyWhereTheReaderMayGo(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    // As on the site: the front page is the market.
    $this->config('system.site')->set('page.front', '/market')->save();
    $seen = \Drupal::entityTypeManager()->getStorage('commerce_product')->loadByProperties(['title' => 'Gas']);
    $seen = (int) reset($seen)->id();
    $hidden = Product::create(['type' => 'listing', 'title' => 'Draft', 'stores' => [$this->store], 'status' => FALSE]);
    $hidden->save();
    $hidden = (int) $hidden->id();
    $md = "[a](/product/$seen) [b](http://localhost/product/$seen?ombu_pos=1#x) [c](/product/$hidden) [d](/admin/config)"
      . " [e](https://elsewhere.example/product/$seen) [f](/) [g](/product/$seen.md) [h](/market/?search=a) [i](//elsewhere.example/x)";
    $response = new Response($md, 200, ['Content-Type' => 'text/markdown; charset=utf-8']);
    $event = new ResponseEvent($this->container->get('http_kernel'), Request::create('/terms.md'), HttpKernelInterface::MAIN_REQUEST, $response);
    $this->container->get('ombu.markdown_navigation_subscriber')->onResponse($event);
    $this->assertStringEndsWith("[a](/product/$seen.md) [b](http://localhost/product/$seen.md?ombu_pos=1#x)"
      . " [c](/product/$hidden) [d](/admin/config) [e](https://elsewhere.example/product/$seen)"
      . " [f](/market.md) [g](/product/$seen.md) [h](/market.md?search=a) [i](//elsewhere.example/x)", $response->getContent());
    // What was paid for, or a file, is left as it was.
    foreach ([
      new Response($md, 200, ['Content-Type' => 'text/markdown', PaymentHeaders::RESPONSE => 'x']),
      new BinaryFileResponse(__FILE__, 200, ['Content-Type' => 'text/markdown']),
    ] as $response) {
      $event = new ResponseEvent($this->container->get('http_kernel'), Request::create('/terms.md'), HttpKernelInterface::MAIN_REQUEST, $response);
      $this->container->get('ombu.markdown_navigation_subscriber')->onResponse($event);
      $this->assertSame($response instanceof BinaryFileResponse ? FALSE : $md, $response->getContent());
    }
  }

  /**
   * Tests that links keep their language.
   */
  public function testLinksKeepTheirLanguage(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('es')->save();
    $this->container->get('kernel')->rebuildContainer();
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $this->config('system.site')->set('page.front', '/market')->save();
    $seen = \Drupal::entityTypeManager()->getStorage('commerce_product')->loadByProperties(['title' => 'Gas']);
    $seen = (int) reset($seen)->id();
    $response = new Response("[a](/es/product/$seen) [b](/es) [c](/es/market?search=a)", 200, ['Content-Type' => 'text/markdown']);
    $event = new ResponseEvent($this->container->get('http_kernel'), Request::create('/es/terms.md'), HttpKernelInterface::MAIN_REQUEST, $response);
    $this->container->get('ombu.markdown_navigation_subscriber')->onResponse($event);
    $this->assertStringEndsWith("[a](/es/product/$seen.md) [b](/es/market.md) [c](/es/market.md?search=a)", $response->getContent());
  }

  /**
   * Tests that the footer renders on pages without markdown.
   */
  public function testTheFooterRendersOnPagesWithoutMarkdown(): void {
    $this->enableModules(['llms_txt']);
    \Drupal::service('router.builder')->rebuild();
    // No route: no page reads as markdown, only /llms.txt is linked.
    $build = \Drupal::service('plugin.manager.block')->createInstance('ombu_agents')->build();
    $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('/llms.txt', $html);
    $this->assertStringNotContainsString('text/markdown', $html);
  }

  /**
   * The markdown of a GET, with its response.
   */
  private function markdown(string $path, array $headers = []): string {
    return $this->markdownResponse($path, $headers)->getContent();
  }

  /**
   * The markdown response of a GET.
   */
  private function markdownResponse(string $path, array $headers = []): Response {
    // The environment's x402_pay turns a ".md" path into a format the market
    // route does not take; "Accept: text/markdown" reaches the same code.
    $request = Request::create(preg_replace('#^(/(?:[a-z]{2}/)?market)\.md#', '$1', $path));
    $request->headers->add($headers + ['Accept' => 'text/markdown']);
    $response = $this->container->get('http_kernel')->handle($request);
    $this->assertSame(200, $response->getStatusCode(), $path . ' ' . substr((string) $response->getContent(), 0, 600));
    $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'), $path);
    return $response;
  }

  /**
   * Tests that a filtered view of the market offers no more filters.
   */
  public function testAFilteredMarketOffersNoMoreFilters(): void {
    foreach (['/market.md?category=Infrastructure', '/market.md?search=Gas&limit=1', '/market.md?network[]=eip155:8453&offset=1'] as $path) {
      $response = $this->markdownResponse($path);
      $md = $response->getContent();
      foreach (['category', 'network', 'provider', 'payment', 'tag', 'seller', 'wallet'] as $facet) {
        $this->assertStringNotContainsString("## $facet\n", $md, $path);
      }
      $this->assertStringContainsString('This view is filtered', $md, $path);
      // The only way out is the whole market.
      $this->assertMatchesRegularExpression('#All the listings, with no filter: http\S*/market\.md$#m', $md, $path);
      $this->assertSame('<' . CatalogueController::marketMd() . '>; rel="canonical"', $response->headers->get('Link'), $path);
      // Canonical and no noindex: they would contradict each other.
      $this->assertNull($response->headers->get('X-Robots-Tag'), $path);
      // The listings and the way to the next page are still there.
      $this->assertMatchesRegularExpression('#^- \[#m', $md, $path);
    }
    // limit and offset only page: not filtered, canonical is the page itself.
    foreach (['/market.md' => '/market.md', '/market.md?offset=0' => '/market.md', '/market.md?limit=1&offset=1' => '/market.md?offset=1&limit=1'] as $path => $canonical) {
      $response = $this->markdownResponse($path);
      $this->assertStringNotContainsString('This view is filtered', $response->getContent(), $path);
      $this->assertStringContainsString("## category\n", $response->getContent(), $path);
      $this->assertStringEndsWith($canonical . '>; rel="canonical"', $response->headers->get('Link'), $path);
      $this->assertNull($response->headers->get('X-Robots-Tag'), $path);
    }
  }

  /**
   * Tests that each filter of the market links on its own.
   */
  public function testEachFilterOfTheMarketLinksOnItsOwn(): void {
    // Even asked for a page and a size: the links add nothing to what is
    // asked, so a crawler cannot pile filters up.
    $md = $this->markdown('/market.md?limit=1&offset=1');
    preg_match_all('#^- \[[^\]]+\]\((http[^)]*/market\.md\?[^)]*)\) \d+$#m', $md, $links);
    $this->assertNotEmpty($links[1]);
    foreach ($links[1] as $link) {
      parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
      $this->assertCount(1, $query, $link);
      $this->assertCount(1, reset($query), $link);
      $this->assertContains(key($query), ['category', 'network', 'provider', 'payment', 'tag', 'seller', 'transactions', 'wallet'], $link);
    }
  }

  /**
   * Tests that every view says how to read the market efficiently.
   */
  public function testEveryViewSaysHowToReadTheMarketEfficiently(): void {
    $same = NULL;
    foreach (['/market.md', '/market.md?category=Infrastructure', '/market.md?offset=1&limit=1'] as $path) {
      $md = $this->markdown($path);
      $this->assertStringContainsString('> Reading all of Ombú efficiently:', $md, $path);
      preg_match('#^> Reading all.*$#m', $md, $line);
      $same ??= $line[0];
      // The same words everywhere: it does not depend on the view, or on who asks.
      $this->assertSame($same, $line[0], $path);
      $this->assertStringContainsString('/market.json?limit=100', $line[0]);
      $this->assertStringContainsString('/sitemap.xml', $line[0]);
      $this->assertStringContainsString('category and network', $line[0]);
    }
    // For a person's page too, however it asks.
    $this->assertStringContainsString('Reading all of Ombú', $this->markdown('/market', ['Accept' => 'text/markdown']));
  }

  /**
   * Tests that a filtered market page is kept out of search indexes.
   */
  public function testAFilteredMarketPageIsNoindex(): void {
    $subscriber = $this->container->get('ombu.agent_link_subscriber');
    foreach (['/market?category=Infrastructure' => 'noindex, follow', '/market?search=x&page=2' => 'noindex, follow', '/market' => NULL, '/market?page=1' => NULL] as $path => $robots) {
      $request = Request::create($path);
      $request->attributes->set('_route', 'view.market.page_1');
      $response = new Response('<html></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']);
      $subscriber->onResponse(new ResponseEvent($this->container->get('http_kernel'), $request, HttpKernelInterface::MAIN_REQUEST, $response));
      $this->assertSame($robots, $response->headers->get('X-Robots-Tag'), $path);
    }
  }

  /**
   * Tests that the sitemap lists the public listings, once.
   */
  public function testTheSitemapListsEveryPublicListingOnce(): void {
    $hidden = Product::create(['type' => 'listing', 'title' => 'Draft', 'stores' => [$this->store], 'status' => FALSE]);
    $hidden->save();
    $gone = \Drupal::entityTypeManager()->getStorage('commerce_product')->loadByProperties(['title' => 'Gone']);
    $gone = (int) reset($gone)->id();
    $gas = \Drupal::entityTypeManager()->getStorage('commerce_product')->loadByProperties(['title' => 'Gas']);
    $gas = reset($gas);

    $response = $this->container->get('http_kernel')->handle(Request::create('/sitemap.xml'));
    $this->assertSame(200, $response->getStatusCode());
    $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));
    $xml = simplexml_load_string($response->getContent());
    $this->assertNotFalse($xml);
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $xml->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
    $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
    $this->assertSame($locs, array_values(array_unique($locs)));
    // The three published, not retired; neither the retired nor the draft.
    $listings = array_values(array_filter($locs, fn($loc) => preg_match('#/product/\d+$#', $loc)));
    $this->assertCount(3, $listings);
    $this->assertContains(rtrim($gas->toUrl('canonical', ['absolute' => TRUE])->toString(), '/'), $listings);
    $this->assertNotContains("http://localhost/product/$gone", $listings);
    $this->assertNotContains('http://localhost/product/' . $hidden->id(), $listings);
    // The market's own pages.
    $this->assertContains('http://localhost/market', $locs);
    $this->assertContains(CatalogueController::marketMd(), $locs);
    $this->assertContains('http://localhost/market.json', $locs);
    // Each listing: when it changed, and its markdown.
    $this->assertCount(3, $xml->xpath('//s:url/s:lastmod'));
    $alternates = array_map(fn($a) => (string) $a['href'], $xml->xpath('//s:url/x:link[@rel="alternate"][@type="text/markdown"]'));
    $this->assertCount(3, $alternates);
    foreach ($alternates as $alternate) {
      $this->assertStringEndsWith('.md', $alternate);
      $this->assertContains(substr($alternate, 0, -3), $listings);
    }
    $this->assertMatchesRegularExpression('#^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$#', (string) $xml->xpath('//s:url/s:lastmod')[0]);
    // The same for everyone, kept until a listing changes.
    $this->assertInstanceOf(CacheableResponse::class, $response);
    $this->assertContains('commerce_product_list', $response->getCacheableMetadata()->getCacheTags());
    // Nothing about who asks (no user, no session, no cookie), but the host:
    // every address in it carries the one that was asked for.
    $this->assertSame(['url.site'], $response->getCacheableMetadata()->getCacheContexts());
    $this->assertContains('path_alias_list', $response->getCacheableMetadata()->getCacheTags());
    $this->assertSame(3600, $response->getCacheableMetadata()->getCacheMaxAge());
  }

  /**
   * Tests that an address in the sitemap is valid whatever its alias says.
   */
  public function testAnAliasWithSpacesAndAccentsIsAValidAddressInTheSitemap(): void {
    $this->enableModules(['path_alias']);
    $this->installEntitySchema('path_alias');
    $gas = \Drupal::entityTypeManager()->getStorage('commerce_product')->loadByProperties(['title' => 'Gas']);
    $id = (int) reset($gas)->id();
    PathAlias::create(['path' => "/product/$id", 'alias' => '/service/café del ñandú?a=1&b#x', 'langcode' => 'und'])->save();
    $xml = simplexml_load_string($this->container->get('http_kernel')->handle(Request::create('/sitemap.xml'))->getContent());
    $this->assertNotFalse($xml, 'The file is well formed XML.');
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
    $expected = 'http://localhost/service/caf%C3%A9%20del%20%C3%B1and%C3%BA%3Fa%3D1%26b%23x';
    $this->assertContains($expected, $locs);
    foreach ($locs as $loc) {
      $this->assertSame($loc, filter_var($loc, FILTER_SANITIZE_URL), $loc);
      $this->assertDoesNotMatchRegularExpression('/[\s?#"<>]/u', preg_replace('#^http://localhost/market\.md\?.*#', '', $loc), $loc);
    }
    $alternates = array_map(fn($a) => (string) $a['href'], $xml->xpath('//s:url/*[local-name()="link"]'));
    $this->assertContains($expected . '.md', $alternates);
  }

  /**
   * Tests that a retired listing never reaches the sitemap, in any language.
   */
  public function testARetiredListingWhoseLanguageIsNotTheSitesStaysOutOfTheSitemap(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('es')->save();
    $this->container->get('kernel')->rebuildContainer();
    foreach ([['Retirado', TRUE], ['Vigente', FALSE]] as [$title, $retired]) {
      Product::create([
        'type' => 'listing',
        'title' => $title,
        'langcode' => 'es',
        'stores' => [$this->store],
        'status' => !$retired,
      ])->save();
    }
    $products = \Drupal::entityTypeManager()->getStorage('commerce_product');
    $ids = [];
    foreach (['Retirado', 'Vigente', 'Gone', 'Gas'] as $title) {
      $found = $products->loadByProperties(['title' => $title]);
      $ids[$title] = (int) reset($found)->id();
    }
    $xml = simplexml_load_string($this->container->get('http_kernel')->handle(Request::create('/sitemap.xml'))->getContent());
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $locs = implode("\n", array_map('strval', $xml->xpath('//s:url/s:loc')));
    $this->assertStringContainsString('/product/' . $ids['Vigente'], $locs);
    $this->assertStringContainsString('/product/' . $ids['Gas'], $locs);
    $this->assertStringNotContainsString('/product/' . $ids['Retirado'], $locs);
    $this->assertStringNotContainsString('/product/' . $ids['Gone'], $locs);
  }

  /**
   * Tests that a big sitemap is an index of files that hold each listing once.
   */
  public function testABigSitemapIsAnIndexOfFiles(): void {
    for ($i = 0; $i < 12; $i++) {
      $this->listing("More $i", 'Infrastructure', 'Example', ['vanilla'], 'eip155:8453');
    }
    $this->config('ombu.crawler')->set('sitemap_chunk', 10)->save();
    $kernel = $this->container->get('http_kernel');
    $index = simplexml_load_string($kernel->handle(Request::create('/sitemap.xml'))->getContent());
    $this->assertSame('sitemapindex', $index->getName());
    $files = [];
    foreach ($index->sitemap as $sitemap) {
      $files[] = (string) $sitemap->loc;
    }
    $this->assertGreaterThan(1, count($files));
    $all = [];
    foreach ($files as $file) {
      $response = $kernel->handle(Request::create(parse_url($file, PHP_URL_PATH)));
      $this->assertSame(200, $response->getStatusCode(), $file . ' ' . substr((string) $response->getContent(), 0, 300));
      $set = simplexml_load_string($response->getContent());
      $this->assertLessThanOrEqual(10, count($set->url), $file);
      foreach ($set->url as $url) {
        $all[] = (string) $url->loc;
      }
    }
    $this->assertSame($all, array_values(array_unique($all)), 'Nothing twice.');
    $this->assertCount(15, array_filter($all, fn($loc) => preg_match('#/product/\d+$#', $loc)), 'The 15 public listings, 3 + 12.');
    $this->assertContains('http://localhost/market', $all);
    // Past the last file: nothing.
    $past = $kernel->handle(Request::create('/sitemap/' . (count($files) + 1) . '.xml'));
    $this->assertSame(404, $past->getStatusCode());
  }

  /**
   * Tests that a crawler walking the filters is asked to wait.
   */
  public function testACrawlerWalkingTheFiltersIsAskedToWait(): void {
    $this->config('ombu.crawler')->set('limit', 3)->set('window', 60)->save();
    $kernel = $this->container->get('http_kernel');
    // The market as markdown, as the crawler asks for it ("Accept" here: the
    // environment's x402_pay does not route ".md" to the market).
    $ask = function (string $path, string $agent, array $headers = []) use ($kernel): Response {
      $request = Request::create($path);
      $request->headers->set('User-Agent', $agent);
      $request->headers->add($headers + ['Accept' => 'text/markdown']);
      return $kernel->handle($request);
    };
    $crawler = 'Mozilla/5.0 (compatible; ElevenlabsCrawler/1.0; +https://elevenlabs.io/docs)';
    foreach ([1, 2, 3] as $n) {
      $this->assertSame(200, $ask('/market?category=Infrastructure&n=' . $n, $crawler)->getStatusCode());
    }
    $response = $ask('/market?category=Infrastructure', $crawler);
    $this->assertSame(429, $response->getStatusCode());
    $this->assertSame('60', $response->headers->get('Retry-After'));
    $this->assertStringStartsWith('text/markdown', $response->headers->get('Content-Type'));
    $this->assertStringContainsString('/sitemap.xml', $response->getContent());
    $this->assertStringContainsString('/market.md?offset=N', $response->getContent());
    // Crawlers that all begin "Mozilla/5.0 (compatible; ...)" are told apart by
    // their name: this one's turn is not that one's.
    $this->assertSame(200, $ask('/market?category=Infrastructure', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->getStatusCode());
    $this->assertSame(200, $ask('/market?category=Infrastructure', 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)')->getStatusCode());
    // Whichever way it asks: .md, .json, or the market as markdown.
    $this->assertSame(429, $ask('/market.md?search=Gas', $crawler)->getStatusCode());
    $this->assertSame(429, $ask('/market.json?search=Gas', $crawler)->getStatusCode());
    // Not another crawler's turn, nor a browser's, nor the market as it is.
    $this->assertSame(200, $ask('/market?category=Infrastructure', 'OtherBot/2.0 (+https://example.com)')->getStatusCode());
    $this->assertSame(200, $ask('/market?category=Infrastructure', 'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0')->getStatusCode());
    $this->assertSame(200, $ask('/market', $crawler)->getStatusCode());
    $this->assertSame(200, $ask('/market?offset=1&limit=1', $crawler)->getStatusCode());
    $this->assertSame(200, $ask('/market.json', $crawler)->getStatusCode());
    // People's /market is not a machine's read of it: not counted, not stopped.
    $request = Request::create('/market?category=Infrastructure');
    $request->headers->set('User-Agent', $crawler);
    $request->headers->set('Accept', 'text/html');
    $event = new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);
    $this->container->get('ombu.crawler_throttle_subscriber')->onRequest($event);
    $this->assertFalse($event->hasResponse());
    // What brings a payment is never turned away.
    $this->assertSame(200, $ask('/market?category=Infrastructure', $crawler, [PaymentHeaders::SIGNATURE => 'x'])->getStatusCode());
    // Only a read is counted: a POST is not the throttle's to answer.
    $post = Request::create('/market?category=Infrastructure', 'POST');
    $post->headers->set('User-Agent', $crawler);
    $event = new RequestEvent($kernel, $post, HttpKernelInterface::MAIN_REQUEST);
    $this->container->get('ombu.crawler_throttle_subscriber')->onRequest($event);
    $this->assertFalse($event->hasResponse());
    // Without a user agent there is nobody to count.
    $this->assertSame(200, $ask('/market?category=Infrastructure', '')->getStatusCode());
    // A pattern that is not a regular expression throttles nothing, and says so.
    $this->config('ombu.crawler')->set('pattern', '/(unclosed')->save();
    foreach ([1, 2, 3, 4, 5] as $n) {
      $this->assertSame(200, $ask('/market?category=Infrastructure&n=' . $n, 'FreshBot/1.0')->getStatusCode());
    }
  }

  /**
   * Tests that a crawler's name is the word of its user agent that says so.
   */
  public function testACrawlerIsCountedByItsNameAndNotByItsMozilla(): void {
    $who = new \ReflectionMethod(CrawlerThrottleSubscriber::class, 'who');
    $this->assertSame('googlebot', $who->invoke(NULL, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
    $this->assertSame('elevenlabscrawler', $who->invoke(NULL, 'Mozilla/5.0 (compatible; ElevenlabsCrawler/1.0; +https://elevenlabs.io)'));
    $this->assertSame('testbot', $who->invoke(NULL, 'TestBot/1.0'));
    // No such word (the pattern was changed): a hash of the whole.
    $this->assertMatchesRegularExpression('/^ua-[0-9a-f]{16}$/', $who->invoke(NULL, 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0'));
    $this->assertLessThanOrEqual(40, strlen($who->invoke(NULL, 'Mozilla/5.0 (' . str_repeat('x', 500) . 'bot)')));
  }

  /**
   * A listing with these facets.
   */
  private function listing(string $title, string $category, string $provider, array $rails, string $network, bool $retired = FALSE): void {
    Product::create([
      'type' => 'listing',
      'title' => $title,
      'stores' => [$this->store],
      'field_category' => $this->term('listing_category', $category),
      'field_provider' => $provider,
      'field_provider_term' => $this->term('listing_provider', $provider),
      'field_rails' => $rails,
      'field_network' => [$network],
      'field_source' => 'circle',
      'status' => !$retired,
    ])->save();
  }

  /**
   * A term by name, created once.
   */
  private function term(string $vid, string $name): int {
    $found = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
      'vid' => $vid,
      'name' => $name,
    ]);
    $term = $found ? reset($found) : Term::create(['vid' => $vid, 'name' => $name]);
    $term->save();
    return (int) $term->id();
  }

  /**
   * Tests that a plain GET of /mcp is a guide and the event stream a 405.
   */
  public function testAPlainGetOfMcpIsAGuideAndTheEventStreamStaysA405(): void {
    // As in production, where anonymous may reach /mcp.
    Role::load(AccountInterface::ANONYMOUS_ROLE)->grantPermission('access mcp server')->save();
    foreach (['*/*' => 'text/markdown', 'text/html' => 'text/html', 'application/json' => 'application/json'] as $accept => $type) {
      $request = Request::create('/mcp');
      $request->headers->set('Accept', $accept);
      $response = $this->container->get('http_kernel')->handle($request);
      $this->assertSame(200, $response->getStatusCode(), $accept);
      $this->assertStringStartsWith($type, $response->headers->get('Content-Type'), $accept);
      $this->assertStringContainsString('/mcp', $response->getContent());
      $this->assertStringContainsString('ombu_search_services', $response->getContent());
    }
    $request = Request::create('/mcp');
    $request->headers->set('Accept', 'text/event-stream');
    $this->assertSame(405, $this->container->get('http_kernel')->handle($request)->getStatusCode());
  }

  /**
   * Tests that an MCP client over HTTP finds the id in a search and reads it.
   *
   * What a client does, through the kernel: initialize, search, take the id
   * the result gives, ask for that service. A tool called as a class with an
   * id written in the test would not notice a result without an id.
   */
  public function testAnMcpClientFindsTheIdInASearchAndReadsTheService(): void {
    Role::load(AccountInterface::ANONYMOUS_ROLE)->grantPermission('access mcp server')->save();
    $init = $this->rpc([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'initialize',
      'params' => [
        'protocolVersion' => '2025-03-26',
        'capabilities' => new \stdClass(),
        'clientInfo' => ['name' => 'test', 'version' => '1'],
      ],
    ]);
    $this->assertSame(200, $init->getStatusCode(), $init->getContent());
    $session = $init->headers->get('mcp-session-id');
    $this->assertNotEmpty($session);

    $search = $this->tool($session, 'ombu_search_services', ['search' => 'Captcha']);
    $item = $search['items'][0];
    $this->assertSame('Captcha', $item['metadata']['description']);
    $id = $item['metadata']['market']['id'] ?? NULL;
    $this->assertIsInt($id, 'a search result says the id that the other tools ask for');

    $one = $this->tool($session, 'ombu_get_service', ['id' => $id]);
    $this->assertSame('Captcha', $one['metadata']['description']);
    $this->assertSame($id, $one['metadata']['market']['id']);
  }

  /**
   * Tests that the older transport's address reaches the same server.
   */
  public function testTheOlderTransportAddressReachesTheSameServer(): void {
    Role::load(AccountInterface::ANONYMOUS_ROLE)->grantPermission('access mcp server')->save();
    $init = $this->rpc([
      'jsonrpc' => '2.0',
      'id' => 1,
      'method' => 'initialize',
      'params' => [
        'protocolVersion' => '2024-11-05',
        'capabilities' => new \stdClass(),
        'clientInfo' => ['name' => 'test', 'version' => '1'],
      ],
    ], NULL, '/mcp/message');
    $this->assertSame(200, $init->getStatusCode(), $init->getContent());
    $this->assertNotEmpty($init->headers->get('mcp-session-id'));
    $this->assertSame('2024-11-05', json_decode($init->getContent(), TRUE)['result']['protocolVersion']);
  }

  /**
   * Tests that the addresses the guide gives answer.
   *
   * The guide is documentation: an address in it that gives a 404 is a bug
   * that no other test would find (llms.txt needs its own module, so it is
   * left to the check on the real site).
   */
  public function testTheAddressesOfTheGuideAnswer(): void {
    $guide = McpGuide::data('http://localhost');
    foreach (['search_json', 'search_markdown', 'one_service', 'openapi'] as $name) {
      $url = str_replace(['{words}', '{id}'], ['Captcha', '2'], $guide['without_mcp'][$name]);
      $response = $this->container->get('http_kernel')->handle(Request::create($url));
      $this->assertSame(200, $response->getStatusCode(), "$name: $url");
    }
  }

  /**
   * A JSON-RPC POST to /mcp.
   */
  private function rpc(array $message, ?string $session = NULL, string $path = '/mcp'): Response {
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
    if ($session) {
      $server['HTTP_MCP_SESSION_ID'] = $session;
    }
    return $this->container->get('http_kernel')->handle(Request::create($path, 'POST', [], [], [], $server, json_encode($message)));
  }

  /**
   * The decoded result of a tool call over /mcp.
   */
  private function tool(string $session, string $name, array $arguments): array {
    $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]], $session);
    $body = json_decode($response->getContent(), TRUE);
    $this->assertArrayHasKey('result', $body, $response->getContent());
    $this->assertEmpty($body['result']['isError'] ?? FALSE, $response->getContent());
    return json_decode($body['result']['content'][0]['text'], TRUE);
  }

  /**
   * The decoded JSON of a GET.
   */
  private function get(string $path): array {
    $response = $this->container->get('http_kernel')->handle(Request::create($path));
    $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    return json_decode($response->getContent(), TRUE);
  }

  /**
   * The titles of the items, sorted.
   */
  private function titles(array $page): array {
    $titles = array_map(fn($item) => $item['metadata']['description'], $page['items']);
    sort($titles);
    return $titles;
  }

  /**
   * A facet's counts by value.
   */
  private function counts(array $page, string $param): array {
    $counts = array_column($page['facets'][$param], 'count', 'value');
    ksort($counts);
    return $counts;
  }

}
