<?php
/**
 * AP One-Name Studies - public study pages (shortcodes).
 *
 * The publishing surface that is the plugin's whole reason to exist: put the
 * study online, searchable, on the researcher's own site. Shortcode-based so
 * it works with any theme and any page structure - the study owner drops
 * [aponst_study], [aponst_occurrences] etc. into ordinary pages (the Settings
 * tab lists them ready to copy).
 *
 * Privacy is layered and fails closed:
 *  - nothing renders unless the study's "Public pages" switch is on;
 *  - occurrence queries exclude private rows (the core query default);
 *  - occurrences linked to a living or private core person are dropped
 *    before render (the core privacy floor, spec-00 Section 7).
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/public
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public shortcodes + contact form handler.
 *
 * @since 0.1.0
 */
class APONST_Public {

	/**
	 * Rows per page on the public occurrence index.
	 */
	const PER_PAGE = 50;

	/**
	 * Register all shortcodes.
	 *
	 * @return void
	 */
	public function register_shortcodes() {
		add_shortcode( 'aponst_study', array( $this, 'sc_study' ) );
		add_shortcode( 'aponst_variants', array( $this, 'sc_variants' ) );
		add_shortcode( 'aponst_occurrences', array( $this, 'sc_occurrences' ) );
		add_shortcode( 'aponst_distribution', array( $this, 'sc_distribution' ) );
		add_shortcode( 'aponst_contact', array( $this, 'sc_contact' ) );
	}

	/**
	 * Resolve + gate the study for a shortcode.
	 *
	 * @param  array $atts Shortcode attributes.
	 * @return object|null Study row, or null when missing/not public.
	 */
	private function study_for( $atts ) {
		$slug = isset( $atts['slug'] ) ? sanitize_title( $atts['slug'] ) : '';
		if ( '' === $slug ) {
			return null;
		}
		$study = APONST_Studies_Table::get_by_slug( $slug );
		if ( ! $study || ! (int) $study->is_public ) {
			return null;
		}
		$this->enqueue_styles();
		return $study;
	}

	/**
	 * Wrapper classes for a public block: base + the study's display style.
	 *
	 * @param  object $study Study row.
	 * @param  string $extra Block-specific class.
	 * @return string
	 */
	private function pub_class( $study, $extra ) {
		$style = ( isset( $study->display_style ) && in_array( $study->display_style, array( 'modern', 'none' ), true ) ) ? $study->display_style : 'heritage';
		return 'aponst-pub aponst-style-' . $style . ' ' . $extra;
	}

	/**
	 * Enqueue the public stylesheet (on demand, only where a shortcode renders).
	 *
	 * @return void
	 */
	private function enqueue_styles() {
		$css = APONST_DIR . 'public/css/aponst-public.css';
		if ( file_exists( $css ) ) {
			wp_enqueue_style( 'aponst-public', APONST_URL . 'public/css/aponst-public.css', array(), (string) filemtime( $css ) );
		}
	}

	// ── Shortcodes ────────────────────────────────────────────────────────────

	/**
	 * [aponst_study slug=""] - study homepage: description + headline numbers.
	 *
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_study( $atts ) {
		$study = $this->study_for( (array) $atts );
		if ( ! $study ) {
			return '';
		}

		$occ_total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom );
		$variants  = APONST_Variants_Table::get_canonical_set( $study->gedcom, $study->studyID );
		$places    = \AncestorPress\Core\Occurrences_Table::counts_by_place( $study->gedcom, array( 'limit' => 1 ) );

		$out  = '<div class="' . esc_attr( $this->pub_class( $study, 'aponst-pub-study' ) ) . '">';
		$out .= '<h2 class="aponst-pub-title">' . esc_html( $study->study_name ) . '</h2>';
		if ( $study->description ) {
			$out .= wpautop( esc_html( $study->description ) );
		}
		$out .= '<ul class="aponst-pub-stats">';
		$out .= '<li><strong>' . esc_html( number_format_i18n( $occ_total ) ) . '</strong> ' . esc_html__( 'recorded occurrences', 'ap-one-name-studies' ) . '</li>';
		$out .= '<li><strong>' . esc_html( number_format_i18n( count( $variants ) ) ) . '</strong> ' . esc_html__( 'registered spellings', 'ap-one-name-studies' ) . '</li>';
		if ( ! empty( $places ) && '' !== $places[0]->place_recorded ) {
			$out .= '<li>' . sprintf(
				/* translators: %s: place name */
				esc_html__( 'Most recorded place: %s', 'ap-one-name-studies' ),
				'<strong>' . esc_html( $places[0]->place_recorded ) . '</strong>'
			) . '</li>';
		}
		$out .= '</ul>';
		$out .= '<p class="aponst-pub-credit">' . esc_html__( 'This study\'s data lives in this site\'s own database and can be exported in full at any time.', 'ap-one-name-studies' ) . '</p>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * [aponst_variants slug=""] - the registered spelling list (variants shown
	 * as the canonical group; deviants listed separately as recorded errors).
	 *
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_variants( $atts ) {
		$study = $this->study_for( (array) $atts );
		if ( ! $study ) {
			return '';
		}

		$all      = APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID );
		$variants = array();
		$deviants = array();
		foreach ( $all as $v ) {
			if ( 'deviant' === $v->kind ) {
				$deviants[] = $v;
			} else {
				$variants[] = $v;
			}
		}

		$out  = '<div class="' . esc_attr( $this->pub_class( $study, 'aponst-pub-variants' ) ) . '">';
		$out .= '<h3>' . esc_html__( 'Registered spellings', 'ap-one-name-studies' ) . '</h3>';
		if ( $variants ) {
			$out .= '<ul class="aponst-pub-variant-list">';
			foreach ( $variants as $v ) {
				$out .= '<li>' . esc_html( $v->name ) . '</li>';
			}
			$out .= '</ul>';
		} else {
			$out .= '<p>' . esc_html__( 'No spellings registered yet.', 'ap-one-name-studies' ) . '</p>';
		}
		if ( $deviants ) {
			$out .= '<h4>' . esc_html__( 'Recorded errors (deviants)', 'ap-one-name-studies' ) . '</h4>';
			$out .= '<p class="aponst-pub-note">' . esc_html__( 'One-off clerical errors found in records - kept on file so their entries stay findable, but not part of the surname\'s spelling family.', 'ap-one-name-studies' ) . '</p>';
			$out .= '<ul class="aponst-pub-variant-list aponst-pub-deviants">';
			foreach ( $deviants as $v ) {
				$out .= '<li>' . esc_html( $v->name ) . '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</div>';
		return $out;
	}

	/**
	 * [aponst_occurrences slug=""] - searchable, paginated public occurrence
	 * index.
	 *
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_occurrences( $atts ) {
		$study = $this->study_for( (array) $atts );
		if ( ! $study ) {
			return '';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public read-only search/paging parameters.
		$q    = isset( $_GET['aponst_q'] ) ? sanitize_text_field( wp_unslash( $_GET['aponst_q'] ) ) : '';
		$page = isset( $_GET['aponst_pg'] ) ? max( 1, absint( $_GET['aponst_pg'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$args = array();
		if ( '' !== $q ) {
			$args['search'] = $q;
		}

		$total = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom, $args );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = min( $page, $pages );

		$rows = \AncestorPress\Core\Occurrences_Table::get_by_tree(
			$study->gedcom,
			$args + array(
				'limit'  => self::PER_PAGE,
				'offset' => ( $page - 1 ) * self::PER_PAGE,
			)
		);
		$rows = $this->filter_living( $study->gedcom, $rows );

		$out  = '<div class="' . esc_attr( $this->pub_class( $study, 'aponst-pub-index' ) ) . '">';
		$out .= '<h3>' . esc_html__( 'Occurrence index', 'ap-one-name-studies' ) . '</h3>';

		// Search form (GET back to the same page).
		$out .= '<form method="get" action="' . esc_url( get_permalink() ) . '" class="aponst-pub-search">';
		$out .= '<label class="screen-reader-text" for="aponst-q">' . esc_html__( 'Search the index', 'ap-one-name-studies' ) . '</label>';
		$out .= '<input type="search" id="aponst-q" name="aponst_q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search names…', 'ap-one-name-studies' ) . '">';
		$out .= '<button type="submit">' . esc_html__( 'Search', 'ap-one-name-studies' ) . '</button>';
		$out .= '</form>';

		$out .= '<p class="aponst-pub-note">' . sprintf(
			/* translators: %s: formatted count */
			esc_html( _n( '%s entry.', '%s entries.', $total, 'ap-one-name-studies' ) ),
			esc_html( number_format_i18n( $total ) )
		) . '</p>';

		if ( empty( $rows ) ) {
			$out .= '<p>' . esc_html__( 'No entries match.', 'ap-one-name-studies' ) . '</p></div>';
			return $out;
		}

		$out .= '<table class="aponst-pub-table"><thead><tr>';
		$out .= '<th>' . esc_html__( 'Name as recorded', 'ap-one-name-studies' ) . '</th>';
		$out .= '<th>' . esc_html__( 'Date', 'ap-one-name-studies' ) . '</th>';
		$out .= '<th>' . esc_html__( 'Place', 'ap-one-name-studies' ) . '</th>';
		$out .= '<th>' . esc_html__( 'Record', 'ap-one-name-studies' ) . '</th>';
		$out .= '<th>' . esc_html__( 'Source', 'ap-one-name-studies' ) . '</th>';
		$out .= '</tr></thead><tbody>';
		foreach ( $rows as $o ) {
			$out .= '<tr>';
			$out .= '<td>' . esc_html( $o->name_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->eventdate ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->place_recorded ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->recordtype ) . '</td>';
			$out .= '<td>' . esc_html( (string) $o->citetext ) . '</td>';
			$out .= '</tr>';
		}
		$out .= '</tbody></table>';

		// Pagination.
		if ( $pages > 1 ) {
			$out .= '<nav class="aponst-pub-pagination">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				if ( $p === $page ) {
					$out .= '<span class="aponst-pub-page current">' . esc_html( (string) $p ) . '</span>';
				} elseif ( $p <= 2 || $p > $pages - 2 || abs( $p - $page ) <= 2 ) {
					$url  = add_query_arg(
						array_filter(
							array(
								'aponst_q'  => $q,
								'aponst_pg' => $p,
							)
						),
						get_permalink()
					);
					$out .= '<a class="aponst-pub-page" href="' . esc_url( $url ) . '">' . esc_html( (string) $p ) . '</a>';
				} elseif ( 3 === $p || $p === $pages - 2 ) {
					$out .= '<span class="aponst-pub-page gap">…</span>';
				}
			}
			$out .= '</nav>';
		}

		$out .= '</div>';
		return $out;
	}

	/**
	 * [aponst_distribution slug="" span="10" limit="25"] - distribution summary
	 * table (places by count, with a period range where dates are readable).
	 *
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_distribution( $atts ) {
		$atts  = shortcode_atts(
			array(
				'slug'  => '',
				'limit' => 25,
				'map'   => '',
			),
			(array) $atts,
			'aponst_distribution'
		);
		$study = $this->study_for( $atts );
		if ( ! $study ) {
			return '';
		}

		// Map renderer registry. This plugin ships the county map; further
		// renderers can be added via the filter. A map value nothing handles
		// falls through to the standard distribution table below.
		if ( ! empty( $atts['map'] ) ) {
			$renderers = apply_filters( 'aponst_public_map_renderers', array(), $study );
			$map_type  = sanitize_key( (string) $atts['map'] );
			if ( isset( $renderers[ $map_type ] ) && is_callable( $renderers[ $map_type ] ) ) {
				return (string) call_user_func( $renderers[ $map_type ], $study, $atts );
			}
		}

		// map="1" - the UK & Ireland county choropleth. Public counts exclude
		// private rows via the core default.
		if ( '1' === (string) $atts['map'] ) {
			$rows     = \AncestorPress\Core\Occurrences_Table::counts_by_county( $study->gedcom );
			$counts   = array();
			$assigned = 0;
			foreach ( $rows as $r ) {
				$counts[ $r->chapman ] = (int) $r->total;
				$assigned             += (int) $r->total;
			}
			if ( 0 === $assigned ) {
				return '';
			}
			$unassigned = max( 0, \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom ) - $assigned );
			return '<div class="' . esc_attr( $this->pub_class( $study, 'aponst-pub-map' ) ) . '"><h3>' . esc_html__( 'Distribution map', 'ap-one-name-studies' ) . '</h3>'
				. wp_kses( APONST_Maps::render_choropleth( $counts, $unassigned ), APONST_Maps::svg_kses_allowed() ) . '</div>';
		}

		// Any other map value falls through to the standard distribution
		// table - the shortcode always renders the study's distribution.

		$limit  = max( 1, min( 200, (int) $atts['limit'] ) );
		$places = \AncestorPress\Core\Occurrences_Table::counts_by_place( $study->gedcom, array( 'limit' => $limit ) );
		$total  = \AncestorPress\Core\Occurrences_Table::count_by_tree( $study->gedcom );

		$out  = '<div class="' . esc_attr( $this->pub_class( $study, 'aponst-pub-distribution' ) ) . '">';
		$out .= '<h3>' . esc_html__( 'Distribution', 'ap-one-name-studies' ) . '</h3>';
		if ( empty( $places ) || 0 === $total ) {
			$out .= '<p>' . esc_html__( 'No occurrences recorded yet.', 'ap-one-name-studies' ) . '</p></div>';
			return $out;
		}

		$out .= '<table class="aponst-pub-table"><thead><tr>';
		$out .= '<th>' . esc_html__( 'Place (as recorded)', 'ap-one-name-studies' ) . '</th>';
		$out .= '<th class="aponst-num">' . esc_html__( 'Occurrences', 'ap-one-name-studies' ) . '</th>';
		$out .= '<th class="aponst-num">' . esc_html__( 'Share', 'ap-one-name-studies' ) . '</th>';
		$out .= '</tr></thead><tbody>';
		foreach ( $places as $p ) {
			$label = '' !== $p->place_recorded ? $p->place_recorded : __( '(no place recorded)', 'ap-one-name-studies' );
			$pct   = $total ? round( ( (int) $p->total / $total ) * 100, 1 ) : 0;
			$out  .= '<tr><td>' . esc_html( $label ) . '</td>';
			$out  .= '<td class="aponst-num">' . esc_html( number_format_i18n( (int) $p->total ) ) . '</td>';
			$out  .= '<td class="aponst-num"><span class="aponst-pub-bar" style="width:' . esc_attr( (string) min( 100, $pct * 2 ) ) . 'px"></span> ' . esc_html( (string) $pct ) . '%</td></tr>';
		}
		$out .= '</tbody></table></div>';
		return $out;
	}

	/**
	 * [aponst_contact slug=""] - contact form delivering to the study owner.
	 *
	 * CSRF-protected with a nonce. Additional spam defences suit a public,
	 * possibly-cached page: honeypot field + minimum-fill-time trap + per-IP
	 * rate limit.
	 *
	 * @param  array $atts Shortcode attributes.
	 * @return string
	 */
	public function sc_contact( $atts ) {
		$study = $this->study_for( (array) $atts );
		if ( ! $study || ! is_email( (string) $study->contact_email ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only result flag.
		$sent = isset( $_GET['aponst_sent'] ) ? sanitize_key( $_GET['aponst_sent'] ) : '';

		$out  = '<div class="' . esc_attr( $this->pub_class( $study, 'aponst-pub-contact' ) ) . '" id="aponst-contact">';
		$out .= '<h3>' . esc_html__( 'Contact the study', 'ap-one-name-studies' ) . '</h3>';
		if ( '1' === $sent ) {
			$out .= '<p class="aponst-pub-sent">' . esc_html__( 'Thank you - your message has been sent to the study owner.', 'ap-one-name-studies' ) . '</p></div>';
			return $out;
		}
		if ( '0' === $sent ) {
			$out .= '<p class="aponst-pub-error">' . esc_html__( 'Your message could not be sent - please check the fields and try again.', 'ap-one-name-studies' ) . '</p>';
		}

		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aponst-pub-contact-form">';
		$out .= '<input type="hidden" name="action" value="aponst_contact">';
		$out .= wp_nonce_field( 'aponst_contact', 'aponst_contact_nonce', true, false );
		$out .= '<input type="hidden" name="study" value="' . esc_attr( $study->slug ) . '">';
		$out .= '<input type="hidden" name="aponst_return" value="' . esc_url( get_permalink() ) . '">';
		$out .= '<input type="hidden" name="aponst_t" value="' . esc_attr( (string) time() ) . '">';
		// Honeypot - hidden from humans, irresistible to bots.
		$out .= '<p class="aponst-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'ap-one-name-studies' ) . '<input type="text" name="aponst_website" tabindex="-1" autocomplete="off"></label></p>';
		$out .= '<p><label>' . esc_html__( 'Your name', 'ap-one-name-studies' ) . '<br><input type="text" name="aponst_name" required maxlength="100"></label></p>';
		$out .= '<p><label>' . esc_html__( 'Your email', 'ap-one-name-studies' ) . '<br><input type="email" name="aponst_email" required maxlength="200"></label></p>';
		$out .= '<p><label>' . esc_html__( 'Message', 'ap-one-name-studies' ) . '<br><textarea name="aponst_message" rows="6" required maxlength="5000"></textarea></label></p>';
		$out .= '<p><button type="submit">' . esc_html__( 'Send message', 'ap-one-name-studies' ) . '</button></p>';
		$out .= '</form></div>';
		return $out;
	}

	// ── Contact form handler (admin-post, priv + nopriv) ─────────────────────

	/**
	 * Deliver a contact-form message to the study owner.
	 *
	 * @return void
	 */
	public function handle_contact() {
		$slug   = isset( $_POST['study'] ) ? sanitize_title( wp_unslash( $_POST['study'] ) ) : '';
		$return = isset( $_POST['aponst_return'] ) ? esc_url_raw( wp_unslash( $_POST['aponst_return'] ) ) : home_url( '/' );
		$return = wp_validate_redirect( $return, home_url( '/' ) );

		$fail = function () use ( $return ) {
			wp_safe_redirect( add_query_arg( 'aponst_sent', '0', $return ) . '#aponst-contact' );
			exit;
		};

		// CSRF: verify the form nonce before processing. The honeypot, time trap
		// and per-IP rate limit below are ANTI-SPAM measures, not a substitute.
		$aponst_contact_nonce = isset( $_POST['aponst_contact_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['aponst_contact_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $aponst_contact_nonce, 'aponst_contact' ) ) {
			$fail();
		}

		$study = $slug ? APONST_Studies_Table::get_by_slug( $slug ) : null;
		if ( ! $study || ! (int) $study->is_public || ! is_email( (string) $study->contact_email ) ) {
			$fail();
		}

		// Honeypot filled, or submitted faster than any human fills 3 fields.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- honeypot; only ever compared to the empty string.
		$honeypot = isset( $_POST['aponst_website'] ) ? trim( (string) wp_unslash( $_POST['aponst_website'] ) ) : '';
		$t        = isset( $_POST['aponst_t'] ) ? absint( $_POST['aponst_t'] ) : 0;
		if ( '' !== $honeypot || ! $t || ( time() - $t ) < 3 ) {
			// Pretend success: give bots nothing to learn from.
			wp_safe_redirect( add_query_arg( 'aponst_sent', '1', $return ) . '#aponst-contact' );
			exit;
		}

		// Per-IP rate limit: 5 messages / 10 minutes.
		$ip_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$bucket = 'aponst_contact_' . md5( $ip_raw );
		$count  = (int) get_transient( $bucket );
		if ( $count >= 5 ) {
			$fail();
		}
		set_transient( $bucket, $count + 1, 10 * MINUTE_IN_SECONDS );

		$name    = isset( $_POST['aponst_name'] ) ? sanitize_text_field( wp_unslash( $_POST['aponst_name'] ) ) : '';
		$email   = isset( $_POST['aponst_email'] ) ? sanitize_email( wp_unslash( $_POST['aponst_email'] ) ) : '';
		$message = isset( $_POST['aponst_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['aponst_message'] ) ) : '';

		if ( '' === $name || ! is_email( $email ) || '' === trim( $message ) ) {
			$fail();
		}

		$subject = sprintf(
			/* translators: 1: study name, 2: sender name */
			__( '[%1$s] Study enquiry from %2$s', 'ap-one-name-studies' ),
			$study->study_name,
			$name
		);
		$body = $message . "\n\n---\n" . sprintf(
			/* translators: 1: sender name, 2: sender email */
			__( 'Sent by %1$s <%2$s> via the study contact form.', 'ap-one-name-studies' ),
			$name,
			$email
		);
		$sent = wp_mail( $study->contact_email, $subject, $body, array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );

		wp_safe_redirect( add_query_arg( 'aponst_sent', $sent ? '1' : '0', $return ) . '#aponst-contact' );
		exit;
	}

	// ── Privacy ───────────────────────────────────────────────────────────────

	/**
	 * Drop occurrences linked to a living or private core person (the core
	 * privacy floor). Unlinked occurrences pass through; a broken link
	 * (person gone) fails CLOSED and is dropped.
	 *
	 * @param  string $gedcom Dataset key.
	 * @param  array  $rows   Occurrence rows.
	 * @return array
	 */
	private function filter_living( $gedcom, $rows ) {
		$out = array();
		foreach ( $rows as $o ) {
			if ( empty( $o->personID ) ) {
				$out[] = $o;
				continue;
			}
			$person = \AncestorPress\Core\People_Table::get_by_ref( $gedcom, $o->personID );
			if ( $person && empty( $person->living ) && empty( $person->private ) ) {
				$out[] = $o;
			}
		}
		return $out;
	}
}
