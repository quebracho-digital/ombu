<?php

declare(strict_types=1);

namespace Drupal\ombu\A2a;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\x402_pay_a2a\ProductSkill;
use Drupal\x402_pay_a2a\SkillProviderInterface;

/**
 * The skills of Ombú's agent card: one per service with a listing for sale.
 *
 * A skill provider of x402_pay_a2a (service tagged
 * `x402_pay_a2a.skill_provider`, registered by OmbuServiceProvider when that
 * module is enabled): one ListingSkill per Ombú service with a published, not
 * retired listing that sells at a price. Ombú adds no protocol code.
 */
final class ListingSkills implements SkillProviderInterface {

  public const PREFIX = 'ombu.';

  /**
   * The services Sellers::deliver() runs, as the agent card tells them.
   *
   * @var array<string, array{name: string, description: string, input: string}>
   */
  private const SERVICES = [
    'ping' => [
      'name' => 'Ping',
      'description' => 'Proves a seller is alive: answers the current time signed by the seller\'s key, so the call is shown to have reached it. Takes no input; send an empty object.',
      'input' => '{}',
    ],
    'markdown' => [
      'name' => 'Page to markdown',
      'description' => 'Turns a public web page into markdown: its main content, without navigation or scripts. Input: {"url": "https://example.com/page"}.',
      'input' => '{"url": "https://example.com"}',
    ],
    'names' => [
      'name' => 'Name check',
      'description' => 'Checks a name before you adopt it: which domains are free and which live trademarks contain it. Input: {"name": "acme", "tlds": ["com"], "countries": ["ar", "us"], "classes": [35, 42]}; only name is required.',
      'input' => '{"name": "acme"}',
    ],
    'terms' => [
      'name' => 'Terms and privacy review',
      'description' => 'Reads a terms of service or privacy policy and lists what matters in it, each point quoting the clause it comes from. Input: {"url": "https://example.com/terms"} or {"text": "..."}.',
      'input' => '{"url": "https://example.com/terms"}',
    ],
    'factcheck' => [
      'name' => 'Fact check',
      'description' => 'Gives a verdict on a claim, or on every claim in a text. Input: {"claim": "USDC is issued by Circle."} or {"text": "..."}.',
      'input' => '{"claim": "USDC is issued by Circle."}',
    ],
    'sellercheck' => [
      'name' => 'Seller check',
      'description' => 'Tells whether to hire a seller listed on Ombú: a verdict with its reasons from the listing\'s verified facts. Input: {"listing": "<listing id or endpoint URL>", "budget": 0.05} (budget in USDC, optional).',
      'input' => '{"listing": "1", "budget": 0.05}',
    ],
    'aitext' => [
      'name' => 'AI text detector',
      'description' => 'Estimates whether a text was written by an AI. Input: {"text": "..."}.',
      'input' => '{"text": "In today\'s fast-paced world, it is important to note..."}',
    ],
    'plagiarism' => [
      'name' => 'Plagiarism check',
      'description' => 'Looks for the sources a text was copied from. Input: {"text": "..."}.',
      'input' => '{"text": "We hold these truths to be self-evident..."}',
    ],
  ];

  /**
   * Builds the provider.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\x402_pay_a2a\ProductSkill $products
   *   Sells an entity over A2A.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ProductSkill $products,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function skills(): iterable {
    foreach (self::SERVICES as $service => $info) {
      if ($this->listing($service) === NULL) {
        continue;
      }
      yield new ListingSkill($service, [
        'name' => $info['name'],
        'description' => $info['description'] . ' Sold by the seller whose listing is current on Ombú, at its price, paid with the x402 extension.',
        'tags' => ['x402', 'ombu', $service],
        'examples' => ['{"skill": "' . self::PREFIX . $service . '", "input": ' . $info['input'] . '}'],
      ], $this, $this->products);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function cacheTags(): array {
    return ['commerce_product_list'];
  }

  /**
   * The listing a service sells now: published, not retired, priced.
   *
   * The newest one if there are several. NULL for a service Ombú does not
   * run and for one with nothing for sale.
   */
  public function listing(string $service): ?ProductInterface {
    if (!isset(self::SERVICES[$service])) {
      return NULL;
    }
    $storage = $this->entityTypeManager->getStorage('commerce_product');
    // One bounded query per service. The access check is off on purpose and
    // the published filter is explicit: the card must not depend on who asks.
    // ProductSkill still checks view access when the listing is sold.
    $query = $storage->getQuery()->accessCheck(FALSE);
    $notRetired = $query->orConditionGroup()
      ->notExists('field_retired')
      ->condition('field_retired', 0);
    $ids = $query
      ->condition('type', 'listing')
      ->condition('status', 1)
      ->condition('field_service', $service)
      ->condition('field_x402_price.enabled', 1)
      ->condition($notRetired)
      ->sort('product_id', 'DESC')
      ->range(0, 1)
      ->execute();
    $listing = $ids ? $storage->load(reset($ids)) : NULL;
    return $listing instanceof ProductInterface ? $listing : NULL;
  }

}
