<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Omarsenusi\MarketplacePlatforms\Support\DeliveryPayload;
use Omarsenusi\MarketplacePlatforms\Support\StoreSummary;

/**
 * The store id leaves the payload for its own column: an encrypted
 * payload cannot be searched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_webhook_deliveries', function (Blueprint $table): void {
            $table->string('external_store_id', 191)->nullable()->after('connection_id');
            $table->index(['platform_id', 'external_store_id']);
        });

        DB::table('platform_webhook_deliveries')
            ->whereNotNull('payload')
            ->select(['id', 'payload'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $storeId = StoreSummary::storeIdIn(DeliveryPayload::decode($row->payload));

                    if ($storeId !== null) {
                        DB::table('platform_webhook_deliveries')
                            ->where('id', $row->id)
                            ->update(['external_store_id' => $storeId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('platform_webhook_deliveries', function (Blueprint $table): void {
            $table->dropIndex(['platform_id', 'external_store_id']);
            $table->dropColumn('external_store_id');
        });
    }
};
