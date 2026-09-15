<?php
namespace SO\CustomSearch\Integrations;

/** Decorate only fallback posts in the native main search loop, not menus or widgets. */
final class SearchResultLanguage
{
    public function register(): void
    {
        add_filter('the_title', [$this, 'title'], 99, 2);
        add_filter('post_link', [$this, 'postLink'], 99, 2);
        add_filter('post_type_link', [$this, 'postLink'], 99, 2);
        add_filter('page_link', [$this, 'pageLink'], 99, 2);
    }

    private function match(int $postId): ?array
    {
        global $wp_query;
        if (is_admin() || !$wp_query instanceof \WP_Query || !$wp_query->is_main_query()
            || !$wp_query->is_search() || !$wp_query->in_the_loop
            || (int) ($wp_query->post->ID ?? 0) !== $postId) { return null; }
        return ((array) $wp_query->get('_socs_fallback_matches'))[$postId] ?? null;
    }

    public function title(string $title, int $postId): string
    {
        $match = $this->match($postId);
        return $match ? esc_html($match['title'] . ' [' . (new TranslatePress())->label($match['language']) . ']') : $title;
    }

    public function postLink(string $url, \WP_Post $post): string
    {
        return $this->pageLink($url, (int) $post->ID);
    }

    public function pageLink(string $url, int $postId): string
    {
        $match = $this->match($postId);
        return $match ? (new TranslatePress())->convertUrl($url, $match['language']) : $url;
    }
}
