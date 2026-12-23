<?php

use Illuminate\Support\Facades\DB;
use Omarsenusi\MarketplacePlatforms\Models\PlatformWebhookDelivery;
use Omarsenusi\MarketplacePlatforms\Services\WebhookDeliveryService;
use Omarsenusi\MarketplacePlatforms\Support\DeliverySearch;

require_once __DIR__.'/WebhookHelpers.php';

function rawPayload(PlatformWebhookDelivery $delivery): string
{
    return (string) DB::table('platform_webhook_deliveries')->where('id', $delivery->id)->value('payload');
}

const CUSTOMER_PAYLOAD = ['event' => 'order.created', 'merchant' => 778899, 'data' => ['customer' => ['mobile' => '512345678']]];

it('stores plain json unless the host turns encryption on', function () {
    $delivery = makeWebhookDelivery(makeWebhookEndpoint(makeWebhookPlatform()), ['payload' => CUSTOMER_PAYLOAD]);

    expect(json_decode(rawPayload($delivery), true))->toBe(CUSTOMER_PAYLOAD);

    $this->artisan('platforms:webhooks:encrypt-payloads')->assertFailed();
});

it('keeps customer data unreadable in the column and readable to the app', function () {
    config(['platforms.webhooks.encrypt_payloads' => true]);
    $delivery = makeWebhookDelivery(makeWebhookEndpoint(makeWebhookPlatform()), ['payload' => CUSTOMER_PAYLOAD]);

    expect(rawPayload($delivery))->not->toContain('512345678')->not->toContain('order.created')
        ->and(json_decode(rawPayload($delivery)))->toBeString()
        ->and($delivery->fresh()->payload)->toBe(CUSTOMER_PAYLOAD)
        ->and(WebhookDeliveryService::canRetry($delivery->fresh()))->toBe(WebhookDeliveryService::canRetry($delivery));

    // Turned off again: old rows stay readable.
    config(['platforms.webhooks.encrypt_payloads' => false]);
    expect($delivery->fresh()->payload)->toBe(CUSTOMER_PAYLOAD);
});

it('encrypts older rows once and leaves empty payloads alone', function () {
    $endpoint = makeWebhookEndpoint(makeWebhookPlatform());
    $old = makeWebhookDelivery($endpoint, ['payload' => CUSTOMER_PAYLOAD]);
    $empty = makeWebhookDelivery($endpoint, ['payload' => null]);

    config(['platforms.webhooks.encrypt_payloads' => true]);
    $this->artisan('platforms:webhooks:encrypt-payloads')->expectsOutputToContain('Encrypted 1 ')->assertSuccessful();

    $raw = rawPayload($old);
    expect($raw)->not->toContain('512345678')
        ->and($old->fresh()->payload)->toBe(CUSTOMER_PAYLOAD)
        ->and($empty->fresh()->payload)->toBeNull();

    $this->artisan('platforms:webhooks:encrypt-payloads')->expectsOutputToContain('Encrypted 0 ')->assertSuccessful();
    expect(rawPayload($old))->toBe($raw);
});

it('finds an encrypted delivery by its store id', function () {
    config(['platforms.webhooks.encrypt_payloads' => true]);
    $endpoint = makeWebhookEndpoint(makeWebhookPlatform());
    $delivery = makeWebhookDelivery($endpoint, ['payload' => CUSTOMER_PAYLOAD]);
    makeWebhookDelivery($endpoint);

    $query = PlatformWebhookDelivery::query();
    DeliverySearch::apply($query, '778899');

    expect($query->pluck('id')->all())->toBe([$delivery->id]);
});
