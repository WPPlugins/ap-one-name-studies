<?php
/**
 * AP One-Name Studies - Studies table data access.
 *
 * The study registry (spec-05 Section 2): studied surname(s)/place(s) and the
 * one-name vs one-place mode. Each study designates a core dataset (gedcom)
 * that its occurrences live in; the occurrences themselves are core rows
 * reached via Occurrences_Table, never via this class.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Studies table CRUD.
 *
 * @since 0.1.0
 */
class APONST_Studies_Table {

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APONST_DB::studies();
	}

	/**
	 * Fetch one study by row id.
	 *
	 * @param  int $id Row id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- identifier via %i, value via %d.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), absint( $id ) ) );
	}

	/**
	 * Fetch one study by its string key.
	 *
	 * @param  string $studyID Study string key.
	 * @return object|null
	 */
	public static function get_by_ref( $studyID ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- identifier via %i, value via %s.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE studyID = %s LIMIT 1', self::table(), $studyID ) );
	}

	/**
	 * Fetch one study by its public slug.
	 *
	 * @param  string $slug Public URL slug.
	 * @return object|null
	 */
	public static function get_by_slug( $slug ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- identifier via %i, value via %s.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s LIMIT 1', self::table(), $slug ) );
	}

	/**
	 * The site's study: the earliest-created row (data-preserving on any
	 * install that historically held more than one registration).
	 *
	 * @return object|null
	 */
	public static function get_primary() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed query; identifier via %i.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 1', self::table() ) );
	}

	/**
	 * Create the site's study registration (first-run setup).
	 *
	 * @param  array $data Field => value pairs (incl. gedcom, study_name).
	 * @return int|false   New row id, or false.
	 */
	public static function create_primary( $data ) {
		global $wpdb;

		if ( empty( $data['gedcom'] ) || empty( $data['study_name'] ) ) {
			return false;
		}
		$data['studyID'] = 'S1';

		$now  = APONST_DB::now();
		$data = array_merge(
			array(
				'created_by_user_id' => get_current_user_id(),
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			$data
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$result = $wpdb->insert( self::table(), $data );
		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a study.
	 *
	 * @param  int   $id   Row id.
	 * @param  array $data Field => value pairs.
	 * @return int|false
	 */
	public static function update( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = APONST_DB::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a study and its variant set.
	 *
	 * Deliberately does NOT touch the study's core occurrences: they are
	 * collectively-owned core data (spec-00 Section 8) and may be shared with
	 * other suite plugins. Removing occurrence data is a core-dataset
	 * operation, never a side effect of deleting a study registration.
	 *
	 * @param  int $id Row id.
	 * @return int|false
	 */
	public static function delete( $id ) {
		global $wpdb;
		$study = self::get( $id );
		if ( $study && class_exists( 'APONST_Variants_Table' ) ) {
			APONST_Variants_Table::delete_by_study( $study->gedcom, $study->studyID );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

}
