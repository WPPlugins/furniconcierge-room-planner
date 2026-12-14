<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Decorative vector primitives only. Never used for collisions, measurements or prices. */
final class FurniC_Plan_Symbols {
	static function rect( &$out, $x, $y, $w, $h, $fill, $rx = 4 ) {
		if ( $w > 0 && $h > 0 ) {
			$out[] = array(
				'tag'   => 'rect',
				'attrs' => array(
					'x'            => $x,
					'y'            => $y,
					'width'        => $w,
					'height'       => $h,
					'rx'           => $rx,
					'fill'         => $fill,
					'stroke'       => '#aa9b86',
					'stroke-width' => .7,
				),
			);
		}
	}
	static function line( &$out, $x1, $y1, $x2, $y2, $color = '#f8f4eb' ) {
		$out[] = array(
			'tag'   => 'line',
			'attrs' => array(
				'x1'           => $x1,
				'y1'           => $y1,
				'x2'           => $x2,
				'y2'           => $y2,
				'stroke'       => $color,
				'stroke-width' => .8,
			),
		);
	}
	/** Décor d'une pièce posée $p (type, w, d, ports, join) dans son repère non pivoté : dossier, accoudoirs, coussins,
	   coussins décoratifs d'un grand canapé, repère de la face avant ; console en bois.
	   Retourne une liste d'éléments SVG (tag, attrs) ; vide pour une pièce de moins de 20 cm ou d'un autre type. */
	static function furniture( $p ) {
		$w   = $p['w'];
		$d   = $p['d'];
		$out = array();
		if ( $w < 20 || $d < 20 ) {
			return $out;
		}
		if ( $p['type'] === 'coffee' ) {
			self::rect( $out, 3, 3, $w - 6, $d - 6, 'url(#furnic-wood)', 3 );
			self::line( $out, $w * .22, 5, $w * .22, $d - 5, '#c2ac88' );
			return $out;
		}
		if ( ! in_array( $p['type'], array( 'seat', 'middle', 'end', 'corner', 'dormeuse' ), true ) ) {
			return $out;
		}
		$back  = min( 16, $d * .2 );
		$arm   = min( 12, $w * .12 );
		$ports = $p['ports'] ?? '';
		$left  = $p['type'] === 'seat' ? $arm : ( $p['type'] === 'corner' ? $back : ( in_array( $p['type'], array( 'end',
			'dormeuse' ), true ) && $ports === 'R' ? $arm : 0 ) );
		$right = $p['type'] === 'seat' ? $arm : ( in_array( $p['type'], array( 'end', 'dormeuse' ), true ) && $ports === 'L' ?
			$arm : 0 );
		$count = $p['type'] === 'seat' ? min( 8, max( 1, ( $p['seats'] ?? 0 ) ?: round( $w / 65 ) ) ) : (
			$p['type'] === 'dormeuse' ? 1 : max( 1, min( 3, round( $w / 80 ) ) ) );
		self::rect( $out, 2, 2, $w - 4, $d - 4, 'url(#furnic-upholstery)', 5 );
		self::rect( $out, 3, 3, $w - 6, $back, 'url(#furnic-bolster)', 4 );
		self::line( $out, 8, 6, $w - 8, 6 );
		/* 1.9.0-rc6 : accoudoir d'une dormeuse limité à la profondeur de raccord (pièce voisine) ; même règle que
		   assets/planner/geometry.js */
		$armEnd = $p['type'] === 'dormeuse' && (float) ( $p['join'] ?? 0 ) > 0 ? min( $d, (float) $p['join'] ) : $d;
		/* 1.9.0-rc7 : trait d'accoudoir seulement s'il a une longueur ; méridienne ouverte : coussin du bas sur toute la
		   largeur, séparation au raccord */
		$open = $p['type'] === 'dormeuse' && $armEnd < $d - 20;
		if ( $left ) {
			self::rect( $out, 3, $back + 3, $left, $armEnd - $back - 6, 'url(#furnic-bolster)', 4 );
			if ( $armEnd - 7 > $back + 7 ) {
				self::line( $out, 6, $back + 7, 6, $armEnd - 7 );
			}
		}
		if ( $right ) {
			self::rect( $out, $w - $right - 3, $back + 3, $right, $armEnd - $back - 6, 'url(#furnic-bolster)', 4 );
			if ( $armEnd - 7 > $back + 7 ) {
				self::line( $out, $w - 6, $back + 7, $w - 6, $armEnd - 7 );
			}
		}
		$usable = $w - $left - $right - 14;
		$seat   = ( $usable - ( $count - 1 ) * 3 ) / $count;
		$depth  = $open ? $armEnd - $back - 9 : $d - $back - 13;
		for ( $i = 0;$i < $count;$i++ ) {
			$x = $left + 7 + $i * ( $seat + 3 );
			$y = $back + 7;
			self::rect( $out, $x + 1, $y + 1, $seat, $depth, '#c7baa5', 5 );
			self::rect( $out, $x, $y, $seat, $depth - 1, 'url(#furnic-cushion)', 5 );
			if ( $seat > 14 && $depth > 12 ) {
				self::line( $out, $x + 4, $y + 4, $x + $seat - 4, $y + 4 );
			}
		}
		if ( $open ) {
			$y = $armEnd - 1;
			$h = $d - $armEnd - 5;
			self::rect( $out, 8, $y + 1, $w - 14, $h, '#c7baa5', 5 );
			self::rect( $out, 7, $y, $w - 14, $h - 1, 'url(#furnic-cushion)', 5 );
		}
		if ( $p['type'] === 'corner' ) {
			self::line( $out, $left + 8, $back + 8, $w - 8, $d - 8, '#c3b6a3' );
		}
		if ( $p['type'] === 'dormeuse' && $d > 120 && ! $open ) {
			self::line( $out, $left + 9, $back + min( 65, $depth * .48 ), $w - $right - 9, $back + min( 65, $depth * .48 ),
				'#c7baa8' );
		}
		if ( $p['type'] === 'seat' && $w >= 150 && $d >= 65 ) {
			$size = min( 27, $depth * .45 );
			$y    = $back + 10;
			foreach ( array( array( $left + 10, -12 ), array( $w - $right - $size - 10, 12 ) ) as [$x, $angle] ) {
				$out[] = array(
							'tag'   => 'rect',
							'attrs' => array(
								'x'            => $x,
								'y'            => $y,
								'width'        => $size,
								'height'       => $size,
								'rx'           => 3,
								'fill'         => 'url(#furnic-pillow)',
								'stroke'       => '#b8aa96',
								'stroke-width' => .7,
								'transform'    => 'rotate(' . $angle . ' ' . ( $x + $size / 2 ) . ' ' . ( $y + $size / 2 ) . ')',
							),
						);
			}
		}
		$out[] = array(
			'tag'   => 'path',
			'attrs' => array(
				'd'            => 'M' . ( $w / 2 - 4 ) . ' ' . ( $d - 8 ) . ' L' . ( $w / 2 ) . ' ' . ( $d - 4 ) . ' L' .
					( $w / 2 + 4 ) . ' ' . ( $d - 8 ),
				'fill'         => 'none',
				'stroke'       => '#31574b',
				'stroke-width' => 1.3,
				'data-front'   => 'true',
			),
		);
		return $out;
	}
	/** Décor d'une zone dans son repère : meuble TV (bois, écran ; dessin pivoté contre un mur gauche ou droit)
	   ou table basse (rectangle ou ellipse, veinage, objets posés si elle est assez grande).
	   Retourne une liste d'éléments SVG (tag, attrs) ; vide pour les autres types de zone. */
	static function zones( $z ) {
		$out        = array();
		$tv         = $z['type'] === 'tv';
		$horizontal = $tv && ( ! isset( $z['wall'] ) || in_array( $z['wall'], array( 'top', 'bottom' ), true ) );
		/* rc93 : meuble TV libre dessiné dans son repère */$w = $tv ? ( $horizontal ? $z['w'] : $z['d'] ) : $z['w'];
		$d    = $tv ? ( $horizontal ? $z['d'] : $z['w'] ) : $z['d'];
		$rect = static function ( $x, $y, $w, $h, $fill, $rx = 2 ) use ( &$out ) {
			if ( $w > 0 && $h > 0 ) {
				$out[] = array(
					'tag'   => 'rect',
					'attrs' => array(
						'x'            => $x,
						'y'            => $y,
						'width'        => $w,
						'height'       => $h,
						'rx'           => $rx,
						'fill'         => $fill,
						'stroke'       => '#9b886b',
						'stroke-width' => .65,
					),
				);
			}
		};
		$line = static function ( $x1, $y1, $x2, $y2, $color = '#bca782' ) use ( &$out ) {
			$out[] = array(
				'tag'   => 'line',
				'attrs' => array(
					'x1'           => $x1,
					'y1'           => $y1,
					'x2'           => $x2,
					'y2'           => $y2,
					'stroke'       => $color,
					'stroke-width' => .55,
				),
			);
		};
		if ( $tv ) {
			$rect( 1, 1, $w - 2, $d - 2, 'url(#furnic-wood)', 2 );for ( $i = 1;$i < 4;$i++ ) {
				if ( $horizontal ) {
					$line( $w * $i / 4, 3, $w * $i / 4, $d - 3 );
				} else {
					$line( 3, $d * $i / 4, $w - 3, $d * $i / 4 );
				}
			}
			$t = min( 10, ( $horizontal ? $d : $w ) * .22 );
			if ( $horizontal ) {
				$rect( $w * .1, $d / 2 - $t / 2, $w * .8, $t, '#303832', 1 );
				$line( $w * .15, $d / 2 - $t / 2 + 1, $w * .85, $d / 2 - $t / 2 + 1, '#647169' );
			} else {
				$rect( $w / 2 - $t / 2, $d * .1, $t, $d * .8, '#303832', 1 );
				$line( $w / 2 - $t / 2 + 1, $d * .15, $w / 2 - $t / 2 + 1, $d * .85, '#647169' );
			}
			return $out;
		}
		if ( $z['type'] !== 'table' ) {
			return $out;
		}
		if ( $z['shape'] === 'rect' ) {
			$rect( 2, 2, $w - 4, $d - 4, 'url(#furnic-wood)', 4 );
		} else {
			$out[] = array(
				'tag'   => 'ellipse',
				'attrs' => array(
					'cx'           => $w / 2,
					'cy'           => $d / 2,
					'rx'           => max( 1, $w / 2 - 2 ),
					'ry'           => max( 1, $d / 2 - 2 ),
					'fill'         => 'url(#furnic-wood)',
					'stroke'       => '#ad9879',
					'stroke-width' => .8,
				),
			);
		}
		for ( $i = 1;$i < 8;$i++ ) {
			$line( 4, $d * $i / 8, $w - 4, $d * $i / 8, $i % 2 ? '#c5b18f' : '#e9dcc4' );
		}
		if ( $w >= 65 && $d >= 45 ) {
			$rect( $w * .57, $d * .31, $w * .14, $d * .34, '#d8cfbc', 1 );
			$line( $w * .59, $d * .34, $w * .68, $d * .34, '#f9f4e8' );
			$out[] = array(
				'tag'   => 'ellipse',
				'attrs' => array(
					'cx'           => $w * .38,
					'cy'           => $d * .5,
					'rx'           => 8,
					'ry'           => 6,
					'fill'         => '#e8e0ce',
					'stroke'       => '#ac9a7f',
					'stroke-width' => .6,
				),
			);
			foreach ( array( array( -4, 0 ), array( 3, -2 ), array( 0, 3 ), array( 1, -5 ) ) as [$dx, $dy] ) {
				$out[] = array(
					'tag'   => 'ellipse',
					'attrs' => array(
						'cx'           => $w * .38 + $dx,
						'cy'           => $d * .48 + $dy,
						'rx'           => 3.8,
						'ry'           => 2,
						'fill'         => '#8b9875',
						'stroke'       => '#73845d',
						'stroke-width' => .4,
					),
				);
			}
		}
		return $out;
	}
	static function svg( $symbols ) {
		$out = '';
		foreach ( $symbols as $symbol ) {
			$out .= '<' . $symbol['tag'];
			foreach ( $symbol['attrs'] as $k => $v ) {
				$out .= ' ' . $k . '="' . htmlspecialchars( (string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '"';
			}
			$out .= '/>';
		}
		return $out;
	}
	static function defs() {
		return '<linearGradient id="furnic-upholstery" x2="0" y2="1"><stop stop-color="#ded2c0"/><stop offset="1" stop-color="#c9bba5"/></linearGradient><linearGradient id="furnic-bolster" x2="0" y2="1"><stop stop-color="#e4dbc9"/><stop offset="1" stop-color="#c4b49d"/></linearGradient><linearGradient id="furnic-cushion" x2="0" y2="1"><stop stop-color="#f4efe5"/><stop offset=".65" stop-color="#e8dfcf"/><stop offset="1" stop-color="#d7cbb7"/></linearGradient><linearGradient id="furnic-pillow" x2="1" y2="1"><stop stop-color="#faf6ed"/><stop offset="1" stop-color="#d9ceb9"/></linearGradient><linearGradient id="furnic-wood" x2="1" y2="1"><stop stop-color="#dfcfaf"/><stop offset=".5" stop-color="#cdb994"/><stop offset="1" stop-color="#e4d6bb"/></linearGradient>';
	}
}
