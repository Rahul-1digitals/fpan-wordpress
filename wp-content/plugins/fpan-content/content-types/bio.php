<?php

/**
 * Bio content type.
 *
 * Body: block editor (starter template: image, Experience heading, list).
 * Hero position: post meta "position" (meta box + REST import via fields column).
 * Upsert by slug. Frontend: single-bio.html + theme bio.css on .bio-content blocks.
 */
return [
    'post_type' => 'bio',
    'labels'    => [
        'name'          => 'Staff Bios',
        'singular_name' => 'Staff Bio',
    ],
    'rewrite'   => [
        'slug'       => 'bio',
        'with_front' => false,
    ],
    'menu_icon' => 'dashicons-groups',
    'supports'  => ['title', 'editor', 'revisions', 'custom-fields'],
    'meta_fields' => [
        'position' => [
            'type' => 'string',
        ],
    ],
    'template' => [
        ['core/image', ['sizeSlug' => 'large']],
        ['core/heading', ['level' => 2, 'content' => 'Experience']],
        ['core/list', []],
    ],
    'template_lock' => false,
];
