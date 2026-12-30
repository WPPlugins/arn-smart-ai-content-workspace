<?php
/**
 * ARN Free AI 1.1.0: takes over the data of ARN Free AI 1.0.
 *
 * 1.1.0 renamed every global name from arn_free_ai to arnsmart_free_ai (WordPress.org reads "arn" as a three-letter
 * prefix). The settings, the encryption key of the saved API keys, the network connection and the three tables are
 * copied once from their 1.0 names; the 1.0 data stays untouched, because an earlier ARN Free plugin on the same site
 * still runs its own 1.0 copy and reads it. The encryption itself did not change, so the copied keys open as before.
 * The 1.0 names below are only read; the uninstall routine removes them with the 1.1.0 data.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARNSmart_Free_AI_Legacy { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	/** Site option: "options" once the options are copied, "done" once the tables are copied too. */
	const DONE_OPTION = 'arnsmart_free_ai_legacy';

	/** Network option: "done" once the network connection is copied. */
	const NETWORK_DONE_OPTION = 'arnsmart_free_ai_legacy';

	/** The 1.0 names. */
	const SETTINGS_OPTION       = 'arn_free_ai_settings';
	const VAULT_KEY_OPTION      = 'arn_free_ai_vault_key';
	const NETWORK_OPTION        = 'arn_free_ai_network';
	const NETWORK_VAULT_OPTION  = 'arn_free_ai_network_vault_key';
	const USAGE_TABLE           = 'arn_free_ai_usage';
	const ABILITY_LOG_TABLE     = 'arn_free_ai_ability_log';
	const CHANGES_TABLE         = 'arn_free_ai_changes';
	const SCHEMA_OPTION         = 'arn_free_ai_schema';
	const ABILITY_SCHEMA_OPTION = 'arn_free_ai_ability_schema';
	const CLEANUP_HOOK          = 'arn_free_ai_ability_cleanup';
	const CONSTANT_PREFIX       = 'ARN_FREE_AI_';

	/**
	 * Copies what is still missing under the 1.1.0 names. The site's settings are copied on any request (a visitor
	 * request reads one autoloaded option once they are); the tables and the network connection only where the 1.1.0
	 * tables may be created: admin screens (not AJAX), cron and WP-CLI.
	 */
	public static function adopt() {
		$state = get_option( self::DONE_OPTION );
		if ( 'done' !== $state && 'options' !== $state ) {
			self::adopt_options();
			update_option( self::DONE_OPTION, 'options', true );
			$state = 'options';
		}

		if ( ! wp_doing_cron() && ! ( is_admin() && ! wp_doing_ajax() ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( is_multisite() && 'done' !== get_network_option( null, self::NETWORK_DONE_OPTION ) ) {
			self::adopt_network();
		}
		if ( 'done' !== $state && self::adopt_tables() ) {
			update_option( self::DONE_OPTION, 'done', true );
		}
	}

	/**
	 * Whether an earlier ARN Free plugin still runs its own ARN Free AI 1.0 and so needs the 1.0 data.
	 *
	 * @return bool
	 */
	public static function in_use() {
		return class_exists( 'ARN_Free_AI', false ) || function_exists( 'arn_free_ai_register' );
	}

	/**
	 * Deletes the site's 1.0 data (1.1.4): settings with their saved keys, the encryption key, the tables and their
	 * markers. The record that they were copied stays, so nothing is copied again.
	 */
	public static function delete_site() {
		global $wpdb;

		foreach ( array( self::SETTINGS_OPTION, self::VAULT_KEY_OPTION, self::SCHEMA_OPTION, self::ABILITY_SCHEMA_OPTION ) as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		foreach ( array( self::USAGE_TABLE, self::ABILITY_LOG_TABLE, self::CHANGES_TABLE ) as $name ) {
			$table = $wpdb->prefix . $name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Administrator-confirmed removal of the module's own 1.0 table.
			$wpdb->query( "DROP TABLE IF EXISTS $table" );
		}
	}

	/**
	 * Deletes the network's 1.0 connection and its encryption key (1.1.4), kept on the main site.
	 */
	public static function delete_network() {
		delete_network_option( null, self::NETWORK_OPTION );
		switch_to_blog( get_main_site_id() );
		delete_option( self::NETWORK_VAULT_OPTION );
		restore_current_blog();
	}

	/**
	 * Deletes one provider's saved key from the 1.0 settings of the site or the network (1.1.4).
	 *
	 * @param string $provider Provider id.
	 * @param string $scope    site or network.
	 */
	public static function delete_key( $provider, $scope ) {
		if ( 'network' === $scope ) {
			$network = get_network_option( null, self::NETWORK_OPTION, null );
			if ( isset( $network['config']['providers'][ $provider ]['secret'] ) ) {
				unset( $network['config']['providers'][ $provider ]['secret'] );
				update_network_option( null, self::NETWORK_OPTION, $network );
			}

			return;
		}

		$settings = get_option( self::SETTINGS_OPTION, null );
		if ( isset( $settings['providers'][ $provider ]['secret'] ) ) {
			unset( $settings['providers'][ $provider ]['secret'] );
			update_option( self::SETTINGS_OPTION, $settings, false );
		}
	}

	/**
	 * The site's settings and their encryption key, together: settings without their key would hold unreadable keys.
	 * Nothing is copied when the site already has 1.1.0 settings, or a 1.1.0 key that differs from the 1.0 key.
	 */
	private static function adopt_options() {
		$settings = get_option( self::SETTINGS_OPTION, null );
		if ( ! is_array( $settings ) || false !== get_option( ARNSmart_Free_AI::OPTION, false ) ) {
			return;
		}

		$old_key = get_option( self::VAULT_KEY_OPTION, null );
		$new_key = get_option( ARNSmart_Free_AI_Vault::KEY_OPTION, null );
		if ( null !== $new_key && $new_key !== $old_key ) {
			return;
		}
		if ( null !== $old_key && null === $new_key ) {
			add_option( ARNSmart_Free_AI_Vault::KEY_OPTION, $old_key, '', false );
		}
		add_option( ARNSmart_Free_AI::OPTION, $settings, '', false );
	}

	/**
	 * The network connection and its encryption key, kept on the main site like the 1.1.0 key.
	 */
	private static function adopt_network() {
		$network = get_network_option( null, self::NETWORK_OPTION, null );
		if ( is_array( $network ) && false === get_network_option( null, ARNSmart_Free_AI::NETWORK_OPTION, false ) ) {
			$main = get_main_site_id();
			switch_to_blog( $main );
			$old_key = get_option( self::NETWORK_VAULT_OPTION, null );
			$new_key = get_option( ARNSmart_Free_AI_Vault::NETWORK_KEY_OPTION, null );
			$usable  = null === $new_key || $new_key === $old_key;
			if ( $usable && null !== $old_key && null === $new_key ) {
				add_option( ARNSmart_Free_AI_Vault::NETWORK_KEY_OPTION, $old_key, '', false );
			}
			restore_current_blog();
			if ( $usable ) {
				add_network_option( null, ARNSmart_Free_AI::NETWORK_OPTION, $network );
			}
		}
		update_network_option( null, self::NETWORK_DONE_OPTION, 'done' );
	}

	/**
	 * Usage history, the AI agent log and the pending changes: the rows of a 1.0 table go into the empty 1.1.0 table of
	 * the same structure (1.1.0 changed only the names).
	 *
	 * @return bool Whether every table is done (false: a 1.1.0 table could not be created yet; tried again later).
	 */
	private static function adopt_tables() {
		global $wpdb;

		$pairs = array(
			self::USAGE_TABLE       => array( 'ARNSmart_Free_AI_Usage', 'table' ),
			self::ABILITY_LOG_TABLE => array( 'ARNSmart_Free_AI_Ability_Log', 'table' ),
			self::CHANGES_TABLE     => array( 'ARNSmart_Free_AI_Changes', 'table' ),
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time copy between the module's own tables; their names are the site prefix and constants, and %i needs WordPress 6.2 (1.1.1).
		$found = array();
		foreach ( $pairs as $old => $new ) {
			$old = $wpdb->prefix . $old;
			if ( $old === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
				$found[ $old ] = $new;
			}
		}
		// Without 1.0 tables nothing is created here: the 1.1.0 tables come on first use, as before.
		if ( ! $found ) {
			return true;
		}
		if ( ! ARNSmart_Free_AI_Usage::install() || ! ARNSmart_Free_AI_Ability_Log::install() ) {
			return false;
		}

		foreach ( $found as $old => $new ) {
			$new = call_user_func( $new );
			if ( null === $wpdb->get_var( "SELECT 1 FROM $new LIMIT 1" ) ) {
				$wpdb->query( "INSERT INTO $new SELECT * FROM $old" );
			}
		}
		// phpcs:enable

		return true;
	}
}
