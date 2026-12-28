<?php
namespace SO\CustomSearch\Admin;

use SO\CustomSearch\Exclusions;
use SO\CustomSearch\Settings;

/** Admin-only endpoints for finding and excluding posts, including drafts. */
final class ExclusionRoutes
{
    public function register(): void
    {
        add_action('rest_api_init', function () {
            register_rest_route('socs/v1', '/exclusions', [
                'methods' => 'GET', 'permission_callback' => static fn() => current_user_can('manage_options'),
                'callback' => [$this, 'listing'],
                'args' => [
                    'q' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
                    'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                    'excluded' => ['type' => 'boolean', 'default' => false],
                ],
            ]);
            register_rest_route('socs/v1', '/exclusions/(?P<id>\d+)', [
                'methods' => 'POST',
                'permission_callback' => static fn($request) => current_user_can('manage_options') && current_user_can('edit_post', (int) $request['id']),
                'args' => ['excluded' => ['required' => true, 'type' => 'boolean']],
                'callback' => static function ($request) {
                    $result = Exclusions::update((int) $request['id'], $request['excluded']);
                    if (is_wp_error($result)) { return $result; }
                    return self::response(['id' => (int) $request['id'], 'excluded' => Exclusions::contains((int) $request['id'])]);
                },
            ]);
        });
    }

    public function listing(\WP_REST_Request $request): \WP_REST_Response
    {
        $args = [
            'post_type' => array_keys(Settings::types()), 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 20, 'paged' => $request['page'], 'orderby' => 'title', 'order' => 'ASC',
            's' => mb_substr($request['q'], 0, 200), 'suppress_filters' => true,
        ];
        if ($request['excluded']) { $args['meta_query'] = [['key' => Exclusions::META, 'value' => '1']]; }
        if (!$args['post_type']) { return self::response(['posts' => [], 'pages' => 0, 'total' => 0]); }
        // Site-wide settings access does not necessarily grant permission to edit every post.
        $query = new \WP_Query($args);
        $posts = [];
        foreach ($query->posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) { continue; }
            $posts[] = ['id' => $post->ID, 'title' => wp_strip_all_tags(get_the_title($post)), 'type' => $post->post_type, 'status' => $post->post_status, 'excluded' => Exclusions::contains($post->ID)];
        }
        return self::response(['posts' => $posts, 'pages' => (int) $query->max_num_pages, 'total' => (int) $query->found_posts]);
    }

    private static function response(array $data): \WP_REST_Response
    {
        $response = new \WP_REST_Response($data);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
