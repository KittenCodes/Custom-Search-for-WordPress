<?php
namespace SO\CustomSearch;

final class Plugin
{
    private static array $dirty = [];

    public static function activate(): void
    {
        Storage::install();
        Background::register();
        Background::ensureScheduled();
        add_option(Settings::OPTION, Settings::defaults(), '', false);
        if (!wp_next_scheduled('socs_daily_refresh')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'socs_daily_refresh');
        }
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('socs_work');
        wp_clear_scheduled_hook('socs_daily_refresh');
        wp_clear_scheduled_hook('socs_watchdog');
        delete_option('socs_worker_claim');
        delete_option('socs_worker_active');
    }

    public static function boot(): void
    {
        $indexer = new Indexer();
        Background::register();
        // Also runs on ZIP upgrades, where WordPress need not fire activation hooks.
        add_action('init', static function () {
            Background::ensureScheduled();
            if (!wp_next_scheduled('socs_daily_refresh')) {
                wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'socs_daily_refresh');
            }
            if (get_option('socs_runtime_version') !== SOCS_VERSION) {
                $state = (array) get_option('socs_build', []);
                if (!empty($state['running']) || !empty($state['error']) || !Storage::ready()) {
                    Indexer::requestRebuild();
                }
                update_option('socs_runtime_version', SOCS_VERSION, false);
            }
        });
        (new Admin())->register();
        (new Rest())->register();
        (new Frontend())->register();
        (new Exclusions())->register();
        (new Admin\PostExclusion())->register();
        (new Admin\ExclusionRoutes())->register();
        (new Integrations\WordPressSearch())->register();
        (new Integrations\SearchResultLanguage())->register();
        add_action('socs_work', [$indexer, 'batch']);
        add_action('socs_daily_refresh', static function () {
            if (empty(get_option('socs_build', [])['running'])) {
                Indexer::requestRebuild();
            }
        });
        add_action('save_post', static function ($id) { self::$dirty[(int) $id] = true; }, 100);
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, static function ($metaId, $postId, $key) {
                if (!in_array($key, ['_edit_lock', '_edit_last'], true)) {
                    self::$dirty[(int) $postId] = true;
                }
            }, 100, 3);
        }
        add_action('before_delete_post', [Storage::class, 'delete']);
        // Queue once per post after its content and metadata have been saved.
        add_action('shutdown', static function () use ($indexer) {
            foreach (array_keys(self::$dirty) as $id) {
                $indexer->enqueue($id);
            }
        });
        add_action('update_option_' . Settings::OPTION, static function ($old, $new) use ($indexer) {
            $oldContent = $old; $newContent = $new;
            unset($oldContent['public'], $newContent['public'], $oldContent['native_search'], $newContent['native_search']);
            unset($oldContent['rules'], $newContent['rules']);
            if ($oldContent !== $newContent) {
                Indexer::requestRebuild();
            }
        }, 10, 2);
        add_action('trp_save_editor_translations_regular_strings', [Indexer::class, 'requestRebuild']);
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('custom-search', new Cli());
            \WP_CLI::add_command('socs', new Cli());
        }
    }
}
