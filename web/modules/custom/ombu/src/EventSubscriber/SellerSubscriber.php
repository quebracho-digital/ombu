<?php

declare(strict_types=1);

namespace Drupal\ombu\EventSubscriber;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\ombu\Feeds\Parser\DiscoveryParser;
use Drupal\ombu\Sales;
use Drupal\ombu\Sellers;
use Drupal\x402_pay\Event\DeliveryEvent;
use Drupal\x402_pay\Event\PaymentEvent;
use Drupal\x402_pay\Event\PriceEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Our listings over x402: paid to their own seller, delivering its service.
 *
 * An unpublished listing (any, ours or imported) is not for sale.
 */
final class SellerSubscriber implements EventSubscriberInterface {

  /**
   * Services that wait on a model. When the model is set up and the input is
   * complete (Sellers::ready()) they settle first (x402 `upfront`), with the
   * default window; otherwise the payment must outlive them (600 s).
   */
  private const SLOW = ['terms', 'factcheck', 'aitext', 'plagiarism'];

  public function __construct(private readonly Sellers $sellers) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      PriceEvent::class => 'onPrice',
      DeliveryEvent::class => 'onDelivery',
      PaymentEvent::class => 'onPayment',
      // ai_provider_universal's ModelPreCallEvent, by name: it is optional.
      'ai_provider_universal.model_pre_call' => 'onModelCall',
    ];
  }

  /**
   * A long terms analysis runs on the long-documents model (Sellers::terms).
   */
  public function onModelCall(object $event): void {
    if ($this->sellers->longModel) {
      $event->setModelId($this->sellers->longModel);
    }
  }

  /**
   * A settled sale shows at once in the latest sales (Sales).
   */
  public function onPayment(PaymentEvent $event): void {
    if ($event->status() === 'settled') {
      Cache::invalidateTags([Sales::TAG]);
    }
  }

  /**
   * Sets the price an x402 request is charged from the seller's listing.
   */
  public function onPrice(PriceEvent $event): void {
    if ($event->entity instanceof EntityPublishedInterface && !$event->entity->isPublished()) {
      // Retired (unpublished): never sold.
      $event->deny();
      return;
    }
    if (!$service = $this->service($event->entity)) {
      return;
    }
    // A cold wallet first (Sellers::payTo()): no key here, our facilitator
    // or the Circle API key settles for it.
    if ($address = $this->sellers->address($event->entity)) {
      $event->setPayTo($address);
      $event->setNetwork(Sellers::network($event->entity));
    }
    elseif ($seller = $this->sellers->seller($event->entity)) {
      $event->setSeller($seller);
    }
    else {
      // Never fall back to the field's key: that wallet is not this seller's.
      $event->deny();
      return;
    }
    $event->setMimeType('application/json');
    // Our services take their input in the body (x402_pay's discovery).
    $event->setMethod('POST');
    // What the body is, with an example call: the 402's bazaar extension,
    // which a facilitator's discovery (CDP's Bazaar) lists the service by.
    // setInput() came with x402_pay after 1.0.0-rc3: on an older release
    // the sale goes on without it.
    $schema = $event->entity->hasField('field_input_schema') ? json_decode((string) $event->entity->get('field_input_schema')->value, TRUE) : NULL;
    if (is_array($schema) && $schema && method_exists($event, 'setInput')) {
      // The example decoded as objects, so `{}` in it stays `{}`.
      $example = isset(Sellers::EXAMPLES[$service]) ? json_decode(Sellers::EXAMPLES[$service]) : NULL;
      $event->setInput(DiscoveryParser::objects($schema), $example);
    }
    if (in_array($service, self::SLOW, TRUE)) {
      if ($this->sellers->ready($service, $event->request)) {
        // Settled before the model runs: the signature only has to last
        // until the settlement, so the default window is enough.
        $event->settleFirst();
      }
      else {
        $event->setTimeout(600);
      }
    }
  }

  /**
   * Runs the seller once the payment is verified.
   */
  public function onDelivery(DeliveryEvent $event): void {
    if ($service = $this->service($event->entity)) {
      $event->setResponse($this->sellers->deliver($service, $event->entity, $event->request));
    }
  }

  /**
   * The service a request asks for.
   */
  private function service($entity): ?string {
    return $entity instanceof ProductInterface && $entity->hasField('field_service') ? ($entity->get('field_service')->value ?: NULL) : NULL;
  }

}
