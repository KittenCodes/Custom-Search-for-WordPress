<?php
namespace SO\CustomSearch;

/** Authenticated, one-use loopback batches with cron as a recovery watchdog. */
final class Background
{
    private static bool $busy = false;
    public static function register(): void
    {
        add_filter('cron_schedules', static function ($schedules) {
            $schedules['socs_minute'] = ['interval' => 60, 'display' => 'Custom Search recovery check'];
            return $schedules;
        });
        add_action('wp_ajax_socs_background', [self::class, 'handle']);
        add_action('wp_ajax_nopriv_socs_background', [self::class, 'handle']);
        add_action('socs_watchdog', [self::class, 'work']);
        add_action('shutdown', [self::class, 'dispatch'], PHP_INT_MAX);
    }

    public static function needed(): bool
    {
        global $wpdb;
        $state = (array) get_option('socs_build', []);
        return get_option('socs_rebuild_requested') || !empty($state['running']) || !empty($state['error'])
            || (bool) $wpdb->get_var('SELECT 1 FROM ' . Storage::table('queue') . ' LIMIT 1');
    }

    public static function ensureScheduled(): void
    {
        if (!wp_next_scheduled('socs_watchdog')) {
            wp_schedule_event(time() + 60, 'socs_minute', 'socs_watchdog');
        }
    }

    public static function dispatch(): void
    {
        if (self::$busy || (defined('WP_CLI') && WP_CLI) || !self::needed()) { return; }
        self::ensureScheduled();
        if ((int) get_option('socs_worker_active', 0) > time() - 180) { return; }
        if ((int) (get_option('socs_build', [])['retry_at'] ?? 0) > time()) { return; }
        $claim = get_option('socs_worker_claim');
        if ($claim && (int) $claim['time'] > time() - 60) { return; }
        if ($claim) { self::consume($claim); }
        $claim = ['time' => time(), 'token' => wp_generate_password(48, false, false)];
        if (!add_option('socs_worker_claim', $claim, '', false)) { return; }
        update_option('socs_worker_dispatched', time(), false);
        $result = wp_remote_post(admin_url('admin-ajax.php'), [
            'timeout' => 0.01, 'blocking' => false, 'redirection' => 0,
            'sslverify' => apply_filters('https_local_ssl_verify', true),
            'body' => ['action' => 'socs_background', 'token' => $claim['token']],
        ]);
        if (is_wp_error($result)) {
            update_option('socs_worker_error', $result->get_error_message(), false);
        }
    }

    private static function consume(array $claim): bool
    {
        global $wpdb;
        // Compare-and-delete: an old request cannot consume a newer worker's claim.
        $deleted = $wpdb->delete($wpdb->options, ['option_name' => 'socs_worker_claim', 'option_value' => maybe_serialize($claim)]);
        wp_cache_delete('socs_worker_claim', 'options');
        return (bool) $deleted;
    }

    public static function authorize($token): bool
    {
        $claim = get_option('socs_worker_claim');
        return is_string($token) && is_array($claim) && (int) $claim['time'] >= time() - 300
            && hash_equals($claim['token'], $token) && self::consume($claim);
    }

    public static function handle(): void
    {
        if (!self::authorize($_POST['token'] ?? null)) { wp_die('', '', ['response' => 403]); }
        update_option('socs_worker_received', time(), false);
        delete_option('socs_worker_error');
        update_option('socs_worker_active', time(), false);
        try { self::work(); }
        finally { delete_option('socs_worker_active'); }
        // Shutdown starts the next bounded batch, without another visitor.
        wp_die('', '', ['response' => 200]);
    }

    public static function work(): void
    {
        if (self::needed()) {
            $state = (new Indexer())->batch();
            // A busy worker must not start an immediate chain of more busy workers.
            self::$busy = !empty($state['busy']);
        }
    }

    public static function status(): array
    {
        $state = (array) get_option('socs_build', []);
        $last = max((int) ($state['updated'] ?? 0), (int) get_option('socs_worker_received', 0));
        $stalled = self::needed() && $last < time() - 300;
        return [
            'last_activity' => $last, 'stalled' => $stalled,
            'message' => $stalled ? 'Background work is waiting. Check that the server allows loopback requests and runs WordPress cron regularly. Existing search remains available.' : '',
            'transport_error' => get_option('socs_worker_error', ''),
            'search_error' => get_option('socs_search_error', ''),
            'cron_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
        ];
    }
}
