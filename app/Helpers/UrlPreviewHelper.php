<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UrlPreviewHelper
{
    /**
     * Extract the first valid HTTP/HTTPS URL from a text message.
     */
    public static function extractFirstUrl(?string $text): ?string
    {
        if (!$text) {
            return null;
        }

        // Match http/https URLs
        if (preg_match('~https?://[^\s<]+~i', $text, $matches)) {
            $url = $matches[0];
            // Strip trailing punctuation common in written text
            while ($url !== '' && preg_match('/[.,;:!?"\')\]>]$/', $url)) {
                $url = substr($url, 0, -1);
            }
            if (filter_var($url, FILTER_VALIDATE_URL)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Return cached preview if available, without initiating network calls.
     */
    public static function getCachedPreview(?string $url): ?array
    {
        if (!$url) {
            return null;
        }

        $cacheKey = 'wa_url_preview_' . md5($url);
        return Cache::get($cacheKey);
    }

    /**
     * Get OpenGraph / Twitter metadata preview for a URL, caching the result.
     */
    public static function getPreview(?string $url): ?array
    {
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $cacheKey = 'wa_url_preview_' . md5($url);

        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            return (is_array($cached) && empty($cached['failed'])) ? $cached : null;
        }

        $preview = self::fetchPreview($url);
        if ($preview && !empty($preview['title'])) {
            Cache::put($cacheKey, $preview, 86400 * 7);
            return $preview;
        }

        // Cache failed lookup for 1 hour so failed URLs don't freeze subsequent page renders
        Cache::put($cacheKey, ['failed' => true], 3600);
        return null;
    }

    /**
     * Perform the actual HTTP fetch and HTML metadata extraction.
     */
    public static function fetchPreview(string $url): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; WhatsApp/2.23.23.84; +https://www.whatsapp.com)',
                'Accept'     => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ])
            ->connectTimeout(1.5)
            ->timeout(2.5)
            ->withOptions([
                'curl' => [
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                ],
            ])
            ->withoutVerifying()
            ->get($url);

            if (!$response->successful()) {
                return null;
            }

            $html = $response->body();
            if (empty($html)) {
                return null;
            }

            $title = null;
            $description = null;
            $image = null;
            $siteName = null;

            // 1. Title: og:title -> twitter:title -> <title>
            if (preg_match('/<meta[^>]*property=[\"\']og:title[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $title = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } elseif (preg_match('/<meta[^>]*name=[\"\']twitter:title[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $title = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } elseif (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
                $title = html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            // 2. Description: og:description -> twitter:description -> meta[name=description]
            if (preg_match('/<meta[^>]*property=[\"\']og:description[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $description = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } elseif (preg_match('/<meta[^>]*name=[\"\']twitter:description[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $description = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } elseif (preg_match('/<meta[^>]*name=[\"\']description[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $description = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            // 3. Image: og:image -> twitter:image
            if (preg_match('/<meta[^>]*property=[\"\']og:image[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $image = trim($m[1]);
            } elseif (preg_match('/<meta[^>]*name=[\"\']twitter:image[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $image = trim($m[1]);
            }

            // Resolve relative image URLs
            if ($image) {
                if (str_starts_with($image, '//')) {
                    $image = 'https:' . $image;
                } elseif (str_starts_with($image, '/')) {
                    $parsed = parse_url($url);
                    $scheme = $parsed['scheme'] ?? 'https';
                    $host = $parsed['host'] ?? '';
                    $image = $scheme . '://' . $host . $image;
                }
            }

            // 4. Site Name: og:site_name -> host domain
            if (preg_match('/<meta[^>]*property=[\"\']og:site_name[\"\'][^>]*content=[\"\']([^\"\']+)[\"\']/i', $html, $m)) {
                $siteName = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }

            $host = parse_url($url, PHP_URL_HOST) ?: '';
            $host = preg_replace('/^www\./i', '', $host);

            if (!$title && !$image && !$description) {
                return null;
            }

            return [
                'url'         => $url,
                'title'       => $title ?: $host,
                'description' => $description,
                'image'       => $image,
                'domain'      => $host,
                'site_name'   => $siteName ?: $host,
            ];
        } catch (\Throwable $e) {
            Log::debug('UrlPreviewHelper fetch exception: ' . $e->getMessage(), ['url' => $url]);
            return null;
        }
    }
}
