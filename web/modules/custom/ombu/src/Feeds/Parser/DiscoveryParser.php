<?php

declare(strict_types=1);

namespace Drupal\ombu\Feeds\Parser;

/**
 * Parses a CDP Bazaar or PayAI discovery page.
 *
 * Both answer `items[]` of `{resource, accepts, description, ...}` and differ
 * in where they put the method and the schemas; the
 * `extensions.bazaar.info` both carry is the common place. An entry without
 * an https resource or without a complete requirement is `unsupported`.
 *
 * normalize() is DiscoveryCatalogImporter::normalize(), moved here: the
 * parser is where a catalogue's shape becomes Ombú's.
 *
 * @FeedsParser(
 *   id = "ombu_discovery",
 *   title = @Translation("x402 discovery (Bazaar, PayAI)"),
 *   description = @Translation("Parses the resources of a CDP Bazaar or PayAI discovery page."),
 * )
 */
final class DiscoveryParser extends CatalogParserBase {

  /**
   * {@inheritdoc}
   *
   * @return array|null
   *   Keys: key, url, method, accepts, title, description, provider, website,
   *   tags, input, output, schema (the bazaar extension's JSON Schema, which
   *   input and output fit), updated and hash.
   */
  public static function normalize(array $item): ?array {
    $url = $item['resource'] ?? NULL;
    if (!is_string($url) || !preg_match('#^https://[^/\s]+#i', $url)) {
      return NULL;
    }
    // A poisoned entry must not throw: a string where a list belongs is a
    // TypeError that escapes Feeds' \Exception handling and locks the feed.
    $announced = $item['accepts'] ?? NULL;
    if (!is_array($announced)) {
      return NULL;
    }
    $accepts = array_values(array_filter($announced, fn($a) => is_array($a)
      && isset($a['scheme'], $a['network'], $a['payTo'])
      && (isset($a['amount']) || isset($a['maxAmountRequired']))));
    if (!$accepts) {
      return NULL;
    }
    $extensions = $item['extensions'] ?? [];
    if (!is_array($extensions)) {
      return NULL;
    }
    $bazaar = $extensions['bazaar'] ?? [];
    if (!is_array($bazaar)) {
      return NULL;
    }
    $info = $bazaar['info'] ?? [];
    if (!is_array($info)) {
      return NULL;
    }
    $input = $info['input'] ?? [];
    if (!is_array($input)) {
      $input = [];
    }
    $infoMethod = $input['method'] ?? NULL;
    $itemMethod = $item['method'] ?? NULL;
    $method = strtoupper(is_string($infoMethod) ? $infoMethod : (is_string($itemMethod) ? $itemMethod : 'GET'));
    $host = (string) parse_url($url, PHP_URL_HOST);
    $description = $item['description'] ?? '';
    $description = is_scalar($description) ? trim((string) $description) : '';
    $serviceName = $item['serviceName'] ?? '';
    $serviceName = is_scalar($serviceName) ? trim((string) $serviceName) : '';
    $provider = $serviceName ?: $host;
    $lastUpdated = $item['lastUpdated'] ?? '';
    $lastUpdated = is_scalar($lastUpdated) ? (string) $lastUpdated : '';
    // Volatile fields (quality counters, the clock) do not make it "changed".
    $stable = $item;
    unset($stable['quality'], $stable['lastUpdated']);
    return [
      'key' => $method . ' ' . $url,
      'url' => $url,
      'method' => $method,
      'accepts' => $accepts,
      'title' => mb_substr($description !== '' ? $description : $provider . ' ' . (parse_url($url, PHP_URL_PATH) ?: ''), 0, 255),
      'description' => $description,
      'provider' => $provider,
      'website' => 'https://' . $host,
      'tags' => array_slice(array_values(array_filter(array_map(
        fn($t) => mb_substr(trim((string) $t), 0, 40),
        array_filter((array) ($item['tags'] ?? []), 'is_scalar'),
      ))), 0, 10),
      'input' => ($info['input'] ?? $item['inputSchema'] ?? NULL) ?: NULL,
      'output' => ($info['output'] ?? $item['outputSchema'] ?? NULL) ?: NULL,
      // input and output above are bazaar's example call, not a schema: the
      // schema they fit comes with them, kept whole (Ombú's own 402 gives
      // the same pair, x402_pay's Delivery::extensions()).
      'schema' => self::schema($bazaar['schema'] ?? NULL),
      'updated' => $lastUpdated,
      'hash' => json_encode($stable),
    ];
  }

  /**
   * Keywords whose value is a schema or a map of schemas: an object in JSON.
   */
  /**
   * Keywords whose value is a map of names to schemas.
   */
  private const MAPS = ['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas'];

  /**
   * Keywords whose value is one schema.
   */
  private const ONE = [
    'items', 'additionalItems', 'additionalProperties', 'unevaluatedItems', 'unevaluatedProperties',
    'not', 'if', 'then', 'else', 'contains', 'propertyNames', 'contentSchema',
  ];

  /**
   * Keywords whose value is a list of schemas.
   */
  private const LISTS = ['allOf', 'anyOf', 'oneOf', 'prefixItems'];

  /**
   * A bazaar schema worth keeping: an object, at most 64 KB as JSON.
   *
   * A schema that does not fit is dropped, not the entry: it only describes
   * the example call, and the listing stands without it.
   */
  public static function schema(mixed $schema): ?array {
    if (!is_array($schema) || !$schema || array_is_list($schema)) {
      return NULL;
    }
    $schema = self::objects($schema);
    $json = json_encode($schema, JSON_UNESCAPED_SLASHES);
    return $json !== FALSE && strlen($json) <= 65535 ? $schema : NULL;
  }

  /**
   * A schema decoded as arrays, with its empty objects back as objects.
   *
   * json_decode(..., TRUE) turns `{}` into an empty array, which prints back
   * as `[]`: no longer a valid schema. Walking the schema's own structure
   * (maps of schemas, single schemas, lists of schemas, at any depth), every
   * empty map and every empty schema gets `{}` back. Values that are data,
   * like const, enum, default or examples, are left as they are.
   */
  public static function objects(array $schema): array {
    foreach ($schema as $key => $value) {
      if (!is_array($value)) {
        continue;
      }
      if (in_array($key, self::MAPS, TRUE)) {
        $schema[$key] = $value === [] ? new \stdClass() : array_map(self::subschema(...), $value);
      }
      elseif (in_array($key, self::ONE, TRUE)) {
        // `items` may also be a list of schemas (drafts before 2020-12).
        $schema[$key] = $value !== [] && array_is_list($value)
          ? array_map(self::subschema(...), $value)
          : self::subschema($value);
      }
      elseif (in_array($key, self::LISTS, TRUE)) {
        $schema[$key] = array_map(self::subschema(...), $value);
      }
    }
    return $schema;
  }

  /**
   * One schema inside another: `{}` when empty, walked when an object.
   */
  private static function subschema(mixed $schema): mixed {
    if ($schema === []) {
      return new \stdClass();
    }
    return is_array($schema) && !array_is_list($schema) ? self::objects($schema) : $schema;
  }

  /**
   * {@inheritdoc}
   */
  protected function unusable(): string {
    return 'unsupported';
  }

  /**
   * {@inheritdoc}
   */
  public function getMappingSources() {
    return array_map(fn($label) => ['label' => $label], [
      'key' => $this->t('Method and URL'),
      'url' => $this->t('Resource URL'),
      'method' => $this->t('HTTP method'),
      'title' => $this->t('Title'),
      'description' => $this->t('Description'),
      'provider' => $this->t('Provider'),
      'website' => $this->t('Provider site'),
      'tags' => $this->t('Tags'),
      'schema' => $this->t('Bazaar schema'),
      'updated' => $this->t('Last updated'),
    ]);
  }

}
