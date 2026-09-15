<?php
namespace SO\CustomSearch;

final class Cli
{
    /** Rebuild the post index. ## OPTIONS
     * [--batch=<size>]
     * : Posts per batch, from 1 to 50.
     */
    public function rebuild(array $args, array $assoc): void
    {
        $indexer = new Indexer();
        $indexer->start();
        do {
            $state = $indexer->batch((int) ($assoc['batch'] ?? 10));
            if (!empty($state['busy'])) { usleep(200000); continue; }
            if (!empty($state['error'])) { \WP_CLI::error($state['error']); }
            \WP_CLI::log('Indexed ' . ($state['processed'] ?? 0) . ' posts.');
        } while (!empty($state['running']));
        \WP_CLI::success('Index complete.');
    }

    /** Show index status. */
    public function status(): void
    {
        \WP_CLI::line(wp_json_encode(Storage::stats(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** Search the index. ## OPTIONS
     * <query>
     * [--language=<locale>]
     */
    public function search(array $args, array $assoc): void
    {
        \WP_CLI::line(wp_json_encode((new Search())->run($args[0], $assoc['language'] ?? ''), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
