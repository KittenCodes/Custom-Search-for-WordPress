<?php
namespace SO\CustomSearch;

/** One saved flag shared by the dashboard, both editors and the search engine. */
final class Exclusions
{
    public const META = '_socs_exclude_search';
    public const FIELD = 'socs_excluded';

    public static function contains(int $postId): bool
    {
        return (bool) get_post_meta($postId, self::META, true);
    }

    public static function update(int $postId, bool $excluded)
    {
        $post = get_post($postId);
        if (!$post || !isset(Settings::types()[$post->post_type])) {
            return new \WP_Error('socs_invalid_post', 'This content type is not supported.', ['status' => 400]);
        }
        if (!current_user_can('edit_post', $postId)) {
            return new \WP_Error('socs_cannot_edit', 'You cannot edit this post.', ['status' => 403]);
        }
        if (self::contains($postId) === $excluded) { return true; }
        $saved = $excluded ? update_post_meta($postId, self::META, '1') : delete_post_meta($postId, self::META);
        return $saved ? true : new \WP_Error('socs_exclusion_failed', 'The search exclusion could not be saved.', ['status' => 500]);
    }

    public function register(): void
    {
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, static function ($metaId, $postId, $key) {
                if ($key === self::META) { (new Indexer())->enqueue((int) $postId); }
            }, 10, 3);
        }
        add_action('rest_api_init', static function () {
            // A dedicated field works without enabling all custom fields for a post type.
            foreach (array_keys(Settings::types()) as $type) {
                register_rest_field($type, self::FIELD, [
                    'get_callback' => static function ($object) {
                        return current_user_can('edit_post', $object['id']) ? self::contains((int) $object['id']) : null;
                    },
                    'update_callback' => static fn($value, $post) => self::update((int) $post->ID, (bool) $value),
                    'schema' => ['description' => 'Exclude from Custom Search for WordPress in every language.', 'type' => 'boolean', 'context' => ['edit']],
                ]);
            }
        });
    }
}
