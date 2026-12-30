<?php
defined('ABSPATH') || exit;

/**
 * The content of the About screen. Other ARN Free plugins use the same ARNSMTAICW_About class with their own data.
 * The "points" may hold a <strong> tag; product names are not translated.
 */
return [
    'plugin' => 'Contix',
    'slug' => 'arn-smart-ai-content-workspace',
    'rate' => __('Tell other authors how it worked for you.', 'arn-smart-ai-content-workspace'),
    'pro' => [
        'name' => 'Contix Pro',
        'url' => 'https://arnsmart.com/contix/',
        'lead' => __('A separate plugin for sites that publish regularly.', 'arn-smart-ai-content-workspace'),
        'points' => [
            __('<strong>Your style</strong>, learned from posts you already published', 'arn-smart-ai-content-workspace'),
            __('<strong>Source check</strong>: sentences no source supports are listed', 'arn-smart-ai-content-workspace'),
            __('<strong>Already on your site?</strong> See it before you write the same post twice', 'arn-smart-ai-content-workspace'),
            __('<strong>Internal links</strong> suggested for every article', 'arn-smart-ai-content-workspace'),
            __('<strong>Cost shown</strong> before a run starts', 'arn-smart-ai-content-workspace'),
            __('<strong>Your workspaces come along</strong> from this plugin', 'arn-smart-ai-content-workspace'),
        ],
        'image' => 'contix-pro.webp',
        'width' => 984,
        'height' => 536,
        'alt' => __('Contix Pro: the last look at an article before the draft is created', 'arn-smart-ai-content-workspace'),
    ],
    'products' => [
        [
            'name' => 'Vendix Site Utilities',
            'icon' => 'vendix.png',
            'url' => 'https://wordpress.org/plugins/arn-smart-site-utilities-for-elementor/',
            'text' => __('Elementor widgets, header and footer builder, SEO and schema.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'WebPix Image Optimizer',
            'icon' => 'webpix.png',
            'url' => 'https://wordpress.org/plugins/arn-smart-image-optimizer/',
            'text' => __('WebP and AVIF images, made on your own server.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'Visioix Visitor Intent',
            'icon' => 'visioix.png',
            'url' => 'https://wordpress.org/plugins/arn-smart-visitor-intent/',
            'text' => __('Visitor intent, triggers, analytics and contact actions.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'Clonex Duplicate Post & Page',
            'icon' => 'clonex.png',
            'url' => 'https://wordpress.org/plugins/arn-smart-content-toolkit/',
            'text' => __('Copy posts and pages, find and replace.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'Linkix URL Manager',
            'icon' => 'linkix.png',
            'url' => 'https://wordpress.org/plugins/arnsmart-url-manager/',
            'text' => __('Short links, redirects, QR codes and local analytics.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'DualFix Database Cleanup',
            'icon' => 'dualfix.png',
            'url' => 'https://wordpress.org/plugins/arn-smart-cleanup-and-recovery/',
            'text' => __('Database cleanup with preview and recovery.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'SiteWatch',
            'icon' => 'sitewatch.png',
            'url' => 'https://arnsmart.com/sitewatch/',
            'text' => __('Account protection, plugin decisions and file review.', 'arn-smart-ai-content-workspace'),
        ],
        [
            'name' => 'Vendix Theme',
            'icon' => 'vendix-theme.png',
            'url' => 'https://wordpress.org/themes/vendix/',
            'text' => __('The WordPress theme made for Vendix and Elementor.', 'arn-smart-ai-content-workspace'),
        ],
    ],
];
