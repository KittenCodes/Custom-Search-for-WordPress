<?php defined('ABSPATH') || exit; ?>
<div class="socs-page-heading"><div><p class="socs-eyebrow">MAKE IT YOURS</p><h2 id="socs-heading-settings" tabindex="-1">Choose what gets found.</h2><p>Keep your search focused on the content that matters.</p></div></div>
<?php require __DIR__ . '/exclusions.php'; ?>
<form action="options.php" method="post" id="socs-settings-form">
    <?php settings_fields('socs'); ?>
    <?php require __DIR__ . '/rules.php'; ?>
    <div class="socs-panel">
        <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('media-text'); ?></span><div><h3>Content sources</h3><p>Titles are always included for your selected post types.</p></div></div>
        <div class="socs-source-grid">
            <?php foreach (['content' => ['WordPress content', 'Text saved in the standard WordPress content area.', 'editor-alignleft'], 'oxygen' => ['Oxygen content', 'Text designed on the post itself, excluding templates and reusable parts.', 'layout'], 'translations' => ['TranslatePress', 'Existing saved translations matched to your selected content.', 'translation']] as $key => [$label, $description, $icon]): ?>
                <label class="socs-source-option"><input type="checkbox" name="socs_settings[<?php echo esc_attr($key); ?>]" value="1" <?php checked($settings[$key]); ?>><span><?php self::icon($icon); ?><strong><?php echo esc_html($label); ?></strong><span><?php echo esc_html($description); ?></span></span></label>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="socs-panel">
        <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('category'); ?></span><div><h3>Post types &amp; ACF fields</h3><p>Select a post type to include it. Expand the row to choose its searchable ACF text fields.</p></div></div>
        <p class="socs-note">Nested repeater and flexible content fields are listed individually. File URLs, IDs, code and relationship targets are excluded. Fields are listed from the ACF catalogue and only indexed where a post has a saved value.</p>
        <div class="socs-type-list">
        <?php foreach ($types as $name => $type): $selectedFields = $settings['acf_fields'][$name] ?? []; ?>
            <div class="socs-type-row">
                <label class="socs-type-toggle"><input type="checkbox" name="socs_settings[post_types][]" value="<?php echo esc_attr($name); ?>" <?php checked(in_array($name, $settings['post_types'], true)); ?>><span><?php echo esc_html($type->label); ?><small><?php echo esc_html($name); ?></small></span></label>
                <details class="socs-type"><summary>ACF fields <span class="socs-field-count"><?php echo count($selectedFields); ?> selected</span></summary>
                    <div class="socs-field-tools"><label for="socs-filter-<?php echo esc_attr($name); ?>">Find an ACF field</label><input type="search" id="socs-filter-<?php echo esc_attr($name); ?>" data-socs-field-filter placeholder="Filter by label or field name…" autocomplete="off"></div>
                    <div class="socs-fields">
                    <?php foreach ($fields as $key => $field): ?>
                        <label><input type="checkbox" name="socs_settings[acf_fields][<?php echo esc_attr($name); ?>][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $selectedFields, true)); ?>><span><?php echo esc_html($field['label']); ?><code><?php echo esc_html($field['name']); ?></code></span></label>
                    <?php endforeach; ?>
                    <p class="socs-no-fields" <?php if ($fields): ?>hidden<?php endif; ?>>No matching text fields.</p>
                    </div>
                </details>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <div class="socs-panel">
        <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('admin-site-alt3'); ?></span><div><h3>Website search</h3><p>Connect the index to the way visitors already search your site.</p></div></div>
        <label class="socs-setting-option"><input type="checkbox" name="socs_settings[native_search]" value="1" <?php checked($settings['native_search']); ?>><span><strong>Use for existing WordPress search forms</strong><span>Replaces normal <code>?s=...</code> searches while keeping your search form and results template. Admin searches and unrelated content lists stay unchanged.</span></span></label>
        <label class="socs-setting-option"><input type="checkbox" name="socs_settings[public]" value="1" <?php checked($settings['public']); ?>><span><strong>Enable the optional public endpoint and search form</strong><span>Use <code>[custom_search]</code> in a page or Oxygen shortcode element. This is not needed for existing WordPress search forms.</span></span></label>
    </div>
    <div class="socs-save-bar"><p id="socs-save-state" role="status">Changes to content selection require a fresh index.</p><?php submit_button('Save search settings', 'primary', 'submit', false); ?></div>
</form>
