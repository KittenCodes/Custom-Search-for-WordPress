<?php
namespace SO\CustomSearch\Extraction;

final class Oxygen
{
    private const EXCLUDED = ['ct_reusable', 'ct_inner_content', 'ct_code_block', 'ct_shortcode', 'ct_repeater', 'oxy_dynamic_list', 'ct_widget', 'ct_sidebar'];

    public function extract($json): array
    {
        if (is_string($json)) {
            $json = json_decode($json, true);
        }
        if (!is_array($json)) {
            return [];
        }
        $out = [];
        $this->walk($json, $out, 0);
        return array_values(array_unique($out));
    }

    private function walk(array $node, array &$out, int $depth): void
    {
        if ($depth > 100 || in_array($node['name'] ?? '', self::EXCLUDED, true)) {
            return;
        }
        $options = $node['options'] ?? [];
        // Conditions can depend on membership or a visitor's tags. Do not index that branch.
        if (!empty($options['globalConditions']) || !empty($options['original']['globalConditions'])
            || !empty($options['globalconditions']) || !empty($options['original']['globalconditions'])) {
            return;
        }
        $content = $options['ct_content'] ?? '';
        if (is_string($content) && Text::clean($content) !== '') {
            $out[] = $content;
        }
        foreach (($node['children'] ?? []) as $child) {
            if (is_array($child)) {
                $this->walk($child, $out, $depth + 1);
            }
        }
    }
}
