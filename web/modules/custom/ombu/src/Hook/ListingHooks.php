<?php

declare(strict_types=1);

namespace Drupal\ombu\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\ombu\A2ui\A2uiException;
use Drupal\ombu\A2ui\ListingSurface;
use Drupal\ombu\Cards;
use Drupal\ombu\Chains;
use Drupal\ombu\CircleCatalogImporter;
use Drupal\ombu\DiscoveryCatalogImporter;
use Drupal\ombu\Rating;
use Drupal\ombu\Sales;
use Drupal\ombu\EventSubscriber\ListingMarkdownSubscriber;
use Drupal\ombu\Sellers;
use Drupal\search_api\Query\QueryInterface;
use Drupal\views\ViewExecutable;

/**
 * The listing pages, the market, the Circle sync and the legal notices.
 */
final class ListingHooks {

  use StringTranslationTrait;

  /**
   * Our own listings name the network they sell on, not one typed by hand.
   *
   * The network facet of /market.json reads field_network: on a testnet
   * site it must say the testnet the offers are on (Sellers::network()).
   */
  #[Hook('commerce_product_presave')]
  public function ownNetwork(ProductInterface $product): void {
    if ($product->bundle() === 'listing' && $product->hasField('field_x402_price') && !$product->get('field_x402_price')->isEmpty() && $product->hasField('field_network')) {
      $product->set('field_network', Sellers::network($product));
    }
  }

  /**
   * Re-imports Circle's catalogue every 6 hours.
   */
  #[Hook('cron')]
  public function cron(): void {
    $state = \Drupal::state();
    // ponytail: full re-import every 6 hours inside cron; move to a queue if
    // the catalogue outgrows one cron run (2.9k listings, ~2026-10). Run cron
    // from the system, not automated_cron: an import is minutes of a
    // visitor's request.
    $now = \Drupal::time()->getRequestTime();
    if ($now - $state->get('ombu.circle_last', 0) < 21600) {
      return;
    }
    // A failed run waits an hour before the next try, so Circle or the
    // transfer index being down is not asked again on every cron tick.
    if ($now - $state->get('ombu.circle_attempt', 0) < 3600) {
      return;
    }
    $state->set('ombu.circle_attempt', $now);
    // The Feeds run, not ombu.circle_importer: only the Feeds processor asks
    // the chain whether each wallet was paid (min_transfers). The importer
    // published again, every 6 hours, the unpaid listings a Feeds run had
    // retired (2026-12-08: 4110 listed instead of about 2500).
    try {
      $counts = \Drupal::service('ombu.catalog_feeds')->import('circle');
      $state->set('ombu.circle_last', \Drupal::time()->getRequestTime());
      \Drupal::logger('ombu')->info('Circle catalogue import: @c', ['@c' => json_encode($counts)]);
    }
    catch (\RuntimeException $e) {
      // Another import is running, or the run failed (no transfer index
      // key, Circle down): it is tried again on the next cron.
      \Drupal::logger('ombu')->warning('Circle catalogue import did not run: @m', ['@m' => $e->getMessage()]);
    }
  }

  /**
   * A listing: headings, rating, who answers for it.
   */
  #[Hook('commerce_product_view')]
  public function view(array &$build, ProductInterface $product, $display, string $view_mode): void {
    if ($product->bundle() !== 'listing') {
      return;
    }
    // Ensure the listing library is attached on every listing page.
    $build['#attached']['library'][] = 'ombu/listing';
    // The title is the page's h1, and each card's h2 on /market, so screen
    // readers can jump between them.
    if (isset($build['title']) && ($tag = ['full' => 'h1', 'teaser' => 'h2'][$view_mode] ?? NULL)) {
      $build['title']['#prefix'] = "<$tag class=\"listing-title\">";
      $build['title']['#suffix'] = "</$tag>";
    }
    // Its logo before the page's title, as on the cards (Cards::logo()).
    if ($view_mode === 'full' && isset($build['title']) && ($logo = Cards::logo($product))) {
      $build['title']['#prefix'] .= '<img class="listing-logo" src="' . Html::escape($logo) . '" alt="" width="48" height="48">';
      $build['#cache']['tags'] = [...$build['#cache']['tags'] ?? [], 'taxonomy_term_list', 'user_list'];
    }

    $rating = Rating::of($product);
    $build['rating'] = [
      '#markup' => $rating
        ? sprintf('<div class="listing-rating">%s %s <small>(%d)</small></div>', Rating::stars($rating['average']), $rating['average'], $rating['count'])
        : '<div class="listing-rating"><small>' . $this->t('No reviews yet') . '</small></div>',
      '#weight' => -5,
      '#cache' => ['tags' => ['comment_list']],
    ];

    // ponytail: no cart for people until the Commerce x402 gateway exists;
    // the price still shows, and agents pay over x402 as before.
    unset($build['variations']);

    if (isset($build['field_network'])) {
      foreach (Element::children($build['field_network']) as $delta) {
        $build['field_network'][$delta]['#context']['value'] = Chains::name((string) $build['field_network'][$delta]['#context']['value']);
      }
    }

    if ($view_mode === 'full') {
      // Who answers for it (the terms, section 2), and how to report it.
      // A path, not the contact route: the page works before the form exists.
      $report = Url::fromUserInput('/contact/report', ['query' => ['about' => $product->toUrl()->setAbsolute()->toString()]]);
      $third_party = $product->get('field_source')->value !== 'ours';
      $build['legal'] = [
        '#markup' => '<p class="listing-legal"><small>'
        . ($third_party ? $this->t('Offered by a third party: Ombú is not its seller and does not answer for it. <a href=":terms">Terms</a>.', [':terms' => Url::fromUserInput('/terms')->toString()]) . ' ' : '')
        . $this->t('<a href=":report">Report this listing</a>', [':report' => $report->toString()])
        . '</small></p>',
        // Above the reviews (12), not under their form.
        '#weight' => 11.8,
      ];

      // Claim button for imported listings (lazy builder for proper caching).
      if ($third_party) {
        $build['claim'] = [
          '#lazy_builder' => ['ombu.claim_check:buildClaimButton', [$product->id()]],
          '#create_placeholder' => TRUE,
          '#weight' => 11.9,
        ];
        $build['claim_note'] = [
          '#lazy_builder' => ['ombu.claim_check:buildClaimNote', [$product->id()]],
          '#create_placeholder' => TRUE,
          '#weight' => 11.95,
        ];
      }

      // Its own sales: after the details (schemas, 11), above the legal
      // line and the reviews (12).
      $build['sales'] = Sales::build($product) + ['#weight' => 11.5];
      // People buy it too: the agents' door, paid with their wallet.
      $examples = [
        'ping' => '{}',
        'markdown' => '{"url": "https://www.arc.io"}',
        'terms' => '{"url": "https://www.circle.com/legal/privacy-policy"}',
        'factcheck' => '{"claim": "USDC is issued by Circle."}',
        'sellercheck' => '{"listing": 1, "budget": 0.05}',
        'aitext' => '{"text": "In today\'s fast-paced world, it is important to note that innovation plays a pivotal role."}',
        'plagiarism' => '{"text": "We hold these truths to be self-evident, that all men are created equal, that they are endowed by their Creator with certain unalienable Rights."}',
      ];
      $service = (string) ($product->hasField('field_service') ? $product->get('field_service')->value : '');
      $price = $product->hasField('field_x402_price') ? $product->get('field_x402_price')->first() : NULL;
      if (isset($examples[$service]) && $price?->get('enabled')->getValue()) {
        // The seller's own form, when the listing carries an A2UI surface
        // (its data model is what is sent); the JSON textarea otherwise.
        $surface = $this->surface($product);
        $build['buy'] = [
          '#type' => 'html_tag',
          '#tag' => 'form',
          '#attributes' => [
            'class' => ['ombu-buy'],
            'data-ombu-buy' => Url::fromRoute('x402_pay.entity', [
              'entity_type' => 'commerce_product',
              'entity' => $product->id(),
              'view_mode' => 'full',
            ])->toString(),
            'data-ombu-solana' => Url::fromRoute('x402_pay.solana_transaction')->toString(),
            // Where a card in the answer (A2UI) is drawn.
            'data-ombu-render' => Url::fromRoute('ombu.a2ui_render')->toString(),
          ],
          'title' => ['#markup' => '<h2>' . $this->t('Try it') . '</h2>' . ($surface ? '' : '<label for="ombu-buy-input">' . $this->t('Input (JSON)') . '</label>')],
          'input' => $surface ?? [
            '#type' => 'html_tag',
            '#tag' => 'textarea',
            '#value' => $examples[$service],
            '#attributes' => ['id' => 'ombu-buy-input', 'rows' => 2, 'class' => ['form-control']],
          ],
          'button' => [
            '#type' => 'html_tag',
            '#tag' => 'button',
            '#value' => $this->t('Pay @price USDC with your wallet', ['@price' => $price->get('amount')->getValue()]),
            '#attributes' => ['type' => 'submit', 'class' => ['btn', 'btn-primary']],
          ],
          'note' => [
            '#markup' => '<p><small>' . (str_starts_with(Sellers::network($product), 'solana:')
            ? $this->t('One signature in your wallet (Phantom, Solflare, Backpack), no fees; USDC on Solana. Charged only if the seller answers.')
            : $this->t('One signature in your wallet (MetaMask), no gas; USDC on Arc. Charged only if the seller answers.')) . '</small></p>',
          ],
          'result' => ['#markup' => '<pre class="ombu-buy__result" aria-live="polite"></pre>'],
          '#attached' => ['library' => ['ombu/buy', 'ombu/a2ui']],
          '#weight' => 11.4,
        ];
      }
      // Belgrade keeps a column for images; without them the details take
      // the page's width.
      $build['#attributes']['class'][] = $product->hasField('images') && !$product->get('images')->isEmpty() ? 'listing--images' : 'listing--no-images';
      // Schemas readable: indented, monospaced, escaped.
      foreach (['field_input_schema', 'field_output_schema'] as $field) {
        $json = json_decode((string) ($build[$field][0]['#context']['value'] ?? ''), TRUE);
        if ($json !== NULL) {
          $build[$field][0] = [
            '#type' => 'html_tag',
            '#tag' => 'pre',
            'json' => ['#plain_text' => json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
          ];
        }
      }
      $docs = (string) ($build['field_docs_url'][0]['#context']['value'] ?? '');
      if (preg_match('~^https?://~i', $docs)) {
        $build['field_docs_url'][0] = ['#type' => 'link', '#title' => $docs, '#url' => Url::fromUri($docs)];
      }
    }

    if ($view_mode === 'full' && $product->hasField('field_openapi') && ($operation = json_decode((string) $product->get('field_openapi')->value, TRUE))) {
      $spec = $product->get('field_provider_term')->entity?->get('field_openapi_url')->value;
      $build['openapi'] = [
        '#type' => 'details',
        '#title' => $this->t('API: @method @path', [
          '@method' => strtoupper((string) $product->get('field_http_method')->value),
          '@path' => $operation['path'] ?? '',
        ]),
        '#weight' => 11,
        'summary' => ['#plain_text' => trim(($operation['summary'] ?? '') . "\n\n" . ($operation['description'] ?? ''))],
        'operation' => [
          '#type' => 'html_tag',
          '#tag' => 'pre',
          // Third-party text: escaped, never markup.
          'json' => ['#plain_text' => json_encode($operation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
        ],
        'spec' => $spec && preg_match('~^https?://~i', $spec) ? [
          '#type' => 'link',
          '#title' => $this->t("The provider's full OpenAPI"),
          '#url' => Url::fromUri($spec),
          '#prefix' => '<p>',
          '#suffix' => '</p>',
        ] : [],
      ];
    }
  }

  /**
   * A listing: staff deleting a listing of a catalogue (Circle, Bazaar, PayAI) is a takedown: it is not imported again.
   *
   * Listings a catalogue drops are unpublished, never deleted: their reviews
   * wait for them to come back.
   */
  #[Hook('commerce_product_delete')]
  public function delete(ProductInterface $product): void {
    CircleCatalogImporter::block($product);
    DiscoveryCatalogImporter::block($product);
  }

  /**
   * A sale in x402's log leads to the listing it bought.
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    $data['x402_pay_log']['listing'] = [
      'title' => $this->t('Listing'),
      'help' => $this->t('The product a sale bought.'),
      'relationship' => [
        'id' => 'standard',
        'base' => 'commerce_product_field_data',
        'base field' => 'product_id',
        'field' => 'entity_id',
        'label' => $this->t('Listing'),
        'extra' => [['left_field' => 'entity_type', 'value' => 'commerce_product']],
      ],
    ];
    // The home's "Best rated" block sorts by it (ListingRating).
    $data['commerce_product_field_data']['ombu_rating'] = [
      'title' => $this->t('Rating'),
      'help' => $this->t('The average of the reviews that carry the paying wallet, then their number.'),
      'sort' => ['id' => 'ombu_rating'],
    ];
  }

  /**
   * Attaches the libraries of the market, the blog and the home.
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if ($view->id() === 'market') {
      $view->element['#attached']['library'][] = 'ombu/market';
      $view->attachment_before[] = Sales::build();
    }
    elseif ($view->id() === 'blog') {
      $view->element['#attached']['library'][] = 'ombu/blog';
    }
    elseif ($view->id() === 'ombu_home') {
      $view->element['#attached']['library'][] = 'ombu/home';
      $view->element['#attached']['library'][] = 'ombu/blog';
    }
  }

  /**
   * Attaches the brand library, and a listing's Markdown link.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $attachments['#attached']['library'][] = 'ombu/brand';
    // A listing's page names its markdown, as x402_pay does for free pages.
    $cacheability = new CacheableMetadata();
    if ($url = ListingMarkdownSubscriber::markdownUrl(\Drupal::routeMatch(), $cacheability)) {
      $attachments['#attached']['html_head_link'][] = [
        ['rel' => 'alternate', 'type' => 'text/markdown', 'href' => $url],
        TRUE,
      ];
    }
    CacheableMetadata::createFromRenderArray($attachments)->merge($cacheability)->applyTo($attachments);
  }

  /**
   * A listing shows once per language: its translation, or the original
   * where it has none (Search API's "Language (with fallback)").
   */
  #[Hook('search_api_query_alter')]
  public function searchApiQueryAlter(QueryInterface $query): void {
    if ($query->getIndex()->id() === 'listings' && $query->getIndex()->getField('language_with_fallback')) {
      $query->addCondition('language_with_fallback', \Drupal::languageManager()->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId());
    }
  }

  /**
   * The withdrawal button: what a cancellation needs, and for which sales.
   */
  #[Hook('form_contact_message_withdrawal_form_alter')]
  public function withdrawalFormAlter(array &$form, FormStateInterface $form_state): void {
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Cancel the purchase of a service sold by Ombú (seller: Quebracho) within 10 calendar days, without giving a reason. Include the transaction of the payment. We return the amount paid to the wallet that paid it. Purchases from other sellers are cancelled with them: Ombú is not their seller (<a href=":terms">terms</a>, section 3).', [':terms' => Url::fromUserInput('/terms')->toString()]) . '</p>',
      '#weight' => -100,
    ];
  }

  /**
   * Says what a report needs, and fills in the listing it came from.
   */
  #[Hook('form_contact_message_report_form_alter')]
  public function reportFormAlter(array &$form, FormStateInterface $form_state): void {
    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Report a listing, a review, a seller, an account or anything on Ombú that breaks our <a href=":terms">terms</a> or the law. Include the link to it and why it should come down. Reports are confidential: we do not tell the person reported who sent them, unless the law requires it.', [':terms' => Url::fromUserInput('/terms')->toString()]) . '</p>',
      '#weight' => -100,
    ];
    // ponytail: the link comes from the query, as plain text in the message;
    // nothing trusts it.
    $about = mb_substr((string) \Drupal::request()->query->get('about', ''), 0, 500);
    if ($about !== '' && isset($form['message']['widget'][0]['value'])) {
      $form['message']['widget'][0]['value']['#default_value'] = $about . "\n\n";
    }
  }

  /**
   * The listing's A2UI surface as a render array, or NULL to use the textarea.
   *
   * @return array<string, mixed>|null
   *   A render array, NULL if there is none or it cannot be drawn.
   */
  private function surface(ProductInterface $product): ?array {
    $json = $product->hasField('field_a2ui') ? trim((string) $product->get('field_a2ui')->value) : '';
    if ($json === '') {
      return NULL;
    }
    try {
      [$build, $skipped] = ListingSurface::build($json);
    }
    catch (A2uiException $e) {
      // Saved before a rule got stricter: the textarea still works.
      \Drupal::logger('ombu')->warning('Listing @id has an A2UI surface that cannot be drawn: @reason', [
        '@id' => $product->id(),
        '@reason' => $e->getMessage(),
      ]);
      return NULL;
    }
    if ($skipped) {
      \Drupal::logger('ombu')->notice('Listing @id: A2UI parts not drawn: @parts', [
        '@id' => $product->id(),
        '@parts' => implode(', ', $skipped),
      ]);
    }
    return $build;
  }

}