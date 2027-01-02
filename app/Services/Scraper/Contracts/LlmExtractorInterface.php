<?php

declare(strict_types=1);

namespace App\Services\Scraper\Contracts;

interface LlmExtractorInterface
{
    /**
     * Extract and normalize Japanese service provider data from clean HTML or raw text snippets.
     * Optionally translates and structures data into a strict schema.
     *
     * @param string $htmlOrText Cleaned text or HTML extracted from web page
     * @param string $targetLanguage 'pt' or 'en' for translated description/business overview
     * @return array<string, mixed> Structured provider data matching ServiceProvider attributes
     */
    public function extractProvider(string $htmlOrText, string $targetLanguage = 'pt'): array;
}
