<?php
/**
 * AP One-Name Studies - Variants table data access.
 *
 * GOONS variant vs deviant semantics, EXACTLY (spec-05 build brief Section 4):
 *
 * - VARIANT: an alternate spelling the person actually used, or that appears
 *   consistently in official documents. Registerable. Groupable under the
 *   primary surname (shares the study's variant_group tag).
 * - DEVIANT: a one-off error - typo, misreading, mis-hearing. Occurs randomly.
 *   Held WITHOUT polluting the canonical grouping: a deviant row is recorded
 *   (so its occurrences stay attributable to the study) but analysis and
 *   publishing surfaces exclude kind='deviant' from the canonical group by
 *   default.
 *
 * Variant sets are study-defined; the user controls grouping. The
 * variant_group value is the tag written to core occurrences.variant_group
 * (spec-00 5.8): core stores it, this plugin owns its meaning.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Variants table CRUD.
 *
 * @since 0.1.0
 */
class APONST_Variants_Table {

	/**
	 * Allowed kinds (GOONS definitions).
	 *
	 * @var string[]
	 */
	const KINDS = array( 'variant', 'deviant' );

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		return APONST_DB::variants();
	}

	/**
	 * Fetch one variant by row id.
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
	 * All variant/deviant rows for a study.
	 *
	 * @param  string $gedcom  Core dataset key.
	 * @param  string $studyID Study string key.
	 * @param  array  $args    {
	 *     Optional filters.
	 *     @type string $kind 'variant' or 'deviant' - omit for both.
	 * }
	 * @return array
	 */
	public static function get_by_study( $gedcom, $studyID, $args = array() ) {
		global $wpdb;

		// Two complete literal queries - the kind-filtered and unfiltered forms.
		if ( ! empty( $args['kind'] ) && in_array( $args['kind'], self::KINDS, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE gedcom = %s AND studyID = %s AND kind = %s ORDER BY kind ASC, ordernum ASC, name ASC',
					self::table(),
					$gedcom,
					$studyID,
					$args['kind']
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; identifier via %i, values via placeholders.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE gedcom = %s AND studyID = %s ORDER BY kind ASC, ordernum ASC, name ASC',
				self::table(),
				$gedcom,
				$studyID
			)
		);
	}

	/**
	 * The registered (canonical-group) spellings for a study - variants only,
	 * deviants excluded. This is the set analysis and publishing surfaces use
	 * by default.
	 *
	 * @param  string $gedcom  Core dataset key.
	 * @param  string $studyID Study string key.
	 * @return array
	 */
	public static function get_canonical_set( $gedcom, $studyID ) {
		return self::get_by_study( $gedcom, $studyID, array( 'kind' => 'variant' ) );
	}

	/**
	 * Insert a variant/deviant row.
	 *
	 * The name is required and stored as registered; metaphone derives from
	 * the registered name via the shipped core pattern.
	 *
	 * @param  array $data Field => value pairs (incl. gedcom, studyID, name).
	 * @return int|false   New row id, or false.
	 */
	public static function insert( $data ) {
		global $wpdb;

		if ( empty( $data['gedcom'] ) || empty( $data['studyID'] ) || ! isset( $data['name'] ) || '' === trim( (string) $data['name'] ) ) {
			return false;
		}
		if ( empty( $data['kind'] ) || ! in_array( $data['kind'], self::KINDS, true ) ) {
			$data['kind'] = 'variant';
		}
		if ( ! isset( $data['metaphone'] ) ) {
			$data['metaphone'] = metaphone( $data['name'] );
		}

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
	 * Update a variant/deviant row.
	 *
	 * @param  int   $id   Row id.
	 * @param  array $data Field => value pairs.
	 * @return int|false
	 */
	public static function update( $id, $data ) {
		global $wpdb;
		if ( isset( $data['kind'] ) && ! in_array( $data['kind'], self::KINDS, true ) ) {
			unset( $data['kind'] );
		}
		if ( isset( $data['name'] ) && ! isset( $data['metaphone'] ) ) {
			$data['metaphone'] = $data['name'] ? metaphone( $data['name'] ) : '';
		}
		$data['updated_at'] = APONST_DB::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a variant/deviant row.
	 *
	 * Does not touch core occurrences already tagged with the group: the tag
	 * remains on the evidence rows (never rewrite recorded data as a side
	 * effect); re-tagging is an explicit user action in a later work package.
	 *
	 * @param  int $id Row id.
	 * @return int|false
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete( self::table(), array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete all variant/deviant rows for a study.
	 *
	 * @param  string $gedcom  Core dataset key.
	 * @param  string $studyID Study string key.
	 * @return int|false
	 */
	public static function delete_by_study( $gedcom, $studyID ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $wpdb->delete(
			self::table(),
			array(
				'gedcom'  => $gedcom,
				'studyID' => $studyID,
			)
		);
	}
}
