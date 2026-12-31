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
     * Audit log table strictly tracking all creations, updates, claims, and opt-outs
     * to fulfill APPI (Act on the Protection of Personal Information - Japan) audit requirements.
     */
    public function up(): void
    {
        Schema::create('provider_audit_logs', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('provider_id')->index()->comment('Foreign key to service_providers table');
            $table->string('action', 50)->index()->comment('Action performed: created, updated, claimed, verified, opted_out, merged');

            $table->json('payload_before')->nullable()->comment('State before change for data provenance and rollback');
            $table->json('payload_after')->nullable()->comment('State after change');

            $table->string('actor_type', 20)->default('system')->comment('Actor responsible: system, webhook, scraper, user, admin');

            $table->timestamps();

            // Foreign key cascade configuration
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
        Schema::dropIfExists('provider_audit_logs');
    }
};
