<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

class NativeProviderScraper
{
    private array $userAgents;
    private float $delaySeconds;
    private int $timeout;
    private int $retryAttempts;

    public function __construct()
    {
        $this->userAgents = (array) config('professionals.scraper.user_agents', [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
        ]);
        $this->delaySeconds = (float) config('professionals.scraper.default_delay_seconds', 1.5);
        $this->timeout = (int) config('professionals.scraper.timeout', 10);
        $this->retryAttempts = (int) config('professionals.scraper.retry_attempts', 3);
    }

    /**
     * Scrape directory pages with pagination, exponential retry, rotating UA,
     * rate limiting (1.5s delay) and DomCrawler extraction.
     *
     * @param string $baseUrl
     * @param string|null $category
     * @param int $maxPages
     * @return array<int, array<string, mixed>>
     */
    public function scrapeDirectory(string $baseUrl, ?string $category = null, int $maxPages = 10): array
    {
        $allResults = [];
        $client = $this->createResilientGuzzleClient();

        for ($page = 1; $page <= $maxPages; $page++) {
            $pageUrl = $this->buildPagedUrl($baseUrl, $page);
            $randomUa = $this->userAgents[array_rand($this->userAgents)];

            Log::info("Scraping directory: {$pageUrl} (Page {$page}/{$maxPages})");

            try {
                $response = $client->get($pageUrl, [
                    'headers' => [
                        'User-Agent' => $randomUa,
                        'Accept-Language' => 'ja,en-US;q=0.9,pt;q=0.7',
                        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                        'Referer' => 'https://www.google.co.jp/',
                    ],
                ]);

                $html = (string) $response->getBody();
                $pageItems = $this->extractItemsFromHtml($html, $pageUrl);

                if (empty($pageItems)) {
                    Log::info("No items found on page {$page}. Terminating pagination loop.");
                    break;
                }

                foreach ($pageItems as $item) {
                    if ($category) {
                        $item['category_name'] = $category;
                    }
                    $allResults[] = $item;
                }

                // Rate Limiting: 1.5s delay (1500000 microseconds)
                usleep((int) ($this->delaySeconds * 1_000_000));
            } catch (Throwable $e) {
                Log::warning("Failed fetching page {$pageUrl}: " . $e->getMessage());
                break;
            }
        }

        return $allResults;
    }

    /**
     * Create Guzzle client with exponential backoff retry middleware.
     */
    private function createResilientGuzzleClient(): GuzzleClient
    {
        $stack = HandlerStack::create();
        $stack->push(Middleware::retry(
            function (int $retries, Request $request, ?Response $response, ?RequestException $exception) {
                if ($retries >= $this->retryAttempts) {
                    return false;
                }
                // Retry on server error (5xx) or rate limit (429)
                if ($response && in_array($response->getStatusCode(), [429, 500, 502, 503, 504], true)) {
                    return true;
                }
                if ($exception instanceof RequestException) {
                    return true;
                }
                return false;
            },
            function (int $retries) {
                return (int) (pow(2, $retries) * 1000); // Exponential backoff in ms
            }
        ));

        return new GuzzleClient([
            'handler' => $stack,
            'timeout' => $this->timeout,
            'connect_timeout' => 5.0,
            'http_errors' => true,
        ]);
    }

    /**
     * Parse provider cards/containers from HTML.
     * Uses Symfony DomCrawler with fallback to DOMDocument/XPath.
     *
     * @param string $html
     * @param string $pageUrl
     * @return array<int, array<string, mixed>>
     */
    public function extractItemsFromHtml(string $html, string $pageUrl): array
    {
        $results = [];

        // Try Symfony DomCrawler
        if (class_exists(Crawler::class)) {
            try {
                $crawler = new Crawler($html, $pageUrl);
                $selectors = ['.provider-card', '.shop-card', '.item', 'article', '.business', '.listing', '.p-shop-card'];

                foreach ($selectors as $sel) {
                    $nodes = $crawler->filter($sel);
                    if ($nodes->count() > 0) {
                        $nodes->each(function (Crawler $node) use (&$results, $pageUrl) {
                            $text = trim($node->text());
                            if (mb_strlen($text) < 15) {
                                return;
                            }
                            $results[] = [
                                'raw_html' => $node->html(),
                                'business_name' => $this->extractFirstHeadingOrText($node),
                                'phone' => $this->extractPhoneRegex($text),
                                'address' => $this->extractAddressRegex($text),
                                'url' => $this->extractLink($node, $pageUrl),
                                'source_url' => $pageUrl,
                            ];
                        });

                        if (!empty($results)) {
                            return $results;
                        }
                    }
                }
            } catch (Throwable) {
                // Fall back to XPath
            }
        }

        // Native DOMDocument / XPath fallback
        libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        $xpath = new DOMXPath($doc);

        $nodes = $xpath->query('//article | //div[contains(@class, "card") or contains(@class, "shop") or contains(@class, "item")]');
        if ($nodes && $nodes->length > 0) {
            foreach ($nodes as $node) {
                $text = trim($node->textContent);
                if (mb_strlen($text) > 30) {
                    $results[] = [
                        'raw_html' => $doc->saveHTML($node),
                        'business_name' => mb_substr(trim(explode("\n", $text)[0] ?? ''), 0, 100),
                        'phone' => $this->extractPhoneRegex($text),
                        'address' => $this->extractAddressRegex($text),
                        'url' => $pageUrl,
                        'source_url' => $pageUrl,
                    ];
                }
            }
        }
        libxml_clear_errors();

        return $results;
    }

    private function buildPagedUrl(string $baseUrl, int $page): string
    {
        if ($page === 1) {
            return $baseUrl;
        }

        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        return "{$baseUrl}{$separator}page={$page}";
    }

    private function extractFirstHeadingOrText(Crawler $node): string
    {
        foreach (['h1', 'h2', 'h3', 'h4', '.name', '.title'] as $heading) {
            $h = $node->filter($heading);
            if ($h->count() > 0) {
                return trim($h->first()->text());
            }
        }
        return mb_substr(trim($node->text()), 0, 80);
    }

    private function extractLink(Crawler $node, string $baseUrl): string
    {
        $link = $node->filter('a');
        if ($link->count() > 0) {
            $href = $link->first()->attr('href');
            if ($href && filter_var($href, FILTER_VALIDATE_URL)) {
                return $href;
            }
        }
        return $baseUrl;
    }

    private function extractPhoneRegex(string $text): ?string
    {
        preg_match('/(0\d{1,4}[- ]?\d{1,4}[- ]?\d{4}|\+81[- ]?\d{1,4}[- ]?\d{4})/', $text, $matches);
        return $matches[1] ?? null;
    }

    private function extractAddressRegex(string $text): ?string
    {
        preg_match('/(...??[都道府県].+?[市区町村].+?(\d+[-ー]?\d*))/u', $text, $matches);
        return $matches[1] ?? null;
    }
}
