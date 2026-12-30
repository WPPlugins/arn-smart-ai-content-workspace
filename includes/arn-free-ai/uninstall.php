<?php
/**
 * ARN Free AI clean-up when a plugin that bundles it is deleted.
 *
 * The plugin's own uninstall.php requires this file and calls
 * arnsmart_free_ai_uninstall( __DIR__ ), or arnsmart_free_ai_uninstall( __DIR__, $site_ids )
 * with the sites where its "delete data" setting is on. Shared settings, usage and
 * the AI agent log are removed only when no other installed plugin still bundles ARN Free AI. On a
 * multisite installation the network sharing data of 1.0.8 (each network's option and
 * the network key in the options table of its main site) goes when every site is cleaned. The data of ARN Free AI 1.0
 * (the arn_free_ai names, see class-arn-free-ai-legacy.php) goes with it: no plugin bundling the module is left.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

// Another active ARN Free plugin, or one deleted in the same request, has already loaded the class from its own copy.
if ( ! class_exists( 'ARNSmart_Free_AI_Legacy', false ) ) {
	require_once __DIR__ . '/class-arn-free-ai-legacy.php';
}

if ( ! function_exists( 'arnsmart_free_ai_uninstall' ) ) {
	/**
	 * Removes the shared data when the plugin being deleted is the last one using it.
	 *
	 * @param string     $plugin_dir Folder of the plugin being deleted.
	 * @param array|null $site_ids   Sites to clean (the ones where the plugin's "delete data" setting is on); null cleans every site.
	 * @return bool Whether shared data was removed.
	 */
	function arnsmart_free_ai_uninstall( $plugin_dir, $site_ids = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin's uninstall.php calls this one function.
		global $wpdb;

		// Real paths, so that a plugin folder reached through a symbolic link is still recognised as itself.
		$own = realpath( (string) $plugin_dir );
		$own = trailingslashit( wp_normalize_path( false !== $own ? $own : (string) $plugin_dir ) );
		foreach ( (array) glob( WP_PLUGIN_DIR . '/*/includes/arn-free-ai/loader.php' ) as $loader ) {
			$real = realpath( (string) $loader );
			if ( 0 !== strpos( wp_normalize_path( false !== $real ? $real : (string) $loader ), $own ) ) {
				return false;
			}
		}

		$all = is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( get_current_blog_id() );

		$sites = null === $site_ids ? $all : array_intersect( array_map( 'intval', $all ), array_map( 'intval', (array) $site_ids ) );
		if ( ! $sites ) {
			return false;
		}

		foreach ( $sites as $site_id ) {
			if ( is_multisite() ) {
				switch_to_blog( (int) $site_id );
			}

			delete_option( 'arnsmart_free_ai_settings' );
			delete_option( 'arnsmart_free_ai_schema' );
			delete_option( 'arnsmart_free_ai_vault_key' );
			$table = $wpdb->prefix . 'arnsmart_free_ai_usage';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Removes the module's own table when its last plugin is deleted.
			$wpdb->query( "DROP TABLE IF EXISTS $table" );

			// The AI agent log and pending changes of the abilities bridge, their schema marker and cleanup event.
			delete_option( 'arnsmart_free_ai_ability_schema' );
			wp_clear_scheduled_hook( 'arnsmart_free_ai_ability_cleanup' );
			foreach ( array( 'arnsmart_free_ai_ability_log', 'arnsmart_free_ai_changes' ) as $name ) {
				$table = $wpdb->prefix . $name;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Removes the module's own table when its last plugin is deleted.
				$wpdb->query( "DROP TABLE IF EXISTS $table" );
			}

			// ARN Free AI 1.0 data, which 1.1.0 copied and left in place for earlier plugins.
			delete_option( ARNSmart_Free_AI_Legacy::DONE_OPTION );
			delete_option( ARNSmart_Free_AI_Legacy::SETTINGS_OPTION );
			delete_option( ARNSmart_Free_AI_Legacy::VAULT_KEY_OPTION );
			delete_option( ARNSmart_Free_AI_Legacy::SCHEMA_OPTION );
			delete_option( ARNSmart_Free_AI_Legacy::ABILITY_SCHEMA_OPTION );
			wp_clear_scheduled_hook( ARNSmart_Free_AI_Legacy::CLEANUP_HOOK );
			foreach ( array( ARNSmart_Free_AI_Legacy::USAGE_TABLE, ARNSmart_Free_AI_Legacy::ABILITY_LOG_TABLE, ARNSmart_Free_AI_Legacy::CHANGES_TABLE ) as $name ) {
				$table = $wpdb->prefix . $name;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Removes the module's own 1.0 table when its last plugin is deleted.
				$wpdb->query( "DROP TABLE IF EXISTS $table" );
			}

			if ( is_multisite() ) {
				restore_current_blog();
			}
		}

		// Network sharing (1.0.8) belongs to every site of a network, so it goes only with the data of all sites.
		if ( is_multisite() && ! array_diff( array_map( 'intval', $all ), array_map( 'intval', $sites ) ) ) {
			$networks = get_networks(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $networks as $network_id ) {
				delete_network_option( (int) $network_id, 'arnsmart_free_ai_network' );
				delete_network_option( (int) $network_id, ARNSmart_Free_AI_Legacy::NETWORK_DONE_OPTION );
				delete_network_option( (int) $network_id, ARNSmart_Free_AI_Legacy::NETWORK_OPTION );
				// The network key is an option of the network's main site.
				switch_to_blog( get_main_site_id( (int) $network_id ) );
				delete_option( 'arnsmart_free_ai_network_vault_key' );
				delete_option( ARNSmart_Free_AI_Legacy::NETWORK_VAULT_OPTION );
				restore_current_blog();
			}
		}

		return true;
	}
}
