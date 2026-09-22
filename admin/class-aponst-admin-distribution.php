<?php
/**
 * AP One-Name Studies - Distribution analysis (admin).
 *
 * Occurrences by place and period, computed by the core aggregation API in
 * one pass. Places group by their resolved authority entry when one exists,
 * otherwise by the verbatim string - so unmatched spellings of a place show
 * separately (which is itself useful analysis) rather than vanishing.
 *
 * The SVG choropleth (spec-05 open question 2) is deliberately NOT here yet:
 * it needs a properly licensed GB/Ireland county boundary asset and a
 * place->county resolution step; fabricating geography would be worse than
 * shipping the table first.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Distribution tab renderer.
 *
 * @since 0.1.0
 */
class APONST_Admin_Distribution {

	/**
	 * Max place rows in the matrix.
	 */
	const MAX_PLACES = 25;

	/**
	 * Render the Distribution tab (sub-views: table / map / assign counties).
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_tab( $study ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$dview = isset( $_GET['dview'] ) ? sanitize_key( $_GET['dview'] ) : 'table';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$base  = admin_url( 'admin.php?page=aponst&view=study&study=' . (int) $study->id . '&tab=distribution' );
		$views = array(
			'table'  => __( 'Table', 'ap-one-name-studies' ),
			'map'    => __( 'Map', 'ap-one-name-studies' ),
			'assign' => __( 'Assign counties', 'ap-one-name-studies' ),
		);
		if ( ! isset( $views[ $dview ] ) ) {
			$dview = 'table';
		}
		echo '<ul class="subsubsub aponst-subviews">';
		foreach ( $views as $key => $label ) {
			echo '<li><a href="' . esc_url( $base . '&dview=' . $key ) . '"' . ( $key === $dview ? ' class="current"' : '' ) . '>' . esc_html( $label ) . '</a>' . ( 'assign' === $key ? '' : ' | ' ) . '</li>';
		}
		echo '</ul><div style="clear:both"></div>';

		if ( 'map' === $dview ) {
			self::render_map( $study );
			return;
		}
		if ( 'assign' === $dview ) {
			self::render_assign( $study );
			return;
		}
		self::render_table( $study );
	}

	/**
	 * The place x period table view.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_table( $study ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only analysis controls.
		$span = isset( $_GET['span'] ) ? absint( $_GET['span'] ) : 25;
		if ( ! in_array( $span, array( 10, 25, 50 ), true ) ) {
			$span = 25;
		}
		$type = isset( $_GET['dist_type'] ) ? sanitize_text_field( wp_unslash( $_GET['dist_type'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<h2>' . esc_html__( 'Distribution', 'ap-one-name-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Where and when the name occurs, from the study\'s own data. Places appear exactly as recorded; different spellings of one place count separately until they are matched (a place-matching step is planned - it will group them without ever rewriting your originals). Occurrences whose dates could not be read appear in the "undated" column.', 'ap-one-name-studies' ) . '</p>';

		$args = array( 'include_private' => true );
		if ( '' !== $type ) {
			$args['recordtype'] = $type;
		}

		$total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $args );
		if ( 0 === $total ) {
			echo '<p>' . esc_html__( 'No occurrences to analyse yet.', 'ap-one-name-studies' ) . '</p>';
			return;
		}

		// Controls.
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="aponst-filters">';
		echo '<input type="hidden" name="page" value="aponst"><input type="hidden" name="view" value="study">';
		echo '<input type="hidden" name="study" value="' . esc_attr( (string) $study->id ) . '"><input type="hidden" name="tab" value="distribution">';
		echo '<label>' . esc_html__( 'Period width:', 'ap-one-name-studies' ) . ' <select name="span">';
		foreach ( array( 10, 25, 50 ) as $s ) {
			echo '<option value="' . esc_attr( (string) $s ) . '"' . selected( $span, $s, false ) . '>' . esc_html( sprintf( /* translators: %d: years */ __( '%d years', 'ap-one-name-studies' ), $s ) ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>' . esc_html__( 'Record type:', 'ap-one-name-studies' ) . ' <select name="dist_type"><option value="">' . esc_html__( 'All', 'ap-one-name-studies' ) . '</option>';
		foreach ( \AncestorPress\Core\Occurrences_Table::record_types( $study->gedcom ) as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"' . selected( $type, $t, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select></label> ';
		submit_button( __( 'Apply', 'ap-one-name-studies' ), 'secondary', '', false );
		echo '</form>';

		// Data: one aggregated pass, then pivot in PHP.
		$cells      = \AncestorPress\Core\Occurrences_Table::counts_by_place_period(
			$study->gedcom,
			$args + array(
				'span'  => $span,
				'limit' => 5000,
			)
		);
		$top_places = \AncestorPress\Core\Occurrences_Table::counts_by_place( $study->gedcom, $args + array( 'limit' => self::MAX_PLACES ) );

		// Row order = top places; column set = every period seen.
		$place_key = function ( $placeID, $place_recorded ) {
			return '' !== (string) $placeID ? 'id:' . $placeID : 'raw:' . $place_recorded;
		};

		$rows   = array(); // Rows keyed by place: label, total, per-period cells.
		$labels = array();
		foreach ( $top_places as $p ) {
			$key            = $place_key( $p->placeID, $p->place_recorded );
			$labels[ $key ] = '' !== $p->place_recorded ? $p->place_recorded : __( '(no place recorded)', 'ap-one-name-studies' );
			$rows[ $key ]   = array(
				'total' => (int) $p->total,
				'cells' => array(),
			);
		}

		$periods   = array();
		$other_row = array(
			'total' => 0,
			'cells' => array(),
		);
		$has_other = false;
		foreach ( $cells as $c ) {
			$key                = $place_key( $c->placeID, $c->place_recorded );
			$period             = ( null === $c->period_start ) ? 'undated' : (string) (int) $c->period_start;
			$periods[ $period ] = true;
			if ( isset( $rows[ $key ] ) ) {
				$rows[ $key ]['cells'][ $period ] = ( isset( $rows[ $key ]['cells'][ $period ] ) ? $rows[ $key ]['cells'][ $period ] : 0 ) + (int) $c->total;
			} else {
				$has_other                     = true;
				$other_row['total']           += (int) $c->total;
				$other_row['cells'][ $period ] = ( isset( $other_row['cells'][ $period ] ) ? $other_row['cells'][ $period ] : 0 ) + (int) $c->total;
			}
		}

		// Sorted period columns, undated last.
		$period_keys = array_keys( $periods );
		$undated     = in_array( 'undated', $period_keys, true );
		$period_keys = array_filter(
			$period_keys,
			function ( $k ) {
				return 'undated' !== $k;
			}
		);
		sort( $period_keys, SORT_NUMERIC );
		if ( $undated ) {
			$period_keys[] = 'undated';
		}

		if ( count( $period_keys ) > 20 ) {
			echo '<p class="description">' . esc_html__( 'A lot of period columns - a wider period width reads better.', 'ap-one-name-studies' ) . '</p>';
		}

		echo '<div class="aponst-dist-scroll"><table class="widefat striped aponst-table aponst-dist-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Place (as recorded)', 'ap-one-name-studies' ) . '</th>';
		echo '<th class="aponst-num">' . esc_html__( 'Total', 'ap-one-name-studies' ) . '</th>';
		foreach ( $period_keys as $pk ) {
			if ( 'undated' === $pk ) {
				echo '<th class="aponst-num">' . esc_html__( 'undated', 'ap-one-name-studies' ) . '</th>';
			} else {
				echo '<th class="aponst-num">' . esc_html( $pk . '–' . ( (int) $pk + $span - 1 ) ) . '</th>';
			}
		}
		echo '</tr></thead><tbody>';

		foreach ( $rows as $key => $r ) {
			echo '<tr><td>' . esc_html( $labels[ $key ] ) . '</td>';
			echo '<td class="aponst-num"><strong>' . esc_html( number_format_i18n( $r['total'] ) ) . '</strong></td>';
			foreach ( $period_keys as $pk ) {
				$n = isset( $r['cells'][ $pk ] ) ? $r['cells'][ $pk ] : 0;
				echo '<td class="aponst-num' . ( $n ? '' : ' aponst-zero' ) . '">' . esc_html( $n ? number_format_i18n( $n ) : '·' ) . '</td>';
			}
			echo '</tr>';
		}

		if ( $has_other ) {
			echo '<tr class="aponst-dist-other"><td><em>' . esc_html__( 'All other places', 'ap-one-name-studies' ) . '</em></td>';
			echo '<td class="aponst-num"><strong>' . esc_html( number_format_i18n( $other_row['total'] ) ) . '</strong></td>';
			foreach ( $period_keys as $pk ) {
				$n = isset( $other_row['cells'][ $pk ] ) ? $other_row['cells'][ $pk ] : 0;
				echo '<td class="aponst-num' . ( $n ? '' : ' aponst-zero' ) . '">' . esc_html( $n ? number_format_i18n( $n ) : '·' ) . '</td>';
			}
			echo '</tr>';
		}

		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html(
			sprintf(
			/* translators: 1: shown place count, 2: total occurrences */
				__( 'Top %1$d places shown; %2$s occurrences analysed (including private ones - this is the owner\'s view; public pages exclude them).', 'ap-one-name-studies' ),
				count( $rows ),
				number_format_i18n( $total )
			)
		) . '</p>';
	}

	/**
	 * The county choropleth view.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_map( $study ) {
		// Extension point: a registered renderer replaces the whole map view.
		$renderer = apply_filters( 'aponst_admin_map_renderer', null, $study );
		if ( is_callable( $renderer ) ) {
			call_user_func( $renderer, $study );
			return;
		}

		echo '<h2>' . esc_html__( 'County map', 'ap-one-name-studies' ) . '</h2>';
		self::render_county_map( $study );
	}

	/**
	 * The UK & Ireland county choropleth. Public so an extended map view can
	 * reuse it.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_county_map( $study ) {
		$args     = array( 'include_private' => true );
		$rows     = \AncestorPress\Core\Occurrences_Table::counts_by_county( $study->gedcom, $args );
		$counts   = array();
		$assigned = 0;
		foreach ( $rows as $r ) {
			$counts[ $r->chapman ] = (int) $r->total;
			$assigned             += (int) $r->total;
		}
		$total      = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $args );
		$unassigned = max( 0, $total - $assigned );

		if ( 0 === $assigned ) {
			$assign_url = admin_url( 'admin.php?page=aponst&view=study&study=' . (int) $study->id . '&tab=distribution&dview=assign' );
			echo '<p>' . sprintf(
				/* translators: %s: link to the assign screen */
				esc_html__( 'Nothing on the map yet - occurrences appear once their places are assigned to a county. Start on %s.', 'ap-one-name-studies' ),
				'<a href="' . esc_url( $assign_url ) . '">' . esc_html__( 'Assign places', 'ap-one-name-studies' ) . '</a>'
			) . '</p>';
			return;
		}

		echo '<p class="description">' . esc_html__( 'UK & Ireland historic counties (the boundaries GRO-era records were kept in), shaded by occurrence count. Hover a county for its number.', 'ap-one-name-studies' ) . '</p>';
		echo wp_kses( APONST_Maps::render_choropleth( $counts, $unassigned ), APONST_Maps::svg_kses_allowed() );
	}

	/**
	 * The place -> county assignment workbench.
	 *
	 * The user-correctable resolution step (spec-00 Section 3): assigning a
	 * county files every occurrence carrying that exact spelling under one
	 * place-authority entry and stamps the county on it. Verbatim strings
	 * are never rewritten.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private static function render_assign( $study ) {
		// The intro text and value-column heading. Extensions that register
		// additional assignable place types widen the wording via the filters.
		$intro   = apply_filters( 'aponst_assign_intro', __( 'Each row is a distinct place spelling from your data. Pick its UK historic county, and everything recorded under that exact spelling goes on the map. The spelling itself is never altered. Suggestions are pre-selected where a county was recognised - always check them; leave "(not assigned)" when unsure.', 'ap-one-name-studies' ) );
		$heading = apply_filters( 'aponst_assign_heading', __( 'County', 'ap-one-name-studies' ) );

		echo '<h2>' . esc_html__( 'Assign places', 'ap-one-name-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html( $intro ) . '</p>';

		$places = \AncestorPress\Core\Occurrences_Table::counts_by_place(
			$study->gedcom,
			array(
				'include_private' => true,
				'limit'           => 300,
			)
		);
		if ( empty( $places ) ) {
			echo '<p>' . esc_html__( 'No places recorded yet.', 'ap-one-name-studies' ) . '</p>';
			return;
		}

		$counties = APONST_Maps::counties();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aponst_assign_counties' );
		echo '<input type="hidden" name="action" value="aponst_assign_counties">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';

		echo '<table class="widefat striped aponst-table" style="max-width:900px"><thead><tr>';
		echo '<th>' . esc_html__( 'Place (as recorded)', 'ap-one-name-studies' ) . '</th>';
		echo '<th class="aponst-num">' . esc_html__( 'Occurrences', 'ap-one-name-studies' ) . '</th>';
		echo '<th>' . esc_html( $heading ) . '</th>';
		echo '</tr></thead><tbody>';

		$i = 0;
		foreach ( $places as $p ) {
			if ( '' === $p->place_recorded && '' === $p->placeID ) {
				continue; // No place at all - nothing to assign.
			}
			$current = '';
			if ( '' !== $p->placeID ) {
				$place_row = \AncestorPress\Core\Places_Table::get( (int) $p->placeID );
				if ( $place_row && ! empty( $place_row->chapman ) ) {
					$current = $place_row->chapman;
				}
				if ( '' === $current && $place_row ) {
					// Extensions may surface their own stored assignment value.
					$current = (string) apply_filters( 'aponst_assign_stored_value', '', $place_row );
				}
			}
			$selected = $current;
			if ( '' === $selected ) {
				$selected = APONST_Maps::suggest( $p->place_recorded );
			}
			if ( '' === $selected ) {
				// Extensions may propose a further suggestion.
				$selected = (string) apply_filters( 'aponst_assign_suggestion', '', $p->place_recorded );
			}
			$is_sugg = ( '' === $current && '' !== $selected );

			echo '<tr>';
			echo '<td><strong>' . esc_html( '' !== $p->place_recorded ? $p->place_recorded : __( '(no place text)', 'ap-one-name-studies' ) ) . '</strong></td>';
			echo '<td class="aponst-num">' . esc_html( number_format_i18n( (int) $p->total ) ) . '</td>';
			echo '<td><input type="hidden" name="rows[' . esc_attr( (string) $i ) . '][place]" value="' . esc_attr( $p->place_recorded ) . '">';
			echo '<input type="hidden" name="rows[' . esc_attr( (string) $i ) . '][placeID]" value="' . esc_attr( $p->placeID ) . '">';
			echo '<input type="hidden" name="rows[' . esc_attr( (string) $i ) . '][was]" value="' . esc_attr( $current ) . '">';
			echo '<select name="rows[' . esc_attr( (string) $i ) . '][chapman]">';
			echo '<option value="">' . esc_html__( '(not assigned)', 'ap-one-name-studies' ) . '</option>';
			echo '<optgroup label="' . esc_attr__( 'UK & Ireland historic counties', 'ap-one-name-studies' ) . '">';
			foreach ( $counties as $code => $label ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $selected, $code, false ) . '>' . esc_html( $label . ' (' . $code . ')' ) . '</option>';
			}
			echo '</optgroup>';
			// Extensions may append further option groups (escaped by the
			// registered renderer).
			do_action( 'aponst_assign_options', $selected );
			echo '</select>';
			if ( $is_sugg ) {
				echo ' <span class="aponst-badge aponst-badge-variant">' . esc_html__( 'suggested', 'ap-one-name-studies' ) . '</span>';
			}
			echo '</td></tr>';
			++$i;
		}
		echo '</tbody></table>';
		submit_button( __( 'Save assignments', 'ap-one-name-studies' ) );
		echo '</form>';
	}

	/**
	 * Persist county assignments (called from the APONST_Admin wrapper after
	 * capability + nonce checks).
	 *
	 * Clicking Save confirms everything on screen, INCLUDING pre-selected
	 * suggestions (the screen says to check them); rows identical to what is
	 * already stored are skipped so a no-op save writes nothing.
	 *
	 * @return array { study_id: int, msg: string }
	 */
	public static function handle_assign() {
		if ( ! current_user_can( APONST_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_assign_counties' );

		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$study    = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- fields sanitised individually below.
		$rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array();
		if ( ! $study ) {
			return array(
				'study_id' => 0,
				'msg'      => 'error',
			);
		}

		$counties = APONST_Maps::counties();

		// Assign a UK & Ireland historic county to a place, or clear it with an
		// empty value.
		$apply = function ( $pid, $value ) use ( $counties ) {
			if ( '' === $value ) {
				\AncestorPress\Core\Places_Table::set_chapman( $pid, '' );
				return true;
			}
			if ( isset( $counties[ $value ] ) ) {
				\AncestorPress\Core\Places_Table::set_chapman( $pid, $value );
				return true;
			}
			return false;
		};

		// County-code normalisation for the change comparison.
		$norm = function ( $raw ) {
			return strtoupper( trim( (string) $raw ) );
		};

		// Extensions that register additional assignable place types wrap the
		// apply and normalisation callbacks via these filters.
		$apply = apply_filters( 'aponst_assign_apply', $apply, $counties );
		$norm  = apply_filters( 'aponst_assign_normalise', $norm );

		$changed = 0;
		foreach ( $rows as $row ) {
			$place = isset( $row['place'] ) ? sanitize_text_field( $row['place'] ) : '';
			$value = isset( $row['chapman'] ) ? $norm( sanitize_text_field( $row['chapman'] ) ) : '';
			$was   = isset( $row['was'] ) ? $norm( sanitize_text_field( $row['was'] ) ) : '';
			$pid   = isset( $row['placeID'] ) ? sanitize_text_field( $row['placeID'] ) : '';

			if ( $value === $was ) {
				continue; // Already stored - nothing to write.
			}

			if ( '' !== $pid ) {
				// Already resolved: recode the authority entry (affects every
				// spelling pointing at it - that is the point of resolution).
				// Security: the placeID comes from the request, so confirm the
				// row belongs to THIS study's dataset before writing - never
				// trust a posted ID to point at another study's place.
				$place_row = \AncestorPress\Core\Places_Table::get( (int) $pid );
				if ( $place_row && isset( $place_row->gedcom ) && $place_row->gedcom === $study->gedcom && $apply( (int) $pid, $value ) ) {
					++$changed;
				}
				continue;
			}
			if ( '' === $place || '' === $value ) {
				continue;
			}
			// Unresolved: create/find the authority entry for this exact
			// spelling, stamp it, point the occurrences at it.
			$new_pid = \AncestorPress\Core\Places_Table::get_or_insert( $study->gedcom, $place );
			if ( $apply( $new_pid, $value ) ) {
				\AncestorPress\Core\Occurrences_Table::assign_place( $study->gedcom, $place, $new_pid );
				++$changed;
			}
		}

		return array(
			'study_id' => $study_id,
			'msg'      => $changed ? 'counties_saved' : 'counties_none',
		);
	}
}
