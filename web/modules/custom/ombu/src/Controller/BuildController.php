<?php

declare(strict_types=1);

namespace Drupal\ombu\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The code production runs, at /build.json.
 *
 * Scripts/deploy-ser5.sh stores the commit and the hash of the checkout
 * (scripts/build-hash.sh: tracked files plus what composer installs) after
 * every deploy; scripts/verify-build.sh rebuilds that commit from GitHub and
 * compares. A site never deployed that way answers 404.
 */
final class BuildController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(private readonly StateInterface $state) {}

  /**
   * {@inheritdoc}
   */
  public function __invoke(): JsonResponse {
    $build = $this->state->get('ombu.build');
    if (!is_array($build) || empty($build['commit'])) {
      return new JsonResponse(['error' => 'No build recorded.'], 404);
    }
    return new JsonResponse([
      'commit' => (string) $build['commit'],
      'hash' => (string) ($build['hash'] ?? ''),
      'hash_algorithm' => 'sha256 of scripts/build-hash.sh --manifest',
      'deployed' => (string) ($build['deployed'] ?? ''),
      'repository' => 'https://github.com/quebracho-digital/ombu',
      'verify' => 'scripts/verify-build.sh',
    ]);
  }

}
