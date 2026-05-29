<?php
/**
 * FPAN Theme functions and definitions
 *
 * @link https://developer.wordpress.org/themes/basics/theme-functions/
 *
 * @package FPAN_Theme
 */

if ( ! defined( '_S_VERSION' ) ) {
	// Replace the version number of the theme on each release.
	define( '_S_VERSION', '1.0.0' );
}

/**
 * Sets up theme defaults and registers support for various WordPress features.
 *
 * Note that this function is hooked into the after_setup_theme hook, which
 * runs before the init hook. The init hook is too late for some features, such
 * as indicating support for post thumbnails.
 */
function fpan_theme_setup() {
	/*
		* Make theme available for translation.
		* Translations can be filed in the /languages/ directory.
		* If you're building a theme based on FPAN Theme, use a find and replace
		* to change 'fpan-theme' to the name of your theme in all the template files.
		*/
	load_theme_textdomain( 'fpan-theme', get_template_directory() . '/languages' );

	// Add default posts and comments RSS feed links to head.
	add_theme_support( 'automatic-feed-links' );

	/*
		* Let WordPress manage the document title.
		* By adding theme support, we declare that this theme does not use a
		* hard-coded <title> tag in the document head, and expect WordPress to
		* provide it for us.
		*/
	add_theme_support( 'title-tag' );

	/*
		* Enable support for Post Thumbnails on posts and pages.
		*
		* @link https://developer.wordpress.org/themes/functionality/featured-images-post-thumbnails/
		*/
	add_theme_support( 'post-thumbnails' );

	register_nav_menus(
		array(
			'primary-menu' => esc_html__( 'Primary Menu', 'fpan-theme' ),
			'footer-menu'  => esc_html__( 'Footer Menu', 'fpan-theme' ),
		)
	);

	/*
		* Switch default core markup for search form, comment form, and comments
		* to output valid HTML5.
		*/
	add_theme_support(
		'html5',
		array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
		)
	);

	// Set up the WordPress core custom background feature.
	add_theme_support(
		'custom-background',
		apply_filters(
			'fpan_theme_custom_background_args',
			array(
				'default-color' => 'ffffff',
				'default-image' => '',
			)
		)
	);

	// Add theme support for selective refresh for widgets.
	add_theme_support( 'customize-selective-refresh-widgets' );

	/**
	 * Add support for core custom logo.
	 *
	 * @link https://codex.wordpress.org/Theme_Logo
	 */
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 250,
			'width'       => 250,
			'flex-width'  => true,
			'flex-height' => true,
		)
	);

	// Inject theme styles into the Site Editor / block editor canvas.
	add_editor_style( 'assets/css/main.css' );
}
add_action( 'after_setup_theme', 'fpan_theme_setup' );

/**
 * Set the content width in pixels, based on the theme's design and stylesheet.
 *
 * Priority 0 to make it available to lower priority callbacks.
 *
 * @global int $content_width
 */
function fpan_theme_content_width() {
	$GLOBALS['content_width'] = apply_filters( 'fpan_theme_content_width', 640 );
}
add_action( 'after_setup_theme', 'fpan_theme_content_width', 0 );

/**
 * Register widget area.
 *
 * @link https://developer.wordpress.org/themes/functionality/sidebars/#registering-a-sidebar
 */
function fpan_theme_widgets_init() {
	register_sidebar(
		array(
			'name'          => esc_html__( 'Sidebar', 'fpan-theme' ),
			'id'            => 'sidebar-1',
			'description'   => esc_html__( 'Add widgets here.', 'fpan-theme' ),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
}
add_action( 'widgets_init', 'fpan_theme_widgets_init' );

/**
 * Enqueue scripts and styles.
 */
function fpan_theme_scripts() {
	wp_enqueue_style( 'fpan-theme-style', get_stylesheet_uri(), array(), _S_VERSION );
	wp_style_add_data( 'fpan-theme-style', 'rtl', 'replace' );

	wp_enqueue_style(
		'fpan-theme-main',
		get_template_directory_uri() . '/assets/css/main.css',
		array( 'fpan-theme-style' ),
		filemtime( get_template_directory() . '/assets/css/main.css' )
	);

	wp_enqueue_script( 'fpan-theme-navigation', get_template_directory_uri() . '/js/navigation.js', array(), _S_VERSION, true );

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'fpan_theme_scripts' );

/**
 * Implement the Custom Header feature.
 */
require get_template_directory() . '/inc/custom-header.php';

/**
 * Custom template tags for this theme.
 */
require get_template_directory() . '/inc/template-tags.php';

/**
 * Functions which enhance the theme by hooking into WordPress.
 */
require get_template_directory() . '/inc/template-functions.php';

/**
 * Customizer additions.
 */
require get_template_directory() . '/inc/customizer.php';

/**
 * Load Jetpack compatibility file.
 */
if ( defined( 'JETPACK__VERSION' ) ) {
	require get_template_directory() . '/inc/jetpack.php';
}

/**
 * Provider Directory — CPT, taxonomies, meta.
 */
require get_template_directory() . '/inc/provider-directory.php';

/**
 * Specialty & Primary Care Clinic Blocks.
 */
require get_template_directory() . '/inc/specialty-clinics-blocks.php';

/**
 * Enqueue homepage-only scripts: animated hero search + scroll animations.
 */
function fpan_homepage_scripts() {
	if ( ! is_front_page() ) {
		return;
	}
	wp_enqueue_script(
		'fpan-home-hero-search',
		get_template_directory_uri() . '/assets/js/home-hero-search.js',
		[],
		filemtime( get_template_directory() . '/assets/js/home-hero-search.js' ),
		true
	);
	wp_localize_script(
		'fpan-home-hero-search',
		'fpanHomeSearch',
		[
			'restUrl'      => rest_url( 'wp/v2/providers' ),
			'directoryUrl' => home_url( '/provider-directory/' ),
		]
	);
	wp_enqueue_script(
		'fpan-home-animations',
		get_template_directory_uri() . '/assets/js/home-animations.js',
		[],
		filemtime( get_template_directory() . '/assets/js/home-animations.js' ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'fpan_homepage_scripts' );

/**
 * Load block CSS/JS per-block rather than bundled.
 * Required so the Navigation block's view script (hamburger JS) loads in FSE.
 */
add_filter( 'should_load_separate_core_block_assets', '__return_true' );

/**
 * Register custom block pattern category for FPAN healthcare patterns.
 * Priority 5 — must run before pattern registration (priority 9).
 */
function fpan_register_pattern_categories() {
	register_block_pattern_category(
		'fpan-healthcare',
		array( 'label' => __( 'FPAN Healthcare', 'fpan-theme' ) )
	);
}
add_action( 'init', 'fpan_register_pattern_categories', 5 );

/**
 * Explicitly register all block patterns.
 */
require get_template_directory() . '/inc/block-patterns.php';

/**
 * Importable CPT presentation (companion to wp-content/plugins/fpan-content).
 * Portable module: copy content-import/ + this require to another theme.
 */
require get_template_directory() . '/content-import/bootstrap.php';

