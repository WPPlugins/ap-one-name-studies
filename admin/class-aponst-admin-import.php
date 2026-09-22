<?php
/**
 * AP One-Name Studies - CSV importer with column-mapping (prebuilt FreeBMD and
 * census layouts, plus your own saveable reusable templates - all free, suite
 * decision July 2026; templates persist in the core import_maps table).
 *
 * There is no community-standard study spreadsheet - every workbook is a
 * private invention (build brief Section 5) - so this is a column-MAPPING
 * importer: upload a CSV, point each column at an occurrence field, save the
 * mapping as a named template, and re-import next quarter without repeating
 * the work. FreeBMD and census templates ship prebuilt as header-matching
 * rules, because those are the domain's only semi-standards.
 *
 * Mappings are keyed by header NAME (not position), so a template survives
 * column reordering between exports. Multiple columns may feed one field:
 * date parts join with a space ("Sep" + "1861" -> "Sep 1861"), citation parts
 * join with ", ". Rows import through the CORE occurrence API; as-recorded
 * values land verbatim (census facts - age, occupation, relation, condition,
 * birthplace - in their own structured columns), dates are additionally
 * parsed with a stored precision (Excel serials allowed here), and nothing is
 * ever overwritten - re-importing a file creates duplicates rather than
 * silently "merging", and the UI says so.
 *
 * Every import is a RECORD SET (core 0.12.0): the unit of inventory and of
 * reversal - an import can be undone as a whole from the Import tab.
 *
 * Large files import in chunks over admin-ajax so PHP time limits never
 * truncate a study.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import tab + handlers.
 *
 * @since 0.1.0
 */
class APONST_Admin_Import {

	/**
	 * Rows per AJAX chunk.
	 */
	const CHUNK_ROWS = 250;

	/**
	 * Mapping targets (field key => label). 'ignore' is implicit.
	 *
	 * @return array
	 */
	public static function targets() {
		return array(
			'name_recorded'       => __( 'Full name', 'ap-one-name-studies' ),
			'forenames'           => __( 'Forenames', 'ap-one-name-studies' ),
			'surname_recorded'    => __( 'Surname', 'ap-one-name-studies' ),
			'eventdate'           => __( 'Date of the event', 'ap-one-name-studies' ),
			'recorddate'          => __( 'Date of the record (if different)', 'ap-one-name-studies' ),
			'place_recorded'      => __( 'Place', 'ap-one-name-studies' ),
			'recordtype'          => __( 'Record type (birth, census…)', 'ap-one-name-studies' ),
			'role'                => __( 'Role (witness, informant…)', 'ap-one-name-studies' ),
			'age_recorded'        => __( 'Age (as recorded)', 'ap-one-name-studies' ),
			'occupation_recorded' => __( 'Occupation (as recorded)', 'ap-one-name-studies' ),
			'relation_recorded'   => __( 'Relation to head (as recorded)', 'ap-one-name-studies' ),
			'condition_recorded'  => __( 'Condition / marital status (as recorded)', 'ap-one-name-studies' ),
			'birthplace_recorded' => __( 'Birthplace (as recorded)', 'ap-one-name-studies' ),
			'household_ref'       => __( 'Household reference (schedule no.)', 'ap-one-name-studies' ),
			'extra_mother'        => __( 'Mother\'s maiden name', 'ap-one-name-studies' ),
			'extra_spouse'        => __( 'Spouse surname', 'ap-one-name-studies' ),
			'citetext'            => __( 'Source reference', 'ap-one-name-studies' ),
			'note'                => __( 'Notes', 'ap-one-name-studies' ),
		);
	}

	/**
	 * Prebuilt templates: header-substring rules (checked in order) plus
	 * fixed defaults. Keys are stable identifiers.
	 *
	 * @return array
	 */
	public static function prebuilt_templates() {
		$freebmd_rules = array(
			'surname'    => 'surname_recorded',
			'given name' => 'forenames',
			'first name' => 'forenames',
			'forename'   => 'forenames',
			'quarter'    => 'eventdate',
			'qtr'        => 'eventdate',
			'year'       => 'eventdate',
			'district'   => 'place_recorded',
			'county'     => 'note',
			'volume'     => 'citetext',
			'vol'        => 'citetext',
			'page'       => 'citetext',
			'type'       => 'recordtype',
			'mother'     => 'extra_mother',
			'spouse'     => 'extra_spouse',
			'age'        => 'age_recorded',
		);
		$census_rules  = array(
			'piece'      => 'citetext',
			'folio'      => 'citetext',
			'schedule'   => 'citetext',
			'page'       => 'citetext',
			'reference'  => 'citetext',
			'birthplace' => 'birthplace_recorded',
			'where born' => 'birthplace_recorded',
			'born'       => 'birthplace_recorded',
			'surname'    => 'surname_recorded',
			'forename'   => 'forenames',
			'first name' => 'forenames',
			'given name' => 'forenames',
			'name'       => 'name_recorded',
			'year'       => 'eventdate',
			'date'       => 'eventdate',
			'address'    => 'place_recorded',
			'parish'     => 'place_recorded',
			'place'      => 'place_recorded',
			'district'   => 'place_recorded',
			'relation'   => 'relation_recorded',
			'condition'  => 'condition_recorded',
			'occupation' => 'occupation_recorded',
			'age'        => 'age_recorded',
		);

		return array(
			'freebmd-births'    => array(
				'label'    => __( 'FreeBMD - births', 'ap-one-name-studies' ),
				'rules'    => $freebmd_rules,
				'defaults' => array( 'recordtype' => 'birth' ),
			),
			'freebmd-marriages' => array(
				'label'    => __( 'FreeBMD - marriages', 'ap-one-name-studies' ),
				'rules'    => $freebmd_rules,
				'defaults' => array( 'recordtype' => 'marriage' ),
			),
			'freebmd-deaths'    => array(
				'label'    => __( 'FreeBMD - deaths', 'ap-one-name-studies' ),
				'rules'    => $freebmd_rules,
				'defaults' => array( 'recordtype' => 'death' ),
			),
			'census'            => array(
				'label'    => __( 'Census transcription', 'ap-one-name-studies' ),
				'rules'    => $census_rules,
				'defaults' => array( 'recordtype' => 'census' ),
			),
		);
	}

	// ── Rendering ─────────────────────────────────────────────────────────────

	/**
	 * Render the Import tab: upload form, or the mapping screen when an
	 * uploaded job is waiting.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_tab( $study ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$job_id = isset( $_GET['job'] ) ? sanitize_key( $_GET['job'] ) : '';
		$job    = $job_id ? self::get_job( $job_id ) : null;

		if ( $job && (int) $job['study_id'] === (int) $study->id ) {
			self::render_mapping( $study, $job_id, $job );
			return;
		}

		self::render_upload( $study );
	}

	/**
	 * Step 1: upload form.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_upload( $study ) {
		echo '<h2>' . esc_html__( 'Import occurrences from CSV', 'ap-one-name-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Bring your existing study data in from a spreadsheet: upload a CSV and match its columns to occurrence fields on the next screen. FreeBMD and census layouts are recognised automatically. Values are stored exactly as they appear in your file. Importing the same file twice creates duplicate entries - this importer never merges or overwrites.', 'ap-one-name-studies' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="aponst-form">';
		wp_nonce_field( 'aponst_import_upload' );
		echo '<input type="hidden" name="action" value="aponst_import_upload">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="aponst-import-file">' . esc_html__( 'CSV file', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input type="file" id="aponst-import-file" name="import_file" accept=".csv,.txt,text/csv" required>';
		echo '<p class="description">' . esc_html__( 'Comma, semicolon or tab separated; the first row must be column headings. Save as "CSV" from Excel or LibreOffice.', 'ap-one-name-studies' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( __( 'Upload and match columns', 'ap-one-name-studies' ) );
		echo '</form>';

		self::render_record_sets( $study );
	}

	/**
	 * Past imports as record sets, each undoable as a unit.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_record_sets( $study ) {
		$sets = \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom );
		if ( empty( $sets ) ) {
			return;
		}

		echo '<hr><h3>' . esc_html__( 'Imports and record sets', 'ap-one-name-studies' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Every import is kept as a record set, so a wrong file or a wrong matching can be undone as a whole - the listed rows are removed, nothing else is touched. "Manual entries" holds hand-entered occurrences and cannot be undone here.', 'ap-one-name-studies' ) . '</p>';

		echo '<table class="widefat striped aponst-table" style="max-width:900px"><thead><tr>';
		echo '<th>' . esc_html__( 'Record set', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Record type', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Imported', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Rows', 'ap-one-name-studies' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $sets as $set ) {
			$is_manual = ( \AncestorPress\Core\Record_Sets_Table::MANUAL_REF === $set->recordsetID );
			$rows      = \AncestorPress\Core\Occurrences_Table::count_by_tree(
				$study->gedcom,
				array(
					'recordsetID'     => $set->recordsetID,
					'include_private' => true,
				)
			);
			echo '<tr>';
			echo '<td><strong>' . esc_html( $is_manual ? __( 'Manual entries', 'ap-one-name-studies' ) : (string) $set->name ) . '</strong></td>';
			echo '<td>' . esc_html( (string) $set->recordtype ) . '</td>';
			echo '<td>' . esc_html( $set->import_date ? mysql2date( get_option( 'date_format' ), $set->import_date ) : '—' ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $rows ) ) . '</td>';
			echo '<td class="aponst-row-actions">';
			if ( ! $is_manual ) {
				$undo_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=aponst_undo_import&study_id=' . (int) $study->id . '&recordset=' . rawurlencode( $set->recordsetID ) ),
					'aponst_undo_import_' . $set->recordsetID
				);
				echo '<a href="' . esc_url( $undo_url ) . '" class="aponst-delete-link" onclick="return confirm(\'' . esc_js( __( 'Undo this import? Every occurrence it brought in will be permanently removed.', 'ap-one-name-studies' ) ) . '\');">' . esc_html__( 'Undo import', 'ap-one-name-studies' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Undo an import: delete the record set's occurrences, then the set.
	 *
	 * Caller has checked capability + nonce.
	 *
	 * @param  int    $study_id    Study row id.
	 * @param  string $recordsetID Record-set key.
	 * @return string Redirect msg key.
	 */
	public static function handle_undo( $study_id, $recordsetID ) {
		$study = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study || '' === $recordsetID || \AncestorPress\Core\Record_Sets_Table::MANUAL_REF === $recordsetID ) {
			return 'error';
		}
		if ( ! \AncestorPress\Core\Record_Sets_Table::get_by_ref( $study->gedcom, $recordsetID ) ) {
			return 'error';
		}
		\AncestorPress\Core\Occurrences_Table::delete_by_record_set( $study->gedcom, $recordsetID );
		\AncestorPress\Core\Record_Sets_Table::delete_by_ref( $study->gedcom, $recordsetID );
		return 'import_undone';
	}

	/**
	 * Step 2: mapping screen for an uploaded file.
	 *
	 * @param  object $study  Study row.
	 * @param  string $job_id Job key.
	 * @param  array  $job    Job record.
	 * @return void
	 */
	private static function render_mapping( $study, $job_id, $job ) {
		$headers  = $job['headers'];
		$preview  = $job['preview'];
		$targets  = self::targets();
		$prebuilt = self::prebuilt_templates();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- template pre-selection only changes which defaults render.
		$applied = isset( $_GET['template'] ) ? sanitize_text_field( wp_unslash( $_GET['template'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$mapping  = self::auto_map( $headers, $applied );
		$defaults = self::template_defaults( $applied );

		echo '<h2>' . esc_html__( 'Match columns', 'ap-one-name-studies' ) . '</h2>';
		echo '<p class="description">' . sprintf(
			/* translators: 1: file name, 2: row count */
			esc_html__( 'Your file %1$s has %2$s rows of data. For each of its columns, choose which study field that information belongs in - or leave it on "Ignore" to skip it. There\'s a short guide at the bottom of this page if anything is unclear.', 'ap-one-name-studies' ),
			'<code>' . esc_html( $job['filename'] ) . '</code>',
			esc_html( number_format_i18n( $job['total_rows'] ) )
		) . '</p>';

		// Template pre-select (re-renders the mapping with a template applied).
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="aponst-filters">';
		echo '<input type="hidden" name="page" value="aponst"><input type="hidden" name="view" value="study">';
		echo '<input type="hidden" name="study" value="' . esc_attr( (string) $study->id ) . '"><input type="hidden" name="tab" value="import">';
		echo '<input type="hidden" name="job" value="' . esc_attr( $job_id ) . '">';
		echo '<label for="aponst-template-select">' . esc_html__( 'Start from a template:', 'ap-one-name-studies' ) . '</label> ';
		echo '<select name="template" id="aponst-template-select">';
		echo '<option value="">' . esc_html__( 'Auto-detect from headings', 'ap-one-name-studies' ) . '</option>';
		foreach ( $prebuilt as $key => $t ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $applied, $key, false ) . '>' . esc_html( $t['label'] ) . '</option>';
		}
		// Your own saved templates (free, stored in the core import_maps table).
		foreach ( \AncestorPress\Core\Import_Maps_Table::get_all( $study->gedcom ) as $name => $t ) {
			$saved_val = 'saved:' . $name;
			echo '<option value="' . esc_attr( $saved_val ) . '"' . selected( $applied, $saved_val, false ) . '>' . esc_html( $name ) . ' (' . esc_html__( 'saved', 'ap-one-name-studies' ) . ')</option>';
		}
		echo '</select> ';
		submit_button( __( 'Apply', 'ap-one-name-studies' ), 'secondary', '', false );
		echo '</form>';

		// The mapping + run form.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="aponst-import-map-form">';
		wp_nonce_field( 'aponst_import_start' );
		echo '<input type="hidden" name="action" value="aponst_import_start">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		echo '<input type="hidden" name="job" value="' . esc_attr( $job_id ) . '">';

		echo '<table class="widefat striped aponst-table aponst-map-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Your column', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Sample values', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Imports as', 'ap-one-name-studies' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $headers as $i => $header ) {
			$samples = array();
			foreach ( $preview as $row ) {
				if ( isset( $row[ $i ] ) && '' !== trim( (string) $row[ $i ] ) ) {
					$samples[] = $row[ $i ];
				}
				if ( count( $samples ) >= 3 ) {
					break;
				}
			}
			echo '<tr>';
			echo '<td><strong>' . esc_html( $header ) . '</strong></td>';
			echo '<td class="aponst-samples">' . esc_html( wp_html_excerpt( implode( ' · ', $samples ), 60, '…' ) ) . '</td>';
			echo '<td><select name="map[' . esc_attr( (string) $i ) . ']">';
			echo '<option value="">' . esc_html__( '— Ignore —', 'ap-one-name-studies' ) . '</option>';
			$current = isset( $mapping[ $i ] ) ? $mapping[ $i ] : '';
			foreach ( $targets as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<p class="description">' . esc_html__( 'Tip: two columns may share one field. Point Quarter AND Year at "Date of the event" and they are read together ("Sep" + "1861" = Sep 1861); point Volume AND Page at "Source reference" and they combine too ("6a, 214").', 'ap-one-name-studies' ) . '</p>';

		echo '<h3>' . esc_html__( 'Import settings', 'ap-one-name-studies' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row"><label for="aponst-default-recordtype">' . esc_html__( 'Record type if not in a column', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input type="text" id="aponst-default-recordtype" name="default_recordtype" list="aponst-recordtypes" value="' . esc_attr( isset( $defaults['recordtype'] ) ? $defaults['recordtype'] : '' ) . '">';
		echo '<datalist id="aponst-recordtypes">';
		foreach ( APONST_Admin_Occurrences::record_types() as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"></option>';
		}
		echo '</datalist>';
		echo '<p class="description">' . esc_html__( 'Applied to every row unless a column is matched to "Record type".', 'ap-one-name-studies' ) . '</p></td></tr>';

		$groups = array();
		foreach ( APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID ) as $v ) {
			if ( ! empty( $v->variant_group ) ) {
				$groups[ $v->variant_group ] = true;
			}
		}
		$groups        = array_keys( $groups );
		$default_group = $groups ? $groups[0] : APONST_Admin::group_tag( $study->primary_surname ? $study->primary_surname : $study->study_name );
		echo '<tr><th scope="row"><label for="aponst-default-group">' . esc_html__( 'Variant group', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input type="text" id="aponst-default-group" name="default_group" value="' . esc_attr( $default_group ) . '">';
		echo '<p class="description">' . esc_html__( 'Every imported occurrence is filed under this grouping tag.', 'ap-one-name-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Excel date numbers', 'ap-one-name-studies' ) . '</th><td>';
		echo '<label><input type="checkbox" name="excel_serials" value="1" checked> ' . esc_html__( 'Read bare numbers like 20000 in date columns as Excel dates', 'ap-one-name-studies' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Excel sometimes exports dates as day-counts. Untick if your date columns contain plain numbers that are NOT dates.', 'ap-one-name-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="aponst-save-template">' . esc_html__( 'Save this matching as a template', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input type="text" id="aponst-save-template" name="save_template_as" placeholder="' . esc_attr__( 'e.g. My FreeBMD marriages export', 'ap-one-name-studies' ) . '">';
		echo '<p class="description">' . esc_html__( 'Optional. Named templates appear in the template list for one-click re-imports; matching is remembered by column heading, so column order can change.', 'ap-one-name-studies' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';

		submit_button( __( 'Import now', 'ap-one-name-studies' ), 'primary', 'submit', false );
		$cancel = wp_nonce_url(
			admin_url( 'admin-post.php?action=aponst_import_cancel&study_id=' . (int) $study->id . '&job=' . rawurlencode( $job_id ) ),
			'aponst_import_cancel_' . $job_id
		);
		echo ' <a href="' . esc_url( $cancel ) . '" class="button">' . esc_html__( 'Cancel and delete uploaded file', 'ap-one-name-studies' ) . '</a>';
		echo '</form>';

		// Progress UI driven by aponst-admin.js once the run starts.
		echo '<div id="aponst-import-progress" class="hidden" data-ajax="' . esc_attr( admin_url( 'admin-ajax.php' ) ) . '" data-job="' . esc_attr( $job_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'aponst_import_chunk_' . $job_id ) ) . '">';
		echo '<h3>' . esc_html__( 'Importing…', 'ap-one-name-studies' ) . '</h3>';
		echo '<p><progress id="aponst-import-bar" max="100" value="0"></progress> <span id="aponst-import-status"></span></p>';
		echo '</div>';

		self::render_guide();
	}

	/**
	 * The plain-English matching guide, shown at the bottom of the mapping
	 * screen. Written for a reader who has never met the word "field": the
	 * study owner's spreadsheet is decades of careful work and this screen is
	 * where they trust it to the plugin, so the guide errs on the side of
	 * saying the obvious.
	 *
	 * @return void
	 */
	private static function render_guide() {
		echo '<div class="aponst-tips-card" style="max-width:900px">';
		echo '<div class="aponst-tips-card-header">';
		echo '<span class="aponst-tips-circle-i">i</span>';
		echo '<span class="aponst-tips-card-title">' . esc_html__( 'How column matching works - a two-minute guide', 'ap-one-name-studies' ) . '</span>';
		echo '</div>';

		echo '<ol class="aponst-guide-steps">';

		echo '<li><strong>' . esc_html__( 'The left column is your spreadsheet; the right is your study.', 'ap-one-name-studies' ) . '</strong> '
			. esc_html__( 'Each row above is one column heading from your file, with a few sample values so you can see what is actually in it. Choose where each one belongs.', 'ap-one-name-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( '"Ignore" is a safe choice.', 'ap-one-name-studies' ) . '</strong> '
			. esc_html__( 'Ignored columns are simply not brought in. Nothing is removed from your file - it is never altered - so you can re-import later with different choices.', 'ap-one-name-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Two columns can feed one field.', 'ap-one-name-studies' ) . '</strong> '
			. esc_html__( 'FreeBMD keeps the quarter and the year apart, so point BOTH at "Date of the event": "Sep" and "1861" are read together as Sep 1861. Volume and Page both go to "Source reference" and become "6a, 214". The pieces combine in the order the columns appear in your file.', 'ap-one-name-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Dates can look like the records they came from.', 'ap-one-name-studies' ) . '</strong> '
			. esc_html__( '"Q3 1861", "4 Mar 1851", "abt 1790", "1751/52" are all understood. A date that cannot be read is still imported exactly as written - it just sits out of date sorting and the period analysis until you tidy it, and the import report tells you how many did.', 'ap-one-name-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Nothing is merged or overwritten. Ever.', 'ap-one-name-studies' ) . '</strong> '
			. esc_html__( 'Every value is stored exactly as it appears in your file, and importing never changes entries already in the study. That also means importing the same file twice creates duplicates - so import each file once.', 'ap-one-name-studies' ) . '</li>';

		echo '<li><strong>' . esc_html__( 'Doing this again next quarter? Save a template.', 'ap-one-name-studies' ) . '</strong> '
			. esc_html__( 'Give this matching a name in "Save this matching as a template" and next time it is one click. Templates remember your column HEADINGS, not their positions, so it still works if the columns move around.', 'ap-one-name-studies' ) . '</li>';

		echo '</ol>';
		echo '</div>';
	}

	// ── Auto-mapping ──────────────────────────────────────────────────────────

	/**
	 * Propose a mapping for a header row.
	 *
	 * @param  string[] $headers  CSV headers.
	 * @param  string   $template ''=generic auto, prebuilt key, or 'saved:Name'.
	 * @return array    column index => target key.
	 */
	private static function auto_map( $headers, $template = '' ) {
		// Saved template (free, core import_maps): exact header-name matching.
		if ( 0 === strpos( $template, 'saved:' ) ) {
			$saved = \AncestorPress\Core\Import_Maps_Table::get_by_name( substr( $template, 6 ) );
			if ( ! empty( $saved['mapping'] ) ) {
				$map = array();
				foreach ( $headers as $i => $h ) {
					$key = self::norm_header( $h );
					if ( isset( $saved['mapping'][ $key ] ) ) {
						$map[ $i ] = $saved['mapping'][ $key ];
					}
				}
				return $map;
			}
		}

		// Prebuilt (or generic) substring rules.
		$prebuilt = self::prebuilt_templates();
		$rules    = isset( $prebuilt[ $template ] )
			? $prebuilt[ $template ]['rules']
			: array_merge( $prebuilt['census']['rules'], $prebuilt['freebmd-births']['rules'] );

		$map = array();
		foreach ( $headers as $i => $h ) {
			$hl = strtolower( trim( $h ) );
			foreach ( $rules as $needle => $target ) {
				if ( false !== strpos( $hl, $needle ) ) {
					$map[ $i ] = $target;
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * Fixed defaults carried by a template selection.
	 *
	 * @param  string $template Template key.
	 * @return array
	 */
	private static function template_defaults( $template ) {
		if ( 0 === strpos( $template, 'saved:' ) ) {
			$saved = \AncestorPress\Core\Import_Maps_Table::get_by_name( substr( $template, 6 ) );
			return isset( $saved['defaults'] ) ? $saved['defaults'] : array();
		}
		$prebuilt = self::prebuilt_templates();
		return isset( $prebuilt[ $template ]['defaults'] ) ? $prebuilt[ $template ]['defaults'] : array();
	}

	/**
	 * Normalised header key for template matching.
	 *
	 * @param  string $header Raw header.
	 * @return string
	 */
	private static function norm_header( $header ) {
		return strtolower( trim( preg_replace( '/\s+/', ' ', (string) $header ) ) );
	}

	// ── Handlers ──────────────────────────────────────────────────────────────

	/**
	 * Handle the upload: stash the file privately, read headers + preview,
	 * create the job.
	 *
	 * @return array { study_id: int, job: string, msg: string }
	 */
	public static function handle_upload() {
		if ( ! current_user_can( APONST_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_import_upload' );

		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$study    = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study || empty( $_FILES['import_file'] ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- $_FILES fields are validated piecemeal below.
		$file = $_FILES['import_file'];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_upload_failed',
			);
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_not_csv',
			);
		}

		$dir = self::import_dir();
		if ( ! $dir ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		$job_id = strtolower( wp_generate_password( 12, false, false ) );
		$dest   = $dir . '/' . $job_id . '.csv';
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		if ( ! $wp_filesystem || ! $wp_filesystem->move( $file['tmp_name'], $dest, true ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		// Sniff delimiter + read headers and a preview.
		$delimiter = self::sniff_delimiter( $dest );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a staged CSV.
		$fh = fopen( $dest, 'r' );
		if ( ! $fh ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}
		$headers = fgetcsv( $fh, 0, $delimiter, '"', '\\' );
		if ( ! is_array( $headers ) || count( array_filter( $headers, 'strlen' ) ) < 1 ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fh );
			wp_delete_file( $dest );
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_no_header',
			);
		}
		// Strip UTF-8 BOM from the first header.
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] );
		$headers    = array_map( array( __CLASS__, 'to_utf8' ), $headers );

		$preview    = array();
		$total_rows = 0;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv idiom.
		while ( ( $row = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			if ( 1 === count( $row ) && null === $row[0] ) {
				continue; // Blank line.
			}
			++$total_rows;
			if ( count( $preview ) < 5 ) {
				$preview[] = array_map( array( __CLASS__, 'to_utf8' ), $row );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		if ( 0 === $total_rows ) {
			wp_delete_file( $dest );
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'import_empty',
			);
		}

		self::save_job(
			$job_id,
			array(
				'study_id'   => $study_id,
				'file'       => $dest,
				'filename'   => sanitize_file_name( (string) $file['name'] ),
				'delimiter'  => $delimiter,
				'headers'    => $headers,
				'preview'    => $preview,
				'total_rows' => $total_rows,
				'status'     => 'mapping',
				'offset'     => 0,
				'imported'   => 0,
				'skipped'    => 0,
				'date_warns' => 0,
			)
		);

		return array(
			'study_id' => $study_id,
			'job'      => $job_id,
			'msg'      => '',
		);
	}

	/**
	 * Handle "Import now": store the mapping + settings on the job, mark it
	 * runnable, optionally save the template. The actual rows import over
	 * AJAX chunks.
	 *
	 * @return array { study_id: int, job: string, msg: string }
	 */
	public static function handle_start() {
		if ( ! current_user_can( APONST_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_import_start' );

		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$job_id   = isset( $_POST['job'] ) ? sanitize_key( $_POST['job'] ) : '';
		$job      = $job_id ? self::get_job( $job_id ) : null;
		if ( ! $job || (int) $job['study_id'] !== $study_id ) {
			return array(
				'study_id' => $study_id,
				'job'      => '',
				'msg'      => 'error',
			);
		}

		$raw_map = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['map'] ) ) : array();
		$targets = self::targets();
		$mapping = array();
		foreach ( $raw_map as $col => $target ) {
			$col    = (int) $col;
			$target = sanitize_key( $target );
			if ( isset( $targets[ $target ] ) && isset( $job['headers'][ $col ] ) ) {
				$mapping[ $col ] = $target;
			}
		}

		// A usable name source is required: a full-name column, or a
		// forenames/surname column.
		$mapped_targets = array_values( $mapping );
		if ( ! array_intersect( array( 'name_recorded', 'surname_recorded', 'forenames' ), $mapped_targets ) ) {
			return array(
				'study_id' => $study_id,
				'job'      => $job_id,
				'msg'      => 'import_no_name_column',
			);
		}

		$job['mapping']  = $mapping;
		$job['defaults'] = array(
			'recordtype'    => isset( $_POST['default_recordtype'] ) ? sanitize_text_field( wp_unslash( $_POST['default_recordtype'] ) ) : '',
			'name_group'    => isset( $_POST['default_group'] ) ? sanitize_text_field( wp_unslash( $_POST['default_group'] ) ) : '',
			'excel_serials' => ! empty( $_POST['excel_serials'] ),
		);

		// Every import is a record set - the unit of inventory and reversal
		// (core 0.12.0). Created up front so each imported row files under it.
		$study              = APONST_Studies_Table::get( $study_id );
		$job['recordsetID'] = \AncestorPress\Core\Record_Sets_Table::insert(
			array(
				'gedcom'      => $study->gedcom,
				'name'        => $job['filename'],
				'recordtype'  => $job['defaults']['recordtype'],
				'import_date' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$job['status']      = 'running';
		self::save_job( $job_id, $job );

		// Persist as a named template (free - stored in the core import_maps
		// table, keyed by column heading so the workbook can reorder columns).
		$template_name = isset( $_POST['save_template_as'] ) ? sanitize_text_field( wp_unslash( $_POST['save_template_as'] ) ) : '';
		if ( '' !== $template_name ) {
			$columns = array();
			foreach ( $mapping as $col => $target ) {
				if ( isset( $job['headers'][ $col ] ) ) {
					$columns[ self::norm_header( $job['headers'][ $col ] ) ] = $target;
				}
			}
			\AncestorPress\Core\Import_Maps_Table::save( $template_name, $columns, array( 'recordtype' => $job['defaults']['recordtype'] ) );
		}

		return array(
			'study_id' => $study_id,
			'job'      => $job_id,
			'msg'      => '',
		);
	}

	/**
	 * AJAX: import the next chunk of rows.
	 *
	 * Nonce + capability checked by the registered ajax handler wrapper.
	 *
	 * @param  string $job_id Job key.
	 * @return array  Progress payload for the JS loop.
	 */
	public static function process_chunk( $job_id ) {
		$job = self::get_job( $job_id );
		if ( ! $job || 'running' !== $job['status'] ) {
			return array( 'error' => __( 'Import job not found or not running.', 'ap-one-name-studies' ) );
		}
		$study = APONST_Studies_Table::get( (int) $job['study_id'] );
		if ( ! $study ) {
			return array( 'error' => __( 'Study no longer exists.', 'ap-one-name-studies' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a staged CSV.
		$fh = fopen( $job['file'], 'r' );
		if ( ! $fh ) {
			return array( 'error' => __( 'Uploaded file has gone missing - upload it again.', 'ap-one-name-studies' ) );
		}

		fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ); // Skip header row.
		// Skip already-imported rows.
		for ( $i = 0; $i < $job['offset']; $i++ ) {
			if ( false === fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ) ) {
				break;
			}
		}

		$processed = 0;
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv idiom.
		while ( $processed < self::CHUNK_ROWS && ( $row = fgetcsv( $fh, 0, $job['delimiter'], '"', '\\' ) ) !== false ) {
			if ( 1 === count( $row ) && null === $row[0] ) {
				continue; // Blank line - not counted as a data row at upload either.
			}
			++$processed;
			$row    = array_map( array( __CLASS__, 'to_utf8' ), $row );
			$result = self::import_row( $study, $job, $row );
			if ( 'imported' === $result ) {
				++$job['imported'];
			} elseif ( 'date_warn' === $result ) {
				++$job['imported'];
				++$job['date_warns'];
			} else {
				++$job['skipped'];
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		$job['offset'] += $processed;
		$done           = ( $job['offset'] >= $job['total_rows'] ) || 0 === $processed;

		if ( $done ) {
			$job['status'] = 'done';
			wp_delete_file( $job['file'] );
			self::delete_job( $job_id );
			// Stamp the record set's row-count snapshot now the batch is in.
			if ( ! empty( $job['recordsetID'] ) ) {
				\AncestorPress\Core\Record_Sets_Table::refresh_row_count( $study->gedcom, $job['recordsetID'] );
			}
		} else {
			self::save_job( $job_id, $job );
		}

		return array(
			'done'       => $done,
			'offset'     => $job['offset'],
			'total'      => $job['total_rows'],
			'imported'   => $job['imported'],
			'skipped'    => $job['skipped'],
			'date_warns' => $job['date_warns'],
		);
	}

	/**
	 * Cancel a job: delete the staged file + job record.
	 *
	 * @param  string $job_id Job key.
	 * @return void
	 */
	public static function handle_cancel( $job_id ) {
		$job = self::get_job( $job_id );
		if ( $job && ! empty( $job['file'] ) ) {
			wp_delete_file( $job['file'] );
		}
		self::delete_job( $job_id );
	}

	/**
	 * Import one CSV row through the core occurrence API.
	 *
	 * @param  object $study Study row.
	 * @param  array  $job   Job record (mapping + defaults).
	 * @param  array  $row   CSV row values.
	 * @return string 'imported' | 'date_warn' | 'skipped'
	 */
	private static function import_row( $study, $job, $row ) {
		$fields = array();
		foreach ( $job['mapping'] as $col => $target ) {
			$value = isset( $row[ $col ] ) ? trim( (string) $row[ $col ] ) : '';
			if ( '' === $value ) {
				continue;
			}
			$fields[ $target ][] = $value;
		}

		$joined = array();
		foreach ( $fields as $target => $parts ) {
			if ( 'citetext' === $target ) {
				$joined[ $target ] = implode( ', ', $parts );
			} elseif ( 'note' === $target ) {
				$joined[ $target ] = implode( '; ', $parts );
			} else {
				$joined[ $target ] = implode( ' ', $parts );
			}
		}

		$forenames = isset( $joined['forenames'] ) ? $joined['forenames'] : '';
		$surname   = isset( $joined['surname_recorded'] ) ? $joined['surname_recorded'] : '';

		$name_recorded = isset( $joined['name_recorded'] ) ? $joined['name_recorded'] : trim( $forenames . ' ' . $surname );
		if ( '' === $name_recorded ) {
			return 'skipped';
		}

		// Spreadsheet names are usually already standardised; when only a
		// single name column exists it serves as both forms.
		$name_std = trim( $forenames . ' ' . $surname );
		if ( '' === $name_std ) {
			$name_std = $name_recorded;
		}

		$excel = ! empty( $job['defaults']['excel_serials'] );

		$eventdate  = isset( $joined['eventdate'] ) ? $joined['eventdate'] : '';
		$recorddate = isset( $joined['recorddate'] ) ? $joined['recorddate'] : '';
		$event      = \AncestorPress\Core\Dates::analyse( $eventdate, $excel );
		$record     = \AncestorPress\Core\Dates::analyse( $recorddate, $excel );

		// Record-type-specific overflow fields travel in the extra JSON
		// (mother's maiden name post-1911, spouse surname post-1912).
		$extra = array();
		if ( isset( $joined['extra_mother'] ) ) {
			$extra['mother_maiden_name'] = $joined['extra_mother'];
		}
		if ( isset( $joined['extra_spouse'] ) ) {
			$extra['spouse_surname'] = $joined['extra_spouse'];
		}

		$data = array(
			'gedcom'               => $study->gedcom,
			'recordsetID'          => ! empty( $job['recordsetID'] ) ? $job['recordsetID'] : \AncestorPress\Core\Record_Sets_Table::ensure_manual( $study->gedcom ),
			'name_recorded'        => $name_recorded,
			'name_std'             => $name_std,
			'surname_recorded'     => $surname,
			'forenames'            => $forenames,
			'name_group'           => isset( $job['defaults']['name_group'] ) ? $job['defaults']['name_group'] : '',
			'recordtype'           => isset( $joined['recordtype'] ) ? strtolower( $joined['recordtype'] ) : $job['defaults']['recordtype'],
			'role'                 => isset( $joined['role'] ) ? $joined['role'] : 'subject',
			'eventdate'            => $eventdate,
			'eventdatetr'          => $event['date'],
			'eventdate_precision'  => $event['date'] ? $event['precision'] : null,
			'eventdate_confidence' => $event['date'] ? ( $event['qualified'] ? 'low' : 'high' ) : null,
			'recorddate'           => $recorddate,
			'recorddatetr'         => $record['date'],
			'recorddate_precision' => $record['date'] ? $record['precision'] : null,
			'place_recorded'       => isset( $joined['place_recorded'] ) ? $joined['place_recorded'] : '',
			'household_ref'        => isset( $joined['household_ref'] ) ? $joined['household_ref'] : null,
			'age_recorded'         => isset( $joined['age_recorded'] ) ? $joined['age_recorded'] : null,
			'occupation_recorded'  => isset( $joined['occupation_recorded'] ) ? $joined['occupation_recorded'] : null,
			'relation_recorded'    => isset( $joined['relation_recorded'] ) ? $joined['relation_recorded'] : null,
			'condition_recorded'   => isset( $joined['condition_recorded'] ) ? $joined['condition_recorded'] : null,
			'birthplace_recorded'  => isset( $joined['birthplace_recorded'] ) ? $joined['birthplace_recorded'] : null,
			'extra'                => $extra ? wp_json_encode( $extra ) : null,
			'citetext'             => isset( $joined['citetext'] ) ? $joined['citetext'] : '',
			'note'                 => isset( $joined['note'] ) ? $joined['note'] : '',
			'metaphone'            => metaphone( $name_std ),
		);

		if ( ! \AncestorPress\Core\Occurrences_Table::insert( $data ) ) {
			return 'skipped';
		}

		$warn = ( '' !== $eventdate && null === $data['eventdatetr'] )
			|| ( '' !== $recorddate && null === $data['recorddatetr'] );
		return $warn ? 'date_warn' : 'imported';
	}

	// ── Job + file plumbing ───────────────────────────────────────────────────

	/**
	 * Private staging directory for uploads (blocked from web access).
	 *
	 * @return string|false
	 */
	private static function import_dir() {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}
		$dir = $uploads['basedir'] . '/aponst-imports';
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file.
			file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
		}
		return $dir;
	}

	/**
	 * Sniff the delimiter from the first line (comma / semicolon / tab).
	 *
	 * @param  string $file Path.
	 * @return string
	 */
	private static function sniff_delimiter( $file ) {
		$line = '';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- sniffing a staged CSV.
		$fh = fopen( $file, 'r' );
		if ( $fh ) {
			$line = (string) fgets( $fh, 8192 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fh );
		}
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);
		arsort( $counts );
		$best = key( $counts );
		return ( $counts[ $best ] > 0 ) ? $best : ',';
	}

	/**
	 * Best-effort UTF-8: leave valid UTF-8 alone, treat anything else as
	 * Windows-1252 (the overwhelmingly common non-UTF-8 spreadsheet export).
	 *
	 * @param  string|null $value Raw value.
	 * @return string
	 */
	public static function to_utf8( $value ) {
		$value = (string) $value;
		if ( '' === $value || 1 === preg_match( '//u', $value ) ) {
			return $value;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return mb_convert_encoding( $value, 'UTF-8', 'Windows-1252' );
		}
		return wp_check_invalid_utf8( $value, true );
	}

	/**
	 * Job storage (options, non-autoloaded).
	 *
	 * @param  string $job_id Job key.
	 * @return array|null
	 */
	private static function get_job( $job_id ) {
		$job = get_option( 'aponst_import_job_' . $job_id );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Persist a job record.
	 *
	 * @param  string $job_id Job key.
	 * @param  array  $job    Job record.
	 * @return void
	 */
	private static function save_job( $job_id, $job ) {
		update_option( 'aponst_import_job_' . $job_id, $job, false );
	}

	/**
	 * Remove a job record.
	 *
	 * @param  string $job_id Job key.
	 * @return void
	 */
	private static function delete_job( $job_id ) {
		delete_option( 'aponst_import_job_' . $job_id );
	}
}
