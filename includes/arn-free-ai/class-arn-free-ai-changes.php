<?php
/**
 * ARN Free AI pending changes of the abilities bridge: a "plan" ability whose definition gives "changes" describes the
 * settings it wants to change (ARNSmart_Free_AI_Ability_Context::plan()); this store keeps the planned values next to the
 * current ones and their hash. Only a person applies or undoes a change, on Settings → ARN Free AI → Agent changes,
 * with a nonce, the ability's capability and the plugin's object permission. An agent can read the state but cannot
 * apply: no ability applies or undoes, and application passwords do not sign in to wp-admin.
 *
 * States: pending → applied → undone | partially_undone; pending → outdated (the settings changed before applying) or
 * expired (after 7 days). Rows are removed 30 days after they were created, with the ability log's cleanup.
 *
 * The plugin gives "changes" => array( 'read' => callable( string $target, array $keys ): array|WP_Error (the current
 * values of those keys), 'write' => callable( string $target, array $values ): array|true|WP_Error (stores the values;
 * the plugin checks them against its own list of allowed settings), and optionally 'permission' => callable( string
 * $target ): true|WP_Error (object permission of the person who decides) ). "write" returns the values it stored, key
 * => value after its own cleaning, taken from the same save; true from an older plugin makes apply() read the values
 * back, and a value that is not the planned one is then not taken as this change's value, because the read can already
 * see another person's save that came right after. Values are allowed, non-secret settings, so the store keeps them as
 * plain JSON.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARNSmart_Free_AI_Changes { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const STATES      = array( 'pending', 'applied', 'outdated', 'expired', 'undone', 'partially_undone' );
	const EXPIRY_DAYS = 7;
	const MAX_FIELDS  = 50;
	const MAX_TEXT    = 2000;
	const PAGE        = 20;
	const SCREEN_ROWS = 50;

	/**
	 * Change table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'arnsmart_free_ai_changes';
	}

	/**
	 * CREATE TABLE statement for dbDelta(); ARNSmart_Free_AI_Ability_Log::install() runs it with the log's.
	 *
	 * @param string $collation Charset and collation.
	 * @return string
	 */
	public static function schema( $collation ) {
		$table = self::table();

		return "CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				change_id char(36) NOT NULL,
				product varchar(32) NOT NULL,
				ability varchar(100) NOT NULL,
				target varchar(64) NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				app_password char(36) NOT NULL DEFAULT '',
				state varchar(20) NOT NULL,
				base_hash char(64) NOT NULL,
				summary varchar(255) NOT NULL DEFAULT '',
				data longtext NOT NULL,
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY change_id (change_id),
				KEY state_expires (state,expires_at),
				KEY user_created (user_id,created_at),
				KEY created (created_at)
				) $collation;";
	}

	/**
	 * output_schema of a plan ability that returns ARNSmart_Free_AI_Ability_Context::plan(); the same shape serves the preview
	 * of one change (ARNSmart_Free_AI_Ability_Context::change_preview()).
	 *
	 * @return array
	 */
	public static function output_schema() {
		$text = static function ( $length, $format = '' ) {
			$schema = array(
				'type'      => 'string',
				'maxLength' => $length,
			);
			if ( '' !== $format ) {
				$schema['format'] = $format;
			}

			return $schema;
		};

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'change_id', 'state', 'base_hash', 'diff', 'expires_at', 'review_url' ),
			'properties'           => array(
				'change_id'   => $text( 36, 'uuid' ),
				'state'       => array(
					'type'      => 'string',
					'maxLength' => 20,
					'enum'      => self::STATES,
				),
				'base_hash'   => $text( 64 ),
				'diff'        => array(
					'type'     => 'array',
					'maxItems' => self::MAX_FIELDS,
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'field', 'label', 'from', 'to' ),
						'properties'           => array(
							'field' => $text( 64 ),
							'label' => $text( 120 ),
							'from'  => $text( self::MAX_TEXT ),
							'to'    => $text( self::MAX_TEXT ),
						),
					),
				),
				'expires_at'  => $text( 40, 'date-time' ),
				'review_url'  => $text( self::MAX_TEXT, 'uri' ),
				'preview_url' => $text( self::MAX_TEXT, 'uri' ),
			),
		);
	}

	/**
	 * output_schema of a read ability that returns ARNSmart_Free_AI_Ability_Context::changes().
	 *
	 * @return array
	 */
	public static function list_output_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'changes', 'page' ),
			'properties'           => array(
				'changes' => array(
					'type'     => 'array',
					'maxItems' => self::PAGE,
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'change_id', 'ability', 'state', 'created_at', 'expires_at' ),
						'properties'           => array(
							'change_id'  => array(
								'type'      => 'string',
								'maxLength' => 36,
								'format'    => 'uuid',
							),
							'ability'    => array(
								'type'      => 'string',
								'maxLength' => 100,
							),
							'state'      => array(
								'type'      => 'string',
								'maxLength' => 20,
								'enum'      => self::STATES,
							),
							'created_at' => array(
								'type'      => 'string',
								'maxLength' => 40,
								'format'    => 'date-time',
							),
							'expires_at' => array(
								'type'      => 'string',
								'maxLength' => 40,
								'format'    => 'date-time',
							),
						),
					),
				),
				'page'    => array( 'type' => 'integer' ),
			),
		);
	}

	/**
	 * The review address of a change: the Agent changes section of Settings → ARN Free AI, with that change open.
	 *
	 * @param string $change_id Change ID.
	 * @return string
	 */
	public static function review_url( $change_id ) {
		return add_query_arg( 'arnsmart_free_ai_change', rawurlencode( (string) $change_id ), arnsmart_free_ai_url() ) . '#arnsmart-free-ai-changes';
	}

	/**
	 * Creates a pending change (ARNSmart_Free_AI_Ability_Context::plan()). The current values are read through the plugin's
	 * "read"; their hash is the base that must still hold when a person applies the change.
	 *
	 * @param ARNSmart_Free_AI_Ability_Context $context Context of the running call.
	 * @param array                       $changes The definition's "changes" callbacks.
	 * @param string                      $target  The plugin's name for what changes (lowercase letters, digits, "-", "_", ":").
	 * @param array                       $fields  Field key => array( label, to ).
	 * @param array                       $options summary, groups (field keys applied and undone together), preview_url.
	 * @return array|WP_Error The common plan output.
	 */
	public static function create( $context, array $changes, $target, array $fields, array $options ) {
		global $wpdb;

		if ( ! ARNSmart_Free_AI_Ability_Log::ready() ) {
			return new WP_Error( 'arn_ai_storage', __( 'The pending change store is not set up yet. An administrator opens Settings → ARN Free AI once to finish the setup.', 'arn-smart-ai-content-workspace' ), array( 'status' => 503 ) );
		}
		$target = (string) $target;
		if ( 1 !== preg_match( '/^[a-z0-9_:-]{1,64}$/D', $target ) ) {
			return self::invalid( __( 'The change target must be 1 to 64 lowercase letters, digits, hyphens, underscores or colons.', 'arn-smart-ai-content-workspace' ) );
		}
		if ( ! $fields || count( $fields ) > self::MAX_FIELDS ) {
			return self::invalid( __( 'A pending change needs 1 to 50 fields.', 'arn-smart-ai-content-workspace' ) );
		}

		$planned = array();
		foreach ( $fields as $key => $field ) {
			$key = (string) $key;
			if ( 1 !== preg_match( '/^[a-z0-9_.-]{1,64}$/D', $key ) || ! is_array( $field ) || ! array_key_exists( 'to', $field ) || ! self::value_ok( $field['to'], 0 ) ) {
				return self::invalid( __( 'Every field needs a key of lowercase letters, digits, dots, hyphens or underscores and a planned value of plain values, up to 2000 characters each.', 'arn-smart-ai-content-workspace' ) );
			}
			$label           = sanitize_text_field( (string) ( $field['label'] ?? $key ) );
			$planned[ $key ] = array(
				'label' => self::cut( '' !== $label ? $label : $key, 120 ),
				'to'    => $field['to'],
			);
		}

		$groups = self::groups( $options['groups'] ?? array(), array_keys( $planned ) );
		if ( is_wp_error( $groups ) ) {
			return $groups;
		}
		$preview = '';
		if ( ! empty( $options['preview_url'] ) ) {
			$preview = self::local_url( (string) $options['preview_url'] );
			if ( '' === $preview ) {
				return self::invalid( __( 'The preview address must be an address of this site.', 'arn-smart-ai-content-workspace' ) );
			}
		}

		$current = self::read( $changes, $target, array_keys( $planned ) );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$different = false;
		foreach ( $planned as $key => $field ) {
			// The person sees each value whole before applying it: a value longer than the screen shows is refused.
			if ( ! self::shown_whole( $current[ $key ] ) || ! self::shown_whole( $field['to'] ) ) {
				return self::invalid( __( 'Every current and planned value must fit in 2000 characters as text, so a person can review it whole.', 'arn-smart-ai-content-workspace' ) );
			}
			$planned[ $key ]['from'] = $current[ $key ];
			$different               = $different || ! self::same( $current[ $key ], $field['to'] );
		}
		if ( ! $different ) {
			return self::invalid( __( 'The planned values are the same as the current ones. There is nothing to review.', 'arn-smart-ai-content-workspace' ) );
		}

		$data = wp_json_encode(
			array(
				'fields'      => $planned,
				'groups'      => $groups,
				'preview_url' => $preview,
			)
		);
		if ( ! is_string( $data ) ) {
			return self::invalid( __( 'The planned values could not be stored.', 'arn-smart-ai-content-workspace' ) );
		}

		$now = time();
		$row = array(
			'change_id'    => wp_generate_uuid4(),
			'product'      => $context->product(),
			'ability'      => $context->ability(),
			'target'       => $target,
			'user_id'      => $context->user_id(),
			'app_password' => $context->app_password_uuid(),
			'state'        => 'pending',
			'base_hash'    => self::hash( $current ),
			'summary'      => self::cut( sanitize_text_field( (string) ( $options['summary'] ?? '' ) ), 200 ),
			'data'         => $data,
			'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + self::EXPIRY_DAYS * DAY_IN_SECONDS ),
			'updated_at'   => gmdate( 'Y-m-d H:i:s', $now ),
			'decided_by'   => 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into the module's own change table.
		if ( ! $wpdb->insert( self::table(), $row, array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ) ) ) {
			return new WP_Error( 'arn_ai_storage', __( 'The pending change could not be saved. Nothing was changed.', 'arn-smart-ai-content-workspace' ), array( 'status' => 503 ) );
		}

		return self::output( self::decode( $row ) );
	}

	/**
	 * ARNSmart_Free_AI_Ability_Context::changes(): the plugin's changes the user may read (their own, or all with
	 * manage_options), newest first, 20 per page.
	 *
	 * @param string $product Product id.
	 * @param int    $user_id User ID.
	 * @param string $state   One state, or an empty string for all.
	 * @param int    $page    Page, from 1.
	 * @return array changes, page.
	 */
	public static function agent_list( $product, $user_id, $state, $page ) {
		global $wpdb;

		$page    = max( 1, (int) $page );
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! ARNSmart_Free_AI_Ability_Log::ready() ) {
			return array(
				'changes' => array(),
				'page'    => $page,
			);
		}

		self::expire();
		$table = self::table();
		$all   = user_can( $user_id, 'manage_options' ) ? 1 : 0;
		$state = in_array( $state, self::STATES, true ) ? $state : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The module's own change table; the table name comes from $wpdb->prefix and every value is a placeholder.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT change_id, ability, state, created_at, expires_at FROM $table WHERE product = %s AND ( %d = 1 OR user_id = %d ) AND ( %s = '' OR state = %s ) ORDER BY id DESC LIMIT %d OFFSET %d", (string) $product, $all, $user_id, $state, $state, self::PAGE, ( $page - 1 ) * self::PAGE ), ARRAY_A );

		$list = array();
		foreach ( $rows as $row ) {
			$list[] = array(
				'change_id'  => (string) $row['change_id'],
				'ability'    => (string) $row['ability'],
				'state'      => (string) $row['state'],
				'created_at' => self::iso( $row['created_at'] ),
				'expires_at' => self::iso( $row['expires_at'] ),
			);
		}

		return array(
			'changes' => $list,
			'page'    => $page,
		);
	}

	/**
	 * ARNSmart_Free_AI_Ability_Context::change_preview(): one change in the common plan shape, the same error for a missing
	 * and a forbidden change.
	 *
	 * @param string $product   Product id.
	 * @param int    $user_id   User ID.
	 * @param string $change_id Change ID.
	 * @return array|WP_Error
	 */
	public static function agent_preview( $product, $user_id, $change_id ) {
		if ( ARNSmart_Free_AI_Ability_Log::ready() ) {
			self::expire();
		}
		$row = self::row( $change_id );
		if ( ! $row || $row['product'] !== $product || ! self::may_read( $row, (int) $user_id ) ) {
			return self::missing( 404 );
		}

		return self::output( $row );
	}

	/**
	 * A person applies a pending change: only while it is pending, not expired and its base still matches the current
	 * values; otherwise it becomes expired or outdated and a new plan is needed.
	 *
	 * @param string $change_id Change ID.
	 * @return string|WP_Error Notice code: change_applied, or change_applied_unconfirmed when a setting already had
	 *                         another value right after the save (undo keeps it).
	 */
	public static function apply( $change_id ) {
		$row = self::row( $change_id );
		if ( ! $row ) {
			return self::missing();
		}
		$changes = self::decision( $row );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}

		$lock = self::lock_name( $row );
		if ( ! ARNSmart_Free_AI::lock( $lock, 2 ) ) {
			return new WP_Error( 'arnsmart_free_ai_change_busy', '' );
		}

		try {
			$row = self::row( $change_id );
			if ( ! $row || 'pending' !== $row['state'] ) {
				return new WP_Error( 'arnsmart_free_ai_change_state', '' );
			}
			if ( (int) strtotime( $row['expires_at'] . ' UTC' ) <= time() ) {
				self::set_state( $row, 'expired', 'pending' );

				return new WP_Error( 'arnsmart_free_ai_change_expired', '' );
			}

			$keys    = array_map( 'strval', array_keys( $row['data']['fields'] ) );
			$current = self::read( $changes, $row['target'], $keys );
			if ( is_wp_error( $current ) ) {
				return new WP_Error( 'arnsmart_free_ai_change_read', '' );
			}
			if ( ! hash_equals( $row['base_hash'], self::hash( $current ) ) ) {
				self::set_state( $row, 'outdated', 'pending' );

				return new WP_Error( 'arnsmart_free_ai_change_outdated', '' );
			}

			$values = array();
			foreach ( $row['data']['fields'] as $key => $field ) {
				$values[ (string) $key ] = $field['to'];
			}
			$stored = self::write( $changes, $row['target'], $values );
			if ( false === $stored ) {
				return new WP_Error( 'arnsmart_free_ai_change_write', '' );
			}

			// What this apply stored; undo compares with it. The values the plugin returned come from its own save, so a value
			// it cleaned is not taken for a later edit. A key it did not return is read back, but that read can already see
			// another person's save that came right after this one: the key keeps the planned value only while the read
			// shows it (or cannot be made), otherwise it stays out of "applied" and undo keeps it.
			$applied     = $stored + $values;
			$unconfirmed = array();
			$check       = array_diff_key( $values, $stored );
			if ( $check ) {
				$after = self::read( $changes, $row['target'], array_map( 'strval', array_keys( $check ) ) );
				foreach ( $check as $key => $value ) {
					if ( ! is_wp_error( $after ) && ! self::same( $after[ $key ], $value ) ) {
						$unconfirmed[] = (string) $key;
						unset( $applied[ $key ] );
					}
				}
			}
			$data                = $row['data'];
			$data['applied']     = $applied;
			$data['unconfirmed'] = $unconfirmed;
			self::set_state( $row, 'applied', 'pending', $data );
			self::record( $row, 'apply' );

			return $unconfirmed ? 'change_applied_unconfirmed' : 'change_applied';
		} finally {
			ARNSmart_Free_AI::unlock( $lock );
		}
	}

	/**
	 * A person undoes an applied change: a field (or a linked group) goes back only while every field still has the
	 * value the change stored; a field changed afterwards is kept and the notice says so.
	 *
	 * @param string $change_id Change ID.
	 * @return string|WP_Error Notice code: change_undone, change_partly_undone or change_partly_undone_unconfirmed.
	 */
	public static function undo( $change_id ) {
		$row = self::row( $change_id );
		if ( ! $row ) {
			return self::missing();
		}
		$changes = self::decision( $row );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}

		$lock = self::lock_name( $row );
		if ( ! ARNSmart_Free_AI::lock( $lock, 2 ) ) {
			return new WP_Error( 'arnsmart_free_ai_change_busy', '' );
		}

		try {
			$row = self::row( $change_id );
			if ( ! $row || 'applied' !== $row['state'] || ! is_array( $row['data']['applied'] ?? null ) ) {
				return new WP_Error( 'arnsmart_free_ai_change_state', '' );
			}

			$fields  = $row['data']['fields'];
			$keys    = array_map( 'strval', array_keys( $fields ) );
			$current = self::read( $changes, $row['target'], $keys );
			if ( is_wp_error( $current ) ) {
				return new WP_Error( 'arnsmart_free_ai_change_read', '' );
			}

			$grouped = array();
			foreach ( $row['data']['groups'] as $group ) {
				foreach ( $group as $key ) {
					$grouped[ $key ] = true;
				}
			}
			$groups = $row['data']['groups'];
			foreach ( $keys as $key ) {
				if ( ! isset( $grouped[ $key ] ) ) {
					$groups[] = array( $key );
				}
			}

			$revert = array();
			$kept   = array();
			foreach ( $groups as $group ) {
				$untouched = true;
				foreach ( $group as $key ) {
					$untouched = $untouched && array_key_exists( $key, $row['data']['applied'] ) && self::same( $current[ $key ], $row['data']['applied'][ $key ] );
				}
				foreach ( $group as $key ) {
					if ( $untouched ) {
						$revert[ $key ] = $fields[ $key ]['from'];
					} else {
						$kept[] = $key;
					}
				}
			}
			// Kept settings that already had another value right after apply() saved them, for the reason the notice gives.
			$unconfirmed = array_intersect( $kept, (array) ( $row['data']['unconfirmed'] ?? array() ) );
			if ( ! $revert ) {
				return new WP_Error( $unconfirmed ? 'arnsmart_free_ai_change_unconfirmed' : 'arnsmart_free_ai_change_conflict', '' );
			}
			if ( false === self::write( $changes, $row['target'], $revert ) ) {
				return new WP_Error( 'arnsmart_free_ai_change_write', '' );
			}

			$data         = $row['data'];
			$data['undo'] = array(
				'restored' => array_keys( $revert ),
				'kept'     => $kept,
			);
			self::set_state( $row, $kept ? 'partially_undone' : 'undone', 'applied', $data );
			self::record( $row, 'undo' );

			if ( ! $kept ) {
				return 'change_undone';
			}

			return $unconfirmed ? 'change_partly_undone_unconfirmed' : 'change_partly_undone';
		} finally {
			ARNSmart_Free_AI::unlock( $lock );
		}
	}

	/**
	 * The changes for the Agent changes section (the screen needs manage_options), newest first, with their decoded data.
	 *
	 * @return array
	 */
	public static function screen_rows() {
		global $wpdb;

		if ( ! ARNSmart_Free_AI_Ability_Log::ready() ) {
			return array();
		}

		self::expire();
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Administrator's view of the module's own change table; the limit is a placeholder.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY id DESC LIMIT %d", self::SCREEN_ROWS ), ARRAY_A );

		return array_map( array( __CLASS__, 'decode' ), $rows );
	}

	/**
	 * A value as plain text for the diff: texts as they are, other values as JSON, at most 2000 characters.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function text( $value ) {
		return self::cut( self::as_text( $value ), self::MAX_TEXT );
	}

	/**
	 * Whether the diff shows a value whole (its text form has at most 2000 characters).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function shown_whole( $value ) {
		return self::length( self::as_text( $value ) ) <= self::MAX_TEXT;
	}

	/**
	 * A value as text: texts as they are, other values as JSON.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function as_text( $value ) {
		return is_string( $value ) ? $value : (string) wp_json_encode( $value );
	}

	/**
	 * Removes changes older than 30 days, at most a batch (ARNSmart_Free_AI_Ability_Log::cleanup()).
	 *
	 * @param string $before UTC time, Y-m-d H:i:s.
	 * @param int    $batch  Most rows.
	 */
	public static function cleanup( $before, $batch ) {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded cleanup of the module's own change table; the values are placeholders.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE created_at < %s LIMIT %d", $before, $batch ) );
	}

	/**
	 * Personal data: the user's changes (ability, state, time) for the export.
	 *
	 * @param int $user_id User ID.
	 * @param int $offset  Offset.
	 * @param int $limit   Most rows.
	 * @return array
	 */
	public static function user_rows( $user_id, $offset, $limit ) {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Personal data export from the module's own change table; the values are placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, ability, state FROM $table WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", (int) $user_id, (int) $limit, (int) $offset ), ARRAY_A );
	}

	/**
	 * Personal data erasure: the user's changes keep their settings values (needed to undo) but lose who made them.
	 *
	 * @param int $user_id User ID.
	 * @return int Rows changed.
	 */
	public static function forget_user( $user_id ) {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Personal data erasure in the module's own change table; the values are placeholders.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE $table SET user_id = 0, app_password = '' WHERE user_id = %d", (int) $user_id ) );
	}

	/**
	 * Whether the current person may decide, and the plugin's "changes" callbacks: the ability's capability, the change
	 * is theirs or they have manage_options, the plugin's object permission for the target. Missing and forbidden give
	 * the same answer.
	 *
	 * @param array $row Change.
	 * @return array|WP_Error
	 */
	private static function decision( array $row ) {
		$user = get_current_user_id();
		if ( $user < 1 || ( $row['user_id'] !== $user && ! current_user_can( 'manage_options' ) ) ) {
			return self::missing();
		}

		$definition = ARNSmart_Free_AI_Abilities::definition( $row['product'], $row['ability'] );
		if ( ! $definition || ! $definition['changes'] ) {
			return new WP_Error( 'arnsmart_free_ai_change_unavailable', '' );
		}
		if ( ! current_user_can( $definition['capability'] ) ) {
			return self::missing();
		}

		$permission = $definition['changes']['permission'] ?? null;
		if ( $permission ) {
			try {
				$allowed = call_user_func( $permission, $row['target'] );
			} catch ( Throwable $exception ) {
				$allowed = false;
			}
			if ( true !== $allowed ) {
				return self::missing();
			}
		}

		return $definition['changes'];
	}

	/**
	 * The decision in the ability log (transport "admin"; a person's decision does not count for the agents' limits).
	 *
	 * @param array  $row       Change.
	 * @param string $operation apply or undo.
	 */
	private static function record( array $row, $operation ) {
		ARNSmart_Free_AI_Ability_Log::write(
			array(
				'product'    => $row['product'],
				'ability'    => $row['ability'],
				'mode'       => 'plan',
				'user_id'    => get_current_user_id(),
				'transport'  => 'admin',
				'result'     => 'ok',
				'error_code' => $operation,
				'change_id'  => $row['change_id'],
			)
		);
	}

	/**
	 * Plain values only: null, true or false, numbers, texts up to 2000 characters, lists of them up to three levels
	 * and 100 entries.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Depth.
	 * @return bool
	 */
	private static function value_ok( $value, $depth ) {
		if ( null === $value || is_bool( $value ) || is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
			return true;
		}
		if ( is_string( $value ) ) {
			return self::length( $value ) <= self::MAX_TEXT;
		}
		if ( ! is_array( $value ) || $depth >= 3 || count( $value ) > 100 ) {
			return false;
		}
		foreach ( $value as $key => $item ) {
			if ( ( is_string( $key ) && strlen( $key ) > 64 ) || ! self::value_ok( $item, $depth + 1 ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Linked field groups (applied and undone together); every key in at most one group.
	 *
	 * @param mixed $groups Groups.
	 * @param array $keys   Planned keys.
	 * @return array|WP_Error
	 */
	private static function groups( $groups, array $keys ) {
		if ( ! is_array( $groups ) ) {
			return self::invalid( __( 'groups must be a list of field key lists.', 'arn-smart-ai-content-workspace' ) );
		}

		$seen  = array();
		$clean = array();
		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) || count( $group ) < 2 ) {
				return self::invalid( __( 'Every group must list at least two field keys.', 'arn-smart-ai-content-workspace' ) );
			}
			$members = array();
			foreach ( $group as $key ) {
				$key = (string) $key;
				if ( ! in_array( $key, $keys, true ) || isset( $seen[ $key ] ) ) {
					return self::invalid( __( 'A group lists a field key that is not planned or is already in another group.', 'arn-smart-ai-content-workspace' ) );
				}
				$seen[ $key ] = true;
				$members[]    = $key;
			}
			$clean[] = $members;
		}

		return $clean;
	}

	/**
	 * An address of this site (the host of the home or admin address), or an empty string.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function local_url( $url ) {
		$url  = esc_url_raw( $url, array( 'http', 'https' ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' === $url || '' === $host ) {
			return '';
		}
		foreach ( array( home_url( '/' ), admin_url( '/' ) ) as $own ) {
			if ( strtolower( $host ) === strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) ) ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * The plugin's current values of the keys, in key order; an error when one is missing.
	 *
	 * @param array  $changes "changes" callbacks.
	 * @param string $target  Target.
	 * @param array  $keys    Keys.
	 * @return array|WP_Error
	 */
	private static function read( array $changes, $target, array $keys ) {
		try {
			$values = call_user_func( $changes['read'], $target, $keys );
		} catch ( Throwable $exception ) {
			$values = null;
		}

		$failed  = new WP_Error( 'arn_ai_change_read', __( 'The current settings could not be read. Nothing was changed.', 'arn-smart-ai-content-workspace' ), array( 'status' => 500 ) );
		$current = array();
		foreach ( $keys as $key ) {
			if ( ! is_array( $values ) || ! array_key_exists( $key, $values ) || ! self::value_ok( $values[ $key ], 0 ) ) {
				return $failed;
			}
			$current[ $key ] = $values[ $key ];
		}

		return $current;
	}

	/**
	 * Lets the plugin store values.
	 *
	 * @param array  $changes "changes" callbacks.
	 * @param string $target  Target.
	 * @param array  $values  Key => value.
	 * @return array|false The stored values the plugin returned, by key, for the keys of $values it returned as plain
	 *                     values; array() when it returned true (an older plugin); false when it did not store them.
	 */
	private static function write( array $changes, $target, array $values ) {
		try {
			$written = call_user_func( $changes['write'], $target, $values );
		} catch ( Throwable $exception ) {
			return false;
		}
		if ( true === $written ) {
			return array();
		}
		if ( ! is_array( $written ) ) {
			return false;
		}

		$stored = array();
		foreach ( array_keys( $values ) as $key ) {
			if ( array_key_exists( $key, $written ) && self::value_ok( $written[ $key ], 0 ) ) {
				$stored[ $key ] = $written[ $key ];
			}
		}

		return $stored;
	}

	/**
	 * A comparable form of a value: "1" and 1 match, true and "1" do not, the order of named keys does not matter.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function canonical( $value ) {
		if ( is_array( $value ) ) {
			if ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
				ksort( $value, SORT_STRING );
			}

			return array_map( array( __CLASS__, 'canonical' ), $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'b:1' : 'b:0';
		}
		if ( null === $value ) {
			return 'n:';
		}

		return 's:' . (string) $value;
	}

	/**
	 * Whether two values are the same setting.
	 *
	 * @param mixed $left  Value.
	 * @param mixed $right Value.
	 * @return bool
	 */
	private static function same( $left, $right ) {
		return wp_json_encode( self::canonical( $left ) ) === wp_json_encode( self::canonical( $right ) );
	}

	/**
	 * base_hash: SHA-256 of the canonical current values, keys sorted.
	 *
	 * @param array $values Key => value.
	 * @return string
	 */
	private static function hash( array $values ) {
		ksort( $values, SORT_STRING );

		return hash( 'sha256', (string) wp_json_encode( self::canonical( $values ) ) );
	}

	/**
	 * One stored change, read from the database (never from a cache); null when it does not exist.
	 *
	 * @param string $change_id Change ID.
	 * @return array|null
	 */
	private static function row( $change_id ) {
		global $wpdb;

		$change_id = (string) $change_id;
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/D', $change_id ) || ! ARNSmart_Free_AI_Ability_Log::ready() ) {
			return null;
		}

		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The state decides what may happen next, so it is never cached; the table name comes from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE change_id = %s", $change_id ), ARRAY_A );

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * A stored change with its data decoded.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$data              = is_string( $row['data'] ) ? json_decode( $row['data'], true ) : $row['data'];
		$row['data']       = array_merge(
			array(
				'fields'      => array(),
				'groups'      => array(),
				'preview_url' => '',
			),
			is_array( $data ) ? $data : array()
		);
		$row['user_id']    = (int) $row['user_id'];
		$row['decided_by'] = (int) $row['decided_by'];

		return $row;
	}

	/**
	 * Moves a change from one state to another only if nobody moved it first.
	 *
	 * @param array      $row   Change.
	 * @param string     $state New state.
	 * @param string     $from  Expected state.
	 * @param array|null $data  New data, with the decision.
	 * @return bool
	 */
	private static function set_state( array $row, $state, $from, $data = null ) {
		global $wpdb;

		$values  = array(
			'state'      => $state,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		$formats = array( '%s', '%s' );
		if ( null !== $data ) {
			$values['data']       = (string) wp_json_encode( $data );
			$values['decided_by'] = get_current_user_id();
			$formats[]            = '%s';
			$formats[]            = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The module's own change table, changed only from the expected state.
		return 1 === $wpdb->update( self::table(), $values, array( 'change_id' => $row['change_id'], 'state' => $from ), $formats, array( '%s', '%s' ) );
	}

	/**
	 * Pending changes past their 7 days become expired; run before a list or a decision.
	 */
	private static function expire() {
		global $wpdb;

		$table = self::table();
		$now   = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The module's own change table; the times are placeholders.
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET state = 'expired', updated_at = %s WHERE state = 'pending' AND expires_at <= %s", $now, $now ) );
	}

	/**
	 * The common plan output of a stored change; values are shown as text.
	 *
	 * @param array $row Change.
	 * @return array
	 */
	private static function output( array $row ) {
		$diff = array();
		foreach ( $row['data']['fields'] as $key => $field ) {
			$diff[] = array(
				'field' => (string) $key,
				'label' => (string) $field['label'],
				'from'  => self::text( $field['from'] ?? null ),
				'to'    => self::text( $field['to'] ?? null ),
			);
		}

		$output = array(
			'change_id'  => (string) $row['change_id'],
			'state'      => (string) $row['state'],
			'base_hash'  => (string) $row['base_hash'],
			'diff'       => $diff,
			'expires_at' => self::iso( $row['expires_at'] ),
			'review_url' => self::review_url( $row['change_id'] ),
		);
		if ( '' !== $row['data']['preview_url'] ) {
			$output['preview_url'] = (string) $row['data']['preview_url'];
		}

		return $output;
	}

	/**
	 * Whether the user may read the change: the user who made it, or a user with manage_options.
	 *
	 * @param array $row     Change.
	 * @param int   $user_id User ID.
	 * @return bool
	 */
	private static function may_read( array $row, $user_id ) {
		return $user_id > 0 && ( $row['user_id'] === $user_id || user_can( $user_id, 'manage_options' ) );
	}

	/**
	 * Serialises decisions on the same plugin target, so two applies or an apply and an undo cannot interleave.
	 *
	 * @param array $row Change.
	 * @return string
	 */
	private static function lock_name( array $row ) {
		return 'arnsmart_free_ai_change_' . substr( hash( 'sha256', get_current_blog_id() . ':' . $row['product'] . ':' . $row['target'] ), 0, 24 );
	}

	/**
	 * The answer for a change that does not exist or that the person cannot see.
	 *
	 * @param int $status HTTP status for agents.
	 * @return WP_Error
	 */
	private static function missing( $status = 404 ) {
		return new WP_Error( 'arnsmart_free_ai_change_missing', __( 'This change does not exist or you cannot review it.', 'arn-smart-ai-content-workspace' ), array( 'status' => $status ) );
	}

	/**
	 * A refused change.
	 *
	 * @param string $message Why.
	 * @return WP_Error
	 */
	private static function invalid( $message ) {
		return new WP_Error( 'arn_ai_change_invalid', $message, array( 'status' => 400 ) );
	}

	/**
	 * A stored UTC time as an ISO 8601 date.
	 *
	 * @param string $time Y-m-d H:i:s, UTC.
	 * @return string
	 */
	private static function iso( $time ) {
		return gmdate( 'c', (int) strtotime( (string) $time . ' UTC' ) );
	}

	/**
	 * The first characters of a text.
	 *
	 * @param string $text Text.
	 * @param int    $max  Most characters.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, $max, 'UTF-8' ) : substr( (string) $text, 0, $max );
	}

	/**
	 * Length of a text in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}
}
