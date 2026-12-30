<?php
/**
 * Plugin Name: Contix AI Content Workspace – From Notes to Draft
 * Plugin URI: https://arnsmart.com/contix
 * Description: Research notes, content planning and AI-assisted section writing through a WordPress draft.
 * Version: 1.0.0
 * Author: ARN Smart
 * Author URI: https://arnsmart.com
 * Text Domain: arn-smart-ai-content-workspace
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
defined('ABSPATH') || exit;

define('ARNSMTAICW_VERSION', '1.0.0');
define('ARNSMTAICW_PATH', plugin_dir_path(__FILE__));
define('ARNSMTAICW_URL', plugin_dir_url(__FILE__));

// The translations bundled in the languages folder; a language pack installed from WordPress.org takes precedence.
// Priority 0 runs before the ARN Free AI registration below, whose feature labels are translated.
add_action('init', static function (): void {
    load_plugin_textdomain('arn-smart-ai-content-workspace', false, dirname(plugin_basename(__FILE__)) . '/languages');
}, 0);

/**
 * A site or user in a regional variant the plugin is not translated into (pt_PT, es_MX, fr_CA, de_CH, nl_BE …) reads
 * the bundled translation of the same language (pt_BR, es_ES, fr_FR, de_DE, nl_NL) when the languages folder has no file
 * for the locale itself. Only this plugin's text domain and its own languages folder: language packs in
 * wp-content/languages and other plugins are read as WordPress asks for them.
 *
 * @param mixed $file   The translation file WordPress is about to read.
 * @param mixed $domain The text domain.
 * @return mixed The file to read.
 */
function arnsmtaicw_regional_file($file, $domain) {
    if ($domain !== 'arn-smart-ai-content-workspace' || !is_string($file) || is_readable($file)) {
        return $file;
    }
    if (!preg_match('/^arn-smart-ai-content-workspace-([a-z]{2,3})((?:_[A-Za-z0-9]+)*)\.mo$/D', basename($file), $parts)) {
        return $file;
    }
    $regional = [
        'de' => 'de_DE',
        'es' => 'es_ES',
        'fr' => 'fr_FR',
        'nl' => 'nl_NL',
        'pt' => 'pt_BR',
    ];
    if (!isset($regional[$parts[1]]) || $regional[$parts[1]] === $parts[1] . $parts[2]) {
        return $file;
    }
    $folder = realpath(dirname($file));
    if ($folder === false || realpath(ARNSMTAICW_PATH . 'languages') !== $folder) {
        return $file;
    }
    $fallback = dirname($file) . '/arn-smart-ai-content-workspace-' . $regional[$parts[1]] . '.mo';

    return is_readable($fallback) ? $fallback : $file;
}
add_filter('load_textdomain_mofile', 'arnsmtaicw_regional_file', 10, 2);

// The Site Health row that compares the server with the values ARN Smart plugins need.
require_once ARNSMTAICW_PATH . 'includes/arn-free-health/class-arn-free-server-check.php';

// The private post type and the ARN Free AI registration run on every request; the workspace screens are admin-only.
require_once ARNSMTAICW_PATH . 'includes/workflow.php';
add_action('init', ['ARNSMTAICW_Workflow', 'register']);

if (is_admin()) {
    require_once ARNSMTAICW_PATH . 'includes/settings.php';
    require_once ARNSMTAICW_PATH . 'includes/provider.php';
    require_once ARNSMTAICW_PATH . 'includes/about.php';
    require_once ARNSMTAICW_PATH . 'includes/admin.php';

    add_action('plugins_loaded', static function (): void {
        (new ARNSMTAICW_Admin())->register();
    });
}

// ARN Free AI holds the AI connection (provider, API key, model, usage) shared by ARN Free plugins.
// The bundled copy is loaded while this file loads, so that plugins_loaded can elect the copy that runs.
require_once ARNSMTAICW_PATH . 'includes/arn-free-ai/loader.php';

// The registration waits for init because its feature labels are translated: WordPress 6.7+ warns about
// translations loaded earlier. ARN Free AI reads registrations only from admin_init, admin_menu or a request.
add_action('init', static function (): void {
    arnsmart_free_ai_register('contix', [
        'label' => 'Contix AI Content Workspace',
        'version' => ARNSMTAICW_VERSION,
        'features' => [
            'research' => __('Research summary', 'arn-smart-ai-content-workspace'),
            'plan' => __('Content plan', 'arn-smart-ai-content-workspace'),
            'section' => __('Section writing', 'arn-smart-ai-content-workspace'),
        ],
        'capabilities' => ['text'],
        // Offered only while the AI settings of a pre-release build are still stored; ARN Free AI removes them after the move.
        // The migration never runs during AJAX, so AJAX requests do not read the setting for it.
        'migration' => is_admin() && !wp_doing_ajax() && ARNSMTAICW_Settings::has_legacy_ai() ? ['ARNSMTAICW_Settings', 'legacy_ai'] : null,
    ]);
}, 0);
