<?php
namespace SO\CustomSearch\Admin;

use SO\CustomSearch\Extraction\Acf;
use SO\CustomSearch\Settings;
use SO\CustomSearch\Storage;

/** Admin presentation only. Indexing and search remain in their own modules. */
final class Dashboard
{
    public function render(): void
    {
        if (!current_user_can('manage_options')) { return; }
        $settings = Settings::get();
        $types = Settings::types();
        $fields = Acf::catalog();
        $stats = Storage::stats();
        $sections = [
            'overview' => ['Overview', 'dashboard'],
            'tester' => ['Search tester', 'search'],
            'settings' => ['Settings', 'admin-generic'],
            'how-it-works' => ['How it works', 'info-outline'],
        ];
        ?>
        <div class="wrap socs-admin">
            <h1 class="screen-reader-text">Custom Search for WordPress</h1>
            <?php settings_errors(); ?>
            <header class="socs-header">
                <a class="socs-brand" href="#overview" aria-label="Custom Search for WordPress overview">
                    <span class="socs-brand-icon"><?php self::icon('search'); ?></span>
                    <span>Custom Search for WordPress<small>Focused search for your content</small></span>
                </a>
                <nav class="socs-nav" aria-label="Custom Search for WordPress sections">
                    <?php foreach ($sections as $id => [$label, $icon]): ?>
                        <a href="#<?php echo esc_attr($id); ?>" data-socs-nav="<?php echo esc_attr($id); ?>"><?php self::icon($icon); ?><span><?php echo esc_html($label); ?></span></a>
                    <?php endforeach; ?>
                </nav>
                <span class="socs-version">v<?php echo esc_html(SOCS_VERSION); ?></span>
            </header>
            <main class="socs-main">
                <?php foreach ($sections as $id => [$label, $icon]): ?>
                    <section id="<?php echo esc_attr($id); ?>" class="socs-section" data-socs-section aria-labelledby="socs-heading-<?php echo esc_attr($id); ?>">
                        <?php require __DIR__ . '/views/' . $id . '.php'; ?>
                    </section>
                <?php endforeach; ?>
            </main>
            <footer class="socs-footer"><span>Custom Search for WordPress <span aria-hidden="true">·</span> Prototype</span><span>Made by <a href="https://winusoft.co.uk/" target="_blank" rel="noopener noreferrer">Phe Ledwell / WinuSoft</a></span></footer>
        </div>
        <?php
    }

    public static function icon(string $name): void
    {
        echo '<span class="dashicons dashicons-' . esc_attr($name) . '" aria-hidden="true"></span>';
    }
}
