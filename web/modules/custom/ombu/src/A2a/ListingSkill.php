<?php

declare(strict_types=1);

namespace Drupal\ombu\A2a;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\x402_pay_a2a\Messages;
use Drupal\x402_pay_a2a\ProductSkill;
use Drupal\x402_pay_a2a\ResourceAwareSkillInterface;
use Quebracho\X402\A2a;
use Quebracho\X402\A2aError;

/**
 * One Ombú service sold over A2A: the current listing of that service.
 *
 * Data part: {"skill": "ombu.<service>", "input": {...}}. The price, the
 * seller paid and the delivery are the listing's own, as over HTTP at
 * /x402/commerce_product/{id}/full: this class only finds the listing and
 * hands it to x402_pay_a2a's ProductSkill.
 */
final class ListingSkill implements ResourceAwareSkillInterface {

  /**
   * The view mode every Ombú listing sells at.
   */
  private const VIEW_MODE = 'full';

  /**
   * Builds the skill of one service.
   *
   * @param string $service
   *   The service (field_service value).
   * @param array<string, mixed> $card
   *   The card entry: name, description, tags, examples.
   * @param \Drupal\ombu\A2a\ListingSkills $skills
   *   Where the current listing of a service is found.
   * @param \Drupal\x402_pay_a2a\ProductSkill $products
   *   Sells an entity over A2A.
   */
  public function __construct(
    private readonly string $service,
    private readonly array $card,
    private readonly ListingSkills $skills,
    private readonly ProductSkill $products,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return ListingSkills::PREFIX . $this->service;
  }

  /**
   * {@inheritdoc}
   */
  public function card(): array {
    return ['id' => $this->id()] + $this->card;
  }

  /**
   * {@inheritdoc}
   */
  public function price(array $message): ?array {
    [$listing, $message] = $this->resolve($message);
    return $this->products->price($listing, $message);
  }

  /**
   * {@inheritdoc}
   */
  public function resource(array $message): ?array {
    [$listing, $message] = $this->resolve($message);
    return $this->products->describe($listing, $message);
  }

  /**
   * {@inheritdoc}
   */
  public function execute(array $message, string $taskId, string $contextId): array {
    try {
      [$listing, $message] = $this->resolve($message);
    }
    catch (A2aError) {
      return ['state' => A2a::FAILED, 'parts' => [['text' => 'The request could not be completed.']]];
    }
    return $this->products->execute($listing, $message, $taskId, $contextId);
  }

  /**
   * The listing for sale now, and the message to sell it with.
   *
   * The view mode is always the one Ombú sells at, whatever the agent sent.
   *
   * @param array<string, mixed> $message
   *   The message, canonical.
   *
   * @return array{0: \Drupal\commerce_product\Entity\ProductInterface, 1: array<string, mixed>}
   *   The listing and the message.
   *
   * @throws \Quebracho\X402\A2aError
   *   INVALID_PARAMS: the service has no listing for sale.
   */
  private function resolve(array $message): array {
    $listing = $this->skills->listing($this->service);
    if (!$listing instanceof ProductInterface) {
      throw new A2aError('Invalid params', A2a::INVALID_PARAMS);
    }
    return [$listing, Messages::withData($message, ['view_mode' => self::VIEW_MODE] + Messages::data($message))];
  }

}
