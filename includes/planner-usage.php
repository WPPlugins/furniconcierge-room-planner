<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Merchant placement rules for independent sofas; never infer rules for attached modules. */
final class FurniC_Plan_Usage {
	static function point( $p, $x, $y ) {
		switch ( $p['rot'] ) {
			case 90:
			$v = array( $p['d'] - $y, $x );
			break;
			case 180:
			$v = array( $p['w'] - $x, $p['d'] - $y );
			break;
			case 270:
			$v = array( $y, $p['w'] - $x );
			break;
			default:
			$v = array( $x, $y );
		}
		return array( $p['x'] + $v[0], $p['y'] + $v[1] );
	}
	static function front( $p ) {
		$a = self::point( $p, 0, $p['d'] );
		$b = self::point( $p, $p['w'], $p['d'] );
		$t = array( ( $b[0] - $a[0] ) / $p['w'], ( $b[1] - $a[1] ) / $p['w'] );
		return array(
			'a' => $a,
			'b' => $b,
			't' => $t,
			'n' => array( -$t[1], $t[0] ),
		);
	}
	static function dot( $a, $b ) {
		return $a[0] * $b[0] + $a[1] * $b[1];
	}
	static function relative( $v, $f, $axis ) {
		return self::dot( array( $v[0] - $f['a'][0], $v[1] - $f['a'][1] ), $f[ $axis ] );
	}
	static function vertices( $p ) {
		return array( self::point( $p, 0, 0 ), self::point( $p, $p['w'], 0 ), self::point( $p, $p['w'], $p['d'] ),
			self::point( $p, 0, $p['d'] ) );
	}
	static function sofas( $pieces ) {
		return array_values(
			array_filter(
				$pieces,
				function ( $p ) {
					return ( $p['type'] ?? '' ) === 'seat' && ( ( $p['seats'] ?? 0 ) >= 2 || ! empty( $p['usage_sofa'] ) );
				}
			)
		);
	}
	static function junction( $a, $b ) {
		$f  = self::front( $a );
		$g  = self::front( $b );
		$ts = array();
		$ns = array();
		foreach ( self::vertices( $b ) as $v ) {
			$ts[] = self::relative( $v, $f, 't' );
			$ns[] = self::relative( $v, $f, 'n' );
		}
		$left       = max( $ts );
		$right       = min( $ts );
		$toward      = self::dot( $g['n'], $f['t'] );
		$atEnd       = ( $toward > .99 && $left <= .01 && $left >= -30.01 ) || ( $toward < -.99 && $right >= $a['w'] - .01 &&
			$right <= $a['w'] + 30.01 );
		$penetration = -min( $ns );
		return array(
			'valid'       => $atEnd && max( $ns ) > .01 && $penetration >= -.01 && $penetration <= $a['d'] + .01,
			'penetration' => $penetration,
		);
	}
	/** Erreurs bloquantes d'usage d'un plan ($pieces posées, avec x, y, rot) : canapés face à face ou dos trop proche (150 cm),
	   jonction en L qui dépasse de plus de 30 cm, parties raccordées face à face à moins de 150 cm, pièce contre l'angle
	   qui avance devant les assises de l'autre branche. Retourne une liste de messages en français. */
	static function errors( $pieces ) {
		$out   = array();
		$sofas = self::sofas( $pieces );
		for ( $i = 0;$i < count( $sofas );$i++ ) {
			for ( $j = $i + 1;$j < count( $sofas );$j++ ) {
				$p        = $sofas[ $i ];
				$q        = $sofas[ $j ];
				$f        = self::front( $p );
				$g        = self::front( $q );
				$relation = self::dot( $f['n'], $g['n'] );
				if ( $relation < -.99 ) {
					$range = array( self::relative( $g['a'], $f, 't' ), self::relative( $g['b'], $f, 't' ) );
					$span  = min( $p['w'], max( $range ) ) - max( 0, min( $range ) );
					$gap   = self::relative( $g['a'], $f, 'n' );
					if ( $span > .01 && $gap >= -.01 && $gap < 149.99 ) {
						$out[] = 'Canapés #' . $p['id'] . ' et #' . $q['id'] . ' face à face : ' . number_format( max( 0, $gap ), 1, '.',
							'' ) . ' cm libres ; minimum 150 cm.';
					}
				}
				// Same orientation: use b's actual rear boundary, never its front or centre.
				if ( $relation > .99 ) {
					foreach ( array( array( $p, $q ), array( $q, $p ) ) as $pair ) {
						[$a, $b]    = $pair;
						$h  = self::front( $a );
						$ts = array();
						$ns = array();
						foreach ( self::vertices( $b ) as $v ) {
							$ts[] = self::relative( $v, $h, 't' );
							$ns[] = self::relative( $v, $h, 'n' );
						}
						$span = min( $a['w'], max( $ts ) ) - max( 0, min( $ts ) );
						$gap   = min( $ns );
						if ( $span > .01 && $gap >= -.01 && max( $ns ) > .01 && $gap < 149.99 ) {
							$out[] = 'Accès aux assises de #' . $a['id'] . ' : dos du canapé #' . $b['id'] . ' à ' . number_format( max( 0,
								$gap ), 1, '.', '' ) . ' cm ; minimum 150 cm.';
						}
					}
				}
				if ( abs( $relation ) < .01 ) {
					foreach ( array( array( $p, $q ), array( $q, $p ) ) as $pair ) {
						[$a, $b]    = $pair;
						$corner = self::junction( $a, $b );
						if ( $corner['valid'] && $corner['penetration'] > 30.01 ) {
							$out[] = 'Jonction en L : canapé #' . $b['id'] . ' dépasse devant l’extrémité de #' . $a['id'] . ' de ' .
								number_format( $corner['penetration'], 1, '.', '' ) . ' cm ; maximum 30 cm.';
						}
					}
				}
			}
		}
		/* 1.9.0-rc4 (règle du propriétaire, 2026-11-18) : deux parties qui se font face — pièces raccordées (branches
		d'un U, méridienne comprise) ou canapé séparé face à une pièce raccordée — laissent au moins 150 cm libres.
		Les angles ne comptent pas ; deux canapés séparés relèvent de la règle « face à face » ci-dessus. Même règle
		que assets/planner/geometry.js (usageErrors). */
		$parts  = array_values(
			array_filter(
				$pieces,
				function ( $p ) {
					return ( $p['type'] ?? '' ) !== 'corner' && ( (string) ( $p['ports'] ?? '' ) !== '' || ( ( $p['type'] ??
						'' ) === 'seat' && ( ( $p['seats'] ?? 0 ) >= 2 || ! empty( $p['usage_sofa'] ) ) ) );
				}
			)
		);
		$isSofa = function ( $p ) {
			return ( $p['type'] ?? '' ) === 'seat' && ( ( $p['seats'] ?? 0 ) >= 2 || ! empty( $p['usage_sofa'] ) );
		};
		$said   = array();/* un message par paire */
		foreach ( $parts as $a ) {
			foreach ( $parts as $b ) {
				$pair = min( $a['id'], $b['id'] ) . ':' . max( $a['id'], $b['id'] );
				if ( $a === $b || ( $isSofa( $a ) && $isSofa( $b ) ) || isset( $said[ $pair ] ) ) {
					continue;
				}
				$f = self::front( $a );
				$g  = self::front( $b );
				if ( self::dot( $f['n'], $g['n'] ) > -.99 ) {
					continue;
				}
				$ts = array();
				$ns = array();
				foreach ( self::vertices( $b ) as $v ) {
					$ts[]     = self::relative( $v, $f, 't' );
					$ns[] = self::relative( $v, $f, 'n' );
				}
				$span = min( $a['w'], max( $ts ) ) - max( 0, min( $ts ) );
				$gap   = min( $ns );
				if ( $span > .01 && $gap >= -.01 && $gap < 149.99 ) {
					$said[ $pair ] = true;
					$out[]         = 'Parties face à face #' . $a['id'] . ' et #' . $b['id'] . ' : ' . number_format( round( max( 0,
						$gap ), 1 ), 1, '.', '' ) . ' cm libres ; minimum 150 cm.';
				}
			}
		}
		/* 1.10.1-rc1 (décision du propriétaire, 2026-11-20 « Méridienne pas contre l'angle ») : une pièce raccordée
		directement contre un angle et plus profonde que lui (ex. méridienne) avance devant les assises de l'autre branche :
		refusée si elle se trouve devant les assises d'une partie raccordée posée en travers. Les pièces séparées de
		l'angle (rallonge entre les deux…) ne sont pas concernées. Angles et pause café sans assises à protéger. Même
		règle que assets/planner/geometry.js (usageErrors). */
		$joined = function ( $p ) {
			return ( $p['type'] ?? '' ) !== 'corner' && (string) ( $p['ports'] ?? '' ) !== '' && (string) ( $p['ports'] ??
				'' ) !== 'none';
		};
		$box    = function ( $p ) {
			$xs = array();
			$ys = array();
			foreach ( self::vertices( $p ) as $v ) {
				$xs[]     = $v[0];
				$ys[] = $v[1];
			}
			return array( min( $xs ), min( $ys ), max( $xs ), max( $ys ) );
		};
		/* seulement l'angle de la branche protégée (angle en partie derrière le front de a) ;
		dépassement d'au moins 1 cm (arrondis ignorés) */
		$deeper = function ( $b, $f ) use ( $pieces, $box ) {
			$B = $box( $b );
			foreach ( $pieces as $c ) {
				if ( ( $c['type'] ?? '' ) !== 'corner' ) {
					continue;
				}
				$behind = false;
				foreach ( self::vertices( $c ) as $v ) {
					if ( self::relative( $v, $f, 'n' ) < -.01 ) {
						$behind = true;
					}
				}
				if ( ! $behind ) {
					continue;
				}
				$C       = $box( $c );
				$side = ( abs( $B[0] - $C[2] ) < .01 || abs( $B[2] - $C[0] ) < .01 ) && min( $B[3], $C[3] ) - max( $B[1],
						$C[1] ) > .01;
				$top      = ( abs( $B[1] - $C[3] ) < .01 || abs( $B[3] - $C[1] ) < .01 ) && min( $B[2], $C[2] ) - max( $B[0],
					$C[0] ) > .01;
				if ( ( $side && ( $B[3] > $C[3] + 1 || $B[1] < $C[1] - 1 ) ) || ( $top && ( $B[2] > $C[2] + 1 ||
					$B[0] < $C[0] - 1 ) ) ) {
					return $c;
				}
			}
			return null;
		};
		foreach ( $parts as $a ) {
			foreach ( $parts as $b ) {
				if ( $a === $b || ! $joined( $a ) || ! $joined( $b ) || ( $a['type'] ?? '' ) === 'coffee' ) {
					continue;
				}
				$pair = min( $a['id'], $b['id'] ) . ':' . max( $a['id'], $b['id'] );
				if ( isset( $said[ $pair ] ) ) {
					continue;
				}
				$f = self::front( $a );
				if ( abs( self::dot( $f['n'], self::front( $b )['n'] ) ) > .01 ) {
					continue;
				}
				$ts = array();
				$ns = array();
				foreach ( self::vertices( $b ) as $v ) {
					$ts[]     = self::relative( $v, $f, 't' );
					$ns[] = self::relative( $v, $f, 'n' );
				}
				$span = min( $a['w'], max( $ts ) ) - max( 0, min( $ts ) );
				$gap   = min( $ns );
				if ( ! ( $span > .01 && $gap >= -.01 && max( $ns ) > .01 && $gap < 149.99 ) ) {
					continue;
				}
				$c = $deeper( $b, $f );
				if ( ! $c ) {
					continue;
				}
				$said[ $pair ] = true;
				$out[]         = 'Partie #' . $b['id'] . ' raccordée contre l’angle #' . $c['id'] . ' : elle avance à ' .
					number_format( round( max( 0, $gap ), 1 ), 1, '.', '' ) . ' cm devant les assises de #' . $a['id'] .
					' ; séparez-la de l’angle.';
			}
		}
		return $out;
	}
	static function warnings( $pieces ) {
		$out   = array();
		$sofas = self::sofas( $pieces );for ( $i = 0;$i < count( $sofas );$i++ ) {
			for ( $j = $i + 1;$j < count( $sofas );$j++ ) {
				$p = $sofas[ $i ];
				$q = $sofas[ $j ];
				if ( abs( self::dot( self::front( $p )['n'], self::front( $q )['n'] ) ) > .01 || self::junction( $p,
					$q )['valid'] || self::junction( $q, $p )['valid'] ) {
					continue;
				}
				foreach ( array( array( $p, $q ), array( $q, $p ) ) as $pair ) {
					[$a, $b] = $pair;
					$f       = self::front( $a );
					$ts      = array();
					$ns      = array();
					foreach ( self::vertices( $b ) as $v ) {
						$ts[] = self::relative( $v, $f, 't' );
						$ns[] = self::relative( $v, $f, 'n' );
					}
					if ( min( $ts ) >= $a['w'] - .01 || max( $ts ) <= .01 || min( $ns ) >= 149.99 || max( $ns ) <= .01 ) {
						continue;
					}
					$gap  = max( 0, min( $ns ) );
					$out[] = 'Vérifiez l’emplacement du canapé #' . $b['id'] . ' : il est à ' . number_format( $gap, 1, '.', '' ) .
						' cm devant les assises de #' . $a['id'] . ' et peut gêner leur accès. Avertissement non bloquant.';
				}
			}
		}
		return $out;
	}
}
