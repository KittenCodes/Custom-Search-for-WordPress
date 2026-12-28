<?php
namespace SO\CustomSearch;

/** Eligibility for indexing and access to results are checked separately. */
final class Access
{
    public static function indexable(\WP_Post $post): bool
    {
        return $post->post_status === 'publish' && $post->post_password === ''
            && isset(Settings::types()[$post->post_type])
            && in_array($post->post_type, Settings::get()['post_types'], true)
            && !Exclusions::contains($post->ID);
    }

    public static function visible(\WP_Post $post, bool $titleMatches = false, bool &$titleOnly = false): bool
    {
        $titleOnly = false;
        if (!self::indexable($post)) {
            return false;
        }
        if (function_exists('wc_memberships_is_post_content_restricted') && wc_memberships_is_post_content_restricted($post->ID)) {
            if (!wc_memberships_user_can(get_current_user_id(), 'view', ['post' => $post->ID])) {
                // A restricted page may still match its title when Memberships hides content only.
                if ($post->post_type !== 'page' || !$titleMatches
                    || get_option('wc_memberships_restriction_mode', 'hide_content') !== 'hide_content') {
                    return false;
                }
                $titleOnly = true;
            }
        }
        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post->ID);
            if (!$product || in_array($product->get_catalog_visibility(), ['hidden', 'catalog'], true)) {
                return false;
            }
            // Public products do not require a membership permission check.
            if (function_exists('wc_memberships_user_can')
                && (!function_exists('wc_memberships_is_product_viewing_restricted')
                    || wc_memberships_is_product_viewing_restricted($post->ID))
                && !wc_memberships_user_can(get_current_user_id(), 'view', ['product' => $post->ID])) {
                return false;
            }
        }
        if (function_exists('wp_fusion')) {
            $fusion = wp_fusion();
            if (isset($fusion->access) && is_callable([$fusion->access, 'user_can_access']) && !$fusion->access->user_can_access($post->ID)) {
                return false;
            }
        }
        return (bool) apply_filters('socs_can_view_post', true, $post, get_current_user_id());
    }
}
