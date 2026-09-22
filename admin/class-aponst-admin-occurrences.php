<?php
/**
 * AP One-Name Studies - Occurrences admin (entry + listing).
 *
 * Keyboard-first single-occurrence entry: the form autofocuses the name
 * field, Enter submits, and "sticky" context fields (record type, dates,
 * place, source, group...) carry over to the next entry so a run of entries
 * from one register page needs only the changing fields typed. This is
 * deliberately NOT a bulk grid - Excel/Custodian own bulk entry (spec-05);
 * bulk arrival is the CSV importer's job.
 *
 * Every read/write goes through the CORE occurrence API
 * (Occurrences_Table). Verbatim fields are stored as typed and never
 * derived; parsed dates and metaphone are standardised values stored
 * alongside (spec-00 Section 3).
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Occurrences tab renderer + form handlers.
 *
 * @since 0.1.0
 */
class APONST_Admin_Occurrences {

	/**
	 * Rows per page in the admin listing.
	 */
	const PER_PAGE = 50;

	/**
	 * Suggested record types (datalist - free text remains allowed; the
	 * domain always has one more record type than any fixed list).
	 *
	 * @return string[]
	 */
	public static function record_types() {
		return array(
			'baptism',
			'birth',
			'marriage',
			'death',
			'burial',
			'census',
			'parish register',
			'probate',
			'will',
			'directory',
			'military',
			'passenger list',
			'newspaper',
			'monumental inscription',
			'electoral roll',
			'court',
			'tax',
			'apprenticeship',
			'other',
		);
	}

	/**
	 * Suggested roles (datalist).
	 *
	 * @return string[]
	 */
	public static function roles() {
		return array( 'subject', 'spouse', 'parent', 'child', 'householder', 'member-of-household', 'witness', 'beneficiary', 'informant', 'other' );
	}

	/**
	 * Render the Occurrences tab for a study.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_tab( $study ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only listing filters; mutations go through nonce-checked admin-post handlers.
		$occ_id = isset( $_GET['occ'] ) ? absint( $_GET['occ'] ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		$filters = array(
			'search'     => isset( $_GET['occ_s'] ) ? sanitize_text_field( wp_unslash( $_GET['occ_s'] ) ) : '',
			'recordtype' => isset( $_GET['occ_type'] ) ? sanitize_text_field( wp_unslash( $_GET['occ_type'] ) ) : '',
			'group'      => isset( $_GET['occ_group'] ) ? sanitize_text_field( wp_unslash( $_GET['occ_group'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$editing = null;
		if ( $occ_id ) {
			$editing = \AncestorPress\Core\Occurrences_Table::get( $occ_id );
			if ( $editing && $editing->gedcom !== $study->gedcom ) {
				$editing = null; // Not this study's row - never edit across datasets.
			}
		}

		self::render_entry_form( $study, $editing );
		self::render_list( $study, $filters, $paged );
	}

	/**
	 * The entry/edit form.
	 *
	 * @param  object      $study   Study row.
	 * @param  object|null $editing Occurrence being edited, or null for add.
	 * @return void
	 */
	private static function render_entry_form( $study, $editing ) {
		$is_edit = (bool) $editing;
		$sticky  = $is_edit ? array() : self::get_sticky( $study->id );

		$val = function ( $field, $fallback = '' ) use ( $editing, $sticky ) {
			if ( $editing && isset( $editing->{$field} ) && null !== $editing->{$field} ) {
				return (string) $editing->{$field};
			}
			return isset( $sticky[ $field ] ) ? (string) $sticky[ $field ] : $fallback;
		};

		// The study's variant groups (usually one; deviants share it).
		$groups = array();
		foreach ( APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID ) as $v ) {
			if ( ! empty( $v->variant_group ) ) {
				$groups[ $v->variant_group ] = true;
			}
		}
		$groups        = array_keys( $groups );
		$default_group = $groups ? $groups[0] : APONST_Admin::group_tag( $study->primary_surname ? $study->primary_surname : $study->study_name );

		echo '<h2>' . esc_html( $is_edit ? __( 'Edit occurrence', 'ap-one-name-studies' ) : __( 'Add occurrence', 'ap-one-name-studies' ) ) . '</h2>';
		if ( ! $is_edit ) {
			echo '<p class="description">' . esc_html__( 'Built for a run of entries from one source: context fields (type, dates, place, source, group) keep their values after each save, the cursor returns to the name field, and Enter saves. Record names, dates and places exactly as written - the original is never altered; sorting and analysis use separately-stored standardised values.', 'ap-one-name-studies' ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aponst-form aponst-occ-form" id="aponst-occ-form">';
		wp_nonce_field( 'aponst_save_occurrence' );
		echo '<input type="hidden" name="action" value="aponst_save_occurrence">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		if ( $is_edit ) {
			echo '<input type="hidden" name="occ_id" value="' . esc_attr( (string) $editing->id ) . '">';
		}

		echo '<div class="aponst-occ-grid">';

		// Row 1: the person as recorded.
		echo '<p class="aponst-field aponst-w2"><label for="aponst-occ-name">' . esc_html__( 'Name as recorded *', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-name" name="name_recorded" required value="' . esc_attr( $is_edit ? (string) $editing->name_recorded : '' ) . '">';
		echo '<span class="description">' . esc_html__( 'Exactly as it appears in the source, warts and all.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-forenames">' . esc_html__( 'Forenames (standardised)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-forenames" name="forenames" value="' . esc_attr( $is_edit ? (string) $editing->forenames : '' ) . '"></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-surname">' . esc_html__( 'Surname (standardised)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-surname" name="surname_recorded" value="' . esc_attr( $val( 'surname_recorded', (string) $study->primary_surname ) ) . '">';
		echo '<span class="description">' . esc_html__( 'The spelling you file this under.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-name-std">' . esc_html__( 'Standardised name', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-name-std" name="name_std" value="' . esc_attr( $is_edit ? (string) $editing->name_std : '' ) . '">';
		echo '<span class="description">' . esc_html__( 'Auto-filled from forenames + surname; edit if needed. Drives sorting and search.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-group">' . esc_html__( 'Variant group', 'ap-one-name-studies' ) . '</label>';
		echo '<select id="aponst-occ-group" name="name_group">';
		echo '<option value="">' . esc_html__( '(none)', 'ap-one-name-studies' ) . '</option>';
		$selected_group = $val( 'name_group', $default_group );
		foreach ( $groups as $g ) {
			echo '<option value="' . esc_attr( $g ) . '"' . selected( $selected_group, $g, false ) . '>' . esc_html( $g ) . '</option>';
		}
		if ( $selected_group && ! in_array( $selected_group, $groups, true ) ) {
			echo '<option value="' . esc_attr( $selected_group ) . '" selected>' . esc_html( $selected_group ) . '</option>';
		}
		echo '</select>';
		echo '<span class="description">' . esc_html__( 'Files the occurrence under the study\'s canonical grouping.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-role">' . esc_html__( 'Role', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-role" name="role" list="aponst-roles" value="' . esc_attr( $val( 'role', 'subject' ) ) . '">';
		echo '<datalist id="aponst-roles">';
		foreach ( self::roles() as $r ) {
			echo '<option value="' . esc_attr( $r ) . '"></option>';
		}
		echo '</datalist>';
		echo '<span class="description">' . esc_html__( 'Witnesses and beneficiaries are people too - capture them.', 'ap-one-name-studies' ) . '</span></p>';

		// Row 2: the record.
		echo '<p class="aponst-field"><label for="aponst-occ-type">' . esc_html__( 'Record type', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-type" name="recordtype" list="aponst-recordtypes" value="' . esc_attr( $val( 'recordtype' ) ) . '">';
		echo '<datalist id="aponst-recordtypes">';
		foreach ( self::record_types() as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"></option>';
		}
		echo '</datalist></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-eventdate">' . esc_html__( 'Event date (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-eventdate" name="eventdate" value="' . esc_attr( $val( 'eventdate' ) ) . '" placeholder="' . esc_attr__( 'e.g. 4 Mar 1851, Q3 1861, abt 1790', 'ap-one-name-studies' ) . '">';
		echo '<span class="description">' . esc_html__( 'When the event happened. Stored as written; also parsed for sorting where possible.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-recorddate">' . esc_html__( 'Record date (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-recorddate" name="recorddate" value="' . esc_attr( $val( 'recorddate' ) ) . '">';
		echo '<span class="description">' . esc_html__( 'When the record was made, if different - a burial register entry vs the death, a census night vs enumeration.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field aponst-w2"><label for="aponst-occ-place">' . esc_html__( 'Place as recorded', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-place" name="place_recorded" value="' . esc_attr( $val( 'place_recorded' ) ) . '">';
		echo '<span class="description">' . esc_html__( 'Exactly as written ("Chip. Sodbury RD" stays "Chip. Sodbury RD"). Matching spellings group together in analysis; a place-matching step comes later and never rewrites this.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field aponst-w2"><label for="aponst-occ-citetext">' . esc_html__( 'Source / citation', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-citetext" name="citetext" value="' . esc_attr( $val( 'citetext' ) ) . '" placeholder="' . esc_attr__( 'e.g. GRO Marriages Q3 1861 Chipping Sodbury 6a 123', 'ap-one-name-studies' ) . '">';
		echo '<span class="description">' . esc_html__( 'Where this was found - enough for someone else to find it again.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-quay">' . esc_html__( 'Confidence', 'ap-one-name-studies' ) . '</label>';
		echo '<select id="aponst-occ-quay" name="quay">';
		$quay_labels  = array(
			''  => __( '(unset)', 'ap-one-name-studies' ),
			'0' => __( '0 - unreliable / estimated', 'ap-one-name-studies' ),
			'1' => __( '1 - questionable', 'ap-one-name-studies' ),
			'2' => __( '2 - secondary evidence', 'ap-one-name-studies' ),
			'3' => __( '3 - primary evidence', 'ap-one-name-studies' ),
		);
		$quay_current = $is_edit ? ( null === $editing->quay ? '' : (string) $editing->quay ) : $val( 'quay' );
		foreach ( $quay_labels as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $quay_current, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';

		// Row 3: what the record says about the person (census and similar).
		// All as-recorded verbatim; each has its own column so it stays
		// queryable (the old squash into the note is retired - core 0.12.0).
		echo '<p class="aponst-field"><label for="aponst-occ-age">' . esc_html__( 'Age (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-age" name="age_recorded" value="' . esc_attr( $is_edit ? (string) $editing->age_recorded : '' ) . '"></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-occupation">' . esc_html__( 'Occupation (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-occupation" name="occupation_recorded" value="' . esc_attr( $is_edit ? (string) $editing->occupation_recorded : '' ) . '"></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-relation">' . esc_html__( 'Relation to head (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-relation" name="relation_recorded" value="' . esc_attr( $is_edit ? (string) $editing->relation_recorded : '' ) . '"></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-condition">' . esc_html__( 'Condition (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-condition" name="condition_recorded" value="' . esc_attr( $is_edit ? (string) $editing->condition_recorded : '' ) . '" placeholder="' . esc_attr__( 'e.g. Mar, Unm, Widow', 'ap-one-name-studies' ) . '"></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-birthplace">' . esc_html__( 'Birthplace (as recorded)', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-birthplace" name="birthplace_recorded" value="' . esc_attr( $is_edit ? (string) $editing->birthplace_recorded : '' ) . '"></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-household">' . esc_html__( 'Household reference', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-household" name="household_ref" value="' . esc_attr( $val( 'household_ref' ) ) . '" placeholder="' . esc_attr__( 'e.g. schedule 42', 'ap-one-name-studies' ) . '">';
		echo '<span class="description">' . esc_html__( 'The same reference on each member groups a census household. Sticks between entries while you work through one household.', 'ap-one-name-studies' ) . '</span></p>';

		echo '<p class="aponst-field"><label for="aponst-occ-note">' . esc_html__( 'Note', 'ap-one-name-studies' ) . '</label>';
		echo '<input type="text" id="aponst-occ-note" name="note" value="' . esc_attr( $is_edit ? (string) $editing->note : '' ) . '"></p>';

		echo '<p class="aponst-field"><label><input type="checkbox" name="private" value="1"' . checked( $is_edit ? (int) $editing->private : 0, 1, false ) . '> ' . esc_html__( 'Private (never shown on public pages)', 'ap-one-name-studies' ) . '</label></p>';

		echo '</div>';

		submit_button( $is_edit ? __( 'Save occurrence', 'ap-one-name-studies' ) : __( 'Add occurrence (Enter)', 'ap-one-name-studies' ), 'primary', 'submit', false );
		if ( $is_edit ) {
			$cancel = admin_url( 'admin.php?page=aponst&view=study&study=' . (int) $study->id . '&tab=occurrences' );
			echo ' <a href="' . esc_url( $cancel ) . '" class="button">' . esc_html__( 'Cancel edit', 'ap-one-name-studies' ) . '</a>';
		}
		echo '</form>';
	}

	/**
	 * The paginated listing with filters.
	 *
	 * @param  object $study   Study row.
	 * @param  array  $filters search/recordtype/group.
	 * @param  int    $paged   Page number (1-based).
	 * @return void
	 */
	private static function render_list( $study, $filters, $paged ) {
		$args = array( 'include_private' => true );
		if ( '' !== $filters['search'] ) {
			$args['search'] = $filters['search'];
		}
		if ( '' !== $filters['recordtype'] ) {
			$args['recordtype'] = $filters['recordtype'];
		}
		if ( '' !== $filters['group'] ) {
			$args['name_group'] = $filters['group'];
		}

		$total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $args );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $paged, $pages );

		$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
			$study->gedcom,
			$args + array(
				'orderby' => 'id',
				'order'   => 'DESC',
				'limit'   => self::PER_PAGE,
				'offset'  => ( $paged - 1 ) * self::PER_PAGE,
			)
		);

		echo '<hr><h2>' . esc_html__( 'Occurrences', 'ap-one-name-studies' ) . ' <span class="aponst-count">(' . esc_html( number_format_i18n( $total ) ) . ')</span></h2>';

		// Filter bar (GET back to the same tab).
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="aponst-filters">';
		echo '<input type="hidden" name="page" value="aponst"><input type="hidden" name="view" value="study">';
		echo '<input type="hidden" name="study" value="' . esc_attr( (string) $study->id ) . '"><input type="hidden" name="tab" value="occurrences">';
		echo '<input type="search" name="occ_s" placeholder="' . esc_attr__( 'Search names...', 'ap-one-name-studies' ) . '" value="' . esc_attr( $filters['search'] ) . '"> ';
		echo '<select name="occ_type"><option value="">' . esc_html__( 'All record types', 'ap-one-name-studies' ) . '</option>';
		foreach ( \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom ) as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"' . selected( $filters['recordtype'], $t, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'ap-one-name-studies' ), 'secondary', '', false );
		echo '</form>';

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No occurrences yet. Add the first one above, or bring a spreadsheet in via the Import tab.', 'ap-one-name-studies' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped aponst-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Name as recorded', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Standardised', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Event date', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Place as recorded', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Role', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html__( 'Source', 'ap-one-name-studies' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		$base = admin_url( 'admin.php?page=aponst&view=study&study=' . (int) $study->id . '&tab=occurrences' );
		foreach ( $rows as $o ) {
			$edit_url   = $base . '&occ=' . (int) $o->id;
			$delete_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=aponst_delete_occurrence&occ_id=' . (int) $o->id . '&study_id=' . (int) $study->id ),
				'aponst_delete_occurrence_' . (int) $o->id
			);
			echo '<tr>';
			echo '<td><strong>' . esc_html( $o->name_recorded ) . '</strong>' . ( $o->private ? ' <span class="aponst-badge aponst-badge-deviant">' . esc_html__( 'private', 'ap-one-name-studies' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( (string) $o->name_std ) . '</td>';
			echo '<td>' . esc_html( (string) $o->recordtype ) . '</td>';
			echo '<td title="' . esc_attr( (string) $o->eventdatetr ) . '">' . esc_html( (string) $o->eventdate ) . '</td>';
			echo '<td>' . esc_html( (string) $o->place_recorded ) . '</td>';
			echo '<td>' . esc_html( (string) $o->role ) . '</td>';
			echo '<td>' . esc_html( wp_html_excerpt( (string) $o->citetext, 40, '…' ) ) . '</td>';
			echo '<td class="aponst-row-actions"><a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'ap-one-name-studies' ) . '</a> | ';
			echo '<a href="' . esc_url( $delete_url ) . '" class="aponst-delete-link" onclick="return confirm(\'' . esc_js( __( 'Delete this occurrence permanently?', 'ap-one-name-studies' ) ) . '\');">' . esc_html__( 'Delete', 'ap-one-name-studies' ) . '</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		// Pagination.
		if ( $pages > 1 ) {
			$filter_qs = http_build_query(
				array_filter(
					array(
						'occ_s'     => $filters['search'],
						'occ_type'  => $filters['recordtype'],
						'occ_group' => $filters['group'],
					)
				)
			);
			echo '<div class="tablenav"><div class="tablenav-pages"><span class="pagination-links">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				$url = $base . '&paged=' . $p . ( $filter_qs ? '&' . $filter_qs : '' );
				if ( $p === $paged ) {
					echo '<span class="tablenav-pages-navspan button disabled">' . esc_html( (string) $p ) . '</span> ';
				} elseif ( $p <= 2 || $p > $pages - 2 || abs( $p - $paged ) <= 2 ) {
					echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( (string) $p ) . '</a> ';
				} elseif ( 3 === $p || $p === $pages - 2 ) {
					echo '<span class="tablenav-pages-navspan">…</span> ';
				}
			}
			echo '</span></div></div>';
		}
	}

	// ── Handlers (called from APONST_Admin-registered admin-post actions) ──────

	/**
	 * Insert or update an occurrence via the core API.
	 *
	 * @return array { study_id: int, msg: string } redirect hints.
	 */
	public static function handle_save() {
		if ( ! current_user_can( APONST_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_save_occurrence' );

		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$occ_id   = isset( $_POST['occ_id'] ) ? absint( $_POST['occ_id'] ) : 0;
		$study    = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			return array(
				'study_id' => 0,
				'msg'      => 'error',
			);
		}

		// Nonce + capability are verified above; snapshot the raw POST once so
		// the field reader below works from a local array, not the superglobal.
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- each field is sanitised on read below.
		$text = function ( $key ) use ( $post ) {
			return isset( $post[ $key ] ) ? sanitize_text_field( $post[ $key ] ) : '';
		};

		$name_recorded = $text( 'name_recorded' );
		if ( '' === $name_recorded ) {
			return array(
				'study_id' => $study_id,
				'msg'      => 'error',
			);
		}

		$forenames = $text( 'forenames' );
		$surname   = $text( 'surname_recorded' );
		$name_std  = $text( 'name_std' );
		if ( '' === $name_std ) {
			$name_std = trim( $forenames . ' ' . $surname );
		}

		$eventdate  = $text( 'eventdate' );
		$recorddate = $text( 'recorddate' );
		$quay_raw   = $text( 'quay' );
		$event      = \AncestorPress\Core\Dates::analyse( $eventdate );
		$record     = \AncestorPress\Core\Dates::analyse( $recorddate );

		$data = array(
			'name_recorded'        => $name_recorded,
			'name_std'             => $name_std,
			'surname_recorded'     => $surname,
			'forenames'            => $forenames,
			'name_group'           => $text( 'name_group' ),
			'recordtype'           => $text( 'recordtype' ),
			'role'                 => $text( 'role' ) ? $text( 'role' ) : 'subject',
			'eventdate'            => $eventdate,
			'eventdatetr'          => $event['date'],
			'eventdate_precision'  => $event['date'] ? $event['precision'] : null,
			'eventdate_confidence' => $event['date'] ? ( $event['qualified'] ? 'low' : 'high' ) : null,
			'recorddate'           => $recorddate,
			'recorddatetr'         => $record['date'],
			'recorddate_precision' => $record['date'] ? $record['precision'] : null,
			'place_recorded'       => $text( 'place_recorded' ),
			'household_ref'        => $text( 'household_ref' ),
			'age_recorded'         => $text( 'age_recorded' ),
			'occupation_recorded'  => $text( 'occupation_recorded' ),
			'relation_recorded'    => $text( 'relation_recorded' ),
			'condition_recorded'   => $text( 'condition_recorded' ),
			'birthplace_recorded'  => $text( 'birthplace_recorded' ),
			'citetext'             => $text( 'citetext' ),
			'quay'                 => ( '' === $quay_raw ) ? null : max( 0, min( 3, (int) $quay_raw ) ),
			'private'              => empty( $post['private'] ) ? 0 : 1,
			'note'                 => $text( 'note' ),
			'metaphone'            => $name_std ? metaphone( $name_std ) : '',
		);

		if ( $occ_id ) {
			$existing = \AncestorPress\Core\Occurrences_Table::get( $occ_id );
			if ( ! $existing || $existing->gedcom !== $study->gedcom ) {
				return array(
					'study_id' => $study_id,
					'msg'      => 'error',
				);
			}
			$ok = \AncestorPress\Core\Occurrences_Table::update( $occ_id, $data );
		} else {
			// Hand-entered rows file under the dataset's manual record set.
			$data['gedcom']      = $study->gedcom;
			$data['recordsetID'] = \AncestorPress\Core\Record_Sets_Table::ensure_manual( $study->gedcom );
			$ok                  = \AncestorPress\Core\Occurrences_Table::insert( $data );
			self::set_sticky( $study->id, $data );
			if ( false !== $ok ) {
				\AncestorPress\Core\Record_Sets_Table::refresh_row_count( $study->gedcom, $data['recordsetID'] );
			}
		}

		if ( false === $ok ) {
			return array(
				'study_id' => $study_id,
				'msg'      => 'error',
			);
		}

		// Warn (not fail) when a non-empty date couldn't be indexed.
		$date_warn = ( '' !== $eventdate && null === $data['eventdatetr'] )
			|| ( '' !== $recorddate && null === $data['recorddatetr'] );

		return array(
			'study_id' => $study_id,
			'msg'      => $date_warn ? 'occ_saved_date_warn' : 'occ_saved',
		);
	}

	/**
	 * Delete an occurrence (scoped to the study's dataset).
	 *
	 * @param  int $occ_id   Occurrence row id.
	 * @param  int $study_id Study row id.
	 * @return string Redirect msg key.
	 */
	public static function handle_delete( $occ_id, $study_id ) {
		$study = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		$occ   = $occ_id ? \AncestorPress\Core\Occurrences_Table::get( $occ_id ) : null;
		if ( ! $study || ! $occ || $occ->gedcom !== $study->gedcom ) {
			return 'error';
		}
		return ( false === \AncestorPress\Core\Occurrences_Table::delete( $occ_id ) ) ? 'error' : 'occ_deleted';
	}

	// ── Sticky context fields (per user, per study) ──────────────────────────

	/**
	 * Fields carried over to the next entry.
	 *
	 * @var string[]
	 */
	const STICKY_FIELDS = array( 'surname_recorded', 'name_group', 'recordtype', 'role', 'eventdate', 'recorddate', 'place_recorded', 'household_ref', 'citetext', 'quay' );

	/**
	 * Read the current user's sticky values for a study.
	 *
	 * @param  int $study_id Study row id.
	 * @return array
	 */
	private static function get_sticky( $study_id ) {
		$all = get_user_meta( get_current_user_id(), 'aponst_sticky_entry', true );
		return ( is_array( $all ) && isset( $all[ $study_id ] ) && is_array( $all[ $study_id ] ) ) ? $all[ $study_id ] : array();
	}

	/**
	 * Store sticky values after an insert.
	 *
	 * @param  int   $study_id Study row id.
	 * @param  array $data     Saved occurrence data.
	 * @return void
	 */
	private static function set_sticky( $study_id, $data ) {
		$all = get_user_meta( get_current_user_id(), 'aponst_sticky_entry', true );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$sticky = array();
		foreach ( self::STICKY_FIELDS as $f ) {
			if ( isset( $data[ $f ] ) && null !== $data[ $f ] ) {
				$sticky[ $f ] = (string) $data[ $f ];
			}
		}
		$all[ $study_id ] = $sticky;
		update_user_meta( get_current_user_id(), 'aponst_sticky_entry', $all );
	}
}
