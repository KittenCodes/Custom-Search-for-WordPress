<?php
namespace SO\CustomSearch;

use SO\CustomSearch\Admin\Dashboard;

final class Admin
{
    public function register(): void
    {
        add_action('admin_menu', static function () {
            add_menu_page('Custom Search for WordPress', 'Custom Search for WordPress', 'manage_options', 'custom-search-for-wordpress', [new Dashboard(), 'render'], 'dashicons-search');
        });
        add_action('admin_init', static function () {
            // Keep existing bookmarks working after moving out of Settings.
            global $pagenow;
            if (in_array($pagenow, ['options-general.php', 'admin.php'], true) && ($_GET['page'] ?? '') === 'so-custom-search' && current_user_can('manage_options')) {
                wp_safe_redirect(admin_url('admin.php?page=custom-search-for-wordpress'));
                exit;
            }
            register_setting('socs', Settings::OPTION, ['sanitize_callback' => [Settings::class, 'sanitize'], 'type' => 'array']);
        });
        add_action('admin_enqueue_scripts', static function ($hook) {
            if ($hook !== 'toplevel_page_custom-search-for-wordpress') { return; }
            Frontend::assets();
            $version = static fn(string $file) => SOCS_VERSION . '.' . filemtime(dirname(SOCS_FILE) . '/assets/' . $file);
            wp_enqueue_style('socs-admin', plugins_url('assets/admin.css', SOCS_FILE), ['socs', 'dashicons'], $version('admin.css'));
            wp_enqueue_script('socs-dashboard', plugins_url('assets/dashboard.js', SOCS_FILE), ['socs-search'], $version('dashboard.js'), true);
            wp_enqueue_script('socs-admin', plugins_url('assets/admin.js', SOCS_FILE), ['socs-dashboard'], $version('admin.js'), true);
            wp_enqueue_script('socs-exclusions', plugins_url('assets/exclusions.js', SOCS_FILE), ['socs-dashboard'], $version('exclusions.js'), true);
        });
    }
}
