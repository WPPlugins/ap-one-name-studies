<?php
/**
 * AP One-Name Studies - clean, complete export.
 *
 * The anti-lock-in promise made loudly on the tin (spec-05): everything the
 * study holds comes back out, complete, in ordinary formats. Occurrences and
 * the spelling list export as CSV with EVERY field including the verbatim
 * originals and the standardised values; if the study's dataset holds
 * reconstructed people, they export as GEDCOM via the core engine.
 *
 * Exports stream row-by-row so a 100k-occurrence study downloads without
 * memory or time trouble.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export tab + download handlers.
 *
 * @since 0.1.0
 */
class APONST_Admin_Export {

	/**
	 * Rows fetched per page while streaming.
	 */
	const PAGE = 500;

	/**
	 * Every occurrence column, in export order (core 0.12.0 schema - includes
	 * the record set, name_group, date precision/confidence, the structured
	 * as-recorded census fields and the extra JSON).
	 *
	 * @return string[]
	 */
	private static function occurrence_columns() {
		return array(
			'occurrenceID',
			'recordsetID',
			'name_recorded',
			'name_std',
			'surname_recorded',
			'forenames',
			'name_group',
			'eventdate',
			'eventdatetr',
			'eventdate_precision',
			'eventdate_confidence',
			'recorddate',
			'recorddatetr',
			'recorddate_precision',
			'place_recorded',
			'placeID',
			'place_confidence',
			'sourceID',
			'citetext',
			'recordtype',
			'personID',
			'familyID',
			'eventID',
			'role',
			'household_ref',
			'age_recorded',
			'occupation_recorded',
			'relation_recorded',
			'condition_recorded',
			'birthplace_recorded',
			'quay',
			'private',
			'extra',
			'note',
			'created_at',
			'updated_at',
		);
	}

	/**
	 * Render the Export tab.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	public static function render_tab( $study ) {
		$occ_total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, array( 'include_private' => true ) );
		$var_total = count( APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID ) );
		$people    = class_exists( 'AncestorPress\Core\People_Table' ) ? \AncestorPress\Core\People_Table::count_by_tree( $study->gedcom ) : 0;

		echo '<h2>' . esc_html__( 'Export', 'ap-one-name-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Your study, complete, out of the database and into ordinary files - every field, including the as-recorded originals and the standardised values, private entries included. A study should outlive its author; keep copies.', 'ap-one-name-studies' ) . '</p>';

		echo '<table class="widefat striped aponst-table" style="max-width:800px"><tbody>';

		$occ_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=aponst_export_occurrences&study_id=' . (int) $study->id ),
			'aponst_export_occurrences_' . (int) $study->id
		);
		echo '<tr><td><strong>' . esc_html__( 'Occurrences (CSV)', 'ap-one-name-studies' ) . '</strong><br>';
		echo '<span class="description">' . esc_html( sprintf( /* translators: %s: count */ __( '%s rows - every field of every occurrence.', 'ap-one-name-studies' ), number_format_i18n( $occ_total ) ) ) . '</span></td>';
		echo '<td style="vertical-align:middle"><a href="' . esc_url( $occ_url ) . '" class="button button-primary">' . esc_html__( 'Download', 'ap-one-name-studies' ) . '</a></td></tr>';

		$var_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=aponst_export_variants&study_id=' . (int) $study->id ),
			'aponst_export_variants_' . (int) $study->id
		);
		echo '<tr><td><strong>' . esc_html__( 'Spellings (CSV)', 'ap-one-name-studies' ) . '</strong><br>';
		echo '<span class="description">' . esc_html( sprintf( /* translators: %s: count */ __( '%s spellings with their variant/deviant classification and notes.', 'ap-one-name-studies' ), number_format_i18n( $var_total ) ) ) . '</span></td>';
		echo '<td style="vertical-align:middle"><a href="' . esc_url( $var_url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-name-studies' ) . '</a></td></tr>';

		if ( $people > 0 ) {
			// GEDCOM export of the study's own reconstructed people, at full
			// fidelity, via the shared core engine.
			$ged_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=aponst_export_gedcom&study_id=' . (int) $study->id ),
				'aponst_export_gedcom_' . (int) $study->id
			);
			echo '<tr><td><strong>' . esc_html__( 'Reconstructed people (GEDCOM)', 'ap-one-name-studies' ) . '</strong><br>';
			echo '<span class="description">' . esc_html( sprintf( /* translators: %s: count */ __( '%s people in this study\'s dataset, as a standard GEDCOM file - opens in any genealogy program.', 'ap-one-name-studies' ), number_format_i18n( $people ) ) ) . '</span></td>';
			echo '<td style="vertical-align:middle"><a href="' . esc_url( $ged_url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-name-studies' ) . '</a></td></tr>';
		}

		// Archive/handover export (free - preservation is the trust position;
		// OPS spec v0.2 Section 4.5, adopted for ONS by the Stage 2 decisions).
		if ( class_exists( 'ZipArchive' ) ) {
			$arc_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=aponst_export_archive&study_id=' . (int) $study->id ),
				'aponst_export_archive_' . (int) $study->id
			);
			echo '<tr><td><strong>' . esc_html__( 'Study archive (ZIP)', 'ap-one-name-studies' ) . '</strong><br>';
			echo '<span class="description">' . esc_html__( 'The whole study in one preservation bundle: documented JSON of every record, the CSVs, a media manifest and a plain-English README describing the contents. Built for handover and deposit - your study outlives you and your platform.', 'ap-one-name-studies' ) . '</span></td>';
			echo '<td style="vertical-align:middle"><a href="' . esc_url( $arc_url ) . '" class="button">' . esc_html__( 'Download', 'ap-one-name-studies' ) . '</a></td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Build and stream the archive/handover ZIP.
	 *
	 * Contents (OPS spec v0.2 Section 4.5): (a) schema-version-stamped JSON of
	 * the full structured study, (b) flat CSVs per record type, (c) a media
	 * manifest, (d) the judgement log, (e) a human-readable README. Built in a
	 * temp file so a large study never has to fit in memory as one string.
	 *
	 * @param  object $study Study row.
	 * @return void Exits (or redirects back on failure).
	 */
	public static function stream_archive( $study ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'The PHP zip extension is not available on this server, so the archive cannot be built. The individual CSV downloads above contain the same data.', 'ap-one-name-studies' ) );
		}

		$tmp = wp_tempnam( 'aponst-archive' );
		$zip = new ZipArchive();
		if ( ! $tmp || true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Could not create a temporary file for the archive.', 'ap-one-name-studies' ) );
		}

		$columns  = self::occurrence_columns();
		$sets     = class_exists( 'AncestorPress\Core\Record_Sets_Table' ) ? \AncestorPress\Core\Record_Sets_Table::get_by_tree( $study->gedcom ) : array();
		$variants = APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID );

		// (a) The documented JSON, streamed occurrence page by page.
		$json_path = $tmp . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- building a temp archive member.
		$jf   = fopen( $json_path, 'w' );
		$head = array(
			'format'          => 'ancestorpress-study-archive',
			'format_version'  => '1.0',
			'generated'       => gmdate( 'c' ),
			'plugin'          => 'ap-one-name-studies',
			'plugin_version'  => APONST_VERSION,
			'core_db_version' => class_exists( 'AncestorPress\Core\Schema' ) ? \AncestorPress\Core\Schema::DB_VERSION : '',
			'study'           => array(
				'study_name'      => $study->study_name,
				'study_type'      => $study->study_type,
				'primary_surname' => $study->primary_surname,
				'primary_place'   => $study->primary_place,
				'slug'            => $study->slug,
				'description'     => $study->description,
			),
			'spellings'       => array_map(
				function ( $v ) {
					return array(
						'name'       => $v->name,
						'kind'       => $v->kind,
						'name_group' => (string) $v->variant_group,
						'note'       => (string) $v->note,
					);
				},
				$variants
			),
			'record_sets'     => array_map(
				function ( $s ) {
					return array(
						'recordsetID' => $s->recordsetID,
						'name'        => (string) $s->name,
						'recordtype'  => (string) $s->recordtype,
						'coverage'    => (string) $s->coverage,
						'import_date' => (string) $s->import_date,
						'row_count'   => (int) $s->row_count,
					);
				},
				$sets
			),
		);
		$head = (string) wp_json_encode( $head, JSON_PRETTY_PRINT );
		// Splice the streaming occurrences array in before the closing brace.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming a large archive member to a temp file; WP_Filesystem has no append/stream API.
		fwrite( $jf, substr( $head, 0, -2 ) . ",\n  \"occurrences\": [\n" );

		$offset = 0;
		$first  = true;
		do {
			$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
				$study->gedcom,
				array(
					'include_private' => true,
					'orderby'         => 'id',
					'limit'           => self::PAGE,
					'offset'          => $offset,
				)
			);
			foreach ( $rows as $r ) {
				$obj = array();
				foreach ( $columns as $col ) {
					$obj[ $col ] = isset( $r->{$col} ) ? $r->{$col} : null;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming a large archive member to a temp file.
				fwrite( $jf, ( $first ? '' : ",\n" ) . '    ' . wp_json_encode( $obj ) );
				$first = false;
			}
			$offset    += self::PAGE;
			$batch_size = count( $rows );
		} while ( self::PAGE === $batch_size );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- closing the streamed archive member.
		fwrite( $jf, "\n  ]\n}\n" );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $jf );
		$zip->addFile( $json_path, 'study.json' );

		// (b) Flat CSVs: occurrences, spellings, record sets.
		$occ_csv = $tmp . '.occ.csv';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- building a temp archive member.
		$cf = fopen( $occ_csv, 'w' );
		fputcsv( $cf, $columns, ',', '"', '\\' );
		$offset = 0;
		do {
			$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
				$study->gedcom,
				array(
					'include_private' => true,
					'orderby'         => 'id',
					'limit'           => self::PAGE,
					'offset'          => $offset,
				)
			);
			foreach ( $rows as $r ) {
				$line = array();
				foreach ( $columns as $col ) {
					$line[] = isset( $r->{$col} ) ? (string) $r->{$col} : '';
				}
				fputcsv( $cf, $line, ',', '"', '\\' );
			}
			$offset    += self::PAGE;
			$batch_size = count( $rows );
		} while ( self::PAGE === $batch_size );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $cf );
		$zip->addFile( $occ_csv, 'occurrences.csv' );

		$spellings = "name,kind,name_group,note,created_at\n";
		foreach ( $variants as $v ) {
			$spellings .= self::csv_line( array( $v->name, $v->kind, (string) $v->variant_group, (string) $v->note, $v->created_at ) );
		}
		$zip->addFromString( 'spellings.csv', $spellings );

		$sets_csv = "recordsetID,name,recordtype,coverage,import_date,row_count\n";
		foreach ( $sets as $s ) {
			$sets_csv .= self::csv_line( array( $s->recordsetID, (string) $s->name, (string) $s->recordtype, (string) $s->coverage, (string) $s->import_date, (string) $s->row_count ) );
		}
		$zip->addFromString( 'record-sets.csv', $sets_csv );

		// (c) Media manifest - ONS occurrences carry no media yet; the file
		// documents that explicitly rather than being silently absent.
		$zip->addFromString( 'media-manifest.csv', "file,linked_to,notes\n" );

		// (d) The judgement log - present for forward-compatibility; populated
		// once research/judgement features exist.
		$zip->addFromString( 'judgements.csv', "candidateID,decision,canned_reason,reason_text,created_at\n" );

		// (e) README.
		$zip->addFromString( 'README.txt', self::archive_readme( $study ) );

		$zip->close();

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $study->slug . '-archive-' . gmdate( 'Ymd' ) . '.zip' ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $tmp ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a generated binary download.
		readfile( $tmp );
		wp_delete_file( $tmp );
		wp_delete_file( $json_path );
		wp_delete_file( $occ_csv );
		exit;
	}

	/**
	 * One CSV line (RFC-4180 quoting), for the small in-memory members.
	 *
	 * @param  string[] $fields Field values.
	 * @return string
	 */
	private static function csv_line( $fields ) {
		$out = array();
		foreach ( $fields as $f ) {
			$out[] = '"' . str_replace( '"', '""', (string) $f ) . '"';
		}
		return implode( ',', $out ) . "\n";
	}

	/**
	 * The archive's human-readable README.
	 *
	 * @param  object $study Study row.
	 * @return string
	 */
	private static function archive_readme( $study ) {
		return "ANCESTORPRESS STUDY ARCHIVE\n"
			. "===========================\n\n"
			. 'Study:     ' . $study->study_name . "\n"
			. 'Surname:   ' . (string) $study->primary_surname . "\n"
			. 'Generated: ' . gmdate( 'Y-m-d H:i' ) . " UTC\n"
			. 'Source:    AP One-Name Studies ' . APONST_VERSION . " (WordPress plugin)\n\n"
			. "This bundle is a complete, self-describing copy of the study, made for\n"
			. "preservation and handover. It is plain text throughout - no software is\n"
			. "needed to read it, today or in fifty years.\n\n"
			. "CONTENTS\n"
			. "--------\n"
			. "study.json        The full structured study in documented JSON. The\n"
			. "                  format and schema version are stamped in the file\n"
			. "                  header. Every field of every occurrence, including\n"
			. "                  the as-recorded originals and the standardised\n"
			. "                  values with their precision and confidence flags.\n"
			. "occurrences.csv   The same occurrences as a flat spreadsheet.\n"
			. "spellings.csv     The registered spelling list (variants and\n"
			. "                  deviants, Guild of One-Name Studies definitions).\n"
			. "record-sets.csv   The record inventory: each import or entry batch,\n"
			. "                  its record type, coverage and row count.\n"
			. "media-manifest.csv  Media files referenced by the study (none are\n"
			. "                  bundled by this version - the column headings are\n"
			. "                  kept so the format is stable).\n"
			. "judgements.csv    The research judgement log (populated by versions\n"
			. "                  with the research features; kept for stability).\n\n"
			. "NOTES FOR A SUCCESSOR\n"
			. "---------------------\n"
			. "Fields ending _recorded hold values EXACTLY as they appear in the\n"
			. "original sources, never corrected or standardised. Fields ending _std\n"
			. "or tr hold separately-stored standardised values; the *_precision\n"
			. "columns state what a normalised date actually asserts (day, month,\n"
			. "quarter, year or range). Nothing in the original record was ever\n"
			. "overwritten to produce this archive.\n";
	}

	// ── Download handlers (caps + nonce checked by APONST_Admin wrappers) ──────

	/**
	 * Stream the study's people as GEDCOM via the shared core engine.
	 *
	 * @param  object $study Study row.
	 * @return void Exits.
	 */
	public static function stream_gedcom( $study ) {
		$gedcom = \AncestorPress\Core\Gedcom_Exporter::export( $study->gedcom );
		if ( is_wp_error( $gedcom ) ) {
			wp_die( esc_html( $gedcom->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $study->slug . '-' . gmdate( 'Ymd' ) . '.ged' ) . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- GEDCOM file body, not HTML.
		echo $gedcom;
		exit;
	}

	/**
	 * Stream the occurrences CSV.
	 *
	 * @param  object $study Study row.
	 * @return void Exits.
	 */
	public static function stream_occurrences( $study ) {
		$columns = self::occurrence_columns();

		self::csv_headers( $study->slug . '-occurrences' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $columns, ',', '"', '\\' );

		$offset = 0;
		do {
			$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
				$study->gedcom,
				array(
					'include_private' => true,
					'orderby'         => 'id',
					'limit'           => self::PAGE,
					'offset'          => $offset,
				)
			);
			foreach ( $rows as $r ) {
				$line = array();
				foreach ( $columns as $col ) {
					$line[] = isset( $r->{$col} ) ? (string) $r->{$col} : '';
				}
				fputcsv( $out, $line, ',', '"', '\\' );
			}
			$offset    += self::PAGE;
			$batch_size = count( $rows );
		} while ( self::PAGE === $batch_size );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
	}

	/**
	 * Stream the spellings CSV.
	 *
	 * @param  object $study Study row.
	 * @return void Exits.
	 */
	public static function stream_variants( $study ) {
		self::csv_headers( $study->slug . '-spellings' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'name', 'kind', 'name_group', 'note', 'created_at' ), ',', '"', '\\' );
		foreach ( APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID ) as $v ) {
			fputcsv( $out, array( $v->name, $v->kind, (string) $v->variant_group, (string) $v->note, $v->created_at ), ',', '"', '\\' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
	}

	/**
	 * Emit download headers for a CSV (UTF-8 BOM so Excel reads accents).
	 *
	 * @param  string $basename File base name.
	 * @return void
	 */
	private static function csv_headers( $basename ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $basename . '-' . gmdate( 'Ymd' ) . '.csv' ) . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- UTF-8 BOM bytes.
		echo "\xEF\xBB\xBF";
	}
}
