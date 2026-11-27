<?php

declare(strict_types=1);

namespace Drupal\ombu;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\ombu\A2a\ListingSkills;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Swaps in a comment manager that does not offer a closed registration.
 *
 * It also gives x402_pay_a2a's agent card the listings, as a skill provider,
 * only when that module is enabled: ListingSkills implements its interface.
 */
final class OmbuServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    if (array_key_exists('x402_pay_a2a', (array) $container->getParameter('container.modules'))) {
      $container->setDefinition('ombu.a2a.skills', new Definition(ListingSkills::class, [
        new Reference('entity_type.manager'),
        new Reference('x402_pay_a2a.product'),
      ]))->addTag('x402_pay_a2a.skill_provider');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    if ($container->hasDefinition('comment.manager')) {
      $container->getDefinition('comment.manager')->setClass(CommentManager::class);
    }
  }

}
