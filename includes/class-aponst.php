<?php

/**
 * AP One-Name Studies - Core Plugin Class
 *
 * Orchestrates all hooks. This plugin is a THIN publishing/analysis layer over
 * the shared ANCP Core (spec-05): it owns only the study registry and
 * variant/deviant sets (aponst_ tables) plus the publishing surface. All
 * occurrence data lives in the CORE occurrences table and is reached through
 * the core API (Occurrences_Table) - never through plugin-owned SQL.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes
 * @since      0.1.0
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Core plugin class.
 *
 * @since 0.1.0
 */
class APONST {
    /**
     * Hook loader.
     *
     * @var APONST_Loader
     */
    protected $loader;

    /**
     * Plugin slug.
     *
     * @var string
     */
    protected $plugin_name;

    /**
     * Plugin version.
     *
     * @var string
     */
    protected $version;

    /**
     * Constructor.
     *
     * @since 0.1.0
     */
    public function __construct() {
        $this->plugin_name = 'ap-one-name-studies';
        $this->version = ( defined( 'APONST_VERSION' ) ? APONST_VERSION : '0.1.0' );
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }

    /**
     * Load all required files.
     *
     * The core data-access layer (Tables, Occurrences_Table, core table
     * classes) is loaded by the ANCP Core Library on boot (plugins_loaded
     * priority 1), so it is available to every hook callback. Only the
     * plugin-owned aponst_ layer is loaded here.
     *
     * @since  0.1.0
     * @return void
     */
    private function load_dependencies() {
        require_once APONST_DIR . 'includes/class-aponst-loader.php';
        require_once APONST_DIR . 'includes/class-aponst-maps.php';
        require_once APONST_DIR . 'includes/class-aponst-pages.php';
        require_once APONST_DIR . 'includes/db/class-aponst-db.php';
        require_once APONST_DIR . 'includes/db/class-aponst-studies-table.php';
        require_once APONST_DIR . 'includes/db/class-aponst-variants-table.php';
        require_once APONST_DIR . 'admin/class-aponst-admin.php';
        require_once APONST_DIR . 'admin/class-aponst-admin-occurrences.php';
        require_once APONST_DIR . 'admin/class-aponst-admin-import.php';
        require_once APONST_DIR . 'admin/class-aponst-admin-distribution.php';
        require_once APONST_DIR . 'admin/class-aponst-admin-export.php';
        require_once APONST_DIR . 'public/class-aponst-public.php';
        $this->loader = new APONST_Loader();
    }

    /**
     * Register all public-facing hooks.
     *
     * @since  0.1.0
     * @return void
     */
    private function define_public_hooks() {
        $plugin_public = new APONST_Public();
        $this->loader->add_action( 'init', $plugin_public, 'register_shortcodes' );
        // Contact form posts to admin-post.php from logged-out visitors too.
        $this->loader->add_action( 'admin_post_aponst_contact', $plugin_public, 'handle_contact' );
        $this->loader->add_action( 'admin_post_nopriv_aponst_contact', $plugin_public, 'handle_contact' );
    }

    /**
     * Register all admin-facing hooks.
     *
     * @since  0.1.0
     * @return void
     */
    private function define_admin_hooks() {
        $plugin_admin = new APONST_Admin($this->plugin_name, $this->version);
        $this->loader->add_action( 'admin_menu', $plugin_admin, 'register_menu' );
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles' );
        $this->loader->add_action( 'admin_notices', $plugin_admin, 'add_freemius_brand_header' );
        // Form handlers (admin-post endpoints; each checks capability + nonce).
        $this->loader->add_action( 'admin_post_aponst_save_study', $plugin_admin, 'handle_save_study' );
        $this->loader->add_action( 'admin_post_aponst_delete_study', $plugin_admin, 'handle_delete_study' );
        $this->loader->add_action( 'admin_post_aponst_save_variant', $plugin_admin, 'handle_save_variant' );
        $this->loader->add_action( 'admin_post_aponst_delete_variant', $plugin_admin, 'handle_delete_variant' );
        $this->loader->add_action( 'admin_post_aponst_save_occurrence', $plugin_admin, 'handle_save_occurrence' );
        $this->loader->add_action( 'admin_post_aponst_delete_occurrence', $plugin_admin, 'handle_delete_occurrence' );
        $this->loader->add_action( 'admin_post_aponst_import_upload', $plugin_admin, 'handle_import_upload' );
        $this->loader->add_action( 'admin_post_aponst_import_start', $plugin_admin, 'handle_import_start' );
        $this->loader->add_action( 'admin_post_aponst_import_cancel', $plugin_admin, 'handle_import_cancel' );
        $this->loader->add_action( 'admin_post_aponst_undo_import', $plugin_admin, 'handle_undo_import' );
        $this->loader->add_action( 'wp_ajax_aponst_import_chunk', $plugin_admin, 'ajax_import_chunk' );
        $this->loader->add_action( 'admin_post_aponst_assign_counties', $plugin_admin, 'handle_assign_counties' );
        $this->loader->add_action( 'admin_post_aponst_create_pages', $plugin_admin, 'handle_create_pages' );
        $this->loader->add_action( 'admin_post_aponst_export_occurrences', $plugin_admin, 'handle_export' );
        $this->loader->add_action( 'admin_post_aponst_export_variants', $plugin_admin, 'handle_export' );
        $this->loader->add_action( 'admin_post_aponst_export_archive', $plugin_admin, 'handle_export' );
        // GEDCOM export (the study's own reconstructed people, at full
        // fidelity); registered unconditionally.
        $this->loader->add_action( 'admin_post_aponst_export_gedcom', $plugin_admin, 'handle_export_gedcom' );
    }

    /**
     * Run the loader to register all hooks with WordPress.
     *
     * @since  0.1.0
     * @return void
     */
    public function run() {
        $this->loader->run();
    }

}
