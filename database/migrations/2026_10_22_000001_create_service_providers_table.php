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
     * Creates the core service_providers table designed for:
     * - O(1) deduplication via SHA-256 identity_hash
     * - APPI compliance (soft deletes, opt-out status, data protection)
     * - High-scale MySQL indexing across Japanese prefectures & cities
     * - AI enrichment vectors and bilingual profile summaries
     */
    public function up(): void
    {
        Schema::create('service_providers', function (Blueprint $table) {
            $table->id();

            // O(1) Deduplication Identity Hash: SHA-256(normalized_phone + normalized_name + prefecture_code)
            $table->string('identity_hash', 64)->unique()->comment('SHA-256 hash for fast deduplication');

            // Claim / User relationship
            $table->unsignedBigInteger('user_id')->nullable()->index()->comment('FK to users table when profile is claimed');

            // Identification & Business names
            $table->string('name', 255)->nullable()->comment('Professional or representative contact person name');
            $table->string('business_name', 255)->nullable()->comment('Company or trade name');

            // Category mapping
            $table->unsignedInteger('category_id')->nullable()->index()->comment('FK to service_category table');

            // Japanese geographic location hierarchy
            $table->string('prefecture_code', 10)->index()->comment('Canonical Japanese prefecture code (e.g. 01..47 or 13 for Tokyo)');
            $table->string('city', 100)->nullable()->index()->comment('City / Ward / Town');
            $table->text('address')->nullable()->comment('Full street address and building number');

            // Contact Channels (E.164 compliant phone)
            $table->string('contact_phone', 30)->nullable()->index()->comment('E.164 standardized phone (+81...)');
            $table->string('contact_email', 255)->nullable()->comment('Direct public or verified email');
            $table->string('website', 255)->nullable()->comment('Official business or portfolio website');
            $table->json('social_links')->nullable()->comment('Array of external social URLs (LinkedIn, Wantedly, Twitter, etc.)');

            // Reputation & Reviews metrics
            $table->decimal('rating_avg', 3, 2)->default(0.00)->comment('Average rating score from 0.00 to 5.00');
            $table->unsignedInteger('reviews_count')->default(0)->comment('Total verified review count');

            // Source Provenance & Scraping metadata
            $table->string('source_name', 50)->index()->comment('Scraping origin: apify_gmaps, browse_ai, native_crawler, etc.');
            $table->string('source_ref_id', 255)->nullable()->comment('Unique external reference ID on source platform');
            $table->json('source_metadata')->nullable()->comment('Source fingerprint, job run ID, raw URL, scrape date');

            // Governance, Verification & Trust Score
            $table->enum('claim_status', ['unclaimed', 'claimed', 'disputed'])
                ->default('unclaimed')
                ->index()
                ->comment('Claim lifecycle status');

            $table->enum('verification_level', ['scraped_only', 'verified_social', 'verified_identity'])
                ->default('scraped_only')
                ->comment('Level of identity verification');

            $table->unsignedTinyInteger('quality_score')
                ->default(0)
                ->index()
                ->comment('Calculated completeness & quality score from 0 to 100');

            // AI Enrichment & Vector Embeddings
            $table->text('ai_profile_summary_en')->nullable()->comment('LLM synthesized 50-word profile summary in English');
            $table->text('ai_profile_summary_ja')->nullable()->comment('LLM synthesized 50-word profile summary in Japanese');
            $table->json('skills_vector')->nullable()->comment('Dense vector embedding array for semantic similarity search');

            // Lifecycle & APPI Privacy Compliance
            $table->timestamp('last_verified_at')->nullable()->comment('Last date data was verified or refreshed');
            $table->enum('status', ['active', 'pending_verification', 'opted_out'])
                ->default('active')
                ->index()
                ->comment('APPI compliance and visibility state');

            $table->timestamps();
            $table->softDeletes()->comment('APPI compliant soft deletion for opt-out requests');

            // Composite uniqueness to ensure webhook idempotency per source
            $table->unique(['source_name', 'source_ref_id'], 'idx_provider_source_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_providers');
    }
};
