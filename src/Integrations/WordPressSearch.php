<?php
namespace SO\CustomSearch\Integrations;

use SO\CustomSearch\Search;
use SO\CustomSearch\Settings;

/** Use indexed matches in the normal front-end search without replacing its template. */
final class WordPressSearch
{
    private \SplObjectStorage $queries;
    private bool $unavailable = false;
    private \SplObjectStorage $translationHooks;

    public function __construct()
    {
        $this->queries = new \SplObjectStorage();
        $this->translationHooks = new \SplObjectStorage();
    }

    public function register(): void
    {
        add_action('pre_get_posts', [$this, 'suspendTranslationSearch'], -1000);
        add_action('pre_get_posts', function (\WP_Query $query) {
            try {
                $this->prepare($query);
            } finally {
                if (isset($this->translationHooks[$query])) {
                    [$callback, $priority] = $this->translationHooks[$query];
                    add_action('pre_get_posts', $callback, $priority);
                    unset($this->translationHooks[$query]);
                }
            }
        }, PHP_INT_MAX);
        add_filter('posts_search', [$this, 'searchSql'], PHP_INT_MAX, 2);
        add_filter('posts_orderby', [$this, 'orderSql'], PHP_INT_MAX, 2);
        add_action('template_redirect', function () {
            if ($this->unavailable) {
                wp_die('The search index is rebuilding or temporarily unavailable. Please try again shortly.', 'Search temporarily unavailable', ['response' => 503]);
            }
        });
    }

    private function handles(\WP_Query $query): bool
    {
        return !is_admin() && !(defined('REST_REQUEST') && REST_REQUEST) && $query->is_main_query()
            && $query->is_search() && !empty(Settings::get()['native_search']);
    }

    /** TP otherwise clears s and injects its own IDs before our indexed query runs. */
    public function suspendTranslationSearch(\WP_Query $query): void
    {
        if (!$this->handles($query) || !class_exists('TRP_Translate_Press')) {
            return;
        }
        $search = \TRP_Translate_Press::get_trp_instance()->get_component('search');
        $callback = [$search, 'trp_search_filter'];
        if (!is_callable($callback)) {
            return;
        }
        $priority = has_action('pre_get_posts', $callback);
        if ($priority !== false) {
            $this->translationHooks[$query] = [$callback, $priority];
            remove_action('pre_get_posts', $callback, $priority);
        }
    }

    public function prepare(\WP_Query $query): void
    {
        if (!$this->handles($query)) {
            return;
        }
        $types = Settings::get()['post_types'];
        $requested = $query->get('post_type');
        if ($requested && $requested !== 'any') {
            $types = array_values(array_intersect($types, (array) $requested));
        }
        try {
            $query->set('_socs_fallback_matches', []);
            $state = (array) get_option('socs_build', []);
            if (get_option('socs_rebuild_requested') || !empty($state['running']) || !empty($state['error'])) {
                throw new \RuntimeException('Index not ready.');
            }
            $search = new Search();
            $ids = $types ? $search->run((string) $query->get('s'), '', 1, 10, $types, true) : [];
            $query->set('_socs_fallback_matches', $search->fallbackMatches);
        } catch (\Throwable $error) {
            // Never broaden a failed indexed query into unrestricted native matches.
            $this->unavailable = true;
            $ids = [];
        }
        $included = $query->get('post__in');
        if ($included) {
            $ids = array_values(array_intersect($ids, array_map('intval', (array) $included)));
        }
        $ids = array_values(array_diff($ids, array_map('intval', (array) $query->get('post__not_in'))));
        $ids = $ids ?: [0]; // Empty post__in would otherwise mean every post.
        $this->queries[$query] = $ids;
        $query->set('post__in', $ids);
        $query->set('post_type', $types ?: ['post']);
        $query->set('post_status', 'publish');
        $query->set('has_password', false);
        $query->set('orderby', 'post__in');
        $query->set('ignore_sticky_posts', true);
        // Keep s, pagination, tax/meta filters and the native WP_Query lifecycle intact.
    }

    public function searchSql(string $sql, \WP_Query $query): string
    {
        return isset($this->queries[$query]) ? '' : $sql;
    }

    public function orderSql(string $sql, \WP_Query $query): string
    {
        global $wpdb;
        return isset($this->queries[$query])
            ? 'FIELD(' . $wpdb->posts . '.ID,' . implode(',', $this->queries[$query]) . ')'
            : $sql;
    }
}
