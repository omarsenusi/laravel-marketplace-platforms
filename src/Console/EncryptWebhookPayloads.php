<?php

namespace Omarsenusi\MarketplacePlatforms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Omarsenusi\MarketplacePlatforms\Support\DeliveryPayload;

/**
 * Encrypts the deliveries stored before the option was turned on. Each
 * row is rewritten under its own lock, and encrypted rows are skipped,
 * so it can run beside live traffic and be run again.
 */
class EncryptWebhookPayloads extends Command
{
    protected $signature = 'platforms:webhooks:encrypt-payloads';

    protected $description = 'Encrypt stored webhook payloads (needs platforms.webhooks.encrypt_payloads).';

    public function handle(): int
    {
        if (! DeliveryPayload::encryptionEnabled()) {
            $this->error('Turn on platforms.webhooks.encrypt_payloads first.');

            return self::FAILURE;
        }

        $encrypted = 0;

        DB::table('platform_webhook_deliveries')
            ->whereNotNull('payload')
            ->select('id')
            ->chunkById(200, function ($rows) use (&$encrypted): void {
                foreach ($rows as $row) {
                    $encrypted += DB::transaction(function () use ($row): int {
                        $query = DB::table('platform_webhook_deliveries')->where('id', $row->id);
                        $raw = (clone $query)->lockForUpdate()->value('payload');

                        if (! is_string($raw) || ! DeliveryPayload::isPlain($raw)) {
                            return 0;
                        }

                        return $query->update(['payload' => DeliveryPayload::encode(DeliveryPayload::decode($raw))]);
                    });
                }
            });

        $this->info("Encrypted {$encrypted} webhook payload(s).");

        return self::SUCCESS;
    }
}
