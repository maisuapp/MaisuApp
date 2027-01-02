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
     * Pipeline tracking and telemetry table for batch imports, SaaS webhooks, and crawlers.
     */
    public function up(): void
    {
        Schema::create('scrape_jobs', function (Blueprint $table) {
            $table->id();

            $table->string('source_name', 50)->index()->comment('Source platform: apify, browse_ai, firecrawl, native_scraper, csv_import');
            $table->enum('status', ['queued', 'processing', 'success', 'failed'])->default('queued')->index();

            $table->unsignedInteger('total_items')->default(0)->comment('Total items declared in batch');
            $table->unsignedInteger('processed_items')->default(0)->comment('Count of normalized and saved items');

            $table->text('error_log')->nullable()->comment('Detailed failure exception or warning traces');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scrape_jobs');
    }
};
