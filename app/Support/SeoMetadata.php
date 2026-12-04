<?php

namespace App\Support;

use Illuminate\Support\Str;

class SeoMetadata
{
    public static function https(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        $port = isset($parts['port']) && ! in_array($parts['port'], [80, 443], true) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return 'https://'.$parts['host'].$port.$path.$query;
    }

    public static function description(?string $value, string $fallback = '', int $limit = 160): string
    {
        $text = html_entity_decode(strip_tags($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?: '';

        return Str::limit($text !== '' ? $text : $fallback, $limit, '…');
    }
}
