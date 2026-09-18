<?php
namespace SO\CustomSearch\Integrations;

/** Decorate only server-validated fallback result loops, including Grid Builder AJAX. */
final class SearchResultLanguage
{
    private static ?\WeakMap $matches = null;

    public static function remember(\WP_Query $query, array $matches): void
    {
        self::$matches ??= new \WeakMap();
        self::$matches[$query] = $matches;
    }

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
        if (!$wp_query instanceof \WP_Query || !isset(self::$matches[$wp_query])
            || !$wp_query->in_the_loop
            || (int) ($wp_query->post->ID ?? 0) !== $postId) { return null; }
        return self::$matches[$wp_query][$postId] ?? null;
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
