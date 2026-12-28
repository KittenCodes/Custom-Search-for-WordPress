<?php
namespace SO\CustomSearch\Extraction;

use SO\CustomSearch\Settings;

/** Retain raw source fragments for translation before preparing the searchable text. */
final class Extractor
{
    public function extract(\WP_Post $post): array
    {
        $settings = Settings::get();
        return [
            'title' => [$post->post_title],
            'content' => $settings['content'] ? [$post->post_content] : [],
            'acf' => (new Acf())->extract($post->ID, $settings['acf_fields'][$post->post_type] ?? []),
            'oxygen' => $settings['oxygen'] ? (new Oxygen())->extract(get_post_meta($post->ID, '_ct_builder_json', true)) : [],
        ];
    }

    public static function plain(array $sources): array
    {
        return array_map(static function ($chunks) {
            return implode("\n", array_values(array_unique(array_filter(array_map([Text::class, 'clean'], $chunks)))));
        }, $sources);
    }
}
