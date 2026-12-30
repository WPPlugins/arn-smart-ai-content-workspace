<?php
defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Removes this site's data when its settings ask for it.
 *
 * @return bool Whether the data of this site was removed.
 */
function arnsmtaicw_remove_site_data(): bool {
    $settings = get_option('arnsmtaicw_settings', []);
    if (!is_array($settings) || empty($settings['purge'])) {
        return false;
    }

    register_post_type('arnsmtaicw_work', ['public' => false]);
    do {
        $ids = get_posts([
            'post_type' => 'arnsmtaicw_work',
            'post_status' => ['private', 'draft', 'publish', 'pending', 'future', 'trash', 'auto-draft'],
            'numberposts' => 100,
            'fields' => 'ids',
        ]);
        $deleted = 0;
        foreach ($ids as $id) {
            if (wp_delete_post((int) $id, true)) {
                $deleted++;
            }
        }
    } while (count($ids) === 100 && $deleted > 0);

    delete_option('arnsmtaicw_settings');

    // WordPress drafts are user content and are deliberately retained.
    global $wpdb;
    foreach (['arnsmtaicw_lock_', '_transient_arnsmtaicw_', '_transient_timeout_arnsmtaicw_'] as $prefix) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Uninstall cleanup of per-workspace locks and per-user transients by prefix; no WordPress API exists for this.
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like($prefix) . '%'));
    }
    wp_cache_delete('alloptions', 'options');

    return true;
}

function arnsmtaicw_uninstall(): void {
    $purged = [];
    if (!is_multisite()) {
        if (arnsmtaicw_remove_site_data()) {
            $purged[] = get_current_blog_id();
        }
    } else {
        $offset = 0;
        do {
            $ids = get_sites([
                'fields' => 'ids',
                'number' => 100,
                'offset' => $offset,
                'orderby' => 'id',
                'order' => 'ASC',
            ]);
            foreach ($ids as $id) {
                switch_to_blog((int) $id);
                if (arnsmtaicw_remove_site_data()) {
                    $purged[] = (int) $id;
                }
                restore_current_blog();
            }
            $offset += count($ids);
        } while (count($ids) === 100);
    }

    // ARN Free AI keeps the AI connection shared by ARN Free plugins and removes it only when this plugin is
    // the last one bundling it, on the sites where this plugin's data was removed. It switches between those
    // sites itself, so it is called once, outside the loop above.
    if ($purged) {
        require_once __DIR__ . '/includes/arn-free-ai/uninstall.php';
        arnsmart_free_ai_uninstall(__DIR__, $purged);
    }
}

arnsmtaicw_uninstall();
