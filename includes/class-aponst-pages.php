<?php
/**
 * AP One-Name Studies - "Make the pages for me".
 *
 * One click on a study's Settings tab creates a ready-made page set: a parent
 * page for the study with child pages for spellings, the occurrence index,
 * distribution and (when a contact email is set) the contact form - each
 * containing the right shortcode, so the owner never has to copy one by hand.
 *
 * Pages are created as DRAFTS deliberately: shortcodes render nothing until
 * the study's "Public pages" switch is on, and a published page showing an
 * empty shell would look broken to an early visitor. The owner reviews,
 * publishes, and flips the switch when the study is ready.
 *
 * Created pages carry _aponst_study_id + _aponst_page_kind meta, so the button is
 * idempotent: clicking again only creates whatever is missing (e.g. after
 * deleting one page), never duplicates.
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Study page-set creation.
 *
 * @since 0.1.0
 */
class APONST_Pages {

	/**
	 * The page set for a study: kind => { title, content }.
	 *
	 * 'home' is the parent; everything else nests under it (so slugs like
	 * /gray-study/occurrence-index/ never collide between studies).
	 *
	 * @param  object $study Study row.
	 * @return array
	 */
	public static function kinds( $study ) {
		$slug = (string) $study->slug;

		$sc = function ( $shortcode ) {
			return '<!-- wp:shortcode -->' . $shortcode . '<!-- /wp:shortcode -->';
		};

		$kinds = array(
			'home'         => array(
				'title'   => (string) $study->study_name,
				'content' => $sc( '[aponst_study slug="' . $slug . '"]' ),
			),
			'spellings'    => array(
				'title'   => __( 'Registered spellings', 'ap-one-name-studies' ),
				'content' => $sc( '[aponst_variants slug="' . $slug . '"]' ),
			),
			'index'        => array(
				'title'   => __( 'Occurrence index', 'ap-one-name-studies' ),
				'content' => $sc( '[aponst_occurrences slug="' . $slug . '"]' ),
			),
			'distribution' => array(
				'title'   => __( 'Distribution', 'ap-one-name-studies' ),
				'content' => $sc( '[aponst_distribution slug="' . $slug . '" map="1"]' ) . "\n\n"
					. $sc( '[aponst_distribution slug="' . $slug . '"]' ),
			),
		);

		if ( is_email( (string) $study->contact_email ) ) {
			$kinds['contact'] = array(
				'title'   => __( 'Contact the study', 'ap-one-name-studies' ),
				'content' => $sc( '[aponst_contact slug="' . $slug . '"]' ),
			);
		}

		return $kinds;
	}

	/**
	 * Existing (non-trashed) pages of the set: kind => post ID.
	 *
	 * @param  int $study_id Study row id.
	 * @return array
	 */
	public static function existing( $study_id ) {
		$posts = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 20,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small bounded set.
				'meta_key'       => '_aponst_study_id',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value'     => (string) $study_id,
			)
		);
		$map = array();
		foreach ( $posts as $p ) {
			$kind = get_post_meta( $p->ID, '_aponst_page_kind', true );
			if ( $kind && ! isset( $map[ $kind ] ) ) {
				$map[ $kind ] = (int) $p->ID;
			}
		}
		return $map;
	}

	/**
	 * Create whatever pages of the set are missing (as drafts).
	 *
	 * @param  object $study Study row.
	 * @return int Number of pages created.
	 */
	public static function create_missing( $study ) {
		$kinds    = self::kinds( $study );
		$existing = self::existing( (int) $study->id );
		$created  = 0;

		// Parent first: children need its ID.
		$parent_id = isset( $existing['home'] ) ? $existing['home'] : 0;
		if ( ! $parent_id ) {
			$parent_id = self::insert( $study, 'home', $kinds['home'], 0 );
			if ( $parent_id ) {
				++$created;
			}
		}

		foreach ( $kinds as $kind => $def ) {
			if ( 'home' === $kind || isset( $existing[ $kind ] ) ) {
				continue;
			}
			if ( self::insert( $study, $kind, $def, (int) $parent_id ) ) {
				++$created;
			}
		}

		return $created;
	}

	/**
	 * Insert one draft page of the set.
	 *
	 * @param  object $study  Study row.
	 * @param  string $kind   Page kind key.
	 * @param  array  $def    { title, content }.
	 * @param  int    $parent_id Parent page ID (0 for the home page).
	 * @return int Post ID, or 0.
	 */
	private static function insert( $study, $kind, $def, $parent_id ) {
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $def['title'],
				'post_content' => $def['content'],
				'post_parent'  => $parent_id,
			),
			false
		);
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			return 0;
		}
		update_post_meta( $post_id, '_aponst_study_id', (string) $study->id );
		update_post_meta( $post_id, '_aponst_page_kind', $kind );
		return (int) $post_id;
	}
}
