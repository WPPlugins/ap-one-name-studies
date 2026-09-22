<?php
/**
 * AP One-Name Studies - Activator
 *
 * Creates the plugin-owned tables (aponst_studies, aponst_variants). Core tables -
 * INCLUDING the shared occurrences table - are owned by the ANCP Core Library
 * (Schema); this activator delegates their creation to the core and never
 * defines core schema itself. Safe to call on both fresh installs and upgrades.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation routines.
 *
 * @since 0.1.0
 */
class APONST_Activator {

	/**
	 * Create/upgrade tables and stamp versions.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		update_option( 'aponst_db_version', APONST_VERSION );
		update_option( 'aponst_version', APONST_VERSION );
		if ( ! get_option( 'aponst_activation_time' ) ) {
			update_option( 'aponst_activation_time', time() );
		}
	}

	/**
	 * Create/upgrade all tables the plugin needs.
	 *
	 * Core tables (trees, places, occurrences, ...) are created by the ANCP
	 * Core Library. Plugin-owned tables (studies, variants) are created here.
	 * Both use dbDelta and are safe to re-run on upgrades. Called from the
	 * plugins_loaded self-heal check as well as activation, so the core boot
	 * is guarded rather than assumed. (Same pattern as AP Family Trees.)
	 *
	 * @return void
	 */
	public static function create_tables() {
		// Ensure the core is booted, then let it own the core-table schema.
		if ( class_exists( 'AncestorPress\Core\Loader' ) && ! \AncestorPress\Core\Loader::is_booted() ) {
			\AncestorPress\Core\Loader::boot();
		}
		// Run the apft_ -> ancp_ prefix migration first (guarded, idempotent,
		// abort-safe) so the schema install targets the correct names. On an
		// ONS-first install this is a no-op that stamps the ancp_ prefix.
		if ( class_exists( 'AncestorPress\Core\Migrator' ) ) {
			\AncestorPress\Core\Migrator::maybe_migrate();
		}
		if ( class_exists( 'AncestorPress\Core\Schema' ) ) {
			\AncestorPress\Core\Schema::install();
		}

		// One-time rename of the plugin's own data from the old `apon` prefix to
		// the distinctive `aponst` prefix. Runs BEFORE table creation so existing
		// data is carried forward rather than a fresh empty table being made.
		self::migrate_prefix();

		// Plugin-owned tables (not part of the shared core).
		if ( ! class_exists( 'APONST_DB' ) ) {
			require_once APONST_PATH . 'includes/db/class-aponst-db.php';
		}
		APONST_DB::create_tables();

		// One-time migration (1.1.0): saved import templates move from the
		// aponst_import_templates option into the core import_maps table
		// (free suite-wide - Stage 2 decision). Idempotent: the option is
		// deleted once its contents are carried over.
		self::migrate_import_templates();
	}

	/**
	 * Carry option-stored import templates into the core import_maps table.
	 *
	 * @return void
	 */
	public static function migrate_import_templates() {
		if ( ! class_exists( 'AncestorPress\Core\Import_Maps_Table' ) ) {
			return;
		}
		$templates = get_option( 'aponst_import_templates' );
		if ( ! is_array( $templates ) ) {
			return;
		}
		foreach ( $templates as $name => $t ) {
			$mapping  = ( isset( $t['columns'] ) && is_array( $t['columns'] ) ) ? $t['columns'] : array();
			$defaults = ( isset( $t['defaults'] ) && is_array( $t['defaults'] ) ) ? $t['defaults'] : array();
			\AncestorPress\Core\Import_Maps_Table::save( (string) $name, $mapping, $defaults );
		}
		delete_option( 'aponst_import_templates' );
	}

	/**
	 * One-time migration of plugin-owned data from the historical `apon` prefix
	 * to the distinctive `aponst` prefix (tables, options and generated-page
	 * post meta). Guarded by a flag and each step is conditional, so it is safe
	 * and idempotent on fresh installs and re-runs alike.
	 *
	 * @return void
	 */
	public static function migrate_prefix() {
		if ( get_option( 'aponst_prefix_migrated' ) ) {
			return;
		}
		global $wpdb;

		// Rename plugin-owned tables (only when the old exists and the new does not).
		$tables = array(
			'apon_studies'  => 'aponst_studies',
			'apon_variants' => 'aponst_variants',
		);
		foreach ( $tables as $old => $new ) {
			$old_t = $wpdb->prefix . $old;
			$new_t = $wpdb->prefix . $new;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES probe on own tables.
			$has_old = ( $old_t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_t ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES probe on own tables.
			$has_new = ( $new_t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_t ) ) );
			if ( $has_old && ! $has_new ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- guarded one-time rename of own table; identifiers bound via %i.
				$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old_t, $new_t ) );
			}
		}

		// Carry forward plugin options.
		$options = array(
			'apon_db_version'               => 'aponst_db_version',
			'apon_version'                  => 'aponst_version',
			'apon_db_rev'                   => 'aponst_db_rev',
			'apon_activation_time'          => 'aponst_activation_time',
			'apon_delete_data_on_uninstall' => 'aponst_delete_data_on_uninstall',
			'apon_import_templates'         => 'aponst_import_templates',
		);
		foreach ( $options as $old => $new ) {
			if ( false === get_option( $new, false ) ) {
				$val = get_option( $old, null );
				if ( null !== $val ) {
					update_option( $new, $val );
				}
			}
			delete_option( $old );
		}

		// Rename generated-page post meta keys.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time key rename on own meta.
		$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_aponst_study_id' WHERE meta_key = '_apon_study_id'" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time key rename on own meta.
		$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_aponst_page_kind' WHERE meta_key = '_apon_page_kind'" );

		// Rewrite the plugin's own shortcodes in stored content from the old
		// `[apon_*]` tag to the distinctive `[aponst_*]` tag. The generated study
		// pages embed these tags in post_content; without this rewrite they would
		// silently stop rendering after the prefix rename. Scoped to the five
		// known ONS shortcodes, and only rows containing the old token are touched.
		// post_content is a plain text column (not serialised), so REPLACE is safe;
		// this covers pages and any reusable blocks (wp_block) that embed a study
		// shortcode. Shortcodes hand-placed in block/legacy widgets are stored in
		// serialised options and are not rewritten here (see the 1.0.4 upgrade note).
		foreach ( array( 'study', 'variants', 'occurrences', 'distribution', 'contact' ) as $sc ) {
			$old_tag = '[apon_' . $sc;
			$new_tag = '[aponst_' . $sc;
			// The WHERE is only a row filter; the exact rewrite is done by REPLACE.
			// The single underscore is deliberately left as a LIKE single-char
			// wildcard (which still matches the literal "_") rather than esc_like'd,
			// because esc_like + prepare escape it to "\_" and then to "\\_", which
			// matches a backslash and fails to select the rows. "[" is not special
			// in MySQL LIKE. Values are still bound via prepare().
			$like = '%[apon_' . $sc . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time rewrite of own shortcodes; values bound via prepare().
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s ) WHERE post_content LIKE %s",
					$old_tag,
					$new_tag,
					$like
				)
			);
		}

		update_option( 'aponst_prefix_migrated', 1 );
	}
}
