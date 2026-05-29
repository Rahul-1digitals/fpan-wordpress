<?php

if (!defined('ABSPATH')) {
    exit;
}

class FPAN_Content_Type_Registry
{
    /** @var array<string, array<string, mixed>> */
    private static array $types = [];

    public static function boot(): void
    {
        self::load_types();
        add_action('init', [self::class, 'register_all']);
    }

    public static function activate(): void
    {
        self::load_types();
        self::register_all();
        flush_rewrite_rules();
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        if (empty(self::$types)) {
            self::load_types();
        }

        return self::$types;
    }

    private static function load_types(): void
    {
        $dir = FPAN_CONTENT_PATH . 'content-types';

        foreach (glob($dir . '/*.php') as $file) {
            $config = require $file;

            if (!is_array($config) || empty($config['post_type'])) {
                continue;
            }

            self::$types[$config['post_type']] = $config;
        }
    }

    public static function register_all(): void
    {
        foreach (self::$types as $config) {
            self::register_post_type($config);
            self::register_meta_fields($config);
        }
    }

    private static function register_post_type(array $config): void
    {
        $post_type = $config['post_type'];
        $labels = $config['labels'] ?? [
            'name'          => ucfirst($post_type),
            'singular_name' => ucfirst($post_type),
        ];

        $args = [
            'labels'             => $labels,
            'public'             => true,
            'show_in_rest'       => true,
            'rest_base'          => $post_type,
            'has_archive'        => $config['has_archive'] ?? false,
            'rewrite'            => $config['rewrite'] ?? ['slug' => $post_type],
            'supports'           => $config['supports'] ?? ['title', 'editor'],
            'menu_icon'          => $config['menu_icon'] ?? 'dashicons-admin-post',
            'capability_type'    => 'post',
        ];

        if (!empty($config['template'])) {
            $args['template'] = $config['template'];
        }

        if (array_key_exists('template_lock', $config)) {
            $args['template_lock'] = $config['template_lock'];
        }

        register_post_type($post_type, $args);
    }

    private static function register_meta_fields(array $config): void
    {
        $post_type = $config['post_type'];
        $fields = $config['meta_fields'] ?? [];

        foreach ($fields as $key => $field) {
            if (is_int($key)) {
                $key = $field;
                $field = [];
            }

            register_post_meta($post_type, $key, [
                'type'              => $field['type'] ?? 'string',
                'single'            => true,
                'show_in_rest'      => [
                    'schema' => [
                        'type'    => $field['type'] ?? 'string',
                        'default' => '',
                    ],
                ],
                'sanitize_callback' => $field['sanitize_callback'] ?? 'sanitize_text_field',
                'auth_callback'     => static function (
                    bool $allowed,
                    string $meta_key,
                    int $object_id
                ) use ($post_type) {
                    unset($allowed, $meta_key);

                    if ($object_id > 0) {
                        return current_user_can('edit_post', $object_id);
                    }

                    $type_object = get_post_type_object($post_type);

                    return $type_object && current_user_can($type_object->cap->edit_posts);
                },
            ]);
        }
    }
}
