<?php
/**
 * AP One-Name Studies - Admin
 *
 * Studies registry + variant/deviant manager. This is the scaffold admin
 * surface; occurrence entry (keyboard-first grid), the CSV importer with
 * saveable column-mapping templates, distribution analysis and exports are
 * subsequent work packages and hang off this screen.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens and form handlers.
 *
 * @since 0.1.0
 */
class APONST_Admin {

	/**
	 * Capability required for every screen and handler in this plugin.
	 *
	 * @var string
	 */
	const CAP = 'manage_options';

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Menu page hook suffix, set on registration.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version     Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the top-level admin menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		// The official AncestorPress mark (white strokes for the dark sidebar) -
		// the same icon as AP Family Trees so the suite reads as one family.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encoding a static inline SVG as a data: URI for the admin menu icon (standard WordPress pattern).
		$svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256">'
			. '<line x1="128" y1="82" x2="128" y2="128" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="60" y1="128" x2="196" y2="128" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="60" y1="128" x2="60" y2="174" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="128" y1="128" x2="128" y2="174" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<line x1="196" y1="128" x2="196" y2="174" stroke="#fff" stroke-width="14" stroke-linecap="round"/>'
			. '<circle cx="128" cy="56" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '<circle cx="60" cy="200" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '<circle cx="128" cy="200" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '<circle cx="196" cy="200" r="19" fill="none" stroke="#fff" stroke-width="14"/>'
			. '</svg>'
		);

		// Position '30.1': directly under AP Family Trees (30) so the suite
		// bunches together in the sidebar. Decimal-string positions cannot
		// collide-and-overwrite the way duplicate integers do.
		$this->page_hook = add_menu_page(
			__( 'AP One-Name Studies', 'ap-one-name-studies' ),
			__( 'AP One-Name Studies', 'ap-one-name-studies' ),
			self::CAP,
			'aponst',
			array( $this, 'render_page' ),
			$svg_icon,
			'30.1'
		);
	}

	/**
	 * Enqueue admin styles on AncestorPress ONS screens (the plugin page and
	 * the Freemius-managed Account/Contact sub-pages).
	 *
	 * Cache-busted with filemtime so same-version rebuilds never serve stale
	 * assets (estate convention).
	 *
	 * @param  string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_styles( $hook ) {
		$is_ours = ( $hook === $this->page_hook ) || ( false !== strpos( (string) $hook, 'aponst' ) );
		if ( ! $is_ours ) {
			return;
		}
		// AncestorPress brand system (same treatment as AP Family Trees).
		// No remote fonts: the brand stylesheet's font stacks fall back to
		// system faces (Georgia serif / system sans).
		$brand = APONST_DIR . 'admin/css/aponst-admin-brand.css';
		wp_enqueue_style(
			'aponst-admin-brand',
			APONST_URL . 'admin/css/aponst-admin-brand.css',
			array(),
			file_exists( $brand ) ? (string) filemtime( $brand ) : $this->version
		);
		$css = APONST_DIR . 'admin/css/aponst-admin.css';
		wp_enqueue_style(
			'aponst-admin',
			APONST_URL . 'admin/css/aponst-admin.css',
			array( 'aponst-admin-brand' ),
			file_exists( $css ) ? (string) filemtime( $css ) : $this->version
		);
		$js = APONST_DIR . 'admin/js/aponst-admin.js';
		if ( file_exists( $js ) ) {
			wp_enqueue_script(
				'aponst-admin',
				APONST_URL . 'admin/js/aponst-admin.js',
				array(),
				(string) filemtime( $js ),
				true
			);
		}
	}

	/**
	 * Inject the brand header above Freemius-managed pages (Account, Contact).
	 *
	 * Freemius renders those screens itself; admin_notices fires inside
	 * #wpbody-content before their .wrap, so the strip sits consistently above
	 * (same approach as AP Family Trees).
	 *
	 * @return void
	 */
	public function add_freemius_brand_header() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, 'aponst-' ) ) {
			return;
		}
		echo '<div class="aponst-freemius-header">';
		require APONST_DIR . 'admin/partials/aponst-admin-page-header.php';
		echo '</div>';
	}

	// ── Screen router ─────────────────────────────────────────────────────────

	/**
	 * Render the site study or its first-run setup.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ap-one-name-studies' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice display; every mutation goes through nonce-checked admin-post handlers.
		$notice = isset( $_GET['aponst_msg'] ) ? sanitize_key( $_GET['aponst_msg'] ) : '';

		// The site's study: this plugin creates, loads and manages ONE study.
		// Creating it is the first-run setup below; this screen then IS that
		// study.
		$study = APONST_Studies_Table::get_primary();

		echo '<div class="wrap aponst-wrap aponst-admin">';
		require APONST_DIR . 'admin/partials/aponst-admin-page-header.php';
		$this->render_notice( $notice );

		if ( ! $study ) {
			// First-run setup: create the site's study.
			$this->render_study_form( null );
		} else {
			$this->render_study_detail( (int) $study->id );
		}

		echo '</div>';
	}

	/**
	 * Map a notice key to a message and print it.
	 *
	 * @param  string $key Notice key from the redirect.
	 * @return void
	 */
	protected function render_notice( $key ) {
		$messages = array(
			'study_saved'           => array( 'success', __( 'Study saved.', 'ap-one-name-studies' ) ),
			'study_deleted'         => array( 'success', __( 'Study deleted. Its occurrence data in the shared core was NOT touched.', 'ap-one-name-studies' ) ),
			'variant_saved'         => array( 'success', __( 'Spelling saved to the study.', 'ap-one-name-studies' ) ),
			'variant_deleted'       => array( 'success', __( 'Spelling removed from the study. Occurrences already tagged keep their tag.', 'ap-one-name-studies' ) ),
			'occ_saved'             => array( 'success', __( 'Occurrence saved.', 'ap-one-name-studies' ) ),
			'occ_saved_date_warn'   => array( 'warning', __( 'Occurrence saved. A date was stored exactly as written but could not be read for sorting and period analysis - check the format if that matters for this record.', 'ap-one-name-studies' ) ),
			'occ_deleted'           => array( 'success', __( 'Occurrence deleted.', 'ap-one-name-studies' ) ),
			'import_upload_failed'  => array( 'error', __( 'The file upload failed - try again, and check the file is under your site\'s upload size limit.', 'ap-one-name-studies' ) ),
			'import_not_csv'        => array( 'error', __( 'That does not look like a CSV file. Save your spreadsheet as CSV and upload that.', 'ap-one-name-studies' ) ),
			'import_no_header'      => array( 'error', __( 'Could not read column headings from the first row of the file.', 'ap-one-name-studies' ) ),
			'import_empty'          => array( 'error', __( 'The file has headings but no data rows.', 'ap-one-name-studies' ) ),
			'import_no_name_column' => array( 'error', __( 'At least one column must be matched to a name field (full name, surname or forenames) - otherwise there is nothing to import.', 'ap-one-name-studies' ) ),
			'import_cancelled'      => array( 'success', __( 'Import cancelled; the uploaded file was deleted.', 'ap-one-name-studies' ) ),
			'import_undone'         => array( 'success', __( 'Import undone - the record set and every occurrence it brought in were removed.', 'ap-one-name-studies' ) ),
			'counties_saved'        => array( 'success', __( 'County assignments saved - the map reflects them now. Place spellings themselves were not changed.', 'ap-one-name-studies' ) ),
			'pages_created'         => array( 'success', __( 'Study pages created as drafts. Review and publish them from Pages when you are ready - and remember to tick "Public pages" so visitors see the content.', 'ap-one-name-studies' ) ),
			'pages_none'            => array( 'success', __( 'All of this study\'s pages already exist - nothing to create.', 'ap-one-name-studies' ) ),
			'counties_none'         => array( 'success', __( 'Nothing to save - no assignments were changed.', 'ap-one-name-studies' ) ),
			'error'                 => array( 'error', __( 'Something went wrong - the change was not saved. Check the required fields and try again.', 'ap-one-name-studies' ) ),
		);
		if ( isset( $messages[ $key ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $messages[ $key ][0] ),
				esc_html( $messages[ $key ][1] )
			);
		}
	}

	// ── Views ─────────────────────────────────────────────────────────────────

	/**
	 * Set up or edit the site study.
	 *
	 * @param  object|null $study Existing study row, or null for a new one.
	 * @return void
	 */
	protected function render_study_form( $study ) {
		$is_new = ( null === $study );

		echo '<h1>' . esc_html( $is_new ? __( 'Set up your study', 'ap-one-name-studies' ) : __( 'Study settings', 'ap-one-name-studies' ) ) . '</h1>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aponst-form">';
		wp_nonce_field( 'aponst_save_study' );
		echo '<input type="hidden" name="action" value="aponst_save_study">';
		if ( ! $is_new ) {
			echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';
		}

		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row"><label for="aponst-study-name">' . esc_html__( 'Study name', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input name="study_name" id="aponst-study-name" type="text" class="regular-text" required value="' . esc_attr( $is_new ? '' : (string) $study->study_name ) . '">';
		echo '<p class="description">' . esc_html__( 'Required. The public title of the study, e.g. "The Gray One-Name Study". Used for the study homepage and (initially) its URL slug.', 'ap-one-name-studies' ) . '</p></td></tr>';

		// Mode selector deliberately absent: this plugin is one-name studies
		// only (owner decision, 9 July 2026 - one-place studies get their own
		// tailored plugin from the same engine). study_type stays in the
		// schema for that future edition.

		echo '<tr><th scope="row"><label for="aponst-primary-surname">' . esc_html__( 'Studied surname', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input name="primary_surname" id="aponst-primary-surname" type="text" class="regular-text" value="' . esc_attr( $is_new ? '' : (string) $study->primary_surname ) . '">';
		echo '<p class="description">' . esc_html__( 'One-name mode: the registered surname. It becomes the first registered spelling and the default grouping tag for the study\'s variants.', 'ap-one-name-studies' ) . '</p></td></tr>';

		// "Studied place" field hidden with the mode selector (one-place
		// studies get their own plugin); primary_place stays in the schema.

		echo '<tr><th scope="row"><label for="aponst-description">' . esc_html__( 'Description', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<textarea name="description" id="aponst-description" class="large-text" rows="4">' . esc_textarea( $is_new ? '' : (string) $study->description ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Shown on the public study homepage. Optional.', 'ap-one-name-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="aponst-contact-email">' . esc_html__( 'Contact email', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input name="contact_email" id="aponst-contact-email" type="email" class="regular-text" value="' . esc_attr( $is_new ? '' : (string) $study->contact_email ) . '">';
		echo '<p class="description">' . esc_html__( 'Where the public study contact form will deliver. Optional; the address itself is never displayed. The contact form is a later feature - this just records the destination.', 'ap-one-name-studies' ) . '</p></td></tr>';

		$style = ( ! $is_new && isset( $study->display_style ) && in_array( $study->display_style, array( 'modern', 'none' ), true ) ) ? $study->display_style : 'heritage';
		echo '<tr><th scope="row"><label for="aponst-display-style">' . esc_html__( 'Public display style', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<select name="display_style" id="aponst-display-style">';
		echo '<option value="heritage"' . selected( $style, 'heritage', false ) . '>' . esc_html__( 'Heritage - serif headings, warm paper tones, matches AP Family Trees', 'ap-one-name-studies' ) . '</option>';
		echo '<option value="modern"' . selected( $style, 'modern', false ) . '>' . esc_html__( 'Modern - clean tinted blocks, follows your theme\'s type', 'ap-one-name-studies' ) . '</option>';
		echo '<option value="none"' . selected( $style, 'none', false ) . '>' . esc_html__( 'Theme default - minimal plugin styling; your theme takes over', 'ap-one-name-studies' ) . '</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'How the public pages look. Change it any time - it restyles all of this study\'s pages at once. "Theme default" keeps only what must work (maps scale, the spam trap stays hidden) and leaves every visual decision to your theme.', 'ap-one-name-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Public pages', 'ap-one-name-studies' ) . '</th><td>';
		echo '<label><input type="checkbox" name="is_public" value="1"' . checked( $is_new ? 0 : (int) $study->is_public, 1, false ) . '> ' . esc_html__( 'Publish this study\'s pages (homepage, variant list, occurrence index)', 'ap-one-name-studies' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Leave off while you load data. The public pages themselves arrive in a later release; nothing is shown on your site until then, whatever this setting.', 'ap-one-name-studies' ) . '</p></td></tr>';

		echo '</table>';

		submit_button( $is_new ? __( 'Create your study', 'ap-one-name-studies' ) : __( 'Save study', 'ap-one-name-studies' ) );
		echo '</form>';

		if ( ! $is_new ) {
			// The publishing kit.
			echo '<h2>' . esc_html__( 'Publish this study', 'ap-one-name-studies' ) . '</h2>';

			$existing = APONST_Pages::existing( (int) $study->id );
			if ( empty( $existing ) ) {
				echo '<p class="description">' . esc_html__( 'The easy way: let the plugin make the pages. One click creates a page for the study with sub-pages for spellings, the occurrence index, the distribution map and (if a contact email is set above) the contact form - as DRAFTS, so nothing appears on your site until you publish them.', 'ap-one-name-studies' ) . '</p>';
				$create_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=aponst_create_pages&study_id=' . (int) $study->id ),
					'aponst_create_pages_' . (int) $study->id
				);
				echo '<p><a href="' . esc_url( $create_url ) . '" class="button button-primary">' . esc_html__( 'Make the pages for me', 'ap-one-name-studies' ) . '</a></p>';
			} else {
				echo '<p class="description">' . esc_html__( 'This study\'s pages (draft pages appear on your site only once published; and remember visitors see content only when "Public pages" above is ticked):', 'ap-one-name-studies' ) . '</p>';
				echo '<ul>';
				foreach ( $existing as $kind => $page_id ) {
					$status = get_post_status( $page_id );
					$title  = get_the_title( $page_id );
					echo '<li><a href="' . esc_url( (string) get_edit_post_link( $page_id ) ) . '">' . esc_html( $title ? $title : '(untitled)' ) . '</a>';
					echo ' <span class="aponst-badge ' . ( 'publish' === $status ? 'aponst-badge-variant' : 'aponst-badge-deviant' ) . '">' . esc_html( 'publish' === $status ? __( 'published', 'ap-one-name-studies' ) : $status ) . '</span></li>';
				}
				echo '</ul>';
				$missing = count( APONST_Pages::kinds( $study ) ) - count( $existing );
				if ( $missing > 0 ) {
					$create_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=aponst_create_pages&study_id=' . (int) $study->id ),
						'aponst_create_pages_' . (int) $study->id
					);
					echo '<p><a href="' . esc_url( $create_url ) . '" class="button">' . esc_html( sprintf( /* translators: %d: count */ _n( 'Create the %d missing page', 'Create the %d missing pages', $missing, 'ap-one-name-studies' ), $missing ) ) . '</a></p>';
				}
			}

			echo '<h3>' . esc_html__( 'Prefer to build your own pages?', 'ap-one-name-studies' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'Paste these shortcodes into any page or post. Nothing shows to visitors until "Public pages" above is ticked; occurrences marked private, and any linked to living people, are never shown.', 'ap-one-name-studies' ) . '</p>';
			$shortcodes = array(
				'aponst_study'                => __( 'Study homepage: description and headline numbers', 'ap-one-name-studies' ),
				'aponst_variants'             => __( 'Registered spellings (variants, with deviants listed apart)', 'ap-one-name-studies' ),
				'aponst_occurrences'          => __( 'Searchable, paginated occurrence index', 'ap-one-name-studies' ),
				'aponst_distribution'         => __( 'Distribution summary table', 'ap-one-name-studies' ),
				'aponst_distribution map="1"' => __( 'Distribution map (UK historic counties)', 'ap-one-name-studies' ),
				'aponst_contact'              => __( 'Contact form (delivers to the contact email above)', 'ap-one-name-studies' ),
			);
			echo '<table class="widefat striped aponst-table" style="max-width:700px"><tbody>';
			foreach ( $shortcodes as $tag => $what ) {
				echo '<tr><td><code>[' . esc_html( $tag ) . ' slug="' . esc_html( (string) $study->slug ) . '"]</code></td><td>' . esc_html( $what ) . '</td></tr>';
			}
			echo '</tbody></table>';

			$delete_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=aponst_delete_study&study_id=' . (int) $study->id ),
				'aponst_delete_study_' . (int) $study->id
			);
			echo '<p><a href="' . esc_url( $delete_url ) . '" class="aponst-delete-link" onclick="return confirm(\'' . esc_js( __( 'Delete this study and its spelling list? Occurrence data in the shared core is NOT deleted.', 'ap-one-name-studies' ) ) . '\');">' . esc_html__( 'Delete study', 'ap-one-name-studies' ) . '</a></p>';
		}
	}

	/**
	 * Study detail: tabbed workspace (occurrences / spellings / import /
	 * distribution / export / settings).
	 *
	 * @param  int $study_id Study row id.
	 * @return void
	 */
	protected function render_study_detail( $study_id ) {
		$study = APONST_Studies_Table::get( $study_id );
		if ( ! $study ) {
			echo '<h1>' . esc_html__( 'Study not found', 'ap-one-name-studies' ) . '</h1>';
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=aponst' ) ) . '">' . esc_html__( 'Back to study', 'ap-one-name-studies' ) . '</a></p>';
			return;
		}

		$tabs = array(
			'occurrences'  => __( 'Occurrences', 'ap-one-name-studies' ),
			'spellings'    => __( 'Spellings', 'ap-one-name-studies' ),
			'import'       => __( 'Import', 'ap-one-name-studies' ),
			'distribution' => __( 'Distribution', 'ap-one-name-studies' ),
			'export'       => __( 'Export', 'ap-one-name-studies' ),
			'settings'     => __( 'Settings', 'ap-one-name-studies' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'occurrences';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'occurrences';
		}

		echo '<h1>' . esc_html( $study->study_name ) . '</h1>';

		$base = admin_url( 'admin.php?page=aponst&view=study&study=' . (int) $study->id );
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			$class = 'nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' );
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $base . '&tab=' . $key ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'spellings':
				$this->render_variants_manager( $study );
				break;
			case 'import':
				if ( class_exists( 'APONST_Admin_Import' ) ) {
					APONST_Admin_Import::render_tab( $study );
				}
				break;
			case 'distribution':
				if ( class_exists( 'APONST_Admin_Distribution' ) ) {
					APONST_Admin_Distribution::render_tab( $study );
				}
				break;
			case 'export':
				if ( class_exists( 'APONST_Admin_Export' ) ) {
					APONST_Admin_Export::render_tab( $study );
				}
				break;
			case 'settings':
				$this->render_study_form( $study );
				break;
			default:
				APONST_Admin_Occurrences::render_tab( $study );
		}
	}

	/**
	 * Variant/deviant manager for one study.
	 *
	 * @param  object $study Study row.
	 * @return void
	 */
	private function render_variants_manager( $study ) {
		$variants = APONST_Variants_Table::get_by_study( $study->gedcom, $study->studyID );

		echo '<h2>' . esc_html__( 'Spellings: variants and deviants', 'ap-one-name-studies' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Guild definitions apply exactly. A VARIANT is a spelling actually used - by the person, or consistently in official documents - and is grouped under the study surname. A DEVIANT is a one-off error (typo, misreading, mis-hearing): it is kept on record so its occurrences stay attributable, but it is excluded from the canonical group in analysis and publishing.', 'ap-one-name-studies' ) . '</p>';

		if ( ! empty( $variants ) ) {
			echo '<table class="widefat striped aponst-table"><thead><tr>';
			echo '<th>' . esc_html__( 'Spelling', 'ap-one-name-studies' ) . '</th>';
			echo '<th>' . esc_html__( 'Kind', 'ap-one-name-studies' ) . '</th>';
			echo '<th>' . esc_html__( 'Group tag', 'ap-one-name-studies' ) . '</th>';
			echo '<th>' . esc_html__( 'Note', 'ap-one-name-studies' ) . '</th>';
			echo '<th></th>';
			echo '</tr></thead><tbody>';

			foreach ( $variants as $v ) {
				$delete_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=aponst_delete_variant&variant_id=' . (int) $v->id . '&study_id=' . (int) $study->id ),
					'aponst_delete_variant_' . (int) $v->id
				);
				echo '<tr>';
				echo '<td><strong>' . esc_html( $v->name ) . '</strong></td>';
				echo '<td><span class="aponst-badge aponst-badge-' . esc_attr( $v->kind ) . '">' . esc_html( 'deviant' === $v->kind ? __( 'Deviant', 'ap-one-name-studies' ) : __( 'Variant', 'ap-one-name-studies' ) ) . '</span></td>';
				echo '<td><code>' . esc_html( (string) $v->variant_group ) . '</code></td>';
				echo '<td>' . esc_html( (string) $v->note ) . '</td>';
				echo '<td><a href="' . esc_url( $delete_url ) . '" class="aponst-delete-link">' . esc_html__( 'Remove', 'ap-one-name-studies' ) . '</a></td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No spellings registered yet. Add the study surname\'s spellings below.', 'ap-one-name-studies' ) . '</p>';
		}

		echo '<h3>' . esc_html__( 'Add a spelling', 'ap-one-name-studies' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aponst-form aponst-inline-form">';
		wp_nonce_field( 'aponst_save_variant' );
		echo '<input type="hidden" name="action" value="aponst_save_variant">';
		echo '<input type="hidden" name="study_id" value="' . esc_attr( (string) $study->id ) . '">';

		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="aponst-variant-name">' . esc_html__( 'Spelling', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input name="name" id="aponst-variant-name" type="text" class="regular-text" required>';
		echo '<p class="description">' . esc_html__( 'Required. The spelling exactly as it appears, e.g. GREY for a GRAY study.', 'ap-one-name-studies' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Kind', 'ap-one-name-studies' ) . '</th><td>';
		echo '<label><input type="radio" name="kind" value="variant" checked> ' . esc_html__( 'Variant - actually used; grouped under the study surname.', 'ap-one-name-studies' ) . '</label><br>';
		echo '<label><input type="radio" name="kind" value="deviant"> ' . esc_html__( 'Deviant - a one-off error; recorded but kept out of the canonical group.', 'ap-one-name-studies' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="aponst-variant-note">' . esc_html__( 'Note', 'ap-one-name-studies' ) . '</label></th><td>';
		echo '<input name="note" id="aponst-variant-note" type="text" class="regular-text">';
		echo '<p class="description">' . esc_html__( 'Optional. Where the spelling was seen, or why it is classed as it is.', 'ap-one-name-studies' ) . '</p></td></tr>';
		echo '</table>';

		submit_button( __( 'Add spelling', 'ap-one-name-studies' ), 'secondary' );
		echo '</form>';
	}

	// ── Form handlers (admin-post) ────────────────────────────────────────────

	/**
	 * Create or update a study.
	 *
	 * @return void
	 */
	public function handle_save_study() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_save_study' );

		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;

		$data = array(
			'study_name'      => isset( $_POST['study_name'] ) ? sanitize_text_field( wp_unslash( $_POST['study_name'] ) ) : '',
			'primary_surname' => isset( $_POST['primary_surname'] ) ? sanitize_text_field( wp_unslash( $_POST['primary_surname'] ) ) : '',
			'primary_place'   => isset( $_POST['primary_place'] ) ? sanitize_text_field( wp_unslash( $_POST['primary_place'] ) ) : '',
			'description'     => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'contact_email'   => isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( $_POST['contact_email'] ) ) : '',
			'is_public'       => empty( $_POST['is_public'] ) ? 0 : 1,
			'display_style'   => self::sanitize_display_style( isset( $_POST['display_style'] ) ? sanitize_key( wp_unslash( $_POST['display_style'] ) ) : '' ),
		);

		if ( '' === $data['study_name'] ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}

		// A save without a posted id targets the site's study: this handler
		// only ever creates when NO study exists yet (first-run setup) and
		// otherwise updates.
		if ( ! $study_id ) {
			$primary  = APONST_Studies_Table::get_primary();
			$study_id = $primary ? (int) $primary->id : 0;
		}

		if ( $study_id ) {
			// Update. Mode, dataset and slug are fixed at creation (the slug
			// becomes a public URL; changing it silently would break links).
			$ok = APONST_Studies_Table::update( $study_id, $data );
			$this->redirect( 'admin.php?page=aponst&study=' . $study_id, false === $ok ? 'error' : 'study_saved' );
		}

		// FIRST-RUN SETUP: no study exists yet, so establish the site's one
		// study - mint its slug, ensure its core dataset, insert the registry
		// row and seed the registered spelling.
		$study_type         = ( isset( $_POST['study_type'] ) && 'one-place' === $_POST['study_type'] ) ? 'one-place' : 'one-name';
		$data['study_type'] = $study_type;
		$data['slug']       = sanitize_title( $data['study_name'] );
		if ( '' === $data['slug'] ) {
			$data['slug'] = 'study';
		}
		$data['gedcom'] = $this->ensure_dataset( $data['slug'], $data['study_name'] );

		$new_id = APONST_Studies_Table::create_primary( $data );
		if ( ! $new_id ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}

		// Seed the registered spelling: the studied surname is the first
		// canonical variant, and its group tag is the study's default.
		$study = APONST_Studies_Table::get( $new_id );
		if ( 'one-name' === $study_type && ! empty( $data['primary_surname'] ) ) {
			APONST_Variants_Table::insert(
				array(
					'gedcom'        => $study->gedcom,
					'studyID'       => $study->studyID,
					'name'          => $data['primary_surname'],
					'kind'          => 'variant',
					'variant_group' => self::group_tag( $data['primary_surname'] ),
					'note'          => __( 'Registered study surname', 'ap-one-name-studies' ),
				)
			);
		}

		$this->redirect( 'admin.php?page=aponst', 'study_saved' );
	}

	/**
	 * Delete a study (registry + variant set only - never core occurrences).
	 *
	 * @return void
	 */
	public function handle_delete_study() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'aponst_delete_study_' . $study_id );

		$ok = $study_id ? APONST_Studies_Table::delete( $study_id ) : false;
		$this->redirect( 'admin.php?page=aponst', false === $ok ? 'error' : 'study_deleted' );
	}

	/**
	 * Add a variant/deviant spelling to a study.
	 *
	 * @return void
	 */
	public function handle_save_variant() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_save_variant' );

		$study_id = isset( $_POST['study_id'] ) ? absint( $_POST['study_id'] ) : 0;
		$study    = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$kind = ( isset( $_POST['kind'] ) && 'deviant' === $_POST['kind'] ) ? 'deviant' : 'variant';
		$note = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';

		$ok = APONST_Variants_Table::insert(
			array(
				'gedcom'        => $study->gedcom,
				'studyID'       => $study->studyID,
				'name'          => $name,
				'kind'          => $kind,
				'variant_group' => self::group_tag( $study->primary_surname ? $study->primary_surname : $study->study_name ),
				'note'          => $note,
			)
		);

		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id, $ok ? 'variant_saved' : 'error' );
	}

	/**
	 * Remove a variant/deviant spelling from a study.
	 *
	 * @return void
	 */
	public function handle_delete_variant() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$variant_id = isset( $_GET['variant_id'] ) ? absint( $_GET['variant_id'] ) : 0;
		$study_id   = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'aponst_delete_variant_' . $variant_id );

		$ok = $variant_id ? APONST_Variants_Table::delete( $variant_id ) : false;
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id, false === $ok ? 'error' : 'variant_deleted' );
	}

	/**
	 * Save (insert/update) an occurrence.
	 *
	 * @return void
	 */
	public function handle_save_occurrence() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_save_occurrence' );

		$result = APONST_Admin_Occurrences::handle_save();
		if ( ! $result['study_id'] ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . (int) $result['study_id'] . '&tab=occurrences', $result['msg'] );
	}

	/**
	 * Delete an occurrence.
	 *
	 * @return void
	 */
	public function handle_delete_occurrence() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$occ_id   = isset( $_GET['occ_id'] ) ? absint( $_GET['occ_id'] ) : 0;
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'aponst_delete_occurrence_' . $occ_id );

		$msg = APONST_Admin_Occurrences::handle_delete( $occ_id, $study_id );
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id . '&tab=occurrences', $msg );
	}

	/**
	 * Import step 1: receive the uploaded CSV.
	 *
	 * @return void
	 */
	public function handle_import_upload() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_import_upload' );

		$r    = APONST_Admin_Import::handle_upload();
		$base = 'admin.php?page=aponst&view=study&study=' . (int) $r['study_id'] . '&tab=import';
		if ( $r['job'] ) {
			$this->redirect( $base . '&job=' . rawurlencode( $r['job'] ), '' );
		}
		$this->redirect( $r['study_id'] ? $base : 'admin.php?page=aponst', $r['msg'] ? $r['msg'] : 'error' );
	}

	/**
	 * Import step 2: store the mapping and hand off to the AJAX chunk loop.
	 *
	 * @return void
	 */
	public function handle_import_start() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_import_start' );

		$r    = APONST_Admin_Import::handle_start();
		$base = 'admin.php?page=aponst&view=study&study=' . (int) $r['study_id'] . '&tab=import';
		if ( $r['job'] && '' === $r['msg'] ) {
			$this->redirect( $base . '&job=' . rawurlencode( $r['job'] ) . '&run=1', '' );
		}
		$this->redirect( $r['job'] ? $base . '&job=' . rawurlencode( $r['job'] ) : $base, $r['msg'] ? $r['msg'] : 'error' );
	}

	/**
	 * Cancel a pending import job.
	 *
	 * @return void
	 */
	public function handle_import_cancel() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$job_id   = isset( $_GET['job'] ) ? sanitize_key( $_GET['job'] ) : '';
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'aponst_import_cancel_' . $job_id );

		APONST_Admin_Import::handle_cancel( $job_id );
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id . '&tab=import', 'import_cancelled' );
	}

	/**
	 * Undo a completed import: remove its record set and every occurrence it
	 * brought in.
	 *
	 * @return void
	 */
	public function handle_undo_import() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$study_id    = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		$recordsetid = isset( $_GET['recordset'] ) ? sanitize_text_field( wp_unslash( $_GET['recordset'] ) ) : '';
		check_admin_referer( 'aponst_undo_import_' . $recordsetid );

		$msg = APONST_Admin_Import::handle_undo( $study_id, $recordsetid );
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id . '&tab=import', $msg );
	}

	/**
	 * AJAX: process one import chunk.
	 *
	 * @return void
	 */
	public function ajax_import_chunk() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ), 403 );
		}
		$job_id = isset( $_POST['job'] ) ? sanitize_key( $_POST['job'] ) : '';
		check_ajax_referer( 'aponst_import_chunk_' . $job_id );

		$result = APONST_Admin_Import::process_chunk( $job_id );
		if ( isset( $result['error'] ) ) {
			wp_send_json_error( $result );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Create the study's page set (drafts) from the Settings tab button.
	 *
	 * @return void
	 */
	public function handle_create_pages() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'aponst_create_pages_' . $study_id );

		$study = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}

		$created = APONST_Pages::create_missing( $study );
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id . '&tab=settings', $created ? 'pages_created' : 'pages_none' );
	}

	/**
	 * Save county assignments from the Distribution > Assign screen.
	 *
	 * @return void
	 */
	public function handle_assign_counties() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		check_admin_referer( 'aponst_assign_counties' );

		$r = APONST_Admin_Distribution::handle_assign();
		if ( ! $r['study_id'] ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . (int) $r['study_id'] . '&tab=distribution&dview=map', $r['msg'] );
	}

	/**
	 * Export downloads (occurrences / variants CSV, GEDCOM).
	 *
	 * @return void
	 */
	public function handle_export() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified per-action just below.
		$action   = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( $action . '_' . $study_id );

		$study = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}

		switch ( $action ) {
			case 'aponst_export_occurrences':
				APONST_Admin_Export::stream_occurrences( $study );
				break; // Unreachable - streams exit.
			case 'aponst_export_variants':
				APONST_Admin_Export::stream_variants( $study );
				break;
			case 'aponst_export_archive':
				APONST_Admin_Export::stream_archive( $study );
				break;
		}
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id . '&tab=export', 'error' );
	}

	/**
	 * Stream the study's reconstructed people as GEDCOM - the user's own
	 * factual data at full fidelity, via the shared core engine.
	 *
	 * @return void
	 */
	public function handle_export_gedcom() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ap-one-name-studies' ) );
		}
		$study_id = isset( $_GET['study_id'] ) ? absint( $_GET['study_id'] ) : 0;
		check_admin_referer( 'aponst_export_gedcom_' . $study_id );

		$study = $study_id ? APONST_Studies_Table::get( $study_id ) : null;
		if ( ! $study ) {
			$this->redirect( 'admin.php?page=aponst', 'error' );
		}
		APONST_Admin_Export::stream_gedcom( $study );
		$this->redirect( 'admin.php?page=aponst&view=study&study=' . $study_id . '&tab=export', 'error' );
	}

	/**
	 * Validate a display-style choice. All three styles are free.
	 *
	 * @param  string $style Submitted style key.
	 * @return string
	 */
	public static function sanitize_display_style( $style ) {
		return in_array( $style, array( 'modern', 'none' ), true ) ? $style : 'heritage';
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * The default variant_group tag for a study: the primary surname reduced
	 * to A-Z0-9 upper-case (fits the core's varchar(50) tag column).
	 *
	 * @param  string $surname Primary surname (or study name fallback).
	 * @return string
	 */
	public static function group_tag( $surname ) {
		$tag = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $surname ) );
		return substr( $tag, 0, 50 );
	}

	/**
	 * Make a slug unique against existing studies.
	 *
	 * @param  string $slug Proposed slug.
	 * @return string
	 */
	/**
	 * Ensure a core dataset (trees row) exists for a new study and return its
	 * gedcom key.
	 *
	 * Occurrences are core rows scoped by gedcom (spec-00 conventions), so
	 * every study needs a dataset. Studies get their own, named from the
	 * study slug, so an ONS-first install works with no Family Trees present
	 * and a shared install keeps study evidence separate from tree data.
	 *
	 * @param  string $slug       Study slug (basis of the gedcom key).
	 * @param  string $study_name Human study name for the dataset registry.
	 * @return string             The gedcom key.
	 */
	private function ensure_dataset( $slug, $study_name ) {
		$gedcom = substr( 'ons-' . $slug, 0, 191 );
		if ( class_exists( 'AncestorPress\Core\Trees_Table' ) && ! \AncestorPress\Core\Trees_Table::get_by_gedcom( $gedcom ) ) {
			\AncestorPress\Core\Trees_Table::insert(
				array(
					'gedcom'      => $gedcom,
					'treename'    => $study_name,
					'description' => __( 'One-name study dataset (created by AP One-Name Studies)', 'ap-one-name-studies' ),
				)
			);
		}
		return $gedcom;
	}

	/**
	 * Redirect back to an admin URL with a notice key and exit.
	 *
	 * @param  string $path Relative admin path (page URL without domain).
	 * @param  string $msg  Notice key.
	 * @return void
	 */
	private function redirect( $path, $msg ) {
		$url = admin_url( $path );
		if ( $msg ) {
			$url = add_query_arg( 'aponst_msg', $msg, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
