<?php

declare(strict_types=1);

namespace Drupal\Tests\ombu\Unit;

use Drupal\ombu\Feeds\Parser\DiscoveryParser;
use Drupal\ombu\Sellers;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Quebracho\X402\Bazaar;

/**
 * Each service's example call fits its input schema.
 *
 * The 402 publishes both as the bazaar extension, and a facilitator lists the
 * service by them: an example that does not fit is left out of the 402.
 */
#[Group('ombu')]
final class SellersTest extends UnitTestCase {

  /**
   * Every service has both, and nothing has one without the other.
   */
  public function testEveryServiceHasASchemaAndAnExample(): void {
    $this->assertEqualsCanonicalizing(array_keys(Sellers::EXAMPLES), array_keys(Sellers::SCHEMAS));
  }

  /**
   * Each example fits its schema.
   *
   * Checked here by the keywords the schemas use, so the test runs on any
   * release of the library; Bazaar::fits() checks too where it exists.
   */
  public function testEveryExampleFitsItsSchema(): void {
    foreach (Sellers::EXAMPLES as $service => $json) {
      $example = json_decode($json, TRUE, 512, JSON_THROW_ON_ERROR);
      $schema = json_decode(Sellers::SCHEMAS[$service], TRUE, 512, JSON_THROW_ON_ERROR);
      $this->assertSame([], $this->misfits($example, $schema, $service), $service);
      if (class_exists(Bazaar::class)) {
        $this->assertTrue(Bazaar::fits($example, DiscoveryParser::objects($schema)), $service);
      }
    }
  }

  /**
   * An example that leaves out a required field is caught.
   */
  public function testAMissingRequiredFieldIsCaught(): void {
    $schema = json_decode(Sellers::SCHEMAS['aitext'], TRUE);
    $this->assertNotSame([], $this->misfits([], $schema, 'aitext'));
  }

  /**
   * An empty properties map is printed as an object, as JSON Schema wants.
   */
  public function testTheSchemaKeepsItsEmptyObjects(): void {
    $schema = DiscoveryParser::objects(json_decode(Sellers::SCHEMAS['ping'], TRUE));
    $this->assertSame(Sellers::SCHEMAS['ping'], json_encode($schema));
  }

  /**
   * Where a value breaks the schema, by the keywords Ombú's schemas use.
   *
   * @return list<string>
   *   One line for each break; none when the value fits.
   */
  private function misfits(mixed $value, array $schema, string $path): array {
    $errors = [];
    if (isset($schema['type'])) {
      $types = (array) $schema['type'];
      $actual = match (TRUE) {
        is_array($value) && ($value === [] || !array_is_list($value)) && in_array('object', $types, TRUE) => 'object',
        is_array($value) && array_is_list($value) => 'array',
        is_int($value) => 'integer',
        is_float($value) => 'number',
        is_string($value) => 'string',
        is_bool($value) => 'boolean',
        default => 'null',
      };
      $ok = in_array($actual, $types, TRUE) || ($actual === 'integer' && in_array('number', $types, TRUE));
      if (!$ok) {
        return ["$path is $actual, not " . implode(' or ', $types)];
      }
    }
    if (isset($schema['enum']) && !in_array($value, $schema['enum'], TRUE)) {
      $errors[] = "$path is not one of the enum";
    }
    if (is_int($value) || is_float($value)) {
      if (isset($schema['minimum']) && $value < $schema['minimum']) {
        $errors[] = "$path is below its minimum";
      }
      if (isset($schema['maximum']) && $value > $schema['maximum']) {
        $errors[] = "$path is above its maximum";
      }
      if (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) {
        $errors[] = "$path is not above its exclusive minimum";
      }
    }
    if (is_array($value) && array_is_list($value) && $value !== []) {
      if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
        $errors[] = "$path has too many items";
      }
      foreach ($value as $i => $item) {
        $errors = array_merge($errors, $this->misfits($item, $schema['items'] ?? [], "$path/$i"));
      }
    }
    elseif (is_array($value)) {
      foreach ($schema['required'] ?? [] as $name) {
        if (!array_key_exists($name, $value)) {
          $errors[] = "$path has no $name";
        }
      }
      foreach ($value as $name => $item) {
        $errors = array_merge($errors, isset($schema['properties'][$name])
          ? $this->misfits($item, $schema['properties'][$name], "$path/$name")
          : []);
      }
    }
    return $errors;
  }

}
