<?php defined('ABSPATH') || exit; ?>
<div class="socs-panel" id="socs-rules">
    <div class="socs-panel-title"><span class="socs-icon-tile"><?php self::icon('editor-spellcheck'); ?></span><div><h3>Global phrases &amp; synonyms</h3><p>Help visitors find familiar names, abbreviations and common misspellings.</p></div></div>
    <p class="socs-note" id="socs-rules-help">For example: <strong>FAQ → Frequently asked questions</strong> (also search for), or <strong>calender → calendar</strong> (replace with). Rules apply across languages and take effect when saved, without rebuilding the index.</p>
    <div id="socs-rule-rows" aria-describedby="socs-rules-help">
    <?php
    $ruleRows = $settings['rules'] ?: [['from' => '', 'to' => '', 'mode' => 'also']];
    $renderRule = static function ($number, $rule) { ?>
        <div class="socs-rule-row">
            <label>When someone searches for<input type="text" name="socs_settings[rules][<?php echo esc_attr($number); ?>][from]" value="<?php echo esc_attr($rule['from']); ?>" maxlength="120" placeholder="e.g. FAQ" autocomplete="off"></label>
            <label>Action<select name="socs_settings[rules][<?php echo esc_attr($number); ?>][mode]"><option value="also" <?php selected($rule['mode'], 'also'); ?>>Also search for</option><option value="replace" <?php selected($rule['mode'], 'replace'); ?>>Replace with</option></select></label>
            <label>Phrase<input type="text" name="socs_settings[rules][<?php echo esc_attr($number); ?>][to]" value="<?php echo esc_attr($rule['to']); ?>" maxlength="120" placeholder="e.g. Frequently asked questions" autocomplete="off"></label>
            <button type="button" class="button socs-remove-rule" aria-label="Remove phrase rule">Remove</button>
        </div>
    <?php };
    foreach ($ruleRows as $number => $rule) { $renderRule($number, $rule); }
    ?>
    </div>
    <template id="socs-rule-template"><?php $renderRule('__INDEX__', ['from' => '', 'to' => '', 'mode' => 'also']); ?></template>
    <button type="button" class="button" id="socs-add-rule">Add rule</button>
    <span id="socs-rule-count" role="status"></span>
    <details class="socs-rule-help"><summary>How rules match</summary><p>Rules match whole words or phrases, ignoring capitals and punctuation, including within longer searches. They work one way: add another rule for the reverse direction. The longest overlapping phrase wins. Replacements are not processed again, so rules cannot loop. Up to 100 rules, with 10 words / 120 characters per phrase. Wildcards and automatic spelling suggestions are not used.</p></details>
</div>
