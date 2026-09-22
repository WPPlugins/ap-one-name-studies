<?php
/**
 * AP One-Name Studies - Deactivator
 *
 * Deactivation is deliberately non-destructive: no tables or options are
 * touched (spec-00 Section 8 - core data is collectively owned; plugin data
 * deletion is governed by the aponst_delete_data_on_uninstall option at
 * UNINSTALL time, see uninstall.php).
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation routines (deliberately non-destructive).
 *
 * @since 0.1.0
 */
class APONST_Deactivator {

	/**
	 * Nothing destructive happens here by design.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Flush rewrite rules once public study pages register rewrites (a
		// later work package). Nothing to do yet.
	}
}
