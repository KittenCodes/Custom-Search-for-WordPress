<?php
/** Run using wp eval-file on a local WordPress test site with ACF and this plugin active. */
use SO\CustomSearch\Access;
use SO\CustomSearch\Extraction\Acf;
use SO\CustomSearch\Extraction\Oxygen;
use SO\CustomSearch\Extraction\Text;
use SO\CustomSearch\Indexer;
use SO\CustomSearch\Search;
use SO\CustomSearch\SearchRules;
use SO\CustomSearch\SearchCandidates;
use SO\CustomSearch\Settings;
use SO\CustomSearch\Storage;
use SO\CustomSearch\Integrations\TranslatePress;

global $wpdb;

if (wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Integration fixtures are restricted to local sites.');
}
$checks = 0;
$assert = static function ($condition, $message) use (&$checks) {
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
    WP_CLI::log('PASS ' . $message);
};
$assert(shortcode_exists('custom_search'), 'Renamed shortcode is registered');
$assert(!shortcode_exists('so_custom_search'), 'Unused legacy shortcode is not registered');
$assert(!array_diff(Settings::defaults()['post_types'], ['post', 'page', 'product']), 'Fresh installations have generic content defaults');
register_post_type('socs_fixture', ['public' => true, 'publicly_queryable' => true]);
acf_add_local_field_group(['key' => 'group_socs_fixture', 'title' => 'Search fixtures', 'fields' => [
    ['key' => 'field_socs_prose', 'name' => 'socs_prose', 'label' => 'Prose', 'type' => 'textarea'],
    ['key' => 'field_socs_other', 'name' => 'socs_other', 'label' => 'Other', 'type' => 'text'],
    ['key' => 'field_socs_file', 'name' => 'socs_file', 'label' => 'File', 'type' => 'file'],
]]);
$fixtureSettings = Settings::get();
$fixtureSettings['post_types'] = ['socs_fixture'];
$fixtureSettings['acf_fields'] = ['socs_fixture' => ['field_socs_prose']];
$fixtureSettings['translations'] = false;
$filter = static function () use (&$fixtureSettings) { return $fixtureSettings; };
add_filter('pre_option_socs_settings', $filter);
$ids = [];
$make = static function ($title, $content = '') use (&$ids, $wpdb) {
    $wpdb->insert($wpdb->posts, ['post_title' => $title, 'post_content' => $content, 'post_status' => 'publish', 'post_type' => 'socs_fixture', 'post_name' => 'socs-test-' . wp_generate_uuid4(), 'post_date' => current_time('mysql'), 'post_date_gmt' => current_time('mysql', true)]);
    $id = (int) $wpdb->insert_id;
    $ids[] = $id;
    return $id;
};
$put = static function ($id, $key, $value) use ($wpdb) {
    $wpdb->insert($wpdb->postmeta, ['post_id' => $id, 'meta_key' => $key, 'meta_value' => maybe_serialize($value)]);
    wp_cache_delete($id, 'post_meta');
};
try {
    $assert(Text::clean('<p>Hello <b>world</b></p><script>secretcode</script>[oxygen data="phpfunction"]') === 'Hello world', 'HTML and code are stripped without execution');
    $assert(Text::clean('Public [wpf tags="1"]membersecret[/wpf] text') === 'Public text', 'Protected shortcode bodies are excluded');
    $assert(TranslatePress::replace('I THINK I', ['I' => 'Je']) === 'Je THINK Je', 'Translation preserves word boundaries');
    $assert(TranslatePress::replace('big cat', ['big cat' => 'grand chat', 'cat' => 'félin', 'grand' => 'wrong']) === 'grand chat', 'Long translation blocks win and replacements are not retranslated');
    $tree = ['name' => 'root', 'children' => [
        ['name' => 'ct_text_block', 'options' => ['ct_content' => 'Velvet oxygen lanterns', 'original' => ['code-css' => 'csssecret']]],
        ['name' => 'ct_reusable', 'options' => ['view_id' => 123], 'children' => [['name' => 'ct_text_block', 'options' => ['ct_content' => 'reusablesecret']]]],
        ['name' => 'ct_code_block', 'options' => ['ct_content' => 'codesecret']],
        ['name' => 'ct_text_block', 'options' => ['ct_content' => 'conditionsecret', 'original' => ['globalconditions' => [['user_role' => 'subscriber']]]]],
    ]];
    $assert((new Oxygen())->extract(wp_json_encode($tree)) === ['Velvet oxygen lanterns'], 'Oxygen excludes reusable trees, code and conditional branches');
    $assert((new Oxygen())->extract('broken json') === [], 'Malformed Oxygen JSON is handled safely');
    $first = $make('Velvet unicycles', 'Nebulous WordPress paragraphs. 東京の意識。');
    $put($first, 'socs_prose', 'Standard acf zeppelins');
    $put($first, '_socs_prose', 'field_socs_prose');
    $put($first, 'socs_other', 'excludedsecret');
    $put($first, '_socs_other', 'field_socs_other');
    $put($first, '_ct_builder_json', wp_json_encode($tree));
    $assert((new Acf())->extract($first, ['field_socs_prose']) === ['Standard acf zeppelins'], 'Standard ACF respects the field allowlist');
    $second = $make('Other fixture');
    $put($second, 'acf', ['rows_0_description' => 'Ultra acf narwhals', '_rows_0_description' => 'field_socs_prose', 'file' => 123, '_file' => 'field_socs_file']);
    $assert((new Acf())->extract($second, ['field_socs_prose', 'field_socs_file']) === ['Ultra acf narwhals'], 'ACF Extended serialized repeater values are supported, file IDs excluded');
    $third = $make('Legacy fixture');
    $put($third, '_acf', ['rows_0_description' => 'Legacy acf puffins', '_rows_0_description' => 'field_socs_prose']);
    $assert((new Acf())->extract($third, ['field_socs_prose']) === ['Legacy acf puffins'], 'Legacy single meta values are supported');
    $indexer = new Indexer();
    foreach ($ids as $id) { $indexer->index($id, 'test'); }
    $search = new Search();
    foreach (['unicycles' => $first, 'Nebulous' => $first, 'zeppelins' => $first, 'lanterns' => $first, 'narwhals' => $second, 'puffins' => $third, '東京' => $first] as $word => $id) {
        $result = $search->run($word);
        $assert(in_array($id, array_column($result['results'], 'id'), true), 'Search finds ' . $word);
    }
    $assert($search->run('excludedsecret')['total'] === 0, 'Unselected ACF cannot match');
    $assert($search->run('reusablesecret')['total'] === 0, 'Template content cannot match');
    $assert($search->run('nonexistentzzz')['total'] === 0, 'No-match queries stay empty');
    $assert($search->run("' OR 1=1 --")['total'] === 0, 'SQL input cannot broaden the search');
    $assert($search->run('acf', '', 1, 1)['results'][0]['id'] !== $search->run('acf', '', 2, 1)['results'][0]['id'], 'Pagination returns distinct documents');
    $hashBeforeRules = Settings::hash();
    $rule = static fn($from, $to, $mode = 'also') => ['from' => $from, 'to' => $to, 'mode' => $mode];
    $fixtureSettings['rules'] = [$rule('unicycles', 'narwhals')];
    $assert(Settings::hash() === $hashBeforeRules, 'Phrase rules do not invalidate the search index');
    $assert($search->run('unicycles')['total'] === 2, 'Also-search rules include original and alternative matches');
    $assert($search->run('unicycles Ultra')['total'] === 1 && $search->run('unicycles Ultra')['results'][0]['id'] === $second, 'Other search words remain required with synonyms');
    $assert($search->run('narwhals')['total'] === 1, 'Synonym rules are one-way');
    $assert($search->run('UNICYcles')['total'] === 2, 'Phrase rules ignore capitals');
    $assert($search->run('superunicycles')['total'] === 0, 'Rules do not replace fragments inside words');
    $fixtureSettings['rules'][0]['mode'] = 'replace';
    $assert($search->run('unicycles')['total'] === 1 && $search->run('unicycles')['results'][0]['id'] === $second, 'Replace rules exclude original-only matches');
    $fixtureSettings['rules'] = [$rule('unycycles', 'unicycles', 'replace')];
    $assert($search->run('unycycles')['results'][0]['id'] === $first, 'Known misspellings can be explicitly corrected');
    $fixtureSettings['rules'] = [$rule('UV', 'Velvet unicycles', 'replace')];
    $assert($search->run('UV')['results'][0]['id'] === $first, 'Two-letter abbreviations expand into longer phrases');
    $basic = (new SearchCandidates())->basic(['UV'], ['socs_fixture'], 'en_US', SearchRules::groups(['UV']));
    $assert(array_column($basic['rows'], 'post_id') == [$first], 'Emergency title search also applies phrase rules');
    $fixtureSettings['rules'] = [$rule('UV', 'Velvet', 'replace'), $rule('UV show', 'narwhals', 'replace')];
    $assert($search->run('UV show')['results'][0]['id'] === $second, 'Longer overlapping phrases take precedence');
    $fixtureSettings['rules'] = [$rule('UV', 'Velvet', 'replace'), $rule('Velvet', 'UV', 'replace')];
    $assert(SearchRules::groups(['UV']) === [[['Velvet']]], 'Replacement rules cannot chain or loop');
    $fixtureSettings['rules'] = [$rule('red blue', 'narwhals', 'replace')];
    $assert($search->run('red-blue')['results'][0]['id'] === $second, 'Phrase rules ignore punctuation between words');
    $fixtureSettings['rules'] = [$rule('ACRONYM', 'Velvet'), $rule('OTHER', 'unicycles')];
    $assert($search->run('ACRONYM OTHER')['results'][0]['id'] === $first, 'Multiple rules combine without losing surrounding requirements');
    $fixtureSettings['rules'] = [$rule('ACRONYM', 'Velvet'), $rule('OTHER', 'lanterns')];
    $lookupCount = 0;
    $countLookups = static function ($sql) use (&$lookupCount) { if (str_starts_with($sql, 'SELECT d.*')) { $lookupCount++; } return $sql; };
    add_filter('query', $countLookups);
    try { $search->run('ACRONYM OTHER'); } finally { remove_filter('query', $countLookups); }
    $assert($lookupCount === 1, 'Multiple phrase rules share one indexed lookup');
    $denyRule = static fn($allowed, $post) => $post->ID === $first ? false : $allowed;
    add_filter('socs_can_view_post', $denyRule, 10, 2);
    try { $assert($search->run('ACRONYM OTHER')['total'] === 0, 'Synonym matches still obey access restrictions'); }
    finally { remove_filter('socs_can_view_post', $denyRule, 10); }
    $sanitizedRules = SearchRules::sanitize([$rule('<b>UV</b>', 'Velvet'), $rule('uv', 'Other'), $rule('', ''), $rule('Blank', ''), $rule('Bad', ['not text'])]);
    $assert($sanitizedRules === [$rule('UV', 'Velvet')], 'Rule saving strips markup and rejects duplicates or incomplete rows');
    $fixtureSettings['rules'] = [];
    $fixtureSettings['native_search'] = true;
    $native = static function (array $args) {
        $original = $GLOBALS['wp_the_query'];
        $query = new WP_Query();
        $GLOBALS['wp_the_query'] = $query;
        try {
            $query->query(array_merge(['s' => 'acf', 'posts_per_page' => 1], $args));
            return $query;
        } finally {
            $GLOBALS['wp_the_query'] = $original;
        }
    };
    $q = $native(['s' => 'Velvet oxygen']);
    $assert(array_column($q->posts, 'ID') === [$first], 'Normal WordPress search finds Oxygen-only text');
    $assert($q->get('s') === 'Velvet oxygen' && $q->is_search(), 'Normal search keeps its term and template context');
    $q1 = $native(['paged' => 1]); $q2 = $native(['paged' => 2]);
    $assert((int) $q1->found_posts === 3 && (int) $q1->max_num_pages === 3 && $q1->posts[0]->ID !== $q2->posts[0]->ID, 'Normal search preserves result totals and pagination');
    $assert(!$native(['s' => 'Velvet oxygen', 'post__not_in' => [$first]])->posts, 'Normal search preserves explicit exclusions');
    $assert(!$native(['s' => 'Velvet oxygen', 'post_type' => 'post'])->posts, 'Normal search respects requested post types');
    $assert(!$native(['s' => 'nonexistentzzz'])->posts, 'Normal search no-match does not return all posts');
    $secondary = new WP_Query(['s' => 'Velvet oxygen', 'post_type' => 'socs_fixture']);
    $assert(!$secondary->posts, 'Unrelated secondary WordPress queries are not replaced');
    $fixtureSettings['native_search'] = false;
    $assert(!$native(['s' => 'Velvet oxygen'])->posts, 'Normal search integration can be switched off');
    $fixtureSettings['native_search'] = true;
    $originalLanguage = $GLOBALS['TRP_LANGUAGE'] ?? null;
    $fixtureSettings['translations'] = true;
    $GLOBALS['TRP_LANGUAGE'] = 'fr_FR';
    $dictionaryReads = 0;
    $watchDictionary = static function ($sql) use (&$dictionaryReads) {
        if (stripos($sql, 'SELECT') !== false && stripos($sql, 'trp_dictionary') !== false) { $dictionaryReads++; }
        return $sql;
    };
    try {
        foreach ([$first, $second] as $id) {
            Storage::save($id, 'fr_FR', ['title' => 'Titre français', 'content' => '', 'acf' => '', 'oxygen' => 'J’ai commencé à faciliter Access Consciousness.'], 1, 'test');
        }
        add_filter('query', $watchDictionary);
        $fq1 = $native(['s' => 'faciliter Access Consciousness', 'paged' => 1]);
        $fq2 = $native(['s' => 'faciliter Access Consciousness', 'paged' => 2]);
        $assert((int) $fq1->found_posts === 2 && in_array($fq1->posts[0]->ID, [$first, $second], true), 'French WordPress search uses the translated index');
        $assert($fq1->get('s') === 'faciliter Access Consciousness', 'TranslatePress cannot clear the indexed search phrase');
        $assert($fq1->posts[0]->ID !== $fq2->posts[0]->ID, 'French WordPress search keeps pagination');
        $assert($dictionaryReads === 0, 'French search does not run a second TranslatePress dictionary search');
        $tpSearch = TRP_Translate_Press::get_trp_instance()->get_component('search');
        $assert(has_action('pre_get_posts', [$tpSearch, 'trp_search_filter']) !== false, 'TranslatePress search hook is restored for other queries');
        $assert(!$search->run('faciliter Access Consciousness', 'fr_FR')['language_fallback'], 'Current-language matches do not trigger cross-language work');
        $GLOBALS['TRP_LANGUAGE'] = 'en_US';
        $cross = $search->run('faciliter Access Consciousness', 'en_US');
        $assert($cross['total'] === 2 && $cross['language_fallback'], 'English search falls back to saved French content' . ($cross['total'] === 2 ? '' : ': ' . wp_json_encode($cross)));
        $assert($cross['results'][0]['language'] === 'fr_FR' && str_contains($cross['results'][0]['url'], '/fr/'), 'Fallback results carry the matching language and translated URL');
        $assert($search->run('faciliter Access Consciousness', 'en_US', 1, 10, [], false, false)['total'] === 0, 'Cross-language lookup can be disabled for baseline measurements');
        Storage::save($first, 'de_DE', ['title' => 'Other language', 'content' => 'faciliter Access Consciousness', 'acf' => '', 'oxygen' => ''], 1, 'test');
        $cross = $search->run('faciliter Access Consciousness', 'en_US');
        $assert($cross['total'] === 2 && count(array_unique(array_column($cross['results'], 'id'))) === 2, 'Multiple matching languages return each post only once');
        $cp1 = $search->run('faciliter Access Consciousness', 'en_US', 1, 1);
        $cp2 = $search->run('faciliter Access Consciousness', 'en_US', 2, 1);
        $assert($cp1['pages'] === 2 && $cp1['results'][0]['id'] !== $cp2['results'][0]['id'], 'Fallback pagination is stable after deduplication');
        Storage::save($third, 'fr_FR', ['title' => 'CJK fixture', 'content' => '京都', 'acf' => '', 'oxygen' => ''], 1, 'test');
        $assert($search->run('京都', 'en_US')['results'][0]['id'] === $third, 'CJK terms can use the cross-language compact lookup');
        $put($first, SO\CustomSearch\Exclusions::META, '1');
        try {
            $assert(!in_array($first, array_column($search->run('faciliter Access Consciousness', 'en_US')['results'], 'id'), true), 'Fallback rejects excluded posts even with stale language documents');
        } finally {
            $wpdb->delete($wpdb->postmeta, ['post_id' => $first, 'meta_key' => SO\CustomSearch\Exclusions::META]);
            wp_cache_delete($first, 'post_meta');
        }
        $denyCross = static fn($allowed, $post) => $post->ID === $second ? false : $allowed;
        add_filter('socs_can_view_post', $denyCross, 10, 2);
        try { $assert($search->run('faciliter Access Consciousness', 'en_US')['total'] === 1, 'Fallback cannot expose restricted posts'); }
        finally { remove_filter('socs_can_view_post', $denyCross, 10); }
        $lookupCount = 0;
        $watchIndex = static function ($sql) use (&$lookupCount) {
            if (str_contains($sql, 'SELECT d.*')) { $lookupCount++; }
            return $sql;
        };
        add_filter('query', $watchIndex);
        try {
            $miss = $search->run('nothingmatcheszzxyz', 'en_US');
            $assert($miss['total'] === 0 && $lookupCount <= 4, 'Complete miss uses at most four index lookups across all languages');
        } finally { remove_filter('query', $watchIndex); }
        $assert($dictionaryReads === 0, 'Cross-language search does not scan TranslatePress dictionaries');
        $crossNative = $native(['s' => 'faciliter Access Consciousness']);
        $assert((int) $crossNative->found_posts === 2 && $crossNative->get('_socs_fallback_matches'), 'Existing WordPress forms use the language fallback');
        $fixtureSettings['rules'] = [$rule('FC', 'faciliter Access Consciousness', 'replace')];
        $ruleNative = $native(['s' => 'FC']);
        $assert((int) $ruleNative->found_posts === 2 && $ruleNative->get('s') === 'FC', 'Phrase rules work across languages while preserving the visitor query');
        if (function_exists('wpgb_get_unfiltered_query_vars')) {
            $assert(count(WP_Grid_Builder\Includes\Helpers::get_post_ids(wpgb_get_unfiltered_query_vars(), -1)) === 2, 'Grid Builder clones apply the same cross-language phrase rules');
        }
        $fixtureSettings['rules'] = [];
        $crossNative = $native(['s' => 'faciliter Access Consciousness']);
        if (function_exists('wpgb_get_unfiltered_query_vars')) {
            $gridVars = wpgb_get_unfiltered_query_vars();
            $assert(($gridVars['_socs_grid_search'] ?? '') === '1' && count($gridVars['post__in'] ?? []) === 2, 'Grid Builder captures indexed matches before calculating facets');
            $gridIds = WP_Grid_Builder\Includes\Helpers::get_post_ids($gridVars, -1);
            $assert(count($gridIds) === 2 && !array_diff($gridIds, [$first, $second]), 'Grid Builder facet counts see cross-language matches');
            $filteredVars = array_merge($gridVars, ['post__in' => [$second], 'posts_per_page' => 10]);
            $gridFiltered = new WP_Query($filteredVars);
            $assert(array_column($gridFiltered->posts, 'ID') === [$second], 'Grid Builder selected facet constraints are preserved');
            $assert(!(new WP_Query(array_merge($gridVars, ['post__in' => [0]])))->posts, 'An empty facet intersection cannot broaden results');
            $assert(!(new WP_Query(array_merge($gridVars, ['post_type' => 'post'])))->posts, 'Grid Builder cannot include deselected post types');
            $g1 = new WP_Query(array_merge($gridVars, ['posts_per_page' => 1, 'paged' => 1]));
            $g2 = new WP_Query(array_merge($gridVars, ['posts_per_page' => 1, 'paged' => 2]));
            $assert($g1->found_posts == 2 && $g2->found_posts == 2 && $g1->posts[0]->ID !== $g2->posts[0]->ID, 'Grid Builder clones retain pagination and totals');
            add_filter('socs_can_view_post', $denyCross, 10, 2);
            try {
                $assert(!(new WP_Query($filteredVars))->posts, 'Cloned facet queries recheck access instead of trusting supplied IDs');
            } finally { remove_filter('socs_can_view_post', $denyCross, 10); }
            $GLOBALS['TRP_LANGUAGE'] = 'fr_FR';
            try {
                $clone = new WP_Query($gridVars);
                $assert($clone->get('_socs_search_language') === 'en_US' && $clone->get('_socs_fallback_matches'), 'Facet refresh keeps the originating search language');
            } finally { $GLOBALS['TRP_LANGUAGE'] = 'en_US'; }
            $savedGridQuery = $GLOBALS['wp_query']; $savedGridPost = $GLOBALS['post'] ?? null;
            try {
                $GLOBALS['wp_query'] = $gridFiltered;
                $gridFiltered->the_post();
                $match = $gridFiltered->get('_socs_fallback_matches')[$second];
                $assert(str_contains(get_the_title(), '[' . (new TranslatePress())->label($match['language']) . ']'), 'AJAX result loops retain translated titles');
                $assert(get_permalink() === (new TranslatePress())->url($second, $match['language']), 'AJAX result loops retain translated links');
            } finally { $GLOBALS['wp_query'] = $savedGridQuery; $GLOBALS['post'] = $savedGridPost; }
            $fixtureSettings['native_search'] = false;
            try { $assert(!(new WP_Query($gridVars))->posts, 'Disabling native search also disables the Grid Builder bridge'); }
            finally { $fixtureSettings['native_search'] = true; }
            $assert(!(new WP_Query(['s' => 'faciliter Access Consciousness', 'post_type' => 'socs_fixture']))->posts, 'Unmarked secondary searches remain untouched with Grid Builder active');
            $gridFiltered->query(array_merge($gridVars, ['s' => 'nothingmatcheszzxyz']));
            $assert(!$gridFiltered->posts, 'Reusing a query object recalculates matches');
        }
        $savedQuery = $GLOBALS['wp_query']; $savedMain = $GLOBALS['wp_the_query']; $savedPost = $GLOBALS['post'] ?? null;
        try {
            $GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = $crossNative;
            $outside = get_the_title($crossNative->posts[0]->ID);
            $crossNative->the_post();
            $matched = $crossNative->get('_socs_fallback_matches')[$crossNative->post->ID];
            $assert(str_contains(get_the_title(), '[' . (new TranslatePress())->label($matched['language']) . ']'), 'Native result title labels its matching language');
            $assert(get_permalink() === (new TranslatePress())->url($crossNative->post->ID, $matched['language']), 'Native result permalink targets the matching translation');
            $assert(!str_contains($outside, '[' . (new TranslatePress())->label($matched['language']) . ']'), 'Language labels do not affect titles outside the main result loop');
        } finally {
            $GLOBALS['wp_query'] = $savedQuery; $GLOBALS['wp_the_query'] = $savedMain; $GLOBALS['post'] = $savedPost;
        }
    } finally {
        remove_filter('query', $watchDictionary);
        $GLOBALS['TRP_LANGUAGE'] = $originalLanguage;
        $fixtureSettings['translations'] = false;
    }
    $originalUser = get_current_user_id();
    try {
        wp_set_current_user(0);
        $assert(is_wp_error(SO\CustomSearch\Exclusions::update($second, true)), 'Anonymous users cannot change exclusions');
        $request = new WP_REST_Request('GET', '/socs/v1/exclusions');
        $assert(rest_do_request($request)->get_status() === 401, 'Exclusion listing is administrator-only');
        $request = new WP_REST_Request('POST', '/socs/v1/exclusions/' . $second);
        $request->set_param('excluded', true);
        $assert(rest_do_request($request)->get_status() === 401, 'Exclusion updates require authentication');
        $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        wp_set_current_user((int) $admins[0]);
        $assert(rest_do_request($request)->get_status() === 200, 'Administrator can exclude a post through the dashboard endpoint');
        $assert(SO\CustomSearch\Exclusions::contains($second), 'Dashboard exclusion is stored on the post');
        $assert($search->run('narwhals')['total'] === 0, 'Excluded posts disappear from search immediately');
        $assert(!$native(['s' => 'narwhals'])->posts, 'Excluded posts disappear from normal WordPress search');
        $assert((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Storage::table() . ' WHERE post_id=%d', $second)) === 0, 'Exclusion removes every language document');
        $indexer->index($second, 'test');
        $assert($search->run('narwhals')['total'] === 0, 'Indexing cannot reintroduce an excluded post');
        $request = new WP_REST_Request('POST', '/socs/v1/exclusions/' . $second);
        $request->set_param('excluded', false);
        $assert(rest_do_request($request)->get_status() === 200 && !SO\CustomSearch\Exclusions::contains($second), 'Dashboard can remove the shared exclusion');
        $assert((bool) $wpdb->get_var($wpdb->prepare('SELECT post_id FROM ' . Storage::table('queue') . ' WHERE post_id=%d', $second)), 'Reincluded posts are queued without a full rebuild');
        $indexer->index($second, 'test');
        $assert($search->run('narwhals')['total'] === 1, 'Reincluded post becomes searchable after indexing');
        // Even a stale document must not bypass the post-level flag.
        $put($second, SO\CustomSearch\Exclusions::META, '1');
        $assert($search->run('narwhals')['total'] === 0, 'Read-time visibility rejects stale excluded documents');
        SO\CustomSearch\Exclusions::update($second, false);
        $request->set_param('excluded', 'not-a-boolean');
        $assert(rest_do_request($request)->get_status() === 400, 'Exclusion endpoint rejects invalid flag values');
    } finally { wp_set_current_user($originalUser); }
    $deny = static fn($allowed, $post) => $post->ID === $second ? false : $allowed;
    add_filter('socs_can_view_post', $deny, 10, 2);
    $assert($search->run('narwhals')['total'] === 0, 'Access checks filter protected content before results and totals');
    remove_filter('socs_can_view_post', $deny, 10);
    $wpdb->update($wpdb->posts, ['post_status' => 'draft'], ['ID' => $first]);
    clean_post_cache($first);
    $assert($search->run('unicycles')['total'] === 0, 'Unpublished posts disappear before the next index batch');
    $indexer->index($first, 'test');
    $assert((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Storage::table() . ' WHERE post_id=%d', $first)) === 0, 'Incremental indexing removes unpublished documents');
    $fixtureSettings['acf_fields'] = [];
    $assert($search->run('narwhals')['total'] === 1, 'Changed source settings keep the existing snapshot searchable until publication');
    $fixtureSettings['translations'] = true;
    $lookup = static function ($dictionary, $sql, $strings, $language) {
        if ($language === 'fr_FR' && in_array('Velvet unicycles', $strings, true)) {
            $dictionary['Velvet unicycles'] = (object) ['original' => 'Velvet unicycles', 'translated' => 'Monocycles de velours', 'status' => 2];
        }
        return $dictionary;
    };
    add_filter('trp_get_existing_translations', $lookup, 10, 4);
    $translated = (new TranslatePress())->translate(['title' => ['Velvet unicycles'], 'content' => ['Untranslated sentinel'], 'acf' => [], 'oxygen' => []], 'fr_FR');
    $assert($translated['sources']['title'] === 'Monocycles de velours', 'TranslatePress lookup feeds the translated title');
    $assert($translated['sources']['content'] === 'Untranslated sentinel', 'Untranslated content retains the source language');
    remove_filter('trp_get_existing_translations', $lookup, 10);
    $assert(!isset(Settings::types()['ct_template']) && !isset(Settings::types()['oxy_user_library']), 'Template types are unavailable in settings');
    $request = new WP_REST_Request('GET', '/socs/v1/search');
    $request->set_param('q', 'test');
    wp_set_current_user(0);
    $assert(rest_do_request($request)->get_status() === 401, 'Prototype search is closed to anonymous visitors');
    $request = new WP_REST_Request('POST', '/socs/v1/rebuild');
    $assert(rest_do_request($request)->get_status() === 401, 'Rebuilding requires administrator permission');
    $pending = static fn() => true;
    $running = static fn() => ['running' => true];
    try {
        add_filter('pre_option_socs_rebuild_requested', $pending);
        $request = new WP_REST_Request('GET');
        $request->set_param('q', 'narwhals');
        $response = (new SO\CustomSearch\Rest())->search($request);
        $assert($response instanceof WP_REST_Response && $response->get_data()['total'] === 1, 'REST searches the existing index while a rebuild is pending');
        remove_filter('pre_option_socs_rebuild_requested', $pending);
        add_filter('pre_option_socs_build', $running);
        $response = (new SO\CustomSearch\Rest())->search($request);
        $assert($response instanceof WP_REST_Response && $response->get_data()['total'] === 1, 'REST searches the existing index during an active rebuild');
        $assert(count($native(['s' => 'narwhals'])->posts) === 1, 'Normal WordPress search remains available during a rebuild');
    } finally {
        remove_filter('pre_option_socs_rebuild_requested', $pending);
        remove_filter('pre_option_socs_build', $running);
    }
    WP_CLI::success($checks . ' integration checks passed.');
} finally {
    remove_filter('pre_option_socs_settings', $filter);
    foreach ($ids as $id) {
        Storage::delete($id);
        $wpdb->delete(Storage::table('queue'), ['post_id' => $id]);
        $wpdb->delete($wpdb->postmeta, ['post_id' => $id]);
        $wpdb->delete($wpdb->posts, ['ID' => $id]);
        clean_post_cache($id);
    }
    unregister_post_type('socs_fixture');
}
