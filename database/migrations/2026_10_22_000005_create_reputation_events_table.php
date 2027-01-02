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
     * Immutable reputation event ledger for MaisuApp's "Credibility Fingerprint".
     * Each entry records a cryptographic hash chained to the previous fingerprint,
     * guaranteeing auditability and tamper-resistance.
     */
    public function up(): void
    {
        Schema::create('reputation_events', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('provider_id')->index()->comment('Foreign key to service_providers table');

            $table->enum('event_type', [
                'milestone_completed',
                'dispute_resolved',
                'late_delivery',
                'early_delivery',
                'positive_feedback',
                'negative_feedback',
            ])->index()->comment('Reputation ledger event classification');

            $table->json('payload')->comment('Metadata of the transaction, dispute judgment or rating parameters');

            $table->string('fingerprint_hash', 64)->index()
                ->comment('SHA-256 rolling cryptographic fingerprint chained with previous events');

            $table->timestamps();

            $table->foreign('provider_id')
                ->references('id')
                ->on('service_providers')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reputation_events');
    }
};
