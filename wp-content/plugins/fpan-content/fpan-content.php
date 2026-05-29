<?php
/**
 * Plugin Name: FPAN Content
 * Description: Modular custom post types and meta fields for REST import.
 * Version: 0.5.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FPAN_CONTENT_PATH', plugin_dir_path(__FILE__));
define('FPAN_CONTENT_URL', plugin_dir_url(__FILE__));

require_once FPAN_CONTENT_PATH . 'includes/class-content-type-registry.php';
require_once FPAN_CONTENT_PATH . 'includes/rest.php';
require_once FPAN_CONTENT_PATH . 'includes/bio-admin.php';
require_once FPAN_CONTENT_PATH . 'includes/importer-role.php';

FPAN_Content_Type_Registry::boot();
FPAN_Content_Importer_Role::boot();

register_activation_hook(__FILE__, static function (): void {
    FPAN_Content_Type_Registry::activate();
    FPAN_Content_Importer_Role::ensure_role();
});
