<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maisu_service_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('protocol', 40)->unique();
            $table->char('session_hash', 64)->index();
            $table->string('client_name', 120);
            $table->string('client_contact', 160);
            $table->string('city', 120)->index();
            $table->string('service_title', 160);
            $table->text('service_details');
            $table->text('service_details_ja')->nullable();
            $table->string('preferred_date', 100)->nullable();
            $table->string('budget_estimate', 80)->nullable();
            $table->unsignedBigInteger('service_provider_id')->nullable();
            $table->foreign('service_provider_id')
                ->references('id')->on('service_providers')->onDelete('set null');
            $table->string('status', 32)->default('received')->index();
            $table->timestamp('privacy_consent_at');
            $table->timestamps();
            $table->index(['session_hash', 'created_at'], 'maisu_request_session_created_idx');
        });

        Schema::create('maisu_provider_signups', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('name', 120);
            $table->string('category', 80);
            $table->string('city', 120)->index();
            $table->string('contact', 160);
            $table->string('email', 160)->nullable();
            $table->string('experience', 100)->nullable();
            $table->unsignedInteger('base_price_jpy')->nullable();
            $table->text('description');
            $table->string('status', 32)->default('pending_verification')->index();
            $table->timestamp('privacy_consent_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('verification_evidence_url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maisu_provider_signups');
        Schema::dropIfExists('maisu_service_requests');
    }
};
