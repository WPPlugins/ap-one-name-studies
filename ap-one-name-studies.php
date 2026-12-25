<?php

/**
 * The plugin bootstrap file
 *
 * @link              https://ancestorpress.com/
 * @since             0.1.0
 * @package           APONST_One_Name_Studies
 *
 * @wordpress-plugin
 * Plugin Name:       AP One-Name Studies
 * Plugin URI:        https://ancestorpress.com/ap-one-name-studies-wordpress-plugin/
 * Description:       Publish your one-name study on your own WordPress site: surname variants, a searchable occurrence index, distribution maps and full data export - your data in your own database.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            AncestorPress
 * Author URI:        https://ancestorpress.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Copyright:         Copyright (c) 2026 Symposium Group Ltd
 * Text Domain:       ap-one-name-studies
 * Domain Path:       /languages
 *
 */
// If this file is called directly, abort.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Current plugin version.
 */
define( 'APONST_VERSION', '1.3.0' );
/**
 * Plugin directory path and URL constants.
 */
define( 'APONST_PATH', plugin_dir_path( __FILE__ ) );
define( 'APONST_DIR', plugin_dir_path( __FILE__ ) );
define( 'APONST_FILE', __FILE__ );
define( 'APONST_URL', plugin_dir_url( __FILE__ ) );
// ── Sibling-plugin compatibility guard ────────────────────────────────────────
// This plugin's bundled AncestorPress library uses the AncestorPress\Core
// namespace throughout. AP Family Trees 1.2 does too, but earlier Family
// Trees versions bundle an older edition of the library and call its old
// global names - running both at once would put two incompatible library
// editions on one database. The check is LOAD-ORDER INDEPENDENT: if Family
// Trees has already loaded its version constant is used; otherwise the
// active-plugin lists (site AND network) are consulted and the version is
// read from the Family Trees plugin header directly, so an incompatible
// sibling is caught even when it loads after this plugin. The threshold
// '1.2-dev' admits every 1.2 form - the released '1.2' and 1.2 dev builds -
// and rejects 1.1 and below (PHP treats '1.2-dev' < '1.2' < '1.2.0').
$aponst_trees_version = null;
if ( defined( 'APFT_VERSION' ) ) {
    $aponst_trees_version = APFT_VERSION;
} else {
    $aponst_active_plugins = (array) get_option( 'active_plugins', array() );
    if ( is_multisite() ) {
        $aponst_active_plugins = array_merge( $aponst_active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
    }
    if ( in_array( 'ap-family-trees/ap-family-trees.php', $aponst_active_plugins, true ) ) {
        $aponst_trees_main = WP_PLUGIN_DIR . '/ap-family-trees/ap-family-trees.php';
        if ( is_readable( $aponst_trees_main ) ) {
            $aponst_trees_data = get_file_data( $aponst_trees_main, array(
                'Version' => 'Version',
            ) );
            $aponst_trees_version = ( !empty( $aponst_trees_data['Version'] ) ? $aponst_trees_data['Version'] : '0' );
        }
    }
    unset($aponst_active_plugins, $aponst_trees_main, $aponst_trees_data);
}
if ( null !== $aponst_trees_version && version_compare( $aponst_trees_version, '1.2-dev', '<' ) ) {
    unset($aponst_trees_version);
    add_action( 'admin_notices', function () {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__( 'AP One-Name Studies needs AP Family Trees 1.2 or newer to run alongside it. Please update AP Family Trees, then reload this page - AP One-Name Studies will start automatically.', 'ap-one-name-studies' );
        echo '</p></div>';
    } );
    return;
}
unset($aponst_trees_version);
// ── AncestorPress Core Library (ANCP Core) ────────────────────────────────────
// Embedded, versioned core bundled with this plugin (Freemius SDK pattern).
// Requiring the entry registers this bundle with the shared loader; the loader
// boots the newest registered version on plugins_loaded (priority 1). The core
// owns the shared ancp_ schema INCLUDING the occurrences table - this plugin
// never creates or renames core tables and never edits ancp-core/ in place
// (canonical source: ..\ancp-core, synced by its sync-core.ps1).
require_once APONST_PATH . 'ancp-core/ancp-core.php';
// ── Freemius SDK integration ──────────────────────────────────────────────────
// Product 34113 (store 15032 - AncestorPress). This package is a complete
// single-study tool: entry, import with saveable mapping templates, public
// pages, all three display styles, the county map, full CSV export, the
// archive/handover ZIP export and GEDCOM export. A paid edition with
// additional functionality is distributed separately from ancestorpress.com
// and installed in place of this one. Same integration pattern as
// ap-family-trees.
// Free-to-premium auto-deactivation.
if ( function_exists( 'aponst_fs' ) ) {
    aponst_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'aponst_fs' ) ) {
        /**
         * The plugin's Freemius instance.
         *
         * @return Freemius
         */
        function aponst_fs() {
            global $aponst_fs;
            if ( !isset( $aponst_fs ) ) {
                // Activate multisite network integration.
                if ( !defined( 'WP_FS__PRODUCT_34113_MULTISITE' ) ) {
                    define( 'WP_FS__PRODUCT_34113_MULTISITE', true );
                }
                require_once APONST_DIR . 'vendor/freemius/start.php';
                $aponst_fs = fs_dynamic_init( array(
                    'id'               => '34113',
                    'slug'             => 'ap-one-name-studies',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_dc281eb413d9ee5dfa1c3e2db4a61',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug'    => 'aponst',
                        'support' => true,
                        'contact' => false,
                    ),
                    'is_live'          => true,
                ) );
            }
            return $aponst_fs;
        }

        aponst_fs();
        // The SDK hardcodes the Support Forum link to WordPress.org and
        // never reads the plan's support fields, so route it here.
        aponst_fs()->add_filter( 'support_forum_url', function ( $url ) {
            // Paying customers get the support desk; everyone else gets
            // the WordPress.org forum URL this filter is handed by default.
            return ( aponst_fs()->is_paying() ? 'https://bwtlsupport.com/ancestorpress-one-name-studies/' : $url );
        } );
        do_action( 'aponst_fs_loaded' );
    }
    /**
     * Keep Freemius screens within the plugin page.
     *
     * @return string
     */
    function aponst_fs_settings_url() {
        return admin_url( 'admin.php?page=aponst' );
    }

    aponst_fs()->add_filter( 'connect_url', 'aponst_fs_settings_url' );
    aponst_fs()->add_filter( 'after_skip_url', 'aponst_fs_settings_url' );
    aponst_fs()->add_filter( 'after_connect_url', 'aponst_fs_settings_url' );
    aponst_fs()->add_filter( 'after_pending_connect_url', 'aponst_fs_settings_url' );
}
/**
 * Cleanup on uninstall via the Freemius hook (replaces uninstall.php - the
 * SDK owns the uninstall flow). Options always go; the plugin-owned aponst_
 * tables go only when the site owner opted in. Core (ancp_) tables are NEVER
 * touched here - core data is collectively owned by the suite (spec-00 s8).
 *
 * @return void
 */
function aponst_fs_uninstall_cleanup() {
    // The review prompt's first-seen record and this plugin's own stored answers.
    APONST_Review_Prompt_Boot::uninstall();
    global $wpdb;
    $opted_in = get_option( 'aponst_delete_data_on_uninstall' );
    delete_option( 'aponst_version' );
    delete_option( 'aponst_db_version' );
    delete_option( 'aponst_db_rev' );
    delete_option( 'aponst_activation_time' );
    delete_option( 'aponst_delete_data_on_uninstall' );
    if ( !$opted_in ) {
        return;
    }
    $tables = array($wpdb->prefix . 'aponst_variants', $wpdb->prefix . 'aponst_studies');
    foreach ( $tables as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- opt-in uninstall of own tables; identifier bound via %i.
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
    }
}

aponst_fs()->add_action( 'after_uninstall', 'aponst_fs_uninstall_cleanup' );
// ── Activation / deactivation hooks ──────────────────────────────────────────
/**
 * Activate: boot the core, create/upgrade tables.
 *
 * @return void
 */
function aponst_activate() {
    // Boot the core explicitly: the activation hook can fire without a fresh
    // plugins_loaded for the activating plugin, so we cannot rely on the
    // plugins_loaded boot here. Idempotent - a no-op if already booted.
    if ( class_exists( 'AncestorPress\\Core\\Loader' ) ) {
        \AncestorPress\Core\Loader::boot();
    }
    require_once APONST_PATH . 'includes/class-aponst-activator.php';
    APONST_Activator::activate();
}

register_activation_hook( __FILE__, 'aponst_activate' );
/**
 * Deactivate (non-destructive - see the deactivator).
 *
 * @return void
 */
function aponst_deactivate() {
    require_once APONST_PATH . 'includes/class-aponst-deactivator.php';
    APONST_Deactivator::deactivate();
}

register_deactivation_hook( __FILE__, 'aponst_deactivate' );
// ── Load and run the plugin ───────────────────────────────────────────────────
require_once APONST_PATH . 'includes/class-aponst.php';
require_once APONST_PATH . 'includes/class-aponst-activator.php';
// The AncestorPress Support Copilot (the shared BWD module, vendored in
// includes/support-copilot/), in both editions, required here at file scope so it
// takes part in the module's newest-wins negotiation at plugins_loaded.
require_once APONST_PATH . 'includes/class-aponst-support-copilot-boot.php';
APONST_Support_Copilot_Boot::register();
// WordPress.org review prompt (the shared BWD module, vendored in
// includes/review-prompt/), in both editions and identical in each, required here
// at file scope so it takes part in the module's newest-wins negotiation at
// plugins_loaded. It asks once the user has had a real success, and every answer
// is stored, so a dismissed ask never comes back.
require_once APONST_PATH . 'includes/class-aponst-review-prompt-boot.php';
APONST_Review_Prompt_Boot::register();
/**
 * Run database table creation/update check on every admin load.
 *
 * The activation hook only fires on first activation. When the plugin is
 * updated via FTP or dashboard upload without deactivation, the hook does
 * not re-fire. This function ensures the plugin-owned tables are created or
 * updated whenever the stored DB version does not match the current version.
 * (Same self-heal pattern as AP Family Trees.)
 *
 * @return void
 */
function aponst_check_db_version() {
    // Admin-only: front-end loads must not pay for a SHOW TABLES probe.
    if ( !is_admin() ) {
        return;
    }
    global $wpdb;
    $stored_version = get_option( 'aponst_db_version' );
    // Rebuild when the plugin version OR the plugin-table schema revision
    // changed (the rev moves between releases when a table gains a column).
    $needs_tables = APONST_VERSION !== $stored_version || APONST_DB::SCHEMA_REV !== (int) get_option( APONST_DB::SCHEMA_REV_OPTION );
    if ( !$needs_tables ) {
        // Cheap existence probe to catch a previous upgrade that silently
        // failed. aponst_ tables are plugin-owned, fixed prefix - no core map.
        $studies_table = $wpdb->prefix . 'aponst_studies';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema existence check; caching would mask a missing table after a failed upgrade.
        if ( !$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $studies_table ) ) ) {
            $needs_tables = true;
        }
    }
    if ( $needs_tables ) {
        APONST_Activator::create_tables();
        update_option( 'aponst_db_version', APONST_VERSION );
    }
}

add_action( 'plugins_loaded', 'aponst_check_db_version' );
/**
 * Boot the plugin orchestrator.
 *
 * @return void
 */
function aponst_run() {
    $plugin = new APONST();
    $plugin->run();
}

aponst_run();