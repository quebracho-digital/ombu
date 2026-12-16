<?php

declare(strict_types=1);

namespace Drupal\ombu\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ombu\Markdown;

/**
 * Ombú's accessible pager and the header's two dropdowns, over Belgrade.
 */
final class ThemeHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    // Belgrade has neither template, so these are used.
    return [
      'menu__account' => ['base hook' => 'menu'],
      'links__language_block' => ['base hook' => 'links'],
      // Listings as cards (Cards): a theme can override either template.
      // The footer's credits (CreditsBlock): text only, no logos.
      'ombu_credits' => ['variables' => []],
      // The share block (ShareBlock): links to each network and a copy button.
      'ombu_share' => ['variables' => ['links' => [], 'url' => '']],
      // The dashboard (DashboardController): one card per vital.
      'ombu_dashboard' => ['variables' => ['blocks' => [], 'summary' => NULL]],
      // The home (a Layout Builder page): its fixed parts (HomePartBlock), and
      // one template per views block it places, its own and blog's "home".
      'ombu_home_hero' => ['variables' => ['sellers' => NULL, 'market' => NULL]],
      'ombu_home_agents' => ['variables' => ['mcp' => NULL, 'llms' => NULL, 'catalogue' => NULL]],
      'views_view__ombu_home__latest' => ['base hook' => 'views_view'],
      'views_view__ombu_home__featured' => ['base hook' => 'views_view'],
      'views_view__ombu_home__top' => ['base hook' => 'views_view'],
      'views_view__blog__home' => ['base hook' => 'views_view'],
      'ombu_cards' => [
        'variables' => ['title' => '', 'cards' => [], 'slider' => FALSE, 'attributes' => []],
      ],
      'ombu_card' => [
        'variables' => [
          'id' => NULL,
          'url' => NULL,
          'title' => '',
          'summary' => '',
          'logo' => NULL,
          'initial' => '',
          'hue' => 0,
          'provider' => '',
          'category' => '',
          'price' => '',
          'stars' => NULL,
          'reviews' => 0,
          'chains' => [],
        ],
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for links__language_block.
   */
  #[Hook('preprocess_links__language_block')]
  public function preprocessLanguageBlock(array &$variables): void {
    // The block is cached per interface language, so this is safe.
    $variables['current'] = \Drupal::languageManager()->getCurrentLanguage()->getId();
    foreach ($variables['links'] as &$item) {
      $item['link']['#options']['attributes']['class'][] = 'dropdown-item';
    }
    // Markdown, as one more language: x402_pay's link (and its template)
    // to this page plus .md, on free pages, listings and the market. The block varies
    // by path and query already (LanguageBlock).
    $cacheability = new CacheableMetadata();
    $route_match = \Drupal::routeMatch();
    $url = Markdown::url($route_match, $cacheability, \Drupal::request()->query->all());
    $variables['markdown'] = $url ? [
      '#theme' => 'x402_pay_markdown_link',
      '#url' => $url,
      '#attributes' => ['class' => ['dropdown-item']],
    ] : [];
    $cacheability->applyTo($variables['markdown']);
  }

  /**
   * Implements hook_theme_registry_alter().
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(array &$theme_registry): void {
    // ponytail: Belgrade's markup and classes, two fixes; a theme of our
    // own would carry this template instead.
    $theme_registry['pager']['path'] = \Drupal::service('extension.list.module')->getPath('ombu') . '/templates';
    $theme_registry['pager']['template'] = 'pager';
    // Belgrade moves a dropbutton's first link (Edit) into `button` and has no
    // template to print it: its preprocess makes the registry entry, which
    // still points at plain links. A theme with its own template (Gin)
    // keeps it.
    $entry = $theme_registry['links__dropbutton'] ?? NULL;
    if ($entry && ($entry['template'] ?? '') === 'links') {
      $theme_registry['links__dropbutton']['path'] = \Drupal::service('extension.list.module')->getPath('ombu') . '/templates';
      $theme_registry['links__dropbutton']['template'] = 'links--dropbutton';
    }
  }

}
