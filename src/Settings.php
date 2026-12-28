<?php
namespace SO\CustomSearch;

final class Settings
{
    public const OPTION = 'socs_settings';

    public static function types(): array
    {
        $types = get_post_types(['public' => true], 'objects');
        foreach ($types as $name => $type) {
            if (in_array($name, ['attachment', 'ct_template', 'oxy_user_library', 'wp_template', 'wp_template_part', 'product_variation'], true)
                || !$type->publicly_queryable && $name !== 'page') {
                unset($types[$name]);
            }
        }
        return $types;
    }

    public static function defaults(): array
    {
        return [
            'post_types' => array_values(array_intersect(['post', 'page', 'product'], array_keys(self::types()))),
            'acf_fields' => [],
            'content' => true,
            'oxygen' => true,
            'translations' => true,
            'public' => false,
            'native_search' => true,
            'rules' => [],
        ];
    }

    public static function get(): array
    {
        return array_replace(self::defaults(), (array) get_option(self::OPTION, []));
    }

    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $types = array_values(array_intersect(array_map('sanitize_key', (array) ($input['post_types'] ?? [])), array_keys(self::types())));
        $fields = [];
        $catalog = array_keys(Extraction\Acf::catalog());
        foreach ($types as $type) {
            $fields[$type] = array_values(array_unique(array_intersect(array_map('sanitize_key', (array) ($input['acf_fields'][$type] ?? [])), $catalog)));
        }
        return [
            'post_types' => $types, 'acf_fields' => $fields,
            'content' => !empty($input['content']), 'oxygen' => !empty($input['oxygen']),
            'translations' => !empty($input['translations']), 'public' => !empty($input['public']),
            'native_search' => !empty($input['native_search']),
            'rules' => SearchRules::sanitize($input['rules'] ?? []),
        ];
    }

    /** Only settings that affect stored documents belong in the index hash. */
    public static function hash(): string
    {
        $settings = self::get();
        unset($settings['public'], $settings['native_search'], $settings['rules']);
        $settings['languages'] = (new Integrations\TranslatePress())->languages();
        return hash('sha256', wp_json_encode($settings) . SOCS_INDEX_VERSION);
    }
}
