<?php
/**
 * ARN Free AI: a module bundled inside ARN Free plugins, not a separate plugin.
 *
 * Every bundled copy registers itself here; the highest version boots once on
 * plugins_loaded. The functions below are defined by whichever copy loads first,
 * so they only record data and keep the same behaviour for the whole contract 1.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'arnsmart_free_ai_register' ) ) {
	/**
	 * Registers a plugin that uses ARN Free AI.
	 *
	 * @param string $product Short product id, for example "vendix".
	 * @param array  $args    label, version, features (id => label), capabilities (text, image) and an optional migration callback.
	 */
	function arnsmart_free_ai_register( $product, array $args = array() ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin calls this one function.
		$GLOBALS['arnsmart_free_ai_products'][ (string) $product ] = $args; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared registry of the plugins that bundle ARN Free AI; all of them write to it.
	}
}

if ( ! function_exists( 'arnsmart_free_ai_register_abilities' ) ) {
	/**
	 * Gives ARN Free AI the AI agent abilities of a registered plugin (abilities bridge, contract 1, WordPress 6.9+).
	 *
	 * Only records data. The provider is called only while WordPress prepares its abilities registry and an
	 * administrator has turned on one of the plugin's families under Settings → ARN Free AI → AI agents, at most once
	 * per request (and on that screen, to list the families). Copies without the bridge do not define this function;
	 * a plugin checks function_exists( 'arnsmart_free_ai_register_abilities' ) and opens no abilities without it.
	 *
	 * @param string   $product  Product id given to arnsmart_free_ai_register().
	 * @param callable $provider Takes no arguments and returns local ability name => definition.
	 */
	function arnsmart_free_ai_register_abilities( $product, $provider ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin calls this one function.
		$GLOBALS['arnsmart_free_ai_abilities'][ (string) $product ] = $provider; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared registry of the ability providers of the plugins that bundle ARN Free AI; all of them write to it.
	}
}

if ( ! function_exists( 'arnsmart_free_ai_url' ) ) {
	/**
	 * Address of the shared Settings → ARN Free AI screen.
	 *
	 * @return string
	 */
	function arnsmart_free_ai_url() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Shared ARN Free AI library: every ARN Free plugin calls this one function.
		return admin_url( 'options-general.php?page=arnsmart-free-ai-settings' );
	}
}

$GLOBALS['arnsmart_free_ai_candidates'][ __DIR__ ] = '1.1.4'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared list of the bundled copies; the newest one is elected from it.

if ( empty( $GLOBALS['arnsmart_free_ai_loader_hook'] ) ) {
	$GLOBALS['arnsmart_free_ai_loader_hook'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared flag: only the first bundled copy adds the election hook.

	add_action(
		'plugins_loaded',
		static function () {
			$candidates = $GLOBALS['arnsmart_free_ai_candidates'];

			uksort(
				$candidates,
				static function ( $left, $right ) use ( $candidates ) {
					$order = version_compare( $candidates[ $right ], $candidates[ $left ] );

					return 0 !== $order ? $order : strcmp( $left, $right );
				}
			);

			// The elected copy decides what loads; see boot.php in that copy.
			require_once key( $candidates ) . '/boot.php';
		},
		1
	);
}
