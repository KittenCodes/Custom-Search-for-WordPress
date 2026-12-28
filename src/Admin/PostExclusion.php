<?php
namespace SO\CustomSearch\Admin;

use SO\CustomSearch\Exclusions;
use SO\CustomSearch\Settings;

/** Expose the same exclusion flag in both WordPress editors. */
final class PostExclusion
{
    public function register(): void
    {
        add_action('enqueue_block_editor_assets', static function () {
            $screen = get_current_screen();
            if (!$screen || !isset(Settings::types()[$screen->post_type])) { return; }
            wp_enqueue_script('socs-post-exclusion', plugins_url('assets/post-exclusion.js', SOCS_FILE), ['wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data'], SOCS_VERSION . '.' . filemtime(dirname(SOCS_FILE) . '/assets/post-exclusion.js'), true);
        });
        add_action('post_submitbox_misc_actions', static function ($post) {
            $screen = get_current_screen();
            if (!$post || !isset(Settings::types()[$post->post_type]) || ($screen && $screen->is_block_editor()) || !current_user_can('edit_post', $post->ID)) { return; }
            wp_nonce_field('socs_exclude_' . $post->ID, 'socs_exclude_nonce');
            ?>
            <div class="misc-pub-section"><label><input type="checkbox" name="socs_excluded" value="1" <?php checked(Exclusions::contains($post->ID)); ?>> Exclude from site search</label><p class="description">Custom Search for WordPress only. Applies to every language.</p></div>
            <?php
        });
        // The block editor saves through the registered REST field; this handles the classic form.
        add_action('save_post', static function ($id) {
            if (wp_is_post_revision($id) || wp_is_post_autosave($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) { return; }
            if (!isset($_POST['socs_exclude_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['socs_exclude_nonce'])), 'socs_exclude_' . $id)) { return; }
            Exclusions::update((int) $id, !empty($_POST['socs_excluded']));
        });
    }
}
