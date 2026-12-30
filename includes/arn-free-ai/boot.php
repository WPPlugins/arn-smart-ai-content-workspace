<?php
/**
 * ARN Free AI boot for the elected copy.
 *
 * wp-admin (admin-ajax and admin-post included), cron and WP-CLI register the
 * admin hooks at once; visitor and REST requests load classes on first use.
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		static $files = array(
			'ARNSmart_Free_AI'                 => 'class-arn-free-ai.php',
			'ARNSmart_Free_AI_Abilities'       => 'class-arn-free-ai-abilities.php',
			'ARNSmart_Free_AI_Ability_Context' => 'class-arn-free-ai-ability-context.php',
			'ARNSmart_Free_AI_Ability_Log'     => 'class-arn-free-ai-ability-log.php',
			'ARNSmart_Free_AI_Admin'           => 'class-arn-free-ai-admin.php',
			'ARNSmart_Free_AI_Changes'         => 'class-arn-free-ai-changes.php',
			'ARNSmart_Free_AI_Legacy'          => 'class-arn-free-ai-legacy.php',
			'ARNSmart_Free_AI_Media'           => 'class-arn-free-ai-media.php',
			'ARNSmart_Free_AI_Migration'       => 'class-arn-free-ai-migration.php',
			'ARNSmart_Free_AI_Providers'       => 'class-arn-free-ai-providers.php',
			'ARNSmart_Free_AI_Usage'           => 'class-arn-free-ai-usage.php',
			'ARNSmart_Free_AI_Vault'           => 'class-arn-free-ai-vault.php',
			'ARNSmart_Free_AI_WordPress'       => 'class-arn-free-ai-wordpress.php',
		);

		if ( isset( $files[ $class ] ) ) {
			require_once __DIR__ . '/' . $files[ $class ];
		}
	}
);

// The data of ARN Free AI 1.0 is copied to the 1.1.0 names once (see class-arn-free-ai-legacy.php).
ARNSmart_Free_AI_Legacy::adopt();

if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	ARNSmart_Free_AI_Admin::boot();
}

// AI agent abilities (WordPress 6.9+). These hooks run only when WordPress prepares its abilities registry; the bridge
// class loads then. WordPress before 6.9 has no Abilities API: nothing is added and no plugin's provider is called.
if ( function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' ) ) {
	add_action( 'wp_abilities_api_categories_init', array( 'ARNSmart_Free_AI_Abilities', 'register_categories' ) );
	add_action( 'wp_abilities_api_init', array( 'ARNSmart_Free_AI_Abilities', 'register_abilities' ) );
}
