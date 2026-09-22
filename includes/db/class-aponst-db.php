<?php
/**
 * AP One-Name Studies - Database Layer Base
 *
 * Central point for the PLUGIN-OWNED table names and their schema. This plugin
 * owns exactly two tables (spec-05): the study registry and the variant/deviant
 * sets. The sourced occurrence is a CORE entity (spec-00 Section 5.8, table
 * resolved via \AncestorPress\Core\Tables::occurrences() / Table_Map) - it is deliberately
 * NOT defined here and never will be.
 *
 * Table prefix: {wp_prefix}aponst_ (estate-unique, frozen once released).
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database base class for the aponst_ tables.
 *
 * @since 0.1.0
 */
class APONST_DB {

	/**
	 * Plugin table name prefix (appended to the WordPress prefix).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const PLUGIN_PREFIX = 'aponst_';

	/**
	 * Option key storing the installed DB version.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'aponst_db_version';

	/**
	 * Plugin-table schema revision. Bump on ANY aponst_ table change so the
	 * plugins_loaded self-heal reruns dbDelta - independent of the plugin
	 * version (which changes only on releases).
	 *
	 * Rev 2: studies.display_style (public display skin).
	 *
	 * @since 0.1.0
	 * @var int
	 */
	const SCHEMA_REV = 2;

	/**
	 * Option key storing the installed schema revision.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const SCHEMA_REV_OPTION = 'aponst_db_rev';

	// ── Table name accessors ──────────────────────────────────────────────────

	/**
	 * Return the fully qualified studies table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function studies() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'studies';
	}

	/**
	 * Return the fully qualified variants table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function variants() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'variants';
	}

	// ── Schema ────────────────────────────────────────────────────────────────

	/**
	 * Create/upgrade the plugin-owned tables via dbDelta.
	 *
	 * Follows the core conventions (spec-00 Section 3): gedcom tenancy key,
	 * string entity keys scoped by gedcom, standard created/updated columns,
	 * metaphone phonetic column on names.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();

		$studies  = self::studies();
		$variants = self::variants();

		$sqls = array(
			// Study registry. A study designates the core dataset (gedcom) its
			// occurrences live in; primary_place is stored as entered (the
			// as-recorded discipline) with placeID reserved for later
			// resolution against the core place authority.
			"CREATE TABLE {$studies} (
				id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				studyID varchar(50) NOT NULL DEFAULT '',
				gedcom varchar(191) NOT NULL DEFAULT '',
				study_name varchar(255) DEFAULT NULL,
				study_type varchar(20) NOT NULL DEFAULT 'one-name',
				primary_surname varchar(191) DEFAULT NULL,
				primary_place varchar(255) DEFAULT NULL,
				placeID varchar(50) DEFAULT NULL,
				slug varchar(191) DEFAULT NULL,
				description text DEFAULT NULL,
				contact_email varchar(191) DEFAULT NULL,
				is_public tinyint(1) NOT NULL DEFAULT 0,
				display_style varchar(20) NOT NULL DEFAULT 'heritage',
				created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
				updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				KEY gedcom (gedcom),
				KEY study_ref (gedcom, studyID),
				KEY slug (slug)
			) $cc;",

			// Variant/deviant sets (GOONS semantics, exactly - see the class
			// header of APONST_Variants_Table). variant_group is the tag mirrored
			// onto core occurrences.variant_group; core stores it, this plugin
			// owns its meaning.
			"CREATE TABLE {$variants} (
				id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				gedcom varchar(191) NOT NULL DEFAULT '',
				studyID varchar(50) NOT NULL DEFAULT '',
				name varchar(191) NOT NULL DEFAULT '',
				kind varchar(10) NOT NULL DEFAULT 'variant',
				variant_group varchar(50) DEFAULT NULL,
				metaphone varchar(191) DEFAULT NULL,
				note text DEFAULT NULL,
				ordernum int(11) NOT NULL DEFAULT 0,
				created_by_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
				updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				KEY study_ref (gedcom, studyID),
				KEY variant_group (gedcom, variant_group),
				KEY name (name)
			) $cc;",
		);

		foreach ( $sqls as $sql ) {
			dbDelta( $sql );
		}

		update_option( self::SCHEMA_REV_OPTION, self::SCHEMA_REV );
	}

	// ── Utility methods ───────────────────────────────────────────────────────

	/**
	 * Return the current UTC datetime string for created_at / updated_at.
	 *
	 * @since  0.1.0
	 * @return string MySQL DATETIME string.
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
