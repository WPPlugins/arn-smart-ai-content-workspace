<?php
/**
 * ARN Free server check (ORT-118 item 8): one WordPress Site Health row that compares the server with the ARN Smart
 * minimum values. It only reads settings; it writes no file and no option. Several ARN Smart free plugins may carry a
 * copy: each copy's class carries its product's own prefix, and all copies use the same Site Health test key, so the
 * row appears once. A site with an ARN Pro plugin on ARN Core 3.4.0 or later gets Core's own row (with ARN Center →
 * Performance), so this row stays away there.
 *
 * The values are ARN Core's minimum column (ARN_Core_Performance, runtime/performance.php); change them together.
 * Each product's copy differs only in its text domain and in the class name's prefix: the canonical "ARN" becomes the
 * product's own prefix (for example ARNSMIMO), since WordPress.org reads "ARN" as a three-letter prefix and refuses it
 * (tools/distribute-runtime.ps1).
 */

defined('ABSPATH') || exit;

final class ARNSMTAICW_Free_Server_Check {
    public const VERSION = '1.0.0';
    public const TEST = 'arnsmart_free_server_settings';

    /** PHP settings and their minimum (ARN Core 3.4.0, ARN_Core_Performance::PHP_SETTINGS, first column). */
    public const PHP_SETTINGS = [
        'memory_limit' => '256M',
        'upload_max_filesize' => '64M',
        'post_max_size' => '64M',
        'max_execution_time' => '120',
        'max_input_time' => '300',
        'max_input_vars' => '3000',
    ];
    public const PHP_VERSION_MIN = '8.1';
    public const MYSQL_MIN = '8.0';
    public const MARIADB_MIN = '10.6';

    /** @var bool */
    private static $booted = false;

    /** Adds the Site Health row once, whichever product's copy calls first. */
    public static function boot(): void {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        add_filter('site_status_tests', [self::class, 'tests']);
    }

    /** @param mixed $tests */
    public static function tests($tests) {
        if (!is_array($tests) || class_exists('ARN_Core_Performance', false)) {
            return $tests;
        }
        $tests['direct'][self::TEST] = [
            'label' => __('Server settings for ARN Smart plugins', 'arn-smart-ai-content-workspace'),
            'test' => [self::class, 'test'],
        ];
        return $tests;
    }

    /** The Site Health result. */
    public static function test(): array {
        $below = [];
        foreach (self::below() as $row) {
            /* translators: 1: a server setting, such as "memory_limit"; 2: its value now; 3: the minimum value. */
            $below[] = sprintf(__('%1$s is %2$s; at least %3$s is needed.', 'arn-smart-ai-content-workspace'), $row[0], $row[1], $row[2]);
        }
        $result = [
            'label' => $below === [] ? __('The server settings meet the ARN Smart minimum', 'arn-smart-ai-content-workspace') : __('Some server settings are below the ARN Smart minimum', 'arn-smart-ai-content-workspace'),
            'status' => $below === [] ? 'good' : 'recommended',
            'badge' => ['label' => __('Performance', 'arn-smart-ai-content-workspace'), 'color' => 'blue'],
            'description' => '<p>' . esc_html__('Page builders, shops and the ARN Smart plugins need enough memory, upload size and time; below these values pages build slowly and large uploads fail.', 'arn-smart-ai-content-workspace') . '</p>',
            'actions' => '',
            'test' => self::TEST,
        ];
        if ($below !== []) {
            $result['description'] .= '<ul><li>' . implode('</li><li>', array_map('esc_html', $below)) . '</li></ul>';
            $result['actions'] = '<p>' . esc_html__('Your hosting control panel or your host can raise these values.', 'arn-smart-ai-content-workspace') . '</p>';
        }
        return $result;
    }

    /** The settings below the minimum: [label, now, minimum] each. */
    public static function below(): array {
        $rows = [];
        foreach (self::PHP_SETTINGS as $name => $min) {
            $now = $name === 'memory_limit' ? self::front_memory() : self::ini_value($name);
            if ($now !== '' && self::is_below($name, $now, $min)) {
                $rows[] = [$name, $now, $min];
            }
        }
        if (version_compare(PHP_VERSION, self::PHP_VERSION_MIN, '<')) {
            $rows[] = [__('PHP version', 'arn-smart-ai-content-workspace'), PHP_VERSION, self::PHP_VERSION_MIN];
        }
        $database = self::database();
        if ($database !== [] && version_compare($database[1], $database[2], '<')) {
            $rows[] = [__('Database', 'arn-smart-ai-content-workspace'), $database[0] . ' ' . $database[1], $database[0] . ' ' . $database[2]];
        }
        if (!self::opcache()) {
            $rows[] = ['OPcache', __('Off', 'arn-smart-ai-content-workspace'), __('On', 'arn-smart-ai-content-workspace')];
        }
        if (!self::https()) {
            $rows[] = ['HTTPS', __('Off', 'arn-smart-ai-content-workspace'), __('On', 'arn-smart-ai-content-workspace')];
        }
        return $rows;
    }

    /** Whether a PHP setting is below its minimum; 0 or -1 is no limit (max_input_vars 0 is not). */
    private static function is_below(string $name, string $now, string $min): bool {
        $value = self::number($name, $now);
        if ($value === -1 || ($value === 0 && $name !== 'max_input_vars')) {
            return false;
        }
        return $value < self::number($name, $min);
    }

    /** A setting as a number: bytes for sizes, otherwise the integer; -1 is no limit. */
    private static function number(string $name, string $value): int {
        if (in_array($name, ['memory_limit', 'upload_max_filesize', 'post_max_size'], true)) {
            return (int) wp_convert_hr_to_bytes($value);
        }
        return (int) $value;
    }

    /** A PHP setting of this request as php.ini writes it; max_input_time -1 is the execution time limit. */
    private static function ini_value(string $name): string {
        $value = (string) ini_get($name);
        if ($name === 'max_input_time' && $value === '-1') {
            return (string) ini_get('max_execution_time');
        }
        return $value;
    }

    /** The front-end memory limit: PHP's configured value, or WP_MEMORY_LIMIT where it is higher. */
    private static function front_memory(): string {
        $php = (string) ini_get('memory_limit');
        if (is_admin() && function_exists('get_cfg_var')) {
            // wp-admin raised its own limit (WP_MAX_MEMORY_LIMIT); the front end starts from PHP's configured value.
            $configured = get_cfg_var('memory_limit');
            $php = is_string($configured) && $configured !== '' ? $configured : $php;
        }
        $wp = defined('WP_MEMORY_LIMIT') ? (string) WP_MEMORY_LIMIT : '';
        if ($wp === '' || wp_convert_hr_to_bytes($php) === -1) {
            return $php;
        }
        return wp_convert_hr_to_bytes($wp) > wp_convert_hr_to_bytes($php) ? $wp : $php;
    }

    /** [name, version, minimum] of the database server, or [] when unknown. */
    private static function database(): array {
        global $wpdb;
        $info = '';
        if (is_object($wpdb) && method_exists($wpdb, 'db_server_info')) {
            $info = (string) $wpdb->db_server_info();
        }
        $maria = stripos($info, 'mariadb') !== false;
        // MariaDB may answer "5.5.5-10.11.6-MariaDB": the real version follows the compatibility prefix.
        if (!preg_match('/(?:5\.5\.5-)?(\d+\.\d+(?:\.\d+)?)/', $info, $match)) {
            return [];
        }
        return $maria ? ['MariaDB', $match[1], self::MARIADB_MIN] : ['MySQL', $match[1], self::MYSQL_MIN];
    }

    /** Whether OPcache serves this site's PHP files. */
    private static function opcache(): bool {
        if (function_exists('opcache_get_status')) {
            $status = @opcache_get_status(false); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- opcache.restrict_api may refuse the status; then the setting decides.
            if (is_array($status)) {
                return !empty($status['opcache_enabled']);
            }
        }
        return (bool) filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN);
    }

    /** Whether the site's address uses HTTPS. */
    private static function https(): bool {
        if (function_exists('wp_is_using_https')) {
            return wp_is_using_https();
        }
        return strpos((string) home_url('/'), 'https://') === 0;
    }
}

ARNSMTAICW_Free_Server_Check::boot();
