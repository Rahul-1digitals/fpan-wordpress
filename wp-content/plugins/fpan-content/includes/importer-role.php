<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST import user role (standard post caps — bio CPT uses capability_type "post").
 */
class FPAN_Content_Importer_Role
{
    public const ROLE = 'fpan_importer';

    public static function boot(): void
    {
        add_action('init', [self::class, 'ensure_role'], 15);
    }

    /** @return array<string, bool> */
    public static function caps(): array
    {
        return [
            'read'                 => true,
            'edit_posts'           => true,
            'publish_posts'        => true,
            'edit_others_posts'    => true,
            'delete_posts'         => true,
            'delete_others_posts'  => true,
            'upload_files'         => true,
        ];
    }

    public static function ensure_role(): void
    {
        $caps = self::caps();
        $role = get_role(self::ROLE);

        if (!$role) {
            add_role(self::ROLE, __('FPAN Importer', 'fpan-content'), $caps);
            return;
        }

        foreach ($caps as $cap => $grant) {
            if ($grant) {
                $role->add_cap($cap);
            }
        }
    }
}
