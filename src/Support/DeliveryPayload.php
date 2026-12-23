<?php

namespace Omarsenusi\MarketplacePlatforms\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Payload column of a webhook delivery. With
 * `platforms.webhooks.encrypt_payloads` on, the column holds the
 * ciphertext as a JSON string, so its type stays json. Both forms are
 * always readable, whatever the option says now.
 *
 * @implements CastsAttributes<array<mixed>|null, mixed>
 */
final class DeliveryPayload implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        return self::decode($value);
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::encode($value);
    }

    public static function encryptionEnabled(): bool
    {
        return (bool) config('platforms.webhooks.encrypt_payloads', false);
    }

    /** Whether a raw column value still holds a readable payload. */
    public static function isPlain(?string $raw): bool
    {
        return $raw !== null && is_array(json_decode($raw, true));
    }

    public static function encode(mixed $payload): string
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        return self::encryptionEnabled()
            ? json_encode(Crypt::encryptString($json), JSON_THROW_ON_ERROR)
            : $json;
    }

    /** @return array<mixed>|null */
    public static function decode(mixed $raw): ?array
    {
        $value = is_string($raw) ? json_decode($raw, true) : null;

        if (is_string($value)) {
            $value = json_decode(Crypt::decryptString($value), true);
        }

        return is_array($value) ? $value : null;
    }
}
