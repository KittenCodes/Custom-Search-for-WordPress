<?php
/**
 * Plugin Name: Custom Search for WordPress
 * Description: Indexed search for post content, ACF, Oxygen and existing TranslatePress translations.
 * Version: 0.1.7
 * Author: Phe Ledwell
 * Author URI: https://winusoft.co.uk
 * Plugin URI: https://winusoft.co.uk
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Text Domain: custom-search-for-wordpress
 */

defined('ABSPATH') || exit;
// The renamed plugin and the legacy build must not register two search engines.
if (defined('SOCS_FILE') || in_array('so-custom-search/so-custom-search.php', (array) get_option('active_plugins', []), true)) {
    add_action('admin_notices', static function () {
        echo '<div class="notice notice-warning"><p>Two copies of Custom Search are active. Deactivate the older copy so only Custom Search for WordPress remains active.</p></div>';
    });
    return;
}
define('SOCS_VERSION', '0.1.7');
// Only extraction/schema changes invalidate indexed documents, not presentation/search updates.
define('SOCS_INDEX_VERSION', '0.1.0');
define('SOCS_FILE', __FILE__);

// Keep the original namespace so existing hooks and integrations can still resolve these classes.
spl_autoload_register(static function ($class) {
    $prefix = 'SO\\CustomSearch\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

register_activation_hook(__FILE__, [SO\CustomSearch\Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [SO\CustomSearch\Plugin::class, 'deactivate']);
add_action('plugins_loaded', [SO\CustomSearch\Plugin::class, 'boot'], 30);
