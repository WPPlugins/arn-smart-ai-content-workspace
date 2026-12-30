<?php
defined('ABSPATH') || exit;

/**
 * The About screen: review and support links, the Pro plugin and the other ARN Smart products.
 * Every image comes from the package; nothing is requested from another server until a link is clicked.
 */
final class ARNSMTAICW_About {
    public static function render(): void {
        $data = require ARNSMTAICW_PATH . 'includes/about-data.php';
        self::rate($data);
        self::pro($data['pro']);
        self::products($data['products']);
    }

    private static function rate(array $data): void {
        $support = 'https://wordpress.org/support/plugin/' . $data['slug'] . '/';
        echo '<section class="arnsmtaicw-card arnsmtaicw-about arnsmtaicw-rate">';
        /* translators: %s: plugin name. */
        echo '<div><h2>' . esc_html(sprintf(__('Rate %s', 'arn-smart-ai-content-workspace'), $data['plugin'])) . '</h2>';
        echo '<p>' . esc_html($data['rate']) . '</p></div>';
        echo '<p class="arnsmtaicw-actions">';
        self::link($support . 'reviews/#new-post', __('Write a review', 'arn-smart-ai-content-workspace'), 'button button-primary');
        self::link($support, __('Get support', 'arn-smart-ai-content-workspace'), 'button');
        echo '</p></section>';
    }

    private static function pro(array $pro): void {
        echo '<section class="arnsmtaicw-card arnsmtaicw-about arnsmtaicw-more"><div>';
        /* translators: %s: name of the Pro plugin. */
        echo '<h2>' . esc_html(sprintf(__('Get more with %s', 'arn-smart-ai-content-workspace'), $pro['name'])) . '</h2>';
        echo '<p>' . esc_html($pro['lead']) . '</p><ul>';
        foreach ($pro['points'] as $text) {
            echo '<li>' . wp_kses($text, ['strong' => []]) . '</li>';
        }
        echo '</ul>';
        self::link($pro['url'], self::see($pro['name']), 'button button-primary');
        echo '</div>';
        self::image($pro['image'], $pro['alt'], $pro['width'], $pro['height']);
        echo '</section>';
    }

    private static function products(array $products): void {
        echo '<section class="arnsmtaicw-card arnsmtaicw-about">';
        echo '<h2>' . esc_html__('More from ARN Smart', 'arn-smart-ai-content-workspace') . '</h2>';
        echo '<p>' . esc_html__('Each product works on its own.', 'arn-smart-ai-content-workspace') . '</p>';
        echo '<div class="arnsmtaicw-products">';
        foreach ($products as $product) {
            $free = strpos($product['url'], 'https://wordpress.org/') === 0;
            echo '<div class="arnsmtaicw-product">';
            self::image($product['icon'], '', 52, 52);
            echo '<div><h3>' . esc_html($product['name']) . '</h3>';
            echo '<p>' . esc_html($product['text']) . '</p>';
            self::link($product['url'], $free ? __('Free on WordPress.org', 'arn-smart-ai-content-workspace') : self::see($product['name']));
            echo '</div></div>';
        }
        echo '</div></section>';
    }

    private static function see(string $name): string {
        /* translators: %s: product name. */
        return sprintf(__('See %s', 'arn-smart-ai-content-workspace'), $name);
    }

    /**
     * Prints a link that opens in a new tab. $label must already be translated.
     */
    private static function link(string $url, string $label, string $class = ''): void {
        echo '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a> ';
    }

    private static function image(string $file, string $alt, int $width, int $height): void {
        echo '<img src="' . esc_url(ARNSMTAICW_URL . 'assets/about/' . $file) . '" alt="' . esc_attr($alt) . '"';
        echo ' width="' . esc_attr((string) $width) . '" height="' . esc_attr((string) $height) . '">';
    }
}
