<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/planner-symbols.php';
/** Read-only rendering of a canonical, server-validated plan. No uploaded SVG. */
final class FurniC_Plan_Preview {
	static function xml( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8' );
	}
	static function number( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
	}
	static function text( $x, $y, $s, $size = 18, $anchor = 'start', $color = '#302a24', $rtl = false ) {
		return '<text x="' . $x . '" y="' . $y . '" font-size="' . $size . '" text-anchor="' . $anchor . '" fill="' . $color .
			'"' . ( $rtl ? ' direction="rtl"' : '' ) . '>' . self::xml( $s ) . '</text>';
	}
	/**
	 * rc81 : textes de l'image du plan dans la langue du simulateur (section « image » de
	 * languages/planner/<langue>.json, séparée des messages de l'écran pour ne pas les retraduire). Langue sans fichier
	 * ou texte absent : français. Clé « direction » du fichier.
	 */
	const FR = array(
		'png_aria'           => 'Plan 2D {store}',
		'png_title'          => '{store} · Plan 2D',
		'png_product'        => '{name} — produit #{id}',
		'png_room'           => 'Pièce : {w} × {h} cm · {kind}',
		'png_example'        => 'Exemple — composition du produit à confirmer',
		'png_custom'         => 'Composition personnalisée',
		'png_width'          => '{w} cm',
		'png_modules'        => 'Modules conservés',
		'png_piece_size'     => '{w} × {d} cm · rotation {rot}°',
		'png_zones'          => 'Meubles et zones',
		'png_zone_size'      => '{w} × {d} cm',
		'png_cut_size'       => '{a} × {b} cm · angle {angle}°',
		'png_partition_size' => '{length} cm · angle {angle}° · épaisseur {thickness} cm',
		'png_footer'         => 'Plan indicatif · Faisabilité et prix à confirmer par {store}',
		// rc90 : marques des zones (« TB 1 » table basse, « TV 1 » meuble TV) dans la langue de l'image.
		'png_table_mark'     => 'TB {n}',
		'png_tv_mark'        => 'TV {n}',
		// 2.0.0-rc2 (A3) : mention facultative (réglage de la 2D, décochée par défaut), en bas, du côté opposé au pied.
		'png_credit'         => 'Réalisé avec FurniConcierge',
	);
	/** Textes de l'image du plan pour $lang (code « fr » ou « fr-FR », sinon français), gardés en mémoire par langue.
	   Retourne les clés de FR complétées par _rtl, _lang et _zones (noms de zones par défaut : français → langue).
	   Langue sans texte d'image retenu : image française, alignée à gauche. */
	static function texts( $lang ) {
		static $memo = array();
		$lang        = is_string( $lang ) && preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/D', $lang ) ? $lang : 'fr';
		if ( isset( $memo[ $lang ] ) ) {
			return $memo[ $lang ];
		}
		$read = function ( $code ) {
			$f = __DIR__ . '/../languages/planner/' . $code . '.json';
			$j = is_file( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
			return is_array( $j ) ? $j : array();
		};
		// un texte traduit n'est retenu que s'il garde exactement les repères {…} du français.
		$marks = function ( $v ) {
			preg_match_all( '/\{\w+\}/u', $v, $m );
			$m = $m[0];
			sort( $m );
			return $m;
		};
		$merge = function ( $out, $rows ) use ( $marks ) {
			foreach ( is_array( $rows ) ? $rows : array() as $k => $v ) {
				if ( isset( self::FR[ $k ] ) && is_string( $v ) && trim( $v ) !== '' &&
					$marks( $v ) === $marks( self::FR[ $k ] ) ) {
					$out[ $k ] = $v;
				}
			}
			return $out;
		};
		$fr    = $read( 'fr' );
		$out   = $merge( self::FR, $fr['image'] ?? array() );
		// noms de zones donnés par défaut par le simulateur (messages door, table…), traduits s'ils n'ont pas été changés.
		$zones = array();
		foreach ( array( 'door', 'obstacle', 'passage', 'tv', 'table', 'cut', 'partition' ) as $type ) {
			$d = $fr['messages'][ $type ] ?? null;
			if ( is_string( $d ) && $d !== '' ) {
				$zones[ $type ] = array( $d, $d );
			}
		}
		$rtl = false;
		if ( $lang !== 'fr' ) {
			// langue sans textes d'image (fichier absent ou sans section « image ») : image française, alignée à gauche.
			$j   = $read( $lang );
			$img = is_array( $j['image'] ?? null ) ? $j['image'] : array();
			if ( ! $img ) {
				return $memo[ $lang ] = self::texts( 'fr' );
			}
			$kept = $merge( self::FR, $img );
			if ( $kept === self::FR ) {
				return $memo[ $lang ] = self::texts( 'fr' );
			}
			$out = $merge( $out, $img );
			$rtl  = ( $j['direction'] ?? 'ltr' ) === 'rtl';
			foreach ( $zones as $type => $pair ) {
				$v = $j['messages'][ $type ] ?? null;
				if ( is_string( $v ) && trim( $v ) !== '' ) {
					$zones[ $type ][1] = $v;
				}
			}
		}
		$out['_rtl']          = $rtl;
		$out['_lang']         = $lang;
		$out['_zones']        = $zones;
		return $memo[ $lang ] = $out;
	}
	static function zone_label( $t, $z ) {
		$l    = (string) ( $z['label'] ?? '' );
		$type = $z['type'] ?? '';
		$p    = is_string( $type ) ? ( $t['_zones'][ $type ] ?? null ) : null;
		return $p && $l === $p[0] ? $p[1] : $l;
	}
	static function say( $t, $key, $vars = array() ) {
		$map = array();
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		return strtr( $t[ $key ], $map );
	}
	/** rc83 : coin coupé — sommets du triangle retiré (coin, point sur le mur haut / bas, point sur le mur gauche /
	   droit). */
	static function cut_points( $z, $room ) {
		$W = $room['w'];
		$H = $room['h'];
		$a = $z['a'];
		$b = $z['b'];
		switch ( $z['corner'] ) {
			case 'tr':
			return array( array( $W, 0 ), array( $W, $b ), array( $W - $a, 0 ) );
			case 'bl':
			return array( array( 0, $H ), array( 0, $H - $b ), array( $a, $H ) );
			case 'br':
			return array( array( $W, $H ), array( $W - $a, $H ), array( $W, $H - $b ) );
			default:
			return array( array( 0, 0 ), array( $a, 0 ), array( 0, $b ) );
		}
	}
	/** rc84 : mur libre — mêmes sommets que geometry.js partitionPoints (arrondis au millionième). */
	/** rc93 : meuble TV libre — centre (cx, cy), w, d, angle rot quelconque ; coins dans l'ordre dos gauche, dos droit,
	   avant droit, avant gauche. */
	static function tv_points( $z ) {
		$a   = deg2rad( $z['rot'] );
		$c   = cos( $a );
		$s   = sin( $a );
		$hw  = $z['w'] / 2;
		$hd  = $z['d'] / 2;
		$out = array();
		foreach ( array( array( -$hw, -$hd ), array( $hw, -$hd ), array( $hw, $hd ), array( -$hw, $hd ) ) as [$x, $y] ) {
			$out[] = array( round( $z['cx'] + $x * $c - $y * $s, 6 ), round( $z['cy'] + $x * $s + $y * $c, 6 ) );
		}
		return $out;
	}
	static function partition_points( $z ) {
		$a = deg2rad( $z['angle'] );
		$c = cos( $a );
		$s = sin( $a );
		$h = $z['thickness'] / 2;
		$P = function ( $t, $n ) use ( $z, $c, $s ) {
			return array( round( $z['x'] + $c * $t - $s * $n, 6 ), round( $z['y'] + $s * $t + $c * $n, 6 ) );
		};
		return array( $P( 0, -$h ), $P( $z['length'], -$h ), $P( $z['length'], $h ), $P( 0, $h ) );
	}
	static function cut_angle( $a, $b ) {
		return round( atan2( $b, $a ) * 180 / M_PI, 1 );
	}
	static function point( $p, $x, $y ) {
		switch ( $p['rot'] ) {
			case 90:
			$a = array( $p['d'] - $y, $x );
			break;
			case 180:
			$a = array( $p['w'] - $x, $p['d'] - $y );
			break;
			case 270:
			$a = array( $y, $p['w'] - $x );
			break;
			default:
			$a = array( $x, $y );
		}
		return array( $a[0] + $p['x'], $a[1] + $p['y'] );
	}
	static function furniture( $p, $scale ) {
		$w = $p['w'];
		$d = $p['d'];
		if ( $w < 20 || $d < 20 ) {
			return '';
		}
		$parts = FurniC_Plan_Symbols::svg( FurniC_Plan_Symbols::furniture( $p ) );
		// Clip every decorative detail to the real footprint, including beveled corners.
		$vertices  = '0,0 ' . $w . ',0 ';
		$vertices .= ( $p['shape'] ?? 'rect' ) === 'bevel' ? $w . ',' . ( $d - $p['cut_y'] ) . ' ' . ( $w - $p['cut_x'] ) .
			',' . $d : $w . ',' . $d;
		$vertices .= ' 0,' . $d;
		[$x, $y]   = self::point( $p, 0, 0 );
		$id        = 'preview-piece-' . (int) $p['id'];
		return '<defs><clipPath id="' . $id . '"><polygon points="' . $vertices .
			'"/></clipPath></defs><g transform="translate(' . ( $x * $scale ) . ' ' . ( $y * $scale ) . ') rotate(' . $p['rot'] .
			') scale(' . $scale . ')"><g clip-path="url(#' . $id . ')">' . $parts . '</g></g>';
	}
	static function render( $plan, $name, $lang = 'fr' ) {
		$t     = self::texts( $lang );
		$rtl   = $t['_rtl'];
		$store = FurniC_Planner_Config::store_name( $t['_lang'] );/* 2.0.0-rc2 (A3) : boutique de la 2D */
		// Arabe : en-tête, colonne de droite et pied alignés à droite (direction rtl) ; le plan lui-même ne change pas.
		$hx = $rtl ? 1164 : 36;
		$cx = $rtl ? 1164 : 800;
		if ( ! is_array( $plan ) || ( $plan['version'] ?? 0 ) !== 2 || empty( $plan['pieces'] ) ||
			count( $plan['pieces'] ) > 100 ) {
			return '';
		}
		$room = $plan['room'] ?? array();
		$w    = $room['w'] ?? 0;
		$h    = $room['h'] ?? 0;
		if ( ! is_numeric( $w ) || ! is_numeric( $h ) || $w < 150 || $h < 150 || $w > 1200 || $h > 1200 ) {
			return '';
		}
		$scale  = min( 680 / $w, 600 / $h );
		$rw     = $w * $scale;
		$rh     = $h * $scale;
		$height = max( 880, 300 + count( $plan['pieces'] ) * 58 + count( $plan['zones'] ?? array() ) * 52 );
		$s      = '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="' . $height . '" viewBox="0 0 1200 ' .
			$height . '" role="img" aria-label="' . esc_attr( self::say( $t, 'png_aria', array( 'store' => $store ) ) ) .
			'" font-family="Arial, sans-serif"><rect width="1200" height="' . $height . '" fill="#ffffff"/>';
		$s     .= self::text( $hx, 45, self::say( $t, 'png_title', array( 'store' => $store ) ), 26, 'start', '#302a24',
			$rtl ) . self::text(
			$hx,
			78,
			self::say(
				$t,
				'png_product',
				array(
					'name' => mb_substr( $name, 0, 85 ),
					'id'   => $plan['productId'] ?? '',
				)
			),
			19,
			'start',
			'#302a24',
			$rtl
		) . self::text(
			$hx,
			109,
			self::say(
				$t,
				'png_room',
				array(
					'w'    => self::number( $w ),
					'h'    => self::number( $h ),
					'kind' => $t[ ! empty( $plan['example'] ) ? 'png_example' : 'png_custom' ],
				)
			),
			17,
			'start',
			'#302a24',
			$rtl
		);
		$s     .= '<defs>' . FurniC_Plan_Symbols::defs() .
			'<pattern id="furnic-reserved" width="10" height="10" patternUnits="userSpaceOnUse"><path d="M0 10L10 0" stroke="#b36759" stroke-width="1"/></pattern></defs>';
		$s     .= '<g transform="translate(65 165)"><rect width="' . $rw . '" height="' . $rh .
			'" fill="#f4efe5" stroke="#aaa8a0" stroke-width="12"/>';
		$x = $y = null;
		self::render_grid( $x, $w, $s, $scale, $rh, $y, $h, $rw );
		$s .= '</g>';
		// coins coupés dessinés d'abord ; un obstacle toléré dans le coin reste visible.
		$all    = $plan['zones'] ?? array();
		$isCut  = function ( $z ) {
			return ( $z['type'] ?? '' ) === 'cut';
		};
		$isWall = function ( $z ) {
			return ( $z['type'] ?? '' ) === 'partition';
		};
		$zones  = array_filter( $all, $isCut ) + array_filter( $all, $isWall ) + array_filter(
			$all,
			function ( $z ) use ( $isCut, $isWall ) {
				return ! $isCut( $z ) && ! $isWall( $z );
			}
		);
		foreach ( $zones as $i => $z ) {
			if ( $z['type'] === 'partition' ) {
				$v  = self::partition_points( $z );
				$s .= '<polygon points="' . implode(
					' ',
					array_map(
						function ( $p ) use ( $scale ) {
									return ( $p[0] * $scale ) . ',' . ( $p[1] * $scale );
						},
						$v
					)
				) . '" fill="#aaa8a0" stroke="#8f8d86" stroke-width="1"/>';
				$s .= self::text( ( $v[0][0] + $v[2][0] ) / 2 * $scale,
					( ( $v[0][1] + $v[2][1] ) / 2 - $z['thickness'] / 2 ) * $scale - 4, 'Z' . ( $i + 1 ), 14, 'middle' );
				continue;
			}
			if ( $z['type'] === 'cut' ) {
				$v   = self::cut_points(
					$z,
					array(
						'w' => $w,
						'h' => $h,
					)
				);
				$pts = implode(
					' ',
					array_map(
						function ( $p ) use ( $scale ) {
									return ( $p[0] * $scale ) . ',' . ( $p[1] * $scale );
						},
						$v
					)
				);
				$s  .= '<polygon points="' . $pts .
					'" fill="#ffffff" stroke="#ffffff" stroke-width="13" stroke-linejoin="round"/><path d="M' . ( $v[1][0] * $scale ) .
					' ' . ( $v[1][1] * $scale ) . 'L' . ( $v[2][0] * $scale ) . ' ' . ( $v[2][1] * $scale ) .
					'" stroke="#aaa8a0" stroke-width="12" stroke-linecap="round"/>';
				$s  .= self::text( ( $v[0][0] * 2 + $v[1][0] + $v[2][0] ) / 4 * $scale,
					( $v[0][1] * 2 + $v[1][1] + $v[2][1] ) / 4 * $scale + 5, 'Z' . ( $i + 1 ), 14, 'middle' );
				continue;
			}
			if ( in_array( $z['type'], array( 'table', 'tv' ), true ) ) {
				$table                = $z['type'] === 'table';
				$free                 = $z['type'] === 'tv' && ! isset( $z['wall'] );
				/* rc93 */$horizontal = $free || in_array( $z['wall'] ?? '', array( 'top', 'bottom' ), true );
				$zw                   = $table ? $z['w'] : ( $horizontal ? $z['w'] : $z['d'] );
				$zd                   = $table ? $z['d'] : ( $horizontal ? $z['d'] : $z['w'] );
				if ( $table ) {
					[$x, $y] = self::point( $z, 0, 0 );
					$rot     = $z['rot'];
				} elseif ( $free ) {
					[$x, $y] = self::tv_points( $z )[0];
					$rot = $z['rot'];
				} else {
					$x               = $horizontal ? $z['offset'] : ( $z['wall'] === 'left' ? 0 : $w - $z['d'] );
					$y   = $horizontal ? ( $z['wall'] === 'bottom' ? $h - $z['d'] : 0 ) : $z['offset'];
					$rot = 0;
				}
				$shape = $table && $z['shape'] !== 'rect' ? '<ellipse cx="' . ( $zw / 2 ) . '" cy="' . ( $zd / 2 ) . '" rx="' .
					( $zw / 2 ) . '" ry="' . ( $zd / 2 ) . '"/>' : '<rect width="' . $zw . '" height="' . $zd . '" rx="' . ( $table ?
					4 : 2 ) . '"/>';
				$id    = 'preview-zone-' . (int) $i;
				$s    .= '<g transform="translate(' . ( $x * $scale ) . ' ' . ( $y * $scale ) . ') rotate(' . $rot . ') scale(' .
					$scale . ')"><defs><clipPath id="' . $id . '">' . $shape .
					'</clipPath></defs><g fill="url(#furnic-wood)" stroke="#988568" stroke-width="1.3">' . $shape .
					'</g><g clip-path="url(#' . $id . ')">' . FurniC_Plan_Symbols::svg( FurniC_Plan_Symbols::zones( $z ) ) . '</g>' . (
					$free ? '' : self::text( $zw / 2, min( $zd - 3, 17 ), self::say( $t, $table ? 'png_table_mark' : 'png_tv_mark',
					array( 'n' => $i + 1 ) ), min( 14, $zd * .45 ), 'middle' ) ) . '</g>';
				/* marque horizontale */if ( $free ) {
					$s .= self::text( $z['cx'] * $scale, $z['cy'] * $scale + min( 14, $zd * .45 ) * $scale * .35, self::say( $t,
						'png_tv_mark', array( 'n' => $i + 1 ) ), min( 14, $zd * .45 ) * $scale, 'middle' );
				}
				continue;
			}
			if ( $z['type'] === 'door' ) {
				$x  = $z['offset'];
				$y  = 0;
				$zw = $z['w'];
				$zd = $z['clearance'];
				if ( $z['wall'] === 'bottom' ) {
					$y = $h - $zd;
				}
				if ( in_array( $z['wall'], array( 'left', 'right' ), true ) ) {
					$x  = $z['wall'] === 'left' ? 0 : $w - $z['clearance'];
					$y  = $z['offset'];
					$zw = $z['clearance'];
					$zd = $z['w'];
				}
			} else {
				$x      = $z['x'];
				$y  = $z['y'];
				$zw = $z['w'];
				$zd = $z['d'];
			}
			$s .= '<rect x="' . ( $x * $scale ) . '" y="' . ( $y * $scale ) . '" width="' . ( $zw * $scale ) . '" height="' .
				( $zd * $scale ) . '" fill="url(#furnic-reserved)" stroke="#a75547"/>';
			$s .= self::text( ( $x + $zw / 2 ) * $scale, ( $y + $zd / 2 ) * $scale, 'Z' . ( $i + 1 ), 16, 'middle' );
		}
		foreach ( $plan['pieces'] as $p ) {
			$pts = array( array( 0, 0 ), array( $p['w'], 0 ) );
			if ( $p['shape'] === 'bevel' ) {
				$pts[]     = array( $p['w'], $p['d'] - $p['cut_y'] );
				$pts[] = array( $p['w'] - $p['cut_x'], $p['d'] );
			} else {
				$pts[] = array( $p['w'], $p['d'] );
			}
			$pts[]   = array( 0, $p['d'] );
			$vertices = array();
			$xs       = array();
			$ys       = array();
			foreach ( $pts as $pt ) {
				[$x, $y]    = self::point( $p, $pt[0], $pt[1] );
				$xs[]       = $x;
				$ys[]       = $y;
				$vertices[] = ( $x * $scale ) . ',' . ( $y * $scale );
			}
			$s .= '<polygon points="' . implode( ' ', $vertices ) .
				'" fill="url(#furnic-upholstery)" stroke="#887767" stroke-width="2"/>';
			$s  .= self::furniture( $p, $scale );
			$s  .= self::text( ( min( $xs ) + max( $xs ) ) / 2 * $scale, ( min( $ys ) + max( $ys ) ) / 2 * $scale + 6, $p['id'],
				18, 'middle' );
		}
		$s .= self::text( $rw / 2, $rh + 50, self::say( $t, 'png_width', array( 'w' => self::number( $w ) ) ), 17, 'middle',
			'#302a24', $rtl );
		$s .= '</g>';
		$s .= self::text( $cx, 165, $t['png_modules'], 21, 'start', '#302a24', $rtl );
		$y  = 202;
		self::render_piece_legend( $plan, $p, $s, $cx, $y, $rtl, $t );
		self::render_zone_legend( $plan, $s, $cx, $y, $t, $rtl, $i, $z, $hx, $height, $store );
		if ( FurniC_Planner_Config::credit() ) {
			$s .= self::text( $rtl ? 36 : 1164, $height - 30, $t['png_credit'], 14, 'end', '#8a8178', $rtl );
		}
		return $s . '</svg>';
	}
	/** Quadrillage et graduations du plan (2.1.3 : extrait de render(), même code) */
	private static function render_grid( &$x, $w, &$s, $scale, &$rh, &$y, $h, &$rw ) {
		for ( $x = 50;$x < $w;$x += 50 ) {
			$s .= '<path d="M' . ( $x * $scale ) . ' 0V' . $rh . '" stroke="#e3dbcd" stroke-width=".6"/>';
		}
		for ( $y = 50;$y < $h;$y += 50 ) {
			$s .= '<path d="M0 ' . ( $y * $scale ) . 'H' . $rw . '" stroke="#e3dbcd" stroke-width=".6"/>';
		}
		for ( $x = 0;$x <= $w;$x += 10 ) {
			$px = $x * $scale;
			$s .= '<path d="M' . $px . ' 0v-' . ( $x % 50 === 0 ? 8 : 4 ) . '" stroke="#756b5c"/>';
			if ( $x % 100 === 0 ) {
				$s .= self::text( $px, -15, $x, 15, 'middle' );
			}
		}
		for ( $y = 0;$y <= $h;$y += 10 ) {
			$py = $y * $scale;
			$s .= '<path d="M0 ' . $py . 'h-' . ( $y % 50 === 0 ? 8 : 4 ) . '" stroke="#756b5c"/>';
			if ( $y % 100 === 0 ) {
				$s .= self::text( -12, $py + 5, $y, 15, 'end' );
			}
		}
		// rc92 : graduations et nombres aussi en bas et à droite (groupe à part, sans autre changement de l'image).
		$s .= '<g data-ruler-extra="1">';
		for ( $x = 0;$x <= $w;$x += 10 ) {
			$px = $x * $scale;
			$s .= '<path d="M' . $px . ' ' . $rh . 'v' . ( $x % 50 === 0 ? 8 : 4 ) . '" stroke="#756b5c"/>';
			if ( $x % 100 === 0 ) {
				$s .= self::text( $px, $rh + 24, $x, 15, 'middle' );
			}
		}
		for ( $y = 0;$y <= $h;$y += 10 ) {
			$py = $y * $scale;
			$s .= '<path d="M' . $rw . ' ' . $py . 'h' . ( $y % 50 === 0 ? 8 : 4 ) . '" stroke="#756b5c"/>';
			if ( $y % 100 === 0 ) {
				$s .= self::text( $rw + 12, $py + 5, $y, 15, 'start' );
			}
		}
	}
	/** Légende des pièces (colonne de droite de l'image) (2.1.3 : extrait de render(), même code) */
	private static function render_piece_legend( &$plan, &$p, &$s, &$cx, &$y, &$rtl, &$t ) {
		foreach ( $plan['pieces'] as $p ) {
			$s .= self::text( $cx, $y, '#' . $p['id'] . ' ' . mb_substr( $p['label'], 0, 35 ), 18, 'start', '#302a24', $rtl );
			$s .= self::text(
				$cx,
				$y + 22,
				self::say(
					$t,
					'png_piece_size',
					array(
						'w'   => self::number( $p['w'] ),
						'd'   => self::number( $p['d'] ),
						'rot' => $p['rot'],
					)
				),
				16,
				'start',
				'#625b54',
				$rtl
			);
			$y += 58;
		}
	}
	/** Légende des zones (colonne de droite de l'image) et pied de l'image (2.1.3 : extrait de render(), même code) */
	private static function render_zone_legend( &$plan, &$s, &$cx, &$y, &$t, &$rtl, &$i, &$z, &$hx, &$height, &$store ) {
		if ( ! empty( $plan['zones'] ) ) {
			$s .= self::text( $cx, $y + 8, $t['png_zones'], 21, 'start', '#302a24', $rtl );
			$y += 40;
			foreach ( $plan['zones'] as $i => $z ) {
				$s     .= self::text( $cx, $y, 'Z' . ( $i + 1 ) . ' ' . mb_substr( self::zone_label( $t, $z ), 0, 32 ), 18, 'start',
					'#302a24', $rtl );
				$s .= self::text(
						$cx,
						$y + 22,
						$z['type'] === 'partition' ? self::say(
							$t,
							'png_partition_size',
							array(
								'length'    => self::number( $z['length'] ),
								'angle'     => self::number( $z['angle'] ),
								'thickness' => self::number( $z['thickness'] ),
							)
						) : ( $z['type'] === 'cut' ? self::say(
							$t,
							'png_cut_size',
							array(
								'a'     => self::number( $z['a'] ),
								'b'     => self::number( $z['b'] ),
								'angle' => self::number( self::cut_angle( $z['a'], $z['b'] ) ),
							)
						) : self::say(
							$t,
							'png_zone_size',
							array(
								'w' => self::number( $z['w'] ),
								'd' => self::number( $z['type'] === 'door' ? $z['clearance'] : $z['d'] ),
							)
						) ),
						16,
						'start',
						'#625b54',
						$rtl
					);
				$y += 52;
			}
		}
		$s .= self::text( $hx, $height - 30, self::say( $t, 'png_footer', array( 'store' => $store ) ), 16, 'start',
			'#625b54', $rtl );
	}
}
