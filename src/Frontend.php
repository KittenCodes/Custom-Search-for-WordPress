<?php
namespace SO\CustomSearch;

use SO\CustomSearch\Integrations\TranslatePress;

final class Frontend
{
    public function register(): void
    {
        $render = static function () {
            if (empty(Settings::get()['public']) && !current_user_can('manage_options')) { return ''; }
            self::assets();
            return self::form();
        };
        add_shortcode('custom_search', $render);
    }

    public static function assets(): void
    {
        wp_enqueue_style('socs', plugins_url('assets/search.css', SOCS_FILE), [], SOCS_VERSION);
        wp_enqueue_script('socs-search', plugins_url('assets/search.js', SOCS_FILE), [], SOCS_VERSION . '.' . filemtime(dirname(SOCS_FILE) . '/assets/search.js'), true);
        // REST cookie authentication needs a nonce to identify the current visitor.
        wp_localize_script('socs-search', 'socsConfig', [
            'url' => esc_url_raw(rest_url('socs/v1/')), 'nonce' => is_user_logged_in() ? wp_create_nonce('wp_rest') : '',
        ]);
    }

    public static function form(bool $tester = false): string
    {
        $tp = new TranslatePress();
        $id = wp_unique_id('socs-');
        ob_start(); ?>
        <section class="socs-search" data-tester="<?php echo $tester ? '1' : '0'; ?>">
            <form class="socs-form" role="search">
                <label for="<?php echo esc_attr($id); ?>">Search</label>
                <div class="socs-controls">
                    <input id="<?php echo esc_attr($id); ?>" name="q" type="search" minlength="2" maxlength="200" required placeholder="Search this site…">
                    <?php if ($tester): ?>
                    <select name="language" aria-label="Search language">
                        <?php foreach ($tp->languages() as $language): ?>
                            <option value="<?php echo esc_attr($language); ?>" <?php selected($language, $tp->currentLanguage()); ?>><?php echo esc_html($language); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php else: ?>
                        <input type="hidden" name="language" value="<?php echo esc_attr($tp->currentLanguage()); ?>">
                    <?php endif; ?>
                    <button type="submit">Search</button>
                </div>
            </form>
            <p class="socs-message" role="status" aria-live="polite"></p>
            <ol class="socs-results"></ol>
            <nav class="socs-pagination" aria-label="Search result pages"></nav>
        </section>
        <?php return ob_get_clean();
    }
}
