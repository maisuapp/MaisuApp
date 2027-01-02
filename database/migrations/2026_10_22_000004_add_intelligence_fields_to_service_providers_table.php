<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds the "Trust & Intelligence Layer" fields to service_providers:
     * - Cultural fit vector & tags for Japanese cultural matching
     * - Immutable credibility fingerprint hash trail
     * - Dynamic reputation scoring & cooling period (Reputation Escrow)
     * - Proactive market gap intelligence insights cache
     */
    public function up(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            $table->json('cultural_tags')->nullable()->after('skills_vector')
                ->comment('Array of cultural taxonomy tags: high_formality, keigo_advanced, startup_agile, etc.');

            $table->json('cultural_embedding')->nullable()->after('cultural_tags')
                ->comment('Dense vector array (384/1536 dim) representing cultural tone and communication style');

            $table->string('credibility_fingerprint', 64)->nullable()->index()->after('quality_score')
                ->comment('SHA-256 rolling cumulative hash of all reputation and escrow milestone events');

            $table->decimal('reputation_score', 5, 2)->default(0.00)->index()->after('credibility_fingerprint')
                ->comment('Dynamic reputation score (0.00 - 100.00) calculated by milestone fulfillment and dispute history');

            $table->timestamp('cooling_period_until')->nullable()->index()->after('reputation_score')
                ->comment('APPI / Escrow penalty period during which visibility is throttled (0.5x multiplier)');

            $table->json('market_insights')->nullable()->after('cooling_period_until')
                ->comment('Latest automated market gap intelligence and opportunity suggestions for this provider');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            $table->dropColumn([
                'cultural_tags',
                'cultural_embedding',
                'credibility_fingerprint',
                'reputation_score',
                'cooling_period_until',
                'market_insights',
            ]);
        });
    }
};
