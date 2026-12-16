<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Yaml\Yaml;

/**
 * The sales view is translated by the overrides in config/sync, not by locale.
 *
 * Locale writes the .po strings only into config that carries
 * _core.default_config_hash, and ombu_sales was created by update hooks
 * (_ombu_config()) without one, so its texts stayed in English in /es and
 * /pt-br. Like the market view, it is translated by language overrides that
 * cim imports; these tests keep them complete and pointing at keys that exist.
 */
#[Group('ombu')]
final class SalesTranslationTest extends UnitTestCase {

  private const SYNC = __DIR__ . '/../../../../../../../config/sync';

  private const NAME = 'views.view.ombu_sales';

  /**
   * Tests that every text the view shows has a translation.
   */
  #[TestWith(['es'])]
  #[TestWith(['pt-br'])]
  public function testEveryTextIsTranslated(string $langcode): void {
    $override = $this->override($langcode);
    $flat = self::flatten($override);
    foreach (array_keys(self::texts(Yaml::parseFile(self::SYNC . '/' . self::NAME . '.yml'))) as $path) {
      $this->assertNotEmpty($flat[$path] ?? NULL, "$langcode lacks a translation for $path.");
    }
  }

  /**
   * Tests that the overrides name only texts the view has.
   *
   * A field or display renamed in the view would leave its translation behind
   * and the text in English, without any error.
   */
  #[TestWith(['es'])]
  #[TestWith(['pt-br'])]
  public function testTheOverrideNamesTextsTheViewHas(string $langcode): void {
    $texts = self::texts(Yaml::parseFile(self::SYNC . '/' . self::NAME . '.yml'));
    foreach (array_keys(self::flatten($this->override($langcode))) as $path) {
      $this->assertArrayHasKey($path, $texts, "$langcode translates $path, which the view does not have.");
    }
  }

  /**
   * The language override of the view.
   */
  private function override(string $langcode): array {
    $file = self::SYNC . "/language/$langcode/" . self::NAME . '.yml';
    $this->assertFileExists($file);
    return Yaml::parseFile($file);
  }

  /**
   * The view's translatable texts that are not empty, keyed by path.
   *
   * @return array<string, string>
   *   Text by dotted path.
   */
  private static function texts(array $view): array {
    $keys = ['label', 'description', 'display_title', 'title', 'block_description', 'content'];
    $texts = [];
    foreach (self::flatten($view) as $path => $value) {
      $parts = explode('.', $path);
      $key = end($parts);
      if (in_array($key, $keys, TRUE) && is_string($value) && $value !== '' && !str_contains($path, '.style.')) {
        // A field's "title" is the field's name, not a text.
        if ($key === 'title' && !str_ends_with($path, 'display_options.title')) {
          continue;
        }
        $texts[$path] = $value;
      }
    }
    return $texts;
  }

  /**
   * Flattens nested arrays to dotted paths.
   */
  private static function flatten(array $data, string $prefix = ''): array {
    $flat = [];
    foreach ($data as $key => $value) {
      $path = $prefix === '' ? (string) $key : "$prefix.$key";
      $flat += is_array($value) ? self::flatten($value, $path) : [$path => $value];
    }
    return $flat;
  }

}
