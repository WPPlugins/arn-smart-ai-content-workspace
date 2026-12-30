<?php
/**
 * ARN Free AI abilities bridge (contract 1): the AI agent abilities of ARN Free plugins in the WordPress Abilities API
 * (WordPress 6.9+), where the official MCP Adapter plugin, when the site owner installs it, shows them as MCP tools.
 *
 * A plugin gives only its definitions and callbacks (arnsmart_free_ai_register_abilities()). The bridge checks every
 * definition, builds the ability name from the plugin's namespace, derives the WordPress annotations from the mode and
 * enforces, for every call: the site and family switches (off by default; while off nothing is registered), login, the
 * definition's capability, a rate limit, the plugin's object permission, the user staying the same, a log row without
 * content, and no ability starting another one. No ability is destructive: apply and undo stay with a person in
 * wp-admin. No ARN server, no license, no own REST route and no MCP server of its own.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARNSmart_Free_AI_Abilities { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	/**
	 * Local names, families and namespaces: lowercase letters and digits in parts joined by single hyphens.
	 */
	const NAME_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

	const MAX_LOCAL     = 48;
	const MAX_FAMILY    = 32;
	const MAX_NAMESPACE = 32;
	const MAX_LABEL     = 80;
	const MAX_TEXT      = 400;
	const MAX_STRING    = 2000;
	const MAX_ITEMS     = 100;
	const MAX_DEPTH     = 8;
	const MAX_LIMIT     = 100000;

	/**
	 * Modes and the annotations WordPress gets for them; a plugin cannot change them.
	 */
	const MODES = array(
		'read'  => array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		),
		'draft' => array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		),
		'plan'  => array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		),
	);

	const REQUIRED = array( 'label', 'description', 'family', 'mode', 'capability', 'input_schema', 'output_schema', 'permission', 'execute' );
	const OPTIONAL = array( 'uses_ai', 'version', 'changes' );

	/**
	 * Hourly rate limits: calls of "read" abilities per user, of "draft" and "plan" abilities per user, all calls on the
	 * site. Each is at least 1; turning agents off is the separate site switch.
	 */
	const LIMITS = array(
		'read'  => 120,
		'write' => 30,
		'site'  => 500,
	);

	/**
	 * Calls over a limit that are logged per user and hour; later ones are refused without a row.
	 */
	const LIMITED_LOGS = 10;

	/**
	 * Output fields every "plan" ability returns: the common shape of a pending change.
	 */
	const PLAN_FIELDS = array( 'change_id', 'state', 'base_hash', 'diff', 'expires_at', 'review_url' );

	/**
	 * Namespaces a plugin cannot take: WordPress's own, the MCP Adapter's and the "arn" prefix of the ARN Pro plugins.
	 */
	const RESERVED = array( 'core', 'wp', 'wordpress', 'mcp', 'mcp-adapter', 'arn' );

	/**
	 * Schema keywords that are refused: composition, references and encoded content make the checks below incomplete.
	 */
	const REFUSED_KEYWORDS = array( '$ref', '$defs', 'definitions', 'allOf', 'anyOf', 'oneOf', 'not', 'patternProperties', 'dependencies', 'additionalItems', 'contentEncoding', 'contentMediaType' );

	const TYPES   = array( 'object', 'array', 'string', 'integer', 'number', 'boolean', 'null' );
	const FORMATS = array( 'uri', 'date-time', 'uuid', 'hex-color' );

	/**
	 * Checked definitions of this request, by kind ("enabled" for registration, "all" for the settings screen).
	 *
	 * @var array
	 */
	private static $catalogs = array();

	/**
	 * Products whose category this request registered.
	 *
	 * @var array
	 */
	private static $categories = array();

	/**
	 * Abilities this request registered: full name => product, local name and definition.
	 *
	 * @var array
	 */
	private static $registered = array();

	/**
	 * Whether an ARN Free AI ability is running in this request (an ability never starts another one).
	 *
	 * @var bool
	 */
	private static $running = false;

	/**
	 * Whether this WordPress has the Abilities API (6.9+).
	 *
	 * @return bool
	 */
	public static function supported() {
		return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' );
	}

	/**
	 * The site's AI agent settings: the site switch, the families turned on per product and the hourly limits.
	 *
	 * @return array enabled, families (product => family => true), limits (read, write, site).
	 */
	public static function settings() {
		$stored = ARNSmart_Free_AI::settings()['abilities'] ?? array();
		$stored = is_array( $stored ) ? $stored : array();

		$families = array();
		foreach ( (array) ( $stored['families'] ?? array() ) as $product => $list ) {
			$product = sanitize_key( (string) $product );
			foreach ( (array) $list as $family => $on ) {
				if ( '' !== $product && true === $on && 1 === preg_match( self::NAME_PATTERN, (string) $family ) ) {
					$families[ $product ][ (string) $family ] = true;
				}
			}
		}

		$limits = array();
		foreach ( self::LIMITS as $key => $default ) {
			$value          = (int) ( $stored['limits'][ $key ] ?? 0 );
			$limits[ $key ] = $value >= 1 && $value <= self::MAX_LIMIT ? $value : $default;
		}

		return array(
			'enabled'  => true === ( $stored['enabled'] ?? false ),
			'families' => $families,
			'limits'   => $limits,
		);
	}

	/**
	 * Whether one family of a product is turned on (the site switch included).
	 *
	 * @param array  $settings See settings().
	 * @param string $product  Product id.
	 * @param string $family   Family.
	 * @return bool
	 */
	public static function is_family_on( array $settings, $product, $family ) {
		return $settings['enabled'] && ! empty( $settings['families'][ $product ][ $family ] );
	}

	/**
	 * Whether any family is turned on: the log table is needed then.
	 *
	 * @return bool
	 */
	public static function wanted() {
		$settings = self::settings();

		return $settings['enabled'] && (bool) $settings['families'];
	}

	/**
	 * The checked definitions of the plugins that gave abilities, once per request and kind.
	 *
	 * For registration ($all false) only plugins with a family turned on are asked: while agents are off, no
	 * plugin's provider runs. The settings screen ($all true) asks every plugin, to list its families and the
	 * definitions that were refused.
	 *
	 * @param bool $all Every plugin (settings screen) or only those with a family turned on.
	 * @return array product => label, namespace, agent_changes, error, abilities (local name => definition), refused (local name => reason).
	 */
	public static function catalog( $all = false ) {
		$kind = $all ? 'all' : 'enabled';
		if ( isset( self::$catalogs[ $kind ] ) ) {
			return self::$catalogs[ $kind ];
		}

		$providers = (array) ( $GLOBALS['arnsmart_free_ai_abilities'] ?? array() );
		$products  = ARNSmart_Free_AI::products();
		$settings  = self::settings();
		$catalog   = array();
		$taken     = array();
		ksort( $providers );

		foreach ( $providers as $product => $provider ) {
			$product = sanitize_key( (string) $product );
			if ( '' === $product || isset( $catalog[ $product ] ) ) {
				continue;
			}
			if ( ! $all && ( ! $settings['enabled'] || empty( $settings['families'][ $product ] ) ) ) {
				continue;
			}

			$entry = array(
				'label'         => $products[ $product ]['label'] ?? $product,
				'namespace'     => '',
				'agent_changes' => '',
				'error'         => '',
				'abilities'     => array(),
				'refused'       => array(),
			);

			if ( ! isset( $products[ $product ] ) ) {
				$entry['error']      = __( 'The plugin is not registered with ARN Free AI.', 'arn-smart-ai-content-workspace' );
				$catalog[ $product ] = $entry;
				continue;
			}

			$namespace = $products[ $product ]['abilities_namespace'];
			$problem   = self::namespace_error( $namespace );
			if ( '' === $problem && isset( $taken[ $namespace ] ) ) {
				$problem = __( 'Another ARN Free plugin uses the same namespace.', 'arn-smart-ai-content-workspace' );
			}
			if ( '' !== $problem ) {
				$entry['error']      = $problem;
				$catalog[ $product ] = $entry;
				continue;
			}

			$taken[ $namespace ]    = true;
			$entry['namespace']     = $namespace;
			$entry['agent_changes'] = self::changes_url( $products[ $product ]['agent_changes'] );

			$definitions = null;
			if ( is_callable( $provider ) ) {
				try {
					$definitions = call_user_func( $provider );
				} catch ( Throwable $error ) {
					$definitions = null;
				}
			}
			if ( ! is_array( $definitions ) ) {
				$entry['error']      = __( 'The plugin did not give a list of abilities.', 'arn-smart-ai-content-workspace' );
				$catalog[ $product ] = $entry;
				continue;
			}

			foreach ( $definitions as $local => $definition ) {
				$local   = (string) $local;
				$checked = self::check( $local, $definition );
				if ( is_wp_error( $checked ) ) {
					$entry['refused'][ substr( sanitize_text_field( $local ), 0, 64 ) ] = $checked->get_error_message();
					continue;
				}
				$entry['abilities'][ $local ] = $checked;
			}

			$catalog[ $product ] = $entry;
		}

		self::$catalogs[ $kind ] = $catalog;

		return $catalog;
	}

	/**
	 * Whether an ARN Free plugin on this site offers abilities: the settings screen shows its AI agents section only then.
	 * A definition or a plugin that was refused counts too, so that the screen can say why. Before WordPress 6.9 no
	 * plugin's provider is called; a registered provider is enough.
	 *
	 * @return bool
	 */
	public static function offered() {
		if ( ! self::supported() ) {
			return ! empty( $GLOBALS['arnsmart_free_ai_abilities'] );
		}

		foreach ( self::catalog( true ) as $entry ) {
			if ( $entry['abilities'] || $entry['refused'] || '' !== $entry['error'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Forgets the definitions checked in this request (tests, and after the settings change).
	 */
	public static function forget() {
		self::$catalogs = array();
	}

	/**
	 * Why a namespace cannot be used, or an empty string. The namespace is the plugin's WordPress.org prefix, given as
	 * "abilities_namespace" to arnsmart_free_ai_register(); it cannot be one of WordPress's, the MCP Adapter's or start
	 * with "arn-", which belongs to the ARN Pro plugins.
	 *
	 * @param string $namespace Namespace.
	 * @return string
	 */
	public static function namespace_error( $namespace ) {
		$namespace = (string) $namespace;
		if ( '' === $namespace ) {
			return __( 'The plugin gave no namespace for its abilities.', 'arn-smart-ai-content-workspace' );
		}
		if ( strlen( $namespace ) < 3 || strlen( $namespace ) > self::MAX_NAMESPACE || 1 !== preg_match( self::NAME_PATTERN, $namespace ) ) {
			return __( 'The namespace of the abilities has an unexpected form.', 'arn-smart-ai-content-workspace' );
		}
		if ( in_array( $namespace, self::RESERVED, true ) || 0 === strpos( $namespace, 'arn-' ) ) {
			return __( 'The namespace of the abilities is reserved.', 'arn-smart-ai-content-workspace' );
		}

		return '';
	}

	/**
	 * The plugin's pending changes page as a wp-admin address, or an empty string. Only a page inside wp-admin is
	 * accepted ("admin.php?page=…" and the like), so the link cannot lead anywhere else.
	 *
	 * @param string $path Path relative to wp-admin.
	 * @return string
	 */
	private static function changes_url( $path ) {
		$path = (string) $path;
		if ( 1 !== preg_match( '/^[a-z0-9_-]+\.php(?:\?[A-Za-z0-9_=&.%-]*)?$/D', $path ) ) {
			return '';
		}

		return admin_url( $path );
	}

	/**
	 * Checks one definition and returns it normalized, or a WP_Error whose message says why it is refused.
	 *
	 * @param string $local      Local name.
	 * @param mixed  $definition Definition from the plugin.
	 * @return array|WP_Error
	 */
	public static function check( $local, $definition ) {
		$local = (string) $local;
		if ( strlen( $local ) > self::MAX_LOCAL || 1 !== preg_match( self::NAME_PATTERN, $local ) ) {
			return self::refused( __( 'The name has an unexpected form: lowercase letters, digits and single hyphens, at most 48 characters.', 'arn-smart-ai-content-workspace' ) );
		}
		if ( ! is_array( $definition ) ) {
			return self::refused( __( 'The definition is not a list of fields.', 'arn-smart-ai-content-workspace' ) );
		}

		$unknown = array_diff( array_keys( $definition ), self::REQUIRED, self::OPTIONAL );
		if ( $unknown ) {
			/* translators: %s: field names. */
			return self::refused( sprintf( __( 'Unknown fields: %s.', 'arn-smart-ai-content-workspace' ), implode( ', ', array_map( 'sanitize_key', array_map( 'strval', $unknown ) ) ) ) );
		}
		$missing = array_diff( self::REQUIRED, array_keys( $definition ) );
		if ( $missing ) {
			/* translators: %s: field names. */
			return self::refused( sprintf( __( 'Missing fields: %s.', 'arn-smart-ai-content-workspace' ), implode( ', ', $missing ) ) );
		}

		foreach ( array( 'label' => self::MAX_LABEL, 'description' => self::MAX_TEXT ) as $field => $max ) {
			if ( ! is_string( $definition[ $field ] ) || '' === trim( $definition[ $field ] ) || self::length( $definition[ $field ] ) > $max ) {
				/* translators: 1: field name, 2: most characters. */
				return self::refused( sprintf( __( 'The %1$s must be text of at most %2$d characters.', 'arn-smart-ai-content-workspace' ), $field, $max ) );
			}
		}

		$family = $definition['family'];
		if ( ! is_string( $family ) || strlen( $family ) > self::MAX_FAMILY || 1 !== preg_match( self::NAME_PATTERN, $family ) ) {
			return self::refused( __( 'The family has an unexpected form.', 'arn-smart-ai-content-workspace' ) );
		}
		if ( 0 !== strpos( $local, $family . '-' ) ) {
			return self::refused( __( 'The name must start with its family and a hyphen.', 'arn-smart-ai-content-workspace' ) );
		}

		$mode = $definition['mode'];
		if ( ! is_string( $mode ) || ! isset( self::MODES[ $mode ] ) ) {
			return self::refused( __( 'The mode must be read, draft or plan.', 'arn-smart-ai-content-workspace' ) );
		}

		$capability = $definition['capability'];
		if ( ! is_string( $capability ) || 1 !== preg_match( '/^[a-z0-9_]{1,64}$/D', $capability ) ) {
			return self::refused( __( 'The capability has an unexpected form.', 'arn-smart-ai-content-workspace' ) );
		}
		if ( isset( $definition['uses_ai'] ) && ! is_bool( $definition['uses_ai'] ) ) {
			return self::refused( __( 'uses_ai must be true or false.', 'arn-smart-ai-content-workspace' ) );
		}
		// Every user has these; an ability that changes the site, or spends the site owner's AI credit (1.1.4), needs a
		// real capability.
		if ( ( 'read' !== $mode || ! empty( $definition['uses_ai'] ) ) && in_array( $capability, array( 'read', 'exist', 'level_0' ), true ) ) {
			return self::refused( __( 'An ability that uses AI or creates drafts or pending changes needs a capability that subscribers do not have.', 'arn-smart-ai-content-workspace' ) );
		}

		foreach ( array( 'permission', 'execute' ) as $field ) {
			if ( ! is_callable( $definition[ $field ] ) ) {
				/* translators: %s: field name. */
				return self::refused( sprintf( __( 'The %s callback cannot be called.', 'arn-smart-ai-content-workspace' ), $field ) );
			}
		}

		$version = $definition['version'] ?? 1;
		if ( ! is_int( $version ) || $version < 1 ) {
			return self::refused( __( 'The version must be a whole number from 1.', 'arn-smart-ai-content-workspace' ) );
		}

		// "changes": the callbacks of the shared pending change store (ARNSmart_Free_AI_Changes), for plan abilities only.
		$changes = $definition['changes'] ?? array();
		if ( array_key_exists( 'changes', $definition ) ) {
			if ( 'plan' !== $mode ) {
				return self::refused( __( 'Only a plan ability can give changes.', 'arn-smart-ai-content-workspace' ) );
			}
			if ( ! is_array( $changes ) || array_diff( array_keys( $changes ), array( 'read', 'write', 'permission' ) ) || ! isset( $changes['read'], $changes['write'] )
				|| ! is_callable( $changes['read'] ) || ! is_callable( $changes['write'] ) || ( isset( $changes['permission'] ) && ! is_callable( $changes['permission'] ) ) ) {
				return self::refused( __( 'changes must give callable read and write entries and may give a callable permission entry.', 'arn-smart-ai-content-workspace' ) );
			}
		}

		foreach ( array( 'input_schema', 'output_schema' ) as $field ) {
			$problem = self::schema_error( $definition[ $field ], 0 );
			if ( '' === $problem && 'object' !== ( $definition[ $field ]['type'] ?? '' ) ) {
				$problem = __( 'the top level must be of type object', 'arn-smart-ai-content-workspace' );
			}
			if ( '' !== $problem ) {
				/* translators: 1: input_schema or output_schema, 2: reason. */
				return self::refused( sprintf( __( 'The %1$s is refused: %2$s.', 'arn-smart-ai-content-workspace' ), $field, $problem ) );
			}
		}

		if ( 'plan' === $mode ) {
			$output   = $definition['output_schema'];
			$required = (array) ( $output['required'] ?? array() );
			foreach ( self::PLAN_FIELDS as $field ) {
				if ( ! in_array( $field, $required, true ) || ! isset( $output['properties'][ $field ] ) ) {
					/* translators: %s: field names. */
					return self::refused( sprintf( __( 'A plan ability must return a pending change with these fields: %s.', 'arn-smart-ai-content-workspace' ), implode( ', ', self::PLAN_FIELDS ) ) );
				}
			}
		}

		$input = $definition['input_schema'];
		// An ability without required input runs without input too: WordPress then validates the empty object.
		if ( empty( $input['required'] ) && ! array_key_exists( 'default', $input ) ) {
			$input['default'] = array();
		}

		return array(
			'label'         => $definition['label'],
			'description'   => $definition['description'],
			'family'        => $family,
			'mode'          => $mode,
			'capability'    => $capability,
			'input_schema'  => $input,
			'output_schema' => $definition['output_schema'],
			'permission'    => $definition['permission'],
			'execute'       => $definition['execute'],
			'uses_ai'       => ! empty( $definition['uses_ai'] ),
			'version'       => $version,
			'changes'       => $changes,
		);
	}

	/**
	 * The checked definition of one ability of a plugin, by its full name, whether or not its family is turned on: a
	 * person's decision on a pending change (ARNSmart_Free_AI_Changes) needs its capability and "changes" callbacks. Null
	 * when the plugin or the definition is not there any more.
	 *
	 * @param string $product Product id.
	 * @param string $name    Full ability name.
	 * @return array|null
	 */
	public static function definition( $product, $name ) {
		$entry = self::catalog( true )[ (string) $product ] ?? null;
		if ( ! $entry || '' !== $entry['error'] || 0 !== strpos( (string) $name, $entry['namespace'] . '/' ) ) {
			return null;
		}

		return $entry['abilities'][ substr( (string) $name, strlen( $entry['namespace'] ) + 1 ) ] ?? null;
	}

	/**
	 * Why a schema node breaks the ARN rules, or an empty string: every object closes its properties
	 * ("additionalProperties": false), every string has a maxLength (at most 2000), every array a maxItems (at most
	 * 100) and one items schema, formats only from a short list, no composition, references or encoded content.
	 *
	 * @param mixed $schema Schema node.
	 * @param int   $depth  Depth of the node.
	 * @return string
	 */
	private static function schema_error( $schema, $depth ) {
		if ( ! is_array( $schema ) ) {
			return __( 'a schema is not a list of keywords', 'arn-smart-ai-content-workspace' );
		}
		if ( $depth > self::MAX_DEPTH ) {
			return __( 'the schema is nested too deep', 'arn-smart-ai-content-workspace' );
		}

		$refused = array_intersect( array_keys( $schema ), self::REFUSED_KEYWORDS );
		if ( $refused ) {
			/* translators: %s: schema keyword. */
			return sprintf( __( 'the keyword %s is not allowed', 'arn-smart-ai-content-workspace' ), (string) reset( $refused ) );
		}

		$types = isset( $schema['type'] ) ? (array) $schema['type'] : array();
		if ( ! $types || array_diff( $types, self::TYPES ) || count( $types ) !== count( array_filter( $types, 'is_string' ) ) ) {
			return __( 'every schema needs a known type', 'arn-smart-ai-content-workspace' );
		}

		if ( isset( $schema['enum'] ) && ( ! is_array( $schema['enum'] ) || ! $schema['enum'] || count( $schema['enum'] ) !== count( array_filter( $schema['enum'], 'is_scalar' ) ) ) ) {
			return __( 'an enum must be a list of single values', 'arn-smart-ai-content-workspace' );
		}

		if ( in_array( 'string', $types, true ) ) {
			$max = $schema['maxLength'] ?? null;
			if ( ! is_int( $max ) || $max < 1 || $max > self::MAX_STRING ) {
				return __( 'every string needs a maxLength of at most 2000', 'arn-smart-ai-content-workspace' );
			}
			if ( isset( $schema['format'] ) && ! in_array( $schema['format'], self::FORMATS, true ) ) {
				return __( 'the string format is not allowed', 'arn-smart-ai-content-workspace' );
			}
		}

		if ( in_array( 'array', $types, true ) ) {
			$max = $schema['maxItems'] ?? null;
			if ( ! is_int( $max ) || $max < 1 || $max > self::MAX_ITEMS ) {
				return __( 'every array needs a maxItems of at most 100', 'arn-smart-ai-content-workspace' );
			}
			if ( ! isset( $schema['items'] ) || ! is_array( $schema['items'] ) || array_key_exists( 0, $schema['items'] ) ) {
				return __( 'every array needs one items schema', 'arn-smart-ai-content-workspace' );
			}
			$problem = self::schema_error( $schema['items'], $depth + 1 );
			if ( '' !== $problem ) {
				return $problem;
			}
		}

		if ( in_array( 'object', $types, true ) ) {
			if ( ! array_key_exists( 'additionalProperties', $schema ) || false !== $schema['additionalProperties'] ) {
				return __( 'every object needs "additionalProperties": false', 'arn-smart-ai-content-workspace' );
			}
			$properties = $schema['properties'] ?? array();
			if ( ! is_array( $properties ) ) {
				return __( 'the properties of an object must be a list', 'arn-smart-ai-content-workspace' );
			}
			foreach ( $properties as $name => $property ) {
				if ( ! is_string( $name ) || 1 !== preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $name ) ) {
					return __( 'a property name has an unexpected form', 'arn-smart-ai-content-workspace' );
				}
				$problem = self::schema_error( $property, $depth + 1 );
				if ( '' !== $problem ) {
					return $problem;
				}
			}
			if ( isset( $schema['required'] ) && ( ! is_array( $schema['required'] ) || array_diff( $schema['required'], array_keys( $properties ) ) ) ) {
				return __( 'a required property is not defined', 'arn-smart-ai-content-workspace' );
			}
		}

		return '';
	}

	/**
	 * Registers one category per plugin that has at least one ability to register (on wp_abilities_api_categories_init).
	 * Nothing happens while no plugin gave abilities or no family is turned on.
	 */
	public static function register_categories() {
		if ( ! self::supported() || empty( $GLOBALS['arnsmart_free_ai_abilities'] ) ) {
			return;
		}

		$settings = self::settings();
		foreach ( self::catalog() as $product => $entry ) {
			if ( '' !== $entry['error'] || ! self::enabled( $settings, $product, $entry ) ) {
				continue;
			}
			// A namespace another plugin already uses as a category is left alone, and so are this plugin's abilities.
			if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( $entry['namespace'] ) ) {
				continue;
			}

			$category = wp_register_ability_category(
				$entry['namespace'],
				array(
					'label'       => $entry['label'],
					/* translators: %s: plugin name. */
					'description' => sprintf( __( 'Abilities of %s for AI agents. They create drafts and pending changes; publishing and applying stay with a person in wp-admin.', 'arn-smart-ai-content-workspace' ), $entry['label'] ),
				)
			);
			if ( $category ) {
				self::$categories[ $product ] = true;
			}
		}
	}

	/**
	 * Registers the abilities of the turned-on families (on wp_abilities_api_init). The REST and MCP flags are written
	 * one by one, so a future channel of WordPress does not open them by itself.
	 */
	public static function register_abilities() {
		if ( ! self::supported() || ! self::$categories ) {
			return;
		}

		$settings = self::settings();
		foreach ( self::catalog() as $product => $entry ) {
			if ( empty( self::$categories[ $product ] ) ) {
				continue;
			}

			foreach ( $entry['abilities'] as $local => $definition ) {
				$name = $entry['namespace'] . '/' . $local;
				if ( ! self::is_family_on( $settings, $product, $definition['family'] ) || ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) ) {
					continue;
				}

				$ability = wp_register_ability(
					$name,
					array(
						'label'               => $definition['label'],
						'description'         => $definition['description'],
						'category'            => $entry['namespace'],
						'input_schema'        => $definition['input_schema'],
						'output_schema'       => $definition['output_schema'],
						'permission_callback' => static function ( $input = null ) use ( $name ) {
							return self::permit( $name, $input );
						},
						'execute_callback'    => static function ( $input = null ) use ( $name ) {
							return self::execute( $name, $input );
						},
						'meta'                => array(
							'annotations'  => self::MODES[ $definition['mode'] ],
							'show_in_rest' => true,
							'mcp'          => array(
								'public' => true,
								'type'   => 'tool',
							),
							'arn'          => array(
								'product'  => $product,
								'family'   => $definition['family'],
								'mode'     => $definition['mode'],
								'contract' => ARNSmart_Free_AI::ABILITIES_CONTRACT,
								'version'  => $definition['version'],
							),
						),
					)
				);
				if ( $ability ) {
					self::$registered[ $name ] = array(
						'product'    => $product,
						'local'      => $local,
						'definition' => $definition,
					);
				}
			}
		}
	}

	/**
	 * Whether a plugin has at least one ability in a turned-on family.
	 *
	 * @param array  $settings See settings().
	 * @param string $product  Product id.
	 * @param array  $entry    Catalog entry.
	 * @return bool
	 */
	private static function enabled( array $settings, $product, array $entry ) {
		foreach ( $entry['abilities'] as $definition ) {
			if ( self::is_family_on( $settings, $product, $definition['family'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Permission callback of every ARN Free AI ability. Stops at the first refusal, in this order: the site and family
	 * switches, login, the definition's capability, the plugin's object permission. The rate limit is checked in
	 * execute(), so its refusal keeps the HTTP status 429 and its retry_after.
	 *
	 * @param string $name  Full ability name.
	 * @param mixed  $input Input, already validated by WordPress against the input schema.
	 * @return true|WP_Error
	 */
	public static function permit( $name, $input = null ) {
		$entry = self::$registered[ $name ] ?? null;
		if ( ! $entry ) {
			return self::disabled_error();
		}

		$error = self::access_error( $entry );
		if ( $error ) {
			return $error;
		}

		// After every REST response WordPress works out the "Allow" header (rest_send_allow_header() on rest_post_dispatch)
		// by asking the route's permission callback once for each HTTP method: those checks are answered, not logged, so
		// one refused call is one row and counts once toward the user's limit.
		$error = self::denied_error( $name, $entry, $input, ! doing_filter( 'rest_post_dispatch' ) );

		return $error ? $error : true;
	}

	/**
	 * Execute callback of every ARN Free AI ability: the log table must exist, the switches, login, capability and the
	 * plugin's object permission are checked again (WordPress 7.1's wp_ability_permission_result filter lets other code
	 * turn a refusal of permit() into a permission), then the rate limit, then the plugin's callback runs with the
	 * context. A thrown error becomes a general failure (its detail stays out of the answer and the log keeps only a
	 * code); the current user must be the same after the callback; a "plan" ability must return a pending change on this
	 * site's wp-admin; one log row is written. A call over the limit is logged as "rate_limited" only for the first few
	 * such calls of a user in an hour.
	 *
	 * @param string $name  Full ability name.
	 * @param mixed  $input Input, already validated by WordPress against the input schema.
	 * @return array|WP_Error
	 */
	public static function execute( $name, $input = null ) {
		if ( self::$running ) {
			return new WP_Error( 'arn_ai_ability_nested', __( 'An ability cannot start another ability.', 'arn-smart-ai-content-workspace' ), array( 'status' => 409 ) );
		}

		$entry = self::$registered[ $name ] ?? null;
		if ( ! $entry ) {
			return self::disabled_error();
		}
		if ( ! ARNSmart_Free_AI_Ability_Log::ready() ) {
			return new WP_Error( 'arn_ai_storage', __( 'The AI agent log of this site is not ready, so the ability did not run. An administrator opens Settings → ARN Free AI once to finish the setup.', 'arn-smart-ai-content-workspace' ), array( 'status' => 503 ) );
		}

		$error = self::access_error( $entry );
		if ( $error ) {
			return $error;
		}
		$error = self::denied_error( $name, $entry, $input, true );
		if ( $error ) {
			return $error;
		}
		$row = self::reserve( $name, $entry );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$definition = $entry['definition'];
		$context    = self::context( $name, $entry, true );
		$user       = get_current_user_id();
		$started    = microtime( true );
		$thrown     = false;

		self::$running = true;
		try {
			$result = call_user_func( $definition['execute'], is_array( $input ) ? $input : array(), $context );
		} catch ( Throwable $exception ) {
			$result = null;
			$thrown = true;
		} finally {
			self::$running = false;
			$context->close();
		}

		$outcome = 'ok';
		$code    = '';
		$answer  = $result;
		if ( get_current_user_id() !== $user ) {
			$outcome = 'failed';
			$code    = 'user_changed';
			$answer  = self::failed_error();
		} elseif ( $thrown ) {
			$outcome = 'failed';
			$code    = 'exception';
			$answer  = self::failed_error();
		} elseif ( is_wp_error( $result ) ) {
			$outcome = 'failed';
			$code    = (string) $result->get_error_code();
			$answer  = self::plugin_error( $result );
		} elseif ( ! is_array( $result ) ) {
			$outcome = 'invalid';
			$code    = 'not_array';
			$answer  = self::failed_error();
		} elseif ( 'plan' === $definition['mode'] && ! self::pending_change( $result ) ) {
			$outcome = 'invalid';
			$code    = 'not_pending';
			$answer  = self::failed_error();
		} else {
			if ( 'plan' === $definition['mode'] ) {
				$context->change( (string) $result['change_id'] );
			}
			// WordPress answers an output that breaks the schema with ability_invalid_output; the log says so too.
			if ( function_exists( 'rest_validate_value_from_schema' ) && is_wp_error( rest_validate_value_from_schema( $result, $definition['output_schema'], 'output' ) ) ) {
				$outcome = 'invalid';
				$code    = 'output_schema';
			}
		}

		$report = $context->report();
		ARNSmart_Free_AI_Ability_Log::finish(
			$row,
			array(
				'result'      => $outcome,
				'error_code'  => $code,
				'objects'     => $report['objects'] ?? '',
				'change_id'   => $report['change_id'] ?? '',
				'ai_requests' => $report['ai_requests'] ?? 0,
				'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
			)
		);

		return $answer;
	}

	/**
	 * Checks the rate limit and writes the call's log row under one lock, before the plugin's callback runs (1.1.4), so
	 * calls sent at the same moment count each other. The row says "failed / unfinished" until execute() completes it.
	 *
	 * @param string $name  Full ability name.
	 * @param array  $entry Registered ability.
	 * @return int|WP_Error The row's ID.
	 */
	private static function reserve( $name, array $entry ) {
		$lock = 'arnsmart_free_ai_ability_' . get_current_blog_id();
		if ( ! ARNSmart_Free_AI::lock( $lock ) ) {
			return new WP_Error( 'arn_ai_ability_busy', __( 'Too many abilities were started at the same moment. Try again shortly.', 'arn-smart-ai-content-workspace' ), array( 'status' => 503 ) );
		}

		try {
			ARNSmart_Free_AI_Ability_Log::forget();
			$error = self::limit_error( $entry );
			if ( $error ) {
				if ( ARNSmart_Free_AI_Ability_Log::counts( get_current_user_id() )['limited']['count'] < self::LIMITED_LOGS ) {
					self::log( $name, $entry, 'rate_limited', $error->get_error_code() );
				}

				return $error;
			}

			$row = self::log( $name, $entry, 'failed', 'unfinished' );

			return $row ? $row : new WP_Error( 'arn_ai_storage', __( 'The AI agent log of this site is not ready, so the ability did not run. An administrator opens Settings → ARN Free AI once to finish the setup.', 'arn-smart-ai-content-workspace' ), array( 'status' => 503 ) );
		} finally {
			ARNSmart_Free_AI::unlock( $lock );
		}
	}

	/**
	 * The first checks of every call: the site and family switches (read again, so a change in the same request
	 * counts) and login.
	 *
	 * @param array $entry Registered ability.
	 * @return WP_Error|null
	 */
	private static function access_error( array $entry ) {
		if ( ! self::is_family_on( self::settings(), $entry['product'], $entry['definition']['family'] ) ) {
			return self::disabled_error();
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'arn_ai_ability_login', __( 'Log in to use this ability.', 'arn-smart-ai-content-workspace' ), array( 'status' => 401 ) );
		}

		return null;
	}

	/**
	 * The checks after login, in permit() and again in execute(): the definition's capability, then the plugin's object
	 * permission.
	 *
	 * A refusal of a logged-in user is logged as "denied" with its code (no input) while that user is within the
	 * limit of the ability's kind; refused calls count toward it. Refusals before login are not logged. So neither
	 * visitors nor a refused user can fill the log. The plugin's refusal, a thrown error included, reaches the caller
	 * as one message and code whatever the reason, so "does not exist" and "not allowed" cannot be told apart; the
	 * plugin's own code is kept only in the log.
	 *
	 * @param string $name   Full ability name.
	 * @param array  $entry  Registered ability.
	 * @param mixed  $input  Input, already validated by WordPress against the input schema.
	 * @param bool   $record Whether a refusal is logged (not for WordPress's REST "Allow" header checks).
	 * @return WP_Error|null
	 */
	private static function denied_error( $name, array $entry, $input, $record ) {
		$error  = null;
		$logged = '';
		if ( ! current_user_can( $entry['definition']['capability'] ) ) {
			$error  = new WP_Error( 'arn_ai_ability_capability', __( 'Your WordPress user cannot use this ability.', 'arn-smart-ai-content-workspace' ), array( 'status' => 403 ) );
			$logged = 'arn_ai_ability_capability';
		} else {
			try {
				$allowed = call_user_func( $entry['definition']['permission'], is_array( $input ) ? $input : array(), self::context( $name, $entry ) );
			} catch ( Throwable $thrown ) {
				$allowed = new WP_Error( 'exception' );
			}
			if ( true !== $allowed ) {
				$logged = is_wp_error( $allowed ) ? (string) $allowed->get_error_code() : '';
				$error  = new WP_Error( 'arn_ai_ability_object', __( 'You cannot use this item, or it does not exist.', 'arn-smart-ai-content-workspace' ), array( 'status' => 403 ) );
			}
		}

		if ( $error && $record && ! self::limit_error( $entry, true ) ) {
			self::log( $name, $entry, 'denied', '' !== $logged ? $logged : 'denied' );
		}

		return $error;
	}

	/**
	 * The rate limit error with the seconds until a call is possible again, or null.
	 *
	 * @param array $entry     Registered ability.
	 * @param bool  $user_only Only the user's limit of the ability's kind (whether a refusal is still logged).
	 * @return WP_Error|null
	 */
	private static function limit_error( array $entry, $user_only = false ) {
		if ( ! ARNSmart_Free_AI_Ability_Log::ready() ) {
			return null;
		}

		$limits = self::settings()['limits'];
		$counts = ARNSmart_Free_AI_Ability_Log::counts( get_current_user_id() );
		$bucket = 'read' === $entry['definition']['mode'] ? 'read' : 'write';

		foreach ( $user_only ? array( $bucket ) : array( $bucket, 'site' ) as $key ) {
			if ( $counts[ $key ]['count'] < $limits[ $key ] ) {
				continue;
			}

			$retry = $counts[ $key ]['oldest'] ? $counts[ $key ]['oldest'] + HOUR_IN_SECONDS - time() : HOUR_IN_SECONDS;
			$retry = max( 1, min( HOUR_IN_SECONDS, $retry ) );

			return new WP_Error(
				'arn_ai_ability_rate_limited',
				/* translators: %d: seconds. */
				sprintf( __( 'Too many ability calls in the last hour. Try again in %d seconds.', 'arn-smart-ai-content-workspace' ), $retry ),
				array(
					'status'      => 429,
					'retry_after' => $retry,
				)
			);
		}

		return null;
	}

	/**
	 * Whether a "plan" result is a pending change of this site: its state is "pending", its change id has the allowed
	 * form and its review address is a wp-admin page of this site.
	 *
	 * @param array $result Result of the plugin's callback.
	 * @return bool
	 */
	private static function pending_change( array $result ) {
		return 'pending' === ( $result['state'] ?? '' )
			&& 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', (string) ( $result['change_id'] ?? '' ) )
			&& is_string( $result['review_url'] ?? null )
			&& 0 === strpos( $result['review_url'], admin_url() );
	}

	/**
	 * The context of one call. Only the execute callback's context sends AI requests and creates pending changes; the
	 * permission callback's context only reads.
	 *
	 * @param string $name      Full ability name.
	 * @param array  $entry     Registered ability.
	 * @param bool   $executing Whether the context is for the execute callback.
	 * @return ARNSmart_Free_AI_Ability_Context
	 */
	private static function context( $name, array $entry, $executing = false ) {
		return new ARNSmart_Free_AI_Ability_Context(
			array(
				'product'      => $entry['product'],
				'ability'      => $name,
				'local'        => $entry['local'],
				'user_id'      => get_current_user_id(),
				'app_password' => self::app_password(),
				'transport'    => self::transport(),
				'uses_ai'      => $entry['definition']['uses_ai'],
				'changes'      => $entry['definition']['changes'],
				'executing'    => $executing,
			)
		);
	}

	/**
	 * UUID of the application password the request was authenticated with, or an empty string.
	 *
	 * @return string
	 */
	private static function app_password() {
		$uuid = function_exists( 'rest_get_authenticated_app_password' ) ? (string) rest_get_authenticated_app_password() : '';

		return 1 === preg_match( '/^[a-f0-9-]{36}$/D', $uuid ) ? $uuid : '';
	}

	/**
	 * How the call came in: cli (WP-CLI, also the MCP Adapter's STDIO server), mcp (the MCP Adapter's HTTP route),
	 * rest (another REST route, such as wp-abilities/v1) or php. Information only.
	 *
	 * @return string
	 */
	private static function transport() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$route = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) ? (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ) : '';

			return 0 === strpos( ltrim( $route, '/' ), 'mcp/' ) ? 'mcp' : 'rest';
		}

		return 'php';
	}

	/**
	 * Writes one log row for a call.
	 *
	 * @param string $name    Full ability name.
	 * @param array  $entry   Registered ability.
	 * @param string $outcome denied, rate_limited or failed.
	 * @param string $code    Error code.
	 * @return int The row's ID, or 0.
	 */
	private static function log( $name, array $entry, $outcome, $code ) {
		return ARNSmart_Free_AI_Ability_Log::write(
			array(
				'product'      => $entry['product'],
				'ability'      => $name,
				'mode'         => $entry['definition']['mode'],
				'user_id'      => get_current_user_id(),
				'app_password' => self::app_password(),
				'transport'    => self::transport(),
				'result'       => $outcome,
				'error_code'   => $code,
			)
		);
	}

	/**
	 * The plugin's own error, passed on with its code and a plain, short message only.
	 *
	 * @param WP_Error $error The plugin's error.
	 * @return WP_Error
	 */
	private static function plugin_error( $error ) {
		$code    = sanitize_key( (string) $error->get_error_code() );
		$message = wp_strip_all_tags( (string) $error->get_error_message() );
		$data    = $error->get_error_data();
		$status  = is_array( $data ) && is_int( $data['status'] ?? null ) && $data['status'] >= 400 && $data['status'] < 600 ? $data['status'] : 400;

		return new WP_Error(
			'' !== $code ? $code : 'arn_ai_ability_failed',
			'' !== $message ? substr( $message, 0, 300 ) : __( 'The ability could not finish.', 'arn-smart-ai-content-workspace' ),
			array( 'status' => $status )
		);
	}

	/**
	 * The general failure answer.
	 *
	 * @return WP_Error
	 */
	private static function failed_error() {
		return new WP_Error( 'arn_ai_ability_failed', __( 'The ability could not finish.', 'arn-smart-ai-content-workspace' ), array( 'status' => 500 ) );
	}

	/**
	 * The answer while the ability's family or the site switch is off.
	 *
	 * @return WP_Error
	 */
	private static function disabled_error() {
		return new WP_Error( 'arn_ai_ability_disabled', __( 'This ability is turned off on this site.', 'arn-smart-ai-content-workspace' ), array( 'status' => 403 ) );
	}

	/**
	 * A refused definition.
	 *
	 * @param string $reason Why.
	 * @return WP_Error
	 */
	private static function refused( $reason ) {
		return new WP_Error( 'arnsmart_free_ai_ability_definition', $reason );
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
