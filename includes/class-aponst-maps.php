<?php
/**
 * AP One-Name Studies - map packs.
 *
 * A map pack = an SVG of keyed areas + the matching rules that connect place
 * strings to those areas. v1 ships one pack: the historic counties of the
 * United Kingdom, keyed by Chapman code (the county coding genealogists use,
 * matching GRO-era records rather than modern administrative boundaries).
 * The structure deliberately leaves room for further packs without rework.
 *
 * SVG derived from Historic County Borders Project data (see
 * maps/ATTRIBUTION.txt - acknowledgement must be preserved).
 *
 * @package    APONST_One_Name_Studies
 * @subpackage APONST_One_Name_Studies/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * UK historic counties map pack: registry, suggestions, choropleth render.
 *
 * @since 0.1.0
 */
class APONST_Maps {

	/**
	 * Chapman code => county display name (the 91 UK historic counties, as
	 * keyed in maps/uk-historic-counties.svg).
	 *
	 * @return array
	 */
	public static function counties() {
		return array(
			// England.
			'BDF' => 'Bedfordshire',
			'BRK' => 'Berkshire',
			'BKM' => 'Buckinghamshire',
			'CAM' => 'Cambridgeshire',
			'CHS' => 'Cheshire',
			'CON' => 'Cornwall',
			'CUL' => 'Cumberland',
			'DBY' => 'Derbyshire',
			'DEV' => 'Devon',
			'DOR' => 'Dorset',
			'DUR' => 'Durham',
			'ESS' => 'Essex',
			'GLS' => 'Gloucestershire',
			'HAM' => 'Hampshire',
			'HEF' => 'Herefordshire',
			'HRT' => 'Hertfordshire',
			'HUN' => 'Huntingdonshire',
			'KEN' => 'Kent',
			'LAN' => 'Lancashire',
			'LEI' => 'Leicestershire',
			'LIN' => 'Lincolnshire',
			'MDX' => 'Middlesex',
			'NFK' => 'Norfolk',
			'NTH' => 'Northamptonshire',
			'NBL' => 'Northumberland',
			'NTT' => 'Nottinghamshire',
			'OXF' => 'Oxfordshire',
			'RUT' => 'Rutland',
			'SAL' => 'Shropshire',
			'SOM' => 'Somerset',
			'STS' => 'Staffordshire',
			'SFK' => 'Suffolk',
			'SRY' => 'Surrey',
			'SSX' => 'Sussex',
			'WAR' => 'Warwickshire',
			'WES' => 'Westmorland',
			'WIL' => 'Wiltshire',
			'WOR' => 'Worcestershire',
			'YKS' => 'Yorkshire',
			// Wales.
			'AGY' => 'Anglesey',
			'BRE' => 'Brecknockshire',
			'CAE' => 'Caernarfonshire',
			'CGN' => 'Cardiganshire',
			'CMN' => 'Carmarthenshire',
			'DEN' => 'Denbighshire',
			'FLN' => 'Flintshire',
			'GLA' => 'Glamorgan',
			'MER' => 'Merionethshire',
			'MGY' => 'Montgomeryshire',
			'MON' => 'Monmouthshire',
			'PEM' => 'Pembrokeshire',
			'RAD' => 'Radnorshire',
			// Scotland.
			'ABD' => 'Aberdeenshire',
			'ANS' => 'Angus',
			'ARL' => 'Argyll',
			'AYR' => 'Ayrshire',
			'BAN' => 'Banffshire',
			'BEW' => 'Berwickshire',
			'BUT' => 'Bute',
			'CAI' => 'Caithness',
			'CLK' => 'Clackmannanshire',
			'DFS' => 'Dumfriesshire',
			'DNB' => 'Dunbartonshire',
			'ELN' => 'East Lothian',
			'FIF' => 'Fife',
			'INV' => 'Inverness-shire',
			'KCD' => 'Kincardineshire',
			'KKD' => 'Kirkcudbrightshire',
			'KRS' => 'Kinross-shire',
			'LKS' => 'Lanarkshire',
			'MLN' => 'Midlothian',
			'MOR' => 'Moray',
			'NAI' => 'Nairnshire',
			'OKI' => 'Orkney',
			'PEE' => 'Peeblesshire',
			'PER' => 'Perthshire',
			'RFW' => 'Renfrewshire',
			'ROC' => 'Ross & Cromarty',
			'ROX' => 'Roxburghshire',
			'SEL' => 'Selkirkshire',
			'SHI' => 'Shetland',
			'STI' => 'Stirlingshire',
			'SUT' => 'Sutherland',
			'WIG' => 'Wigtownshire',
			'WLN' => 'West Lothian',
			// Northern Ireland.
			'ANT' => 'Antrim',
			'ARM' => 'Armagh',
			'DOW' => 'Down',
			'FER' => 'Fermanagh',
			'LDY' => 'Londonderry',
			'TYR' => 'Tyrone',
			// Ireland (Republic) - the 26 historic counties.
			'CAR' => 'Carlow',
			'CAV' => 'Cavan',
			'CLA' => 'Clare',
			'COR' => 'Cork',
			'DON' => 'Donegal',
			'DUB' => 'Dublin',
			'GAL' => 'Galway',
			'KER' => 'Kerry',
			'KID' => 'Kildare',
			'KIK' => 'Kilkenny',
			'LEX' => 'Laois',
			'LET' => 'Leitrim',
			'LIM' => 'Limerick',
			'LOG' => 'Longford',
			'LOU' => 'Louth',
			'MAY' => 'Mayo',
			'MEA' => 'Meath',
			'MOG' => 'Monaghan',
			'OFF' => 'Offaly',
			'ROS' => 'Roscommon',
			'SLI' => 'Sligo',
			'TIP' => 'Tipperary',
			'WAT' => 'Waterford',
			'WEM' => 'Westmeath',
			'WEX' => 'Wexford',
			'WIC' => 'Wicklow',
		);
	}

	/**
	 * Matching lexicon: lowercase needle => Chapman code. Checked longest
	 * needle first, on word boundaries. Full names plus the abbreviations
	 * records actually carry (Glos, Som, Yorks, Oxon, Salop...).
	 *
	 * @return array
	 */
	private static function lexicon() {
		static $lex = null;
		if ( null !== $lex ) {
			return $lex;
		}
		$lex = array();
		foreach ( self::counties() as $code => $name ) {
			$lex[ strtolower( $name ) ] = $code;
		}
		$lex += array(
			'beds'              => 'BDF',
			'berks'             => 'BRK',
			'bucks'             => 'BKM',
			'cambs'             => 'CAM',
			'ches'              => 'CHS',
			'cumb'              => 'CUL',
			'derbys'            => 'DBY',
			'co durham'         => 'DUR',
			'co. durham'        => 'DUR',
			'glos'              => 'GLS',
			'gloucs'            => 'GLS',
			'hants'             => 'HAM',
			'herts'             => 'HRT',
			'hunts'             => 'HUN',
			'lancs'             => 'LAN',
			'leics'             => 'LEI',
			'lincs'             => 'LIN',
			'middx'             => 'MDX',
			'mddx'              => 'MDX',
			'norfolk'           => 'NFK',
			'northants'         => 'NTH',
			'northumb'          => 'NBL',
			'notts'             => 'NTT',
			'oxon'              => 'OXF',
			'salop'             => 'SAL',
			'som'               => 'SOM',
			'staffs'            => 'STS',
			'warks'             => 'WAR',
			'westmd'            => 'WES',
			'wilts'             => 'WIL',
			'worcs'             => 'WOR',
			'yorks'             => 'YKS',
			'yorkshire er'      => 'YKS',
			'yorkshire nr'      => 'YKS',
			'yorkshire wr'      => 'YKS',
			'east riding'       => 'YKS',
			'north riding'      => 'YKS',
			'west riding'       => 'YKS',
			'glam'              => 'GLA',
			'pembs'             => 'PEM',
			'carms'             => 'CMN',
			'cards'             => 'CGN',
			'brecon'            => 'BRE',
			'breconshire'       => 'BRE',
			'caernarvonshire'   => 'CAE',
			'carnarvonshire'    => 'CAE',
			'merioneth'         => 'MER',
			'forfarshire'       => 'ANS',
			'argyllshire'       => 'ARL',
			'dumbartonshire'    => 'DNB',
			'invernessshire'    => 'INV',
			'inverness'         => 'INV',
			'morayshire'        => 'MOR',
			'ross-shire'        => 'ROC',
			'ross and cromarty' => 'ROC',
			'co antrim'         => 'ANT',
			'co armagh'         => 'ARM',
			'co down'           => 'DOW',
			'co fermanagh'      => 'FER',
			'co londonderry'    => 'LDY',
			'co derry'          => 'LDY',
			'co tyrone'         => 'TYR',
			// Irish counties whose names could be English places stay
			// prefixed-only: Clare (Suffolk), Louth (Lincolnshire).
			'co clare'          => 'CLA',
			'county clare'      => 'CLA',
			'co louth'          => 'LOU',
			'county louth'      => 'LOU',
		);
		// The unambiguous Irish county names match plain (the full-name
		// entries from counties() already cover them via the loop above,
		// but Clare and Louth must NOT match bare - remove them).
		unset( $lex['clare'], $lex['louth'] );
		return $lex;
	}

	/**
	 * Normalised haystack for lexicon matching: lowercased, dots treated as
	 * separators (so "Co. Clare" matches the "co clare" needle), whitespace
	 * collapsed, space-padded for boundary anchoring. Public so other matchers
	 * can share it.
	 *
	 * @param  string $place Place string as recorded.
	 * @return string
	 */
	public static function match_haystack( $place ) {
		$hay = strtolower( trim( (string) $place ) );
		$hay = str_replace( '.', ' ', $hay );
		$hay = preg_replace( '/\s+/', ' ', $hay );
		return ' ' . trim( $hay ) . ' ';
	}

	/**
	 * Suggest a Chapman county code for a place string, or ''.
	 *
	 * A suggestion only - the user always confirms.
	 *
	 * @param  string $place Place string as recorded.
	 * @return string
	 */
	public static function suggest( $place ) {
		$hay = self::match_haystack( $place );
		if ( ' ' === $hay ) {
			return '';
		}
		$lex     = self::lexicon();
		$needles = array_keys( $lex );
		usort(
			$needles,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $needles as $needle ) {
			if ( preg_match( '/(?<![a-z])' . preg_quote( $needle, '/' ) . '(?![a-z])/', $hay ) ) {
				return $lex[ $needle ];
			}
		}
		return '';
	}

	/**
	 * Paint an area choropleth: load a bundled boundary SVG, fill each area by
	 * its count, and wrap it with a legend, an unassigned note and a credit.
	 *
	 * Pure mechanism - it knows nothing about WHICH map it draws. The caller
	 * supplies the asset path, the code=>name table, the path-id prefix, the
	 * (already-escaped) credit line and the noun, so no map-specific knowledge
	 * lives here.
	 *
	 * @param  string $file        Absolute path to the boundary SVG asset.
	 * @param  array  $names       Area code => display name.
	 * @param  string $prefix      Path id prefix used in the SVG (e.g. 'c-').
	 * @param  string $credit_html Ready-escaped credit-line HTML.
	 * @param  string $noun        Singular noun for the unassigned note.
	 * @param  array  $counts      Area code => count.
	 * @param  int    $unassigned  Occurrences not yet assigned to an area.
	 * @param  string $extra_class Extra CSS class on the wrapper, or ''.
	 * @return string HTML (svg + legend), or '' if the asset is missing.
	 */
	public static function paint_choropleth( $file, $names, $prefix, $credit_html, $noun, $counts, $unassigned = 0, $extra_class = '' ) {
		if ( ! file_exists( $file ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled asset.
		$svg = file_get_contents( $file );
		if ( ! $svg ) {
			return '';
		}

		$ramp = array( '#e9f2f0', '#bcdcd5', '#84beb3', '#4d9c8e', '#1f7767' );
		$max  = 0;
		foreach ( $counts as $n ) {
			$max = max( $max, (int) $n );
		}

		// Buckets on a squared scale (occurrence counts skew hard toward the
		// home county). One threshold table drives both fills and legend.
		$buckets    = count( $ramp );
		$thresholds = array();
		for ( $k = 1; $k <= $buckets; $k++ ) {
			$thresholds[] = max( $k > 1 ? $thresholds[ $k - 2 ] + 1 : 1, (int) ceil( $max * pow( $k / $buckets, 2 ) ) );
		}
		$bucket_for = function ( $n ) use ( $thresholds ) {
			foreach ( $thresholds as $i => $upper ) {
				if ( $n <= $upper ) {
					return $i;
				}
			}
			return count( $thresholds ) - 1;
		};

		// Base fill/stroke as a style on the group (inherited by all paths),
		// so no <style> element is injected - per-county fills are inline
		// style attributes below (WP.org prefers inline styles or an enqueue
		// over a <style> block).
		$svg = preg_replace( '/<g class="aponst-map">/', '<g class="aponst-map" style="fill:#f3f0ea;stroke:#a7a29a;stroke-width:0.6">', $svg, 1 );

		// Per-path fill (inline style) + hover title "Gloucestershire: 123".
		$svg = preg_replace_callback(
			'/<path id="' . preg_quote( $prefix, '/' ) . '([A-Z]+)" data-name="([^"]*)" d="([^"]*)"\/>/',
			function ( $m ) use ( $counts, $names, $prefix, $ramp, $bucket_for ) {
				$code  = $m[1];
				$name  = isset( $names[ $code ] ) ? $names[ $code ] : $m[2];
				$n     = isset( $counts[ $code ] ) ? (int) $counts[ $code ] : 0;
				$style = ( $n > 0 && isset( $names[ $code ] ) ) ? ' style="fill:' . $ramp[ $bucket_for( $n ) ] . '"' : '';
				$title = esc_html( $name . ': ' . number_format_i18n( $n ) );
				return '<path id="' . $prefix . $code . '"' . $style . ' d="' . $m[3] . '"><title>' . $title . '</title></path>';
			},
			$svg
		);

		// Legend.
		$legend = '<div class="aponst-map-legend">';
		if ( $max > 0 ) {
			$legend .= '<span class="aponst-map-key"><span class="aponst-map-swatch" style="background:#f3f0ea"></span>0</span>';
			$lo      = 1;
			foreach ( $thresholds as $i => $upper ) {
				if ( $upper < $lo ) {
					continue;
				}
				$label   = ( $lo === $upper ) ? number_format_i18n( $upper ) : number_format_i18n( $lo ) . '–' . number_format_i18n( $upper );
				$legend .= '<span class="aponst-map-key"><span class="aponst-map-swatch" style="background:' . esc_attr( $ramp[ $i ] ) . '"></span>' . esc_html( $label ) . '</span>';
				$lo      = $upper + 1;
			}
		}
		$legend .= '</div>';

		$note = '';
		if ( $unassigned > 0 ) {
			$note = '<p class="aponst-map-note">' . esc_html(
				sprintf(
					/* translators: 1: count, 2: the area-type noun (e.g. county). */
					_n( '%1$s occurrence is not yet assigned to a %2$s and is not on the map.', '%1$s occurrences are not yet assigned to a %2$s and are not on the map.', $unassigned, 'ap-one-name-studies' ),
					number_format_i18n( $unassigned ),
					$noun
				)
			) . '</p>';
		}

		$credit = '<p class="aponst-map-credit">' . $credit_html . '</p>';

		// Every dynamic value above is escaped and the SVG geometry is a
		// bundled asset. Callers pass this through wp_kses( ..., self::svg_
		// kses_allowed() ) at the point of output, so escaping is visible at
		// the echo/return site.
		$class = 'aponst-choropleth' . ( '' !== $extra_class ? ' ' . $extra_class : '' );
		return '<div class="' . esc_attr( $class ) . '">' . $svg . $legend . $note . $credit . '</div>';
	}

	/**
	 * Render the UK & Ireland historic-county choropleth (free).
	 *
	 * Callers pass this through wp_kses( ..., self::svg_kses_allowed() ) at the
	 * point of output.
	 *
	 * @param  array $counts     Chapman code => count.
	 * @param  int   $unassigned Occurrences not yet assigned to a county.
	 * @return string HTML, or '' if the asset is missing.
	 */
	public static function render_choropleth( $counts, $unassigned = 0 ) {
		$credit = sprintf(
			/* translators: 1: HCBP link, 2: Natural Earth link */
			esc_html__( 'UK mapping made use of data provided by the %1$s; Irish county boundaries from %2$s (public domain).', 'ap-one-name-studies' ),
			'<a href="https://county-borders.co.uk/" rel="external noopener" target="_blank">Historic County Borders Project</a>',
			'<a href="https://www.naturalearthdata.com/" rel="external noopener" target="_blank">Natural Earth</a>'
		);
		return self::paint_choropleth(
			APONST_DIR . 'maps/british-isles-counties.svg',
			self::counties(),
			'c-',
			$credit,
			__( 'county', 'ap-one-name-studies' ),
			$counts,
			$unassigned,
			''
		);
	}

	/**
	 * Allowed-HTML map for echoing a choropleth (HTML wrapper + inline SVG).
	 * Use as `echo wp_kses( APONST_Maps::render_choropleth(...), APONST_Maps::svg_kses_allowed() )`.
	 *
	 * @return array
	 */
	public static function svg_kses_allowed() {
		return array(
			'div'   => array( 'class' => true ),
			'p'     => array( 'class' => true ),
			'span'  => array(
				'class' => true,
				'style' => true,
			),
			'a'     => array(
				'href'   => true,
				'rel'    => true,
				'target' => true,
			),
			'svg'   => array(
				'xmlns'      => true,
				'viewbox'    => true,
				'role'       => true,
				'aria-label' => true,
			),
			'g'     => array(
				'class' => true,
				'style' => true,
			),
			'path'  => array(
				'id'    => true,
				'd'     => true,
				'style' => true,
			),
			'title' => array(),
		);
	}
}
