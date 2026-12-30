<?php
/**
 * ARN Free AI ability context: what a plugin's permission and execute callbacks learn about one ability call, and the
 * way they report the objects they touch, the pending change they create and the AI requests they send.
 *
 * The context never changes the current user and never stores an application password: it only reads the UUID that
 * WordPress gives for the password the request was authenticated with.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARNSmart_Free_AI_Ability_Context { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	/**
	 * Most objects one call reports for the log.
	 */
	const MAX_OBJECTS = 5;

	/**
	 * Product id.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * Full ability name, namespace/local-name.
	 *
	 * @var string
	 */
	private $ability;

	/**
	 * Local ability name.
	 *
	 * @var string
	 */
	private $local;

	/**
	 * Calling WordPress user.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * UUID of the application password the request was authenticated with, or an empty string.
	 *
	 * @var string
	 */
	private $app_password;

	/**
	 * rest, mcp, cli or php: information only, never a security decision.
	 *
	 * @var string
	 */
	private $transport;

	/**
	 * Whether the ability may use the site's AI connection.
	 *
	 * @var bool
	 */
	private $uses_ai;

	/**
	 * The definition's "changes" callbacks (plan abilities of the shared pending change store), or an empty array.
	 *
	 * @var array
	 */
	private $changes;

	/**
	 * Whether the execute callback is running: only then AI requests are sent and pending changes created.
	 *
	 * @var bool
	 */
	private $executing;

	/**
	 * Reported objects as "type:id".
	 *
	 * @var string[]
	 */
	private $objects = array();

	/**
	 * Reported pending change id.
	 *
	 * @var string
	 */
	private $change = '';

	/**
	 * AI requests sent through ai().
	 *
	 * @var int
	 */
	private $ai_requests = 0;

	/**
	 * Builds the context of one call.
	 *
	 * @param array $args product, ability, local, user_id, app_password, transport, uses_ai, changes, executing.
	 */
	public function __construct( array $args ) {
		$this->product      = (string) $args['product'];
		$this->ability      = (string) $args['ability'];
		$this->local        = (string) $args['local'];
		$this->user_id      = (int) $args['user_id'];
		$this->app_password = (string) $args['app_password'];
		$this->transport    = (string) $args['transport'];
		$this->uses_ai      = ! empty( $args['uses_ai'] );
		$this->changes      = is_array( $args['changes'] ?? null ) ? $args['changes'] : array();
		$this->executing    = ! empty( $args['executing'] );
	}

	/**
	 * Product id, for example "vendix".
	 *
	 * @return string
	 */
	public function product() {
		return $this->product;
	}

	/**
	 * Full ability name, for example "arnsmesu/page-draft".
	 *
	 * @return string
	 */
	public function ability() {
		return $this->ability;
	}

	/**
	 * The calling WordPress user.
	 *
	 * @return int
	 */
	public function user_id() {
		return $this->user_id;
	}

	/**
	 * UUID of the application password the request was authenticated with, or an empty string (cookie, WP-CLI).
	 *
	 * @return string
	 */
	public function app_password_uuid() {
		return $this->app_password;
	}

	/**
	 * How the call came in: rest, mcp, cli or php. Information only, never a security decision.
	 *
	 * @return string
	 */
	public function transport() {
		return $this->transport;
	}

	/**
	 * Reports an object the call touched, for the log (type and ID only, at most five per call).
	 *
	 * @param string $type Object type, for example "post".
	 * @param int    $id   Object ID.
	 */
	public function object( $type, $id ) {
		$type = substr( sanitize_key( (string) $type ), 0, 20 );
		$id   = absint( $id );
		if ( '' === $type || ! $id || count( $this->objects ) >= self::MAX_OBJECTS ) {
			return;
		}

		$entry = $type . ':' . $id;
		if ( ! in_array( $entry, $this->objects, true ) ) {
			$this->objects[] = $entry;
		}
	}

	/**
	 * Reports the pending change the call created, for the log.
	 *
	 * @param string $change_id The plugin's change id: letters, digits, "_" and "-", at most 64 characters.
	 */
	public function change( $change_id ) {
		$change_id = (string) $change_id;
		if ( 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $change_id ) ) {
			$this->change = $change_id;
		}
	}

	/**
	 * Sends one AI request through the site's ARN Free AI connection, for an ability defined with "uses_ai". The usual
	 * rules apply: the chosen engine, no automatic fallback, "AI allowed" and the monthly limits, the usage table.
	 *
	 * @param string $task     The plugin's name for the task. Usage is reported under the feature "ability-<local name>";
	 *                         the parameter keeps the signature of the bridge contract.
	 * @param array  $messages Messages, as for ARNSmart_Free_AI::request().
	 * @param array  $options  Options, as for ARNSmart_Free_AI::request().
	 * @return array|WP_Error
	 */
	public function ai( $task, array $messages, array $options = array() ) {
		if ( ! $this->uses_ai || ! $this->executing ) {
			return new WP_Error( 'arn_ai_ability_no_ai', __( 'This ability does not use the AI connection of the site.', 'arn-smart-ai-content-workspace' ) );
		}
		if ( '' === sanitize_key( (string) $task ) ) {
			return new WP_Error( 'arnsmart_free_ai_request', __( 'The plugin sent an AI request in an unsupported format.', 'arn-smart-ai-content-workspace' ) );
		}

		$this->ai_requests++;

		return ARNSmart_Free_AI::request( $this->product, 'ability-' . $this->local, $messages, $options );
	}

	/**
	 * Creates a pending change in the shared store, for a plan ability whose definition gives "changes". Nothing is
	 * changed until a person applies it on Settings → ARN Free AI → Agent changes. Returns the common plan output.
	 *
	 * @param string $target  The plugin's name for what changes, for example "design" or "template-12".
	 * @param array  $fields  Field key => array( 'label' => text, 'to' => planned value ).
	 * @param array  $options summary (text), groups (lists of field keys applied and undone together), preview_url.
	 * @return array|WP_Error
	 */
	public function plan( $target, array $fields, array $options = array() ) {
		if ( ! $this->executing || ! $this->changes ) {
			return new WP_Error( 'arn_ai_change_unavailable', __( 'This ability cannot create pending changes.', 'arn-smart-ai-content-workspace' ), array( 'status' => 500 ) );
		}

		$result = ARNSmart_Free_AI_Changes::create( $this, $this->changes, $target, $fields, $options );
		if ( is_array( $result ) ) {
			$this->change( $result['change_id'] );
		}

		return $result;
	}

	/**
	 * The plugin's pending changes the user may read (their own, or all with manage_options), newest first, 20 per page.
	 *
	 * @param string $state One state, or an empty string for all.
	 * @param int    $page  Page, from 1.
	 * @return array changes, page (see ARNSmart_Free_AI_Changes::list_output_schema()).
	 */
	public function changes( $state = '', $page = 1 ) {
		return ARNSmart_Free_AI_Changes::agent_list( $this->product, $this->user_id, (string) $state, (int) $page );
	}

	/**
	 * One pending change of the plugin in the common plan shape; the same error for a missing and a forbidden change.
	 *
	 * @param string $change_id Change ID.
	 * @return array|WP_Error
	 */
	public function change_preview( $change_id ) {
		return ARNSmart_Free_AI_Changes::agent_preview( $this->product, $this->user_id, (string) $change_id );
	}

	/**
	 * The execute callback has returned: from now on the context sends no AI request and creates no pending change.
	 * Used by ARNSmart_Free_AI_Abilities only.
	 */
	public function close() {
		$this->executing = false;
	}

	/**
	 * What the call reported, for the bridge's log row: objects ("type:id" joined by commas), the pending change id and
	 * the number of AI requests. Used by ARNSmart_Free_AI_Abilities only.
	 *
	 * @return array
	 */
	public function report() {
		return array(
			'objects'     => implode( ',', $this->objects ),
			'change_id'   => $this->change,
			'ai_requests' => $this->ai_requests,
		);
	}
}
