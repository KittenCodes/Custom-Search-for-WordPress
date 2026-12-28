<?php
namespace SO\CustomSearch\Extraction;

final class Acf
{
    public const TEXT_TYPES = ['text', 'textarea', 'wysiwyg', 'select', 'checkbox', 'radio', 'button_group'];

    /** Read stored values, including ACF Extended Ultra and legacy single meta formats. */
    public function extract(int $postId, array $selected): array
    {
        if (!$selected || !function_exists('acf_get_field')) {
            return [];
        }
        $meta = get_post_meta($postId);
        $values = [];
        foreach ($meta as $key => $rows) {
            $values[$key] = maybe_unserialize($rows[0] ?? '');
        }
        // ACF Extended may store field values and their references in one serialized meta entry.
        foreach (['_acf', 'acf'] as $key) {
            $store = $values[$key] ?? null;
            if (is_array($store)) {
                $values = array_replace($values, $store);
            }
        }
        $out = [];
        foreach ($values as $key => $value) {
            if (strpos($key, '_') === 0 || !isset($values['_' . $key])) {
                continue;
            }
            // Match the field key rather than the meta name, including repeater rows.
            $reference = $values['_' . $key];
            if (!is_string($reference) || !in_array($reference, $selected, true)) {
                continue;
            }
            $field = acf_get_field($reference);
            if (!$field || !in_array($field['type'], self::TEXT_TYPES, true)) {
                continue;
            }
            foreach ((array) $value as $item) {
                if (!is_scalar($item)) {
                    continue;
                }
                $item = (string) $item;
                if (preg_match('~^(?:https?://|//|mailto:|tel:)~i', trim($item))) {
                    continue;
                }
                if (isset($field['choices'][$item])) {
                    $item = (string) $field['choices'][$item];
                }
                if (Text::clean($item) !== '') {
                    $out[] = $item;
                }
            }
        }
        return array_values(array_unique($out));
    }

    public static function catalog(): array
    {
        if (!function_exists('acf_get_field_groups')) {
            return [];
        }
        $out = [];
        foreach (acf_get_field_groups() as $group) {
            self::fields(acf_get_fields($group) ?: [], $group['title'], $out);
        }
        uasort($out, static fn($a, $b) => strcmp($a['label'], $b['label']));
        return $out;
    }

    private static function fields(array $fields, string $path, array &$out): void
    {
        foreach ($fields as $field) {
            $label = $path . ' / ' . $field['label'];
            if (in_array($field['type'], self::TEXT_TYPES, true)) {
                $out[$field['key']] = ['label' => $label, 'name' => $field['name'], 'type' => $field['type']];
            }
            self::fields($field['sub_fields'] ?? [], $label, $out);
            foreach (($field['layouts'] ?? []) as $layout) {
                self::fields($layout['sub_fields'] ?? [], $label . ' / ' . $layout['label'], $out);
            }
        }
    }
}
