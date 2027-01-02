<?php

declare(strict_types=1);

namespace App\Services;

interface LLMEnrichmentService
{
    /**
     * Send cleaned HTML/text to LLM and parse strict structured JSON.
     * Keys: name, business_name, phone, email, website, services (array), description_ja, description_en.
     *
     * @param string $htmlContent
     * @param string $categoryContext
     * @return array<string, mixed>
     */
    public function extractStructuredData(string $htmlContent, string $categoryContext = ''): array;

    /**
     * Generate vector embeddings array for semantic similarity search.
     *
     * @param string $text
     * @return array<int, float>
     */
    public function generateEmbeddings(string $text): array;

    /**
     * Generate concise 50-word profile summaries in English and Japanese for SEO/UI.
     *
     * @param array<string, mixed> $providerData
     * @return array{en: string, ja: string}
     */
    public function generateProfileSummary(array $providerData): array;
}
