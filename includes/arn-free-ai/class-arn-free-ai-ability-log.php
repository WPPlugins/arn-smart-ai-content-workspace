<?php
/**
 * ARN Free AI ability log: one row per AI agent ability call, for the administrator's screen and the rate limits.
 *
 * A row holds who called which ability, how, with which result and which objects or pending change it reported. No
 * input, output, prompt, answer, object content, e-mail address, IP address or browser data is stored. Rows are kept
 * for 30 days; a single WP-Cron event, set up only when a row is written, removes older rows in batches. The user ID is
 * personal data: the log takes part in WordPress's personal data export and erasure.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARNSmart_Free_AI_Ability_Log { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const SCHEMA        = '1.0.0';
	const SCHEMA_OPTION = 'arnsmart_free_ai_ability_schema';
	const CLEANUP_HOOK  = 'arnsmart_free_ai_ability_cleanup';
	const KEEP_DAYS     = 30;
	const CLEANUP_BATCH = 1000;
	const PAGE          = 100;
	const RESULTS       = array( 'ok', 'denied', 'invalid', 'rate_limited', 'failed' );

	/**
	 * Rate limit counts of this request, by user ID (see counts()).
	 *
	 * @var array
	 */
	private static $counts = array();

	/**
	 * Log table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'arnsmart_free_ai_ability_log';
	}

	/**
	 * Whether the log can be written. Only the schema marker is read: the table is created on an administrator's wp-admin
	 * screen (install()), never during a REST, MCP or visitor request. Without the table no ability runs.
	 *
	 * @return bool
	 */
	public static function ready() {
		return self::SCHEMA === get_option( self::SCHEMA_OPTION );
	}

	/**
	 * Creates or updates the log table and the pending change table (ARNSmart_Free_AI_Changes) under a lock. Called only on
	 * wp-admin screens (not AJAX) while an administrator has AI agents turned on, and when the AI agent settings are saved.
	 *
	 * @return bool
	 */
	public static function install() {
		global $wpdb;

		if ( self::ready() ) {
			return true;
		}
		if ( ! is_admin() || wp_doing_ajax() ) {
			return false;
		}

		$lock = 'arnsmart_free_ai_ability_schema_' . get_current_blog_id();
		if ( ! ARNSmart_Free_AI::lock( $lock ) ) {
			return false;
		}

		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$table     = self::table();
			$collation = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				product varchar(32) NOT NULL,
				ability varchar(100) NOT NULL,
				mode varchar(8) NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				app_password char(36) NOT NULL DEFAULT '',
				transport varchar(8) NOT NULL,
				result varchar(16) NOT NULL,
				error_code varchar(64) NOT NULL DEFAULT '',
				objects varchar(255) NOT NULL DEFAULT '',
				change_id varchar(64) NOT NULL DEFAULT '',
				ai_requests smallint(5) unsigned NOT NULL DEFAULT 0,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY user_created (user_id,created_at),
				KEY created (created_at)
				) $collation;"
			);
			// The pending change store has the same schema marker: both tables exist or no ability runs.
			dbDelta( ARNSmart_Free_AI_Changes::schema( $collation ) );

			foreach ( array( $table, ARNSmart_Free_AI_Changes::table() ) as $name ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check that the table was created.
				$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
				if ( $found !== $name ) {
					return false;
				}
			}

			// Autoloaded: every ability call checks this small marker.
			update_option( self::SCHEMA_OPTION, self::SCHEMA, true );

			return true;
		} finally {
			ARNSmart_Free_AI::unlock( $lock );
		}
	}

	/**
	 * Writes one row and makes sure the cleanup event exists (it is set up only here, when there is something to clean).
	 *
	 * @param array $row product, ability, mode, user_id, app_password, transport, result, error_code, objects, change_id, ai_requests, duration_ms.
	 * @return int The row's ID, or 0 when it could not be written (1.1.4; a boolean before).
	 */
	public static function write( array $row ) {
		global $wpdb;

		if ( ! self::ready() ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into the module's own log table.
		$written = $wpdb->insert(
			self::table(),
			array( 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) + self::clean( $row ),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d' )
		);

		$id = false === $written ? 0 : (int) $wpdb->insert_id;

		// The counts of this request include the new row from now on.
		self::forget();

		if ( ! $id ) {
			return 0;
		}

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( time() + DAY_IN_SECONDS, self::CLEANUP_HOOK );
		}

		return $id;
	}

	/**
	 * The column values of a row, except the time it is written.
	 *
	 * @param array $row See write().
	 * @return array
	 */
	private static function clean( array $row ) {
		$result = in_array( $row['result'] ?? '', self::RESULTS, true ) ? $row['result'] : 'failed';
		$uuid   = (string) ( $row['app_password'] ?? '' );

		return array(
			'product'      => substr( sanitize_key( (string) ( $row['product'] ?? '' ) ), 0, 32 ),
			'ability'      => substr( preg_replace( '/[^a-z0-9\/-]/', '', (string) ( $row['ability'] ?? '' ) ), 0, 100 ),
			'mode'         => substr( sanitize_key( (string) ( $row['mode'] ?? '' ) ), 0, 8 ),
			'user_id'      => absint( $row['user_id'] ?? 0 ),
			'app_password' => 1 === preg_match( '/^[a-f0-9-]{36}$/D', $uuid ) ? $uuid : '',
			'transport'    => substr( sanitize_key( (string) ( $row['transport'] ?? '' ) ), 0, 8 ),
			'result'       => $result,
			'error_code'   => substr( sanitize_key( (string) ( $row['error_code'] ?? '' ) ), 0, 64 ),
			'objects'      => substr( preg_replace( '/[^a-z0-9_:,-]/', '', (string) ( $row['objects'] ?? '' ) ), 0, 255 ),
			'change_id'    => substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $row['change_id'] ?? '' ) ), 0, 64 ),
			'ai_requests'  => min( 65535, absint( $row['ai_requests'] ?? 0 ) ),
			'duration_ms'  => min( 4294967295, absint( $row['duration_ms'] ?? 0 ) ),
		);
	}

	/**
	 * Completes the row written before the ability ran (1.1.4).
	 *
	 * @param int   $id  Row ID.
	 * @param array $row result, error_code, objects, change_id, ai_requests, duration_ms.
	 */
	public static function finish( $id, array $row ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Update of one row of the module's own log table.
		$wpdb->update(
			self::table(),
			array_intersect_key( self::clean( $row ), array_flip( array( 'result', 'error_code', 'objects', 'change_id', 'ai_requests', 'duration_ms' ) ) ),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%s', '%s', '%d', '%d' ),
			array( '%d' )
		);
		self::forget();
	}

	/**
	 * Forgets the counts read in this request, so that the next check reads the calls of other requests too (1.1.4).
	 */
	public static function forget() {
		self::$counts = array();
	}

	/**
	 * The rows of the last hour for the rate limits, with one query: the user's read calls and the user's draft and
	 * plan calls (every result except "rate_limited", so refused calls count for the user who sends them), the calls on
	 * the site that were neither refused nor over a limit (so one user's refused calls cannot use up the site's limit),
	 * each with the time of its oldest row, and the user's "rate_limited" rows (their logging is capped). Read once per
	 * request and user; a written row clears it.
	 *
	 * @param int $user_id User ID.
	 * @return array read, write, site and limited, each array( count, oldest ) with oldest a Unix time or 0.
	 */
	public static function counts( $user_id ) {
		global $wpdb;

		$user_id = absint( $user_id );
		if ( isset( self::$counts[ $user_id ] ) ) {
			return self::$counts[ $user_id ];
		}

		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Rate limit count on the module's own table: the table name comes from $wpdb->prefix and every value is a placeholder.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM( user_id = %d AND mode = 'read' AND result <> 'rate_limited' ) AS read_count,
					MIN( CASE WHEN user_id = %d AND mode = 'read' AND result <> 'rate_limited' THEN created_at END ) AS read_oldest,
					SUM( user_id = %d AND mode <> 'read' AND result <> 'rate_limited' ) AS write_count,
					MIN( CASE WHEN user_id = %d AND mode <> 'read' AND result <> 'rate_limited' THEN created_at END ) AS write_oldest,
					SUM( result NOT IN ( 'denied', 'rate_limited' ) ) AS site_count,
					MIN( CASE WHEN result NOT IN ( 'denied', 'rate_limited' ) THEN created_at END ) AS site_oldest,
					SUM( user_id = %d AND result = 'rate_limited' ) AS limited_count
				FROM $table WHERE created_at >= %s",
				$user_id,
				$user_id,
				$user_id,
				$user_id,
				$user_id,
				$since
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

		$row    = is_array( $row ) ? $row : array();
		$counts = array();
		foreach ( array( 'read', 'write', 'site', 'limited' ) as $bucket ) {
			$oldest            = (string) ( $row[ $bucket . '_oldest' ] ?? '' );
			$counts[ $bucket ] = array(
				'count'  => (int) ( $row[ $bucket . '_count' ] ?? 0 ),
				'oldest' => '' !== $oldest ? (int) strtotime( $oldest . ' UTC' ) : 0,
			);
		}

		self::$counts[ $user_id ] = $counts;

		return $counts;
	}

	/**
	 * The newest rows for the administrator's screen.
	 *
	 * @param int $limit Most rows.
	 * @return array
	 */
	public static function recent( $limit = 50 ) {
		global $wpdb;

		if ( ! self::ready() ) {
			return array();
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Administrator's view of the module's own log table; the limit is a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY id DESC LIMIT %d", max( 1, min( 200, (int) $limit ) ) ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Removes rows older than the keeping period, at most one batch per run, then plans the next run for the moment the
	 * oldest remaining row gets too old (at least an hour later). An empty log plans nothing.
	 */
	public static function cleanup() {
		global $wpdb;

		if ( ! self::ready() ) {
			return;
		}

		$table  = self::table();
		$before = gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded cleanup of the module's own log table; the values are placeholders.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE created_at < %s LIMIT %d", $before, self::CLEANUP_BATCH ) );
		$oldest = (string) $wpdb->get_var( "SELECT MIN(created_at) FROM $table" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

		// Pending changes are kept for the same 30 days; every change wrote a log row, so the next run comes for them too.
		ARNSmart_Free_AI_Changes::cleanup( $before, self::CLEANUP_BATCH );

		if ( '' === $oldest || wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			return;
		}

		$due = (int) strtotime( $oldest . ' UTC' ) + self::KEEP_DAYS * DAY_IN_SECONDS;
		wp_schedule_single_event( max( time() + HOUR_IN_SECONDS, $due ), self::CLEANUP_HOOK );
	}

	/**
	 * Drops the log and pending change tables, their schema marker and the cleanup event of the current site.
	 */
	public static function drop() {
		global $wpdb;

		foreach ( array( self::table(), ARNSmart_Free_AI_Changes::table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Administrator-confirmed removal of the module's own tables.
			$wpdb->query( "DROP TABLE IF EXISTS $table" );
		}
		delete_option( self::SCHEMA_OPTION );
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		self::$counts = array();
	}

	/**
	 * Adds the log and pending change tables of a site being deleted from a network to the tables WordPress drops with
	 * it, like the usage table (only while an ARN Free plugin is loaded in that request).
	 *
	 * @param string[] $tables  Tables WordPress drops.
	 * @param int      $site_id The site being deleted.
	 * @return string[]
	 */
	public static function drop_tables( $tables, $site_id ) {
		global $wpdb;

		$prefix   = $wpdb->get_blog_prefix( (int) $site_id );
		$tables   = (array) $tables;
		$tables[] = $prefix . 'arnsmart_free_ai_ability_log';
		$tables[] = $prefix . 'arnsmart_free_ai_changes';

		return $tables;
	}

	/**
	 * Adds the log to WordPress's personal data exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters                       = (array) $exporters;
		$exporters['arnsmart-free-ai-agents'] = array(
			'exporter_friendly_name' => __( 'ARN Free AI agent log', 'arn-smart-ai-content-workspace' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the log to WordPress's personal data erasers.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers                       = (array) $erasers;
		$erasers['arnsmart-free-ai-agents'] = array(
			'eraser_friendly_name' => __( 'ARN Free AI agent log', 'arn-smart-ai-content-workspace' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Personal data export: the log rows of the user with this e-mail address, one page at a time.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page, from 1.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', (string) $email );
		if ( ! $user || ! self::ready() ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$table  = self::table();
		$offset = ( max( 1, (int) $page ) - 1 ) * self::PAGE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Personal data export from the module's own log table; the values are placeholders.
		$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, ability, transport, result FROM $table WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", (int) $user->ID, self::PAGE, $offset ), ARRAY_A );
		$changes = ARNSmart_Free_AI_Changes::user_rows( (int) $user->ID, $offset, self::PAGE );

		$data = array();
		foreach ( $changes as $change ) {
			$data[] = array(
				'group_id'    => 'arnsmart-free-ai-agents',
				'group_label' => __( 'ARN Free AI agent log', 'arn-smart-ai-content-workspace' ),
				'item_id'     => 'arnsmart-free-ai-change-' . (int) $change['id'],
				'data'        => array(
					array(
						'name'  => __( 'Time (UTC)', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $change['created_at'],
					),
					array(
						'name'  => __( 'Ability', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $change['ability'],
					),
					array(
						'name'  => __( 'Pending change', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $change['state'],
					),
				),
			);
		}
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'arnsmart-free-ai-agents',
				'group_label' => __( 'ARN Free AI agent log', 'arn-smart-ai-content-workspace' ),
				'item_id'     => 'arnsmart-free-ai-ability-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Time (UTC)', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $row['created_at'],
					),
					array(
						'name'  => __( 'Ability', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $row['ability'],
					),
					array(
						'name'  => __( 'Access', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $row['transport'],
					),
					array(
						'name'  => __( 'Result', 'arn-smart-ai-content-workspace' ),
						'value' => (string) $row['result'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE && count( $changes ) < self::PAGE,
		);
	}

	/**
	 * Personal data erasure: removes the log rows of the user with this e-mail address, one batch at a time; the user's
	 * pending changes keep their settings values, needed to undo them, but no longer name the user.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page, from 1 (every batch removes the first rows that are left).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', (string) $email );
		if ( ! $user || ! self::ready() ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Personal data erasure in the module's own log table; the values are placeholders.
		$removed      = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE user_id = %d LIMIT %d", (int) $user->ID, self::CLEANUP_BATCH ) );
		$forgotten    = ARNSmart_Free_AI_Changes::forget_user( (int) $user->ID );
		self::$counts = array();

		return array(
			'items_removed'  => $removed + $forgotten > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::CLEANUP_BATCH,
		);
	}
}
