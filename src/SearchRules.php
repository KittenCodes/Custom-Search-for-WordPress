<?php
namespace SO\CustomSearch;

/** Explicit, one-way phrase rules. No fuzzy matching or recursive expansion. */
final class SearchRules
{
    public const LIMIT = 100;

    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);
        return $matches[0];
    }

    public static function sanitize($input): array
    {
        $rules = []; $seen = []; $invalid = false;
        foreach ((array) $input as $row) {
            if (!is_array($row)) { $invalid = true; continue; }
            $from = sanitize_text_field(is_scalar($row['from'] ?? null) ? (string) $row['from'] : '');
            $to = sanitize_text_field(is_scalar($row['to'] ?? null) ? (string) $row['to'] : '');
            if ($from === '' && $to === '') { continue; }
            $key = mb_strtolower(implode(' ', self::words($from)));
            if (!$key || !self::words($to) || mb_strlen($from) > 120 || mb_strlen($to) > 120
                || count(self::words($from)) > 10 || count(self::words($to)) > 10
                || isset($seen[$key]) || count($rules) >= self::LIMIT) {
                $invalid = true; continue;
            }
            $seen[$key] = true;
            $rules[] = ['from' => $from, 'to' => $to, 'mode' => ($row['mode'] ?? '') === 'replace' ? 'replace' : 'also'];
        }
        if ($invalid) {
            add_settings_error(Settings::OPTION, 'socs_rules_invalid', 'Some phrase rules were skipped. Use unique, non-empty search phrases and replacements (up to 10 words / 120 characters each, maximum 100 rules).');
        }
        return $rules;
    }

    /** AND between groups; OR between alternatives within each group. */
    public static function groups(array $terms): array
    {
        $rules = [];
        foreach (array_slice((array) (Settings::get()['rules'] ?? []), 0, self::LIMIT) as $rule) {
            $from = self::words((string) ($rule['from'] ?? ''));
            $to = self::words((string) ($rule['to'] ?? ''));
            if (!$from || !$to || count($from) > 10 || count($to) > 10) { continue; }
            $rules[] = ['from' => array_map('mb_strtolower', $from), 'to' => $to, 'mode' => $rule['mode'] ?? 'also'];
        }
        if (!$rules) { return [[$terms]]; }
        // Long phrases take precedence over overlapping short rules.
        usort($rules, static fn($a, $b) => count($b['from']) <=> count($a['from']));
        $lower = array_map('mb_strtolower', $terms);
        $groups = []; $plain = []; $matched = false;
        for ($i = 0; $i < count($terms);) {
            $match = null;
            foreach ($rules as $rule) {
                if (array_slice($lower, $i, count($rule['from'])) === $rule['from']) { $match = $rule; break; }
            }
            if (!$match) { $plain[] = $terms[$i++]; continue; }
            $matched = true;
            if ($plain) { $groups[] = [$plain]; $plain = []; }
            $original = array_slice($terms, $i, count($match['from']));
            $groups[] = $match['mode'] === 'replace' ? [$match['to']] : [$original, $match['to']];
            $i += count($match['from']);
        }
        if ($plain) { $groups[] = [$plain]; }
        return $matched ? $groups : [[$terms]];
    }
}
