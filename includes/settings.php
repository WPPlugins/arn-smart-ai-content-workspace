<?php
defined('ABSPATH') || exit;

/**
 * Plugin settings: the external service consent and the uninstall choice. The AI provider,
 * API key and model are kept by ARN Free AI (Settings → ARN Free AI).
 */
final class ARNSMTAICW_Settings {
    public const OPTION = 'arnsmtaicw_settings';

    /**
     * AI fields stored by the pre-release builds. ARN Free AI moves them and then removes them.
     */
    private const LEGACY_AI_FIELDS = ['provider', 'model', 'key'];

    private const LEGACY_PROVIDERS = ['openai', 'deepseek', 'kimi'];

    public static function get(): array {
        $stored = get_option(self::OPTION, []);
        $defaults = [
            'consent' => false,
            'purge' => false,
        ];

        return array_merge($defaults, is_array($stored) ? $stored : []);
    }

    public static function save(array $input): void {
        // A checkbox sends '1' or nothing. A list or another value is a malformed form: nothing
        // is saved, instead of switching the consent or the data removal off.
        foreach (['consent', 'purge'] as $field) {
            if (isset($input[$field]) && !in_array($input[$field], ['1', 1, true], true)) {
                throw new InvalidArgumentException(esc_html__('The settings form has a malformed field. Nothing was changed.', 'arn-smart-ai-content-workspace'));
            }
        }
        // Fields of a pre-release build that are not moved yet stay until ARN Free AI removes them.
        $settings = self::get();
        $settings['consent'] = in_array($input['consent'] ?? null, ['1', 1, true], true);
        $settings['purge'] = in_array($input['purge'] ?? null, ['1', 1, true], true);

        update_option(self::OPTION, $settings, false);
    }

    /**
     * Whether AI settings of a pre-release build are still stored; only then is the migration offered.
     */
    public static function has_legacy_ai(): bool {
        $stored = get_option(self::OPTION, []);

        return is_array($stored) && array_intersect_key($stored, array_flip(self::LEGACY_AI_FIELDS));
    }

    /**
     * Migration callback for ARN Free AI: the provider and model of a pre-release build. ARN Free AI then
     * removes the fields listed in cleanup. The API key of that build is not moved (it was never published):
     * the administrator enters the key under Settings → ARN Free AI.
     */
    public static function legacy_ai(): array {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $legacy = [
            'cleanup' => [
                'options' => [
                    self::OPTION => self::LEGACY_AI_FIELDS,
                ],
            ],
        ];

        $provider = sanitize_key((string) ($stored['provider'] ?? ''));
        if (!in_array($provider, self::LEGACY_PROVIDERS, true)) {
            return $legacy;
        }

        $legacy['engine'] = 'direct';
        $legacy['text_provider'] = $provider;
        $legacy['providers'] = [
            $provider => [
                'model' => (string) ($stored['model'] ?? ''),
            ],
        ];

        return $legacy;
    }
}
