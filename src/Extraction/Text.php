<?php
namespace SO\CustomSearch\Extraction;

final class Text
{
    private static function stripDynamic(string $text): string
    {
        // Enclosed shortcode text may be private (for example a membership-only block).
        do {
            $before = $text;
            $text = preg_replace('/\[([a-zA-Z_][a-zA-Z0-9_-]*)\b[^\]]*\][\s\S]*?\[\/\1\]/', ' ', $text);
        } while ($before !== $text);
        return preg_replace('/\[\/?[a-zA-Z_][^\]]*\]/s', ' ', $text);
    }

    public static function clean(string $text): string
    {
        $text = preg_replace('/<\?(?:php|=)?[\s\S]*?\?>/i', ' ', $text);
        $text = preg_replace('/<(script|style|svg|iframe)\b[^>]*>[\s\S]*?<\/\1>/i', ' ', $text);
        $text = preg_replace('/<!--.*?-->/s', ' ', $text);
        // Remove dynamic placeholders without executing PHP or shortcodes.
        $text = self::stripDynamic($text);
        $text = preg_replace('/<\/?(?:p|div|br|li|h[1-6]|section|tr)\b[^>]*>/i', ' ', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00a0}]+/u', ' ', $text) ?? '');
    }

    /** Candidate strings retain original HTML for TranslatePress translation blocks. */
    public static function segments(string $html): array
    {
        $html = preg_replace('/<(script|style|svg|iframe)\b[^>]*>[\s\S]*?<\/\1>/i', '', $html);
        $html = self::stripDynamic($html);
        $out = [$html, self::clean($html)];
        if (class_exists('DOMDocument') && strpos($html, '<') !== false) {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($dom);
            foreach ($xpath->query('//text()[normalize-space()]') as $node) {
                $out[] = $node->nodeValue;
            }
            foreach ($xpath->query('//p|//li|//h1|//h2|//h3|//h4|//h5|//h6|//a|//strong|//em|//span') as $node) {
                $inner = '';
                foreach ($node->childNodes as $child) {
                    $inner .= $dom->saveHTML($child);
                }
                $out[] = $inner;
                $out[] = $node->textContent;
            }
        }
        $variants = [];
        foreach ($out as $value) {
            foreach ([$value, trim($value), html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')] as $variant) {
                if (self::clean($variant) !== '') {
                    $variants[$variant] = true;
                }
            }
        }
        return array_keys($variants);
    }
}
