<?php
namespace SO\CustomSearch\Integrations;

use SO\CustomSearch\Extraction\Extractor;
use SO\CustomSearch\Extraction\Text;
use SO\CustomSearch\Settings;

final class TranslatePress
{
    private string $candidateHash = '';
    private array $candidates = [];

    public function defaultLanguage(): string
    {
        $settings = (array) get_option('trp_settings', []);
        return $settings['default-language'] ?? get_locale();
    }

    public function languages(): array
    {
        $settings = (array) get_option('trp_settings', []);
        if (!class_exists('TRP_Translate_Press') || empty(Settings::get()['translations'])) {
            return [$this->defaultLanguage()];
        }
        return array_values(array_unique(array_merge([$this->defaultLanguage()], $settings['publish-languages'] ?? [])));
    }

    public function currentLanguage(): string
    {
        global $TRP_LANGUAGE;
        return in_array($TRP_LANGUAGE, $this->languages(), true) ? $TRP_LANGUAGE : $this->defaultLanguage();
    }

    /** Look up saved translations for this post's extracted strings. */
    public function translate(array $sources, string $language): array
    {
        $plain = Extractor::plain($sources);
        if ($language === $this->defaultLanguage() || !class_exists('TRP_Translate_Press')) {
            return ['sources' => $plain, 'count' => 0];
        }
        $query = \TRP_Translate_Press::get_trp_instance()->get_component('query');
        if (!is_callable([$query, 'get_existing_translations'])) {
            throw new \RuntimeException('The installed TranslatePress version does not expose its translation lookup.');
        }
        $hash = md5(serialize($sources));
        if ($this->candidateHash !== $hash) {
            $this->candidates = [];
            foreach ($sources as $chunks) {
                foreach ($chunks as $chunk) {
                    foreach (Text::segments($chunk) as $segment) {
                        $this->candidates[$segment] = true;
                    }
                }
            }
            $this->candidateHash = $hash;
        }
        $replacements = [];
        foreach (array_chunk(array_keys($this->candidates), 100) as $batch) {
            $rows = $query->get_existing_translations($batch, $language);
            if ($rows === false) {
                throw new \RuntimeException('TranslatePress could not read the ' . $language . ' dictionary.');
            }
            foreach ((array) $rows as $row) {
                // Exact provenance prevents case-insensitive SQL matches importing unrelated blocks.
                if (!isset($this->candidates[$row->original]) || $row->translated === '') {
                    continue;
                }
                $original = Text::clean($row->original);
                $translated = Text::clean($row->translated);
                if ($original !== '' && $translated !== '') {
                    $replacements[$original] = $translated;
                }
            }
        }
        // Replace source spans only, preserving word boundaries and avoiding recursive translation.
        foreach ($plain as $source => $text) {
            $plain[$source] = self::replace($text, $replacements);
        }
        return ['sources' => $plain, 'count' => count($replacements)];
    }

    public static function replace(string $text, array $replacements): string
    {
        uksort($replacements, static fn($a, $b) => strlen($b) <=> strlen($a));
        $spans = [];
        foreach ($replacements as $original => $translated) {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($original, '/') . '(?![\p{L}\p{N}])/u';
            if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) { continue; }
            foreach ($matches[0] as [$match, $offset]) {
                $end = $offset + strlen($match);
                foreach ($spans as $span) {
                    if ($offset < $span['end'] && $end > $span['start']) { continue 2; }
                }
                $spans[] = ['start' => $offset, 'end' => $end, 'value' => $translated];
            }
        }
        // Work backwards so replacements cannot move the offsets of earlier spans.
        usort($spans, static fn($a, $b) => $b['start'] <=> $a['start']);
        foreach ($spans as $span) {
            $text = substr_replace($text, $span['value'], $span['start'], $span['end'] - $span['start']);
        }
        return $text;
    }

    public function url(int $postId, string $language): string
    {
        return $this->convertUrl((string) get_permalink($postId), $language);
    }

    public function label(string $language): string
    {
        if (class_exists('TRP_Translate_Press')) {
            $languages = \TRP_Translate_Press::get_trp_instance()->get_component('languages');
            if (is_callable([$languages, 'get_language_names'])) {
                return $languages->get_language_names([$language])[$language] ?? $language;
            }
        }
        return $language;
    }

    public function convertUrl(string $url, string $language): string
    {
        if (class_exists('TRP_Translate_Press')) {
            $converter = \TRP_Translate_Press::get_trp_instance()->get_component('url_converter');
            if (is_callable([$converter, 'get_url_for_language'])) {
                $url = $converter->get_url_for_language($language, $url, '');
            }
        }
        return (string) $url;
    }
}
