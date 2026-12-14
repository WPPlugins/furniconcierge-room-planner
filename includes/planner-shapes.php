<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 1.10.0-rc1 (lot 5, « Réalise » du 2026-11-19) : formes sur mesure du simulateur 2D, par produit.
 * - Formes : L, U, droit avec méridienne. Chaque mesure est « fixe » ou « au choix du client » (minimum, maximum, pas).
 * - Dans le plan, une forme est faite de segments raccordés (références « ~K:rôle », jamais proposés seuls) : le
 * moteur existant les déplace et les tourne ensemble, et planner_check contrôle raccords, collisions et pièce comme
 * pour toute pièce. Les mesures de la forme sont recalculées ici à partir des segments et contrôlées contre le
 * réglage du produit.
 * - Aucun prix : la faisabilité et le prix restent confirmés par le marchand (lot 6 « calcul du prix » à venir).
 * Réglage stocké dans la méta des modèles (FurniC_Planner_Presets::META, clé « shapes ») ; produit sans réglage
 * = réponse inchangée.
 */
final class FurniC_Planner_Shapes {
	const KINDS       = array( 'L', 'U', 'S' );
	const LIMIT_MIN   = 1;
	const LIMIT_MAX   = 600;
	const STEP_MAX    = 100;
	const SEGMENT_MAX = 500;/* même limite que planner_check pour une pièce */
	const SEGMENT_MIN = 20;/* segment dessinable (dossier, assise) */
	const PASSAGE_MIN = 150;/* règle d'usage du U : 150 cm libres entre les deux retours */

	/** Mesures de chaque forme, dans l'ordre d'affichage. */
	static function dims( $kind ) {
		return array(
			'L' => array( 'a', 'b', 'p' ),
			'U' => array( 'a', 'b', 'c', 'p' ),
			'S' => array( 'a', 'p', 'w', 'l' ),
		)[ $kind ] ?? array();
	}
	/** Rôles des segments : [rôle, type, raccords]. Chaque segment est un vrai élément de
		canapé — côté A en bout (accoudoir côté libre), retours en bout tournés dossier vers l'extérieur, méridienne
		d'un seul tenant ; « m » = sens retourné. */
	static function roles( $kind ) {
		return array(
			'L' => array( array( 'corner', 'corner', 'RB' ), array( 'a', 'end', 'L' ), array( 'am', 'end', 'R' ), array( 'b',
				'end', 'R' ), array( 'bm', 'end', 'L' ) ),
			'U' => array( array( 'cl', 'corner', 'RB' ), array( 'a', 'middle', 'LR' ), array( 'cr', 'corner', 'RB' ), array( 'b',
				'end', 'R' ), array( 'c', 'end', 'L' ) ),
			'S' => array( array( 'a', 'end', 'R' ), array( 'am', 'end', 'L' ), array( 'ch', 'dormeuse', 'L' ), array( 'chm',
				'dormeuse', 'R' ) ),
		)[ $kind ] ?? array();
	}
	/** Jeux de segments d'une forme posée : sens d'origine, puis sens retourné (le U est symétrique). */
	static function sets( $kind ) {
		return array(
			'L' => array( array( 'corner', 'a', 'b' ), array( 'corner', 'am', 'bm' ) ),
			'U' => array( array( 'cl', 'a', 'cr', 'b', 'c' ) ),
			'S' => array( array( 'a', 'ch' ), array( 'am', 'chm' ) ),
		)[ $kind ] ?? array();
	}
	static function defaults( $kind ) {
		$c = function ( $v, $a, $b, $s = 5 ) {
			return array(
				'mode'  => 'choice',
				'value' => $v,
				'min'   => $a,
				'max'   => $b,
				'step'  => $s,
			);
		};
		$f = function ( $v ) {
			return array(
				'mode'  => 'fixed',
				'value' => $v,
				'min'   => $v,
				'max'   => $v,
				'step'  => 1,
			);
		};
		return array(
			'L' => array(
				'a' => $c( 300, 200, 400 ),
				'b' => $c( 200, 150, 300 ),
				'p' => $f( 95 ),
			),
			'U' => array(
				'a' => $c( 400, 350, 550 ),
				'b' => $c( 220, 150, 300 ),
				'c' => $c( 220, 150, 300 ),
				'p' => $f( 95 ),
			),
			'S' => array(
				'a' => $c( 280, 200, 400 ),
				'p' => $f( 95 ),
				'w' => $f( 90 ),
				'l' => $c( 170, 140, 200 ),
			),
		)[ $kind ] ?? array();
	}
	static function kind_name( $k ) {
		$l = array(
			'L' => __( 'Custom L-shape', 'furniconcierge-room-planner' ),
			'U' => __( 'Custom U-shape', 'furniconcierge-room-planner' ),
			'S' => __( 'Custom straight sofa with chaise longue', 'furniconcierge-room-planner' ),
		);
		return $l[ $k ] ?? $k;
	}
	static function dim_name( $k, $d ) {
		if ( $k === 'S' ) {
			$l = array(
				'a' => __( 'Total length', 'furniconcierge-room-planner' ),
				'p' => __( 'Seat depth', 'furniconcierge-room-planner' ),
				'w' => __( 'Chaise longue width', 'furniconcierge-room-planner' ),
				'l' => __( 'Chaise longue length', 'furniconcierge-room-planner' ),
			);
			return $l[ $d ] ?? $d;
		}
		$l = array(
			'a' => __( 'Side A (front)', 'furniconcierge-room-planner' ),
			'b' => $k === 'U' ? __( 'Side B (left return)', 'furniconcierge-room-planner' ) : __( 'Side B (return)',
				'furniconcierge-room-planner' ),
			'c' => __( 'Side C (right return)', 'furniconcierge-room-planner' ),
			'p' => __( 'Seat depth', 'furniconcierge-room-planner' ),
		);
		return $l[ $d ] ?? $d;
	}
	/** Noms français fixes (résumé du plan, messages du contrôle) : même langue que le reste du résumé enregistré. */
	static function kind_fr( $k ) {
		return array(
			'L' => 'Forme L sur mesure',
			'U' => 'Forme U sur mesure',
			'S' => 'Droit avec méridienne sur mesure',
		)[ $k ] ?? $k;
	}
	static function dim_fr( $k, $d ) {
		if ( $k === 'S' ) {
			return array(
				'a' => 'longueur totale',
				'p' => 'profondeur d’assise',
				'w' => 'largeur de la méridienne',
				'l' => 'longueur de la méridienne',
			)[ $d ] ?? $d;
		}
		return array(
			'a' => 'côté A',
			'b' => 'côté B',
			'c' => 'côté C',
			'p' => 'profondeur d’assise',
		)[ $d ] ?? $d;
	}

	/* ---------- réglage enregistré ---------- */
	/** Réglage nettoyé : [kind => [dim => [mode,value,min,max,step]]], formes activées et valables seulement. */
	static function clean( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( self::KINDS as $k ) {
			if ( ! is_array( $raw[ $k ] ?? null ) ) {
				continue;
			}
			$dims = array();
			$ok    = true;
			foreach ( self::dims( $k ) as $d ) {
				$c = self::clean_dim( $raw[ $k ][ $d ] ?? null );
				if ( ! $c ) {
					$ok = false;
					break;
				}
				$dims[ $d ] = $c;
			}
			if ( $ok && ! self::structure_errors( $k, $dims ) ) {
				$out[ $k ] = $dims;
			}
		}
		return $out;
	}
	static function clean_dim( $r ) {
		if ( ! is_array( $r ) ) {
			return null;
		}
		$mode = ( $r['mode'] ?? '' ) === 'choice' ? 'choice' : 'fixed';
		foreach ( array( 'value', 'min', 'max', 'step' ) as $f ) {
			if ( ! is_int( $r[ $f ] ?? null ) ) {
				return null;
			}
		}
		$v = $r['value'];
		if ( $v < self::LIMIT_MIN || $v > self::LIMIT_MAX ) {
			return null;
		}
		if ( $mode === 'fixed' ) {
			return array(
				'mode'  => 'fixed',
				'value' => $v,
				'min'   => $v,
				'max'   => $v,
				'step'  => 1,
			);
		}
		if ( $r['min'] < self::LIMIT_MIN || $r['max'] > self::LIMIT_MAX || $r['min'] > $r['max'] || $r['step'] < 1 ||
			$r['step'] > self::STEP_MAX || ! self::allowed( array( 'mode' => 'choice' ) + $r, $v ) ) {
			return null;
		}
		return array(
			'mode'  => 'choice',
			'value' => $v,
			'min'   => $r['min'],
			'max'   => $r['max'],
			'step'  => $r['step'],
		);
	}
	/** Valeur permise par une mesure : égale à la valeur fixe, ou entre le minimum et le maximum sur un multiple du pas
	   (en partant du minimum). */
	static function allowed( $dim, $v ) {
		if ( ! is_numeric( $v ) || ! is_finite( (float) $v ) ) {
			return false;
		}
		$v = (float) $v;
		/* valeur exacte (centimètres entiers du réglage), pas de tolérance de 0,01 cm */
		if ( ( $dim['mode'] ?? '' ) !== 'choice' ) {
			return abs( $v - (float) $dim['value'] ) < 1e-6;
		}
		if ( $v < $dim['min'] - 1e-6 || $v > $dim['max'] + 1e-6 ) {
			return false;
		}
		$k = ( $v - $dim['min'] ) / $dim['step'];
		return abs( $k - round( $k ) ) * $dim['step'] < 1e-6;
	}
	/** Mesure la plus petite / la plus grande permise (la plus grande sur le pas). */
	static function lo( $dim ) {
		return $dim['mode'] === 'choice' ? $dim['min'] : $dim['value'];
	}
	static function hi( $dim ) {
		return $dim['mode'] === 'choice' ?
			$dim['min'] + (int) floor( ( $dim['max'] - $dim['min'] ) / $dim['step'] ) * $dim['step'] : $dim['value'];
	}
	/** Cohérence des mesures entre elles, pour toutes les valeurs permises (segments de 1 à 500 cm, passage du U). */
	static function structure_errors( $k, $d ) {
		$e  = array();
		$lo = function ( $x ) use ( $d ) {
			return self::lo( $d[ $x ] );
		};
		$hi = function ( $x ) use ( $d ) {
			return self::hi( $d[ $x ] );
		};
		if ( $k === 'L' || $k === 'U' ) {
			foreach ( $k === 'L' ? array( 'a', 'b' ) : array( 'b', 'c' ) as $s ) {
				if ( $lo( $s ) - $hi( 'p' ) < self::SEGMENT_MIN ) {
					$e[] = array( 'shape_short', self::kind_name( $k ) . ' — ' . self::dim_name( $k, $s ) );
				}
				if ( $hi( $s ) - $lo( 'p' ) > self::SEGMENT_MAX ) {
					$e[] = array( 'shape_long', self::kind_name( $k ) . ' — ' . self::dim_name( $k, $s ) );
				}
			}
		}
		if ( $k === 'U' ) {
			if ( $lo( 'a' ) - 2 * $hi( 'p' ) < self::PASSAGE_MIN ) {
				$e[] = array( 'shape_passage', self::kind_name( $k ) );
			}
			if ( $hi( 'a' ) - 2 * $lo( 'p' ) > self::SEGMENT_MAX ) {
				$e[] = array( 'shape_long', self::kind_name( $k ) . ' — ' . self::dim_name( $k, 'a' ) );
			}
		}
		if ( $k === 'S' ) {
			if ( $lo( 'a' ) - $hi( 'w' ) < self::SEGMENT_MIN ) {
				$e[] = array( 'shape_short', self::kind_name( $k ) . ' — ' . self::dim_name( $k, 'a' ) );
			}
			if ( $hi( 'a' ) - $lo( 'w' ) > self::SEGMENT_MAX ) {
				$e[] = array( 'shape_long', self::kind_name( $k ) . ' — ' . self::dim_name( $k, 'a' ) );
			}
			if ( $lo( 'l' ) - $hi( 'p' ) < 0 ) {
				$e[] = array( 'shape_short', self::kind_name( $k ) . ' — ' . self::dim_name( $k, 'l' ) );
			}
			if ( $hi( 'l' ) - $lo( 'p' ) > self::SEGMENT_MAX ) {
				$e[] = array( 'shape_long', self::kind_name( $k ) . ' — ' . self::dim_name( $k, 'l' ) );
			}
			if ( $hi( 'w' ) > self::SEGMENT_MAX || $hi( 'p' ) > self::SEGMENT_MAX ) {
				$e[] = array( 'shape_long', self::kind_name( $k ) );
			}
		}
		if ( ( $k === 'L' || $k === 'U' ) && $hi( 'p' ) > self::SEGMENT_MAX ) {
			$e[] = array( 'shape_long', self::kind_name( $k ) );
		}
		foreach ( $k === 'S' ? array( 'p', 'w' ) : array( 'p' ) as $x ) {
			if ( $lo( $x ) < self::SEGMENT_MIN ) {
				$e[] = array( 'shape_short', self::kind_name( $k ) . ' — ' . self::dim_name( $k, $x ) );
			}
		}
		if ( $k === 'U' && $lo( 'a' ) - 2 * $hi( 'p' ) < self::SEGMENT_MIN ) {
			$e[] = array( 'shape_short', self::kind_name( $k ) . ' — ' . self::dim_name( $k, 'a' ) );
		}
		return $e;
	}

	/* ---------- formulaire d'administration ---------- */
	/** Saisie → [réglage, erreurs]. Une forme décochée est retirée ; une forme cochée invalide bloque tout
	   l'enregistrement. */
	static function parse( $in ) {
		$in     = is_array( $in ) ? $in : array();
		$out    = array();
		$errors = array();
		foreach ( self::KINDS as $k ) {
			$r = is_array( $in[ $k ] ?? null ) ? $in[ $k ] : array();
			if ( empty( $r['on'] ) ) {
				continue;
			}
			$dims = array();
			$bad   = false;
			foreach ( self::dims( $k ) as $d ) {
				$x    = is_array( $r[ $d ] ?? null ) ? $r[ $d ] : array();
				$mode = ( $x['mode'] ?? '' ) === 'choice' ? 'choice' : 'fixed';
				$n    = array();
				foreach ( $mode === 'choice' ? array( 'value', 'min', 'max', 'step' ) : array( 'value' ) as $f ) {
					$t = is_scalar( $x[ $f ] ?? null ) ? trim( (string) $x[ $f ] ) : '';
					if ( ! preg_match( '/^[0-9]{1,3}$/D', $t ) ) {
						$errors[]    = array( 'shape_number', self::kind_name( $k ) . ' — ' . self::dim_name( $k, $d ) );
						$bad = true;
						continue 2;
					}
					$n[ $f ] = (int) $t;
				}
				if ( $mode === 'fixed' ) {
					$n += array(
						'min'  => $n['value'],
						'max'  => $n['value'],
						'step' => 1,
					);
				}
				$c = self::clean_dim( array( 'mode' => $mode ) + $n );
				if ( ! $c ) {
					$errors[] = array( $mode === 'choice' ? 'shape_range' : 'shape_number', self::kind_name( $k ) . ' — ' .
						self::dim_name( $k, $d ) );
					$bad  = true;
					continue;
				}
				$dims[ $d ] = $c;
			}
			if ( $bad ) {
				continue;
			}
			$se = self::structure_errors( $k, $dims );
			if ( $se ) {
				$errors = array_merge( $errors, $se );
				continue;
			}
			$out[ $k ] = $dims;
		}
		return array( $out, $errors );
	}
	static function error_text( $e ) {
		$l = array(
			/* translators: %s: shape number */
			'shape_number'  =>__( 'Custom shape %s: enter whole numbers (cm).',
				'furniconcierge-room-planner' ),
			/* translators: 1: shape number, 2: minimum (cm), 3: maximum (cm), 4: largest allowed step (cm) */
			'shape_range'   =>__(
				'Custom shape %1$s: the value must be between the minimum and the maximum (%2$d to %3$d cm), on a multiple of the step from the minimum; step from 1 to %4$d cm.',
				'furniconcierge-room-planner' ),
			/* translators: %s: shape number */
			'shape_short'   =>__(
				'Custom shape %s: too short for the seat depth (the smallest value must exceed the largest depth).',
				'furniconcierge-room-planner' ),
			/* translators: %s: shape number */
			'shape_long'    =>__( 'Custom shape %s: a segment would exceed 500 cm.',
				'furniconcierge-room-planner' ),
			/* translators: %s: shape number */
			'shape_passage' =>__(
				'Custom shape %s: side A must leave at least 150 cm between the two returns (side A minus twice the largest depth).',
				'furniconcierge-room-planner' ),
		);
		if ( ! isset( $l[ $e[0] ] ) ) {
			return null;
		}
		return $e[0] === 'shape_range' ? sprintf( $l[ $e[0] ], (string) $e[1], self::LIMIT_MIN, self::LIMIT_MAX,
			self::STEP_MAX ) : sprintf( $l[ $e[0] ], (string) $e[1] );
	}
	/** Rubrique « Formes sur mesure » (dans le formulaire des modèles) ; $in : saisie renvoyée après une erreur. */
	static function render_admin( $saved, $in ) {
		echo '<h3 class="furnic-pieces-subtitle">' . esc_html__( 'Custom shapes', 'furniconcierge-room-planner' ) . ' <span class="furnic-docs-guide">' . wp_kses( FurniC_Docs::link( 'room-planner/formes-sur-mesure' ), FurniC_Docs::allowed_html() ) . '</span></h3>';
		echo '<p class="furnic-pieces-help">' . esc_html__(
			'The customer chooses a shape and enters the measurements left free; the plan is drawn as one block. No price is calculated: feasibility and the custom price stay confirmed by you.',
			'furniconcierge-room-planner' ) . '</p>';
		echo '<div class="furnic-shapes">';
		foreach ( self::KINDS as $k ) {
			$src  = $in !== null ? ( is_array( $in[ $k ] ?? null ) ? $in[ $k ] : array() ) : null;
			$on   = $src !== null ? ! empty( $src['on'] ) : isset( $saved[ $k ] );
			$base = $saved[ $k ] ?? self::defaults( $k );
			echo '<fieldset class="furnic-shape" data-shape="' . esc_attr( $k ) .
				'"><legend><label><input type="checkbox" name="presets[shapes][' . esc_attr( $k ) . '][on]" value="1"' . ( $on ?
				' checked' : '' ) . '> <strong>' . esc_html( self::kind_name( $k ) ) . '</strong></label></legend>';
			echo '<table class="widefat striped furnic-shape-dims"><thead><tr><th>' . esc_html__( 'Measurement',
				'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Setting', 'furniconcierge-room-planner' ) .
				'</th><th>' . esc_html__( 'Value / suggested (cm)', 'furniconcierge-room-planner' ) . '</th><th>' .
				esc_html__( 'Minimum', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Maximum',
				'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Step', 'furniconcierge-room-planner' ) .
				'</th></tr></thead><tbody>';
			/* mesure absente de la saisie renvoyée → valeur enregistrée ou proposée */
			foreach ( self::dims( $k ) as $d ) {
				$posted = $src !== null && is_array( $src[ $d ] ?? null );
				$x      = $posted ? $src[ $d ] : $base[ $d ];
				$g      = function ( $f ) use ( $x, $base, $d, $posted ) {
					$v = $x[ $f ] ?? ( $posted ? '' : $base[ $d ][ $f ] );
					return is_scalar( $v ) ? (string) $v : '';
				};
				$n      = 'presets[shapes][' . esc_attr( $k ) . '][' . esc_attr( $d ) . ']';
				$mode   = $g( 'mode' ) === 'choice' ? 'choice' : 'fixed';
				echo '<tr><td>' . esc_html( self::dim_name( $k, $d ) ) . '</td><td><select name="' . esc_attr( $n ) .
					'[mode]"><option value="fixed"' . ( $mode === 'fixed' ? ' selected' : '' ) . '>' . esc_html__( 'Fixed',
					'furniconcierge-room-planner' ) . '</option><option value="choice"' . ( $mode === 'choice' ? ' selected' : '' ) .
					'>' . esc_html__( 'Customer’s choice', 'furniconcierge-room-planner' ) . '</option></select></td>';
				foreach ( array( 'value', 'min', 'max', 'step' ) as $f ) {
					echo '<td><input type="number" min="1" max="' . (int) ( $f === 'step' ? self::STEP_MAX : self::LIMIT_MAX ) .
						'" step="1" style="width:6em" name="' . esc_attr( $n ) . '[' . esc_attr( $f ) . ']" value="' . esc_attr(
						$mode === 'fixed' && $f !== 'value' && ! $posted ? '' : $g( $f ) ) . '"></td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table></fieldset>';
		}
		echo '</div><p class="furnic-pieces-help">' . esc_html__(
			'« Fixed »: only the value is used. « Customer’s choice »: from the minimum to the maximum, by the step (example: 250 to 400 by 5 cm); the value is the one suggested first.',
			'furniconcierge-room-planner' ) . '</p>';
		echo wp_kses_post( FurniC_Planner_Pro::hint( 'shapes' ) );/* 2.3.4 : mention de l'extension Pro, masquable */
	}

	/* ---------- simulateur ---------- */
	/** Réglage transmis au simulateur : noms, mesures et rôles des segments. */
	static function client( $shapes ) {
		$out = array();
		foreach ( $shapes as $k => $dims ) {
			$ds = array();
			foreach ( $dims as $d => $c ) {
				$ds[ $d ] = $c + array( 'label' => self::dim_name( $k, $d ) );
			}
			$out[ $k ] = array(
				'name' => self::kind_name( $k ),
				'dims' => $ds,
			);
		}
		return $out;
	}
	/** Segments d'une forme, au format des pièces du simulateur (ajoutés au catalogue, jamais proposés seuls :
	   available = false). */
	static function modules( $shapes ) {
		$out   = array();
		$order = 200;
		foreach ( $shapes as $k => $dims ) {
			$v = array();
			foreach ( $dims as $d => $c ) {
				$v[ $d ] = $c['value'];
			}
			$g   = self::layout( $k, $v ) + self::layout( $k, $v, true );
			$join = $k === 'S' ? self::lo( $dims['p'] ) :
				0;/* S : raccord canapé / méridienne sur la plus petite profondeur d'assise (toujours ≤ profondeur) ; L, U :
   profondeur entière */
			foreach ( self::roles( $k ) as [$role, $type, $ports] ) {
				$s     = $g[ $role ];
				$out[] = array(
					'ref'                => '~' . $k . ':' . $role,
					'label'              => self::kind_fr( $k ) . ' — ' . self::role_fr( $k, $role ),
					'type'               => $type,
					'w'                  => $s[2],
					'd'                  => $s[3],
					'qty'                => 0,
					'min'                => 0,
					'max'                => 1,
					'ports'              => $ports,
					'join'               => $join,
					'rotation'           => 0,
					'shape'              => 'rect',
					'cut_x'              => 0,
					'cut_y'              => 0,
					'ready'              => true,
					'available'          => false,
					'standalone'         => false,
					'width_edit'         => true,
					'depth_edit'         => true,
					'w_min'              => 1,
					'w_max'              => self::SEGMENT_MAX,
					'd_min'              => 1,
					'd_max'              => self::SEGMENT_MAX,
					'seats'              => 0,
					'usage_sofa'         => false,
					'replacement_family' => '',
					'plan_order'         => ++$order,
					'custom_shape'       => $k,
				);
			}
		}
		return $out;
	}
	static function role_fr( $k, $r ) {
		return array(
			'corner' => 'angle',
			'cl'     => 'angle gauche',
			'cr'     => 'angle droit',
			'a'      => $k === 'S' ? 'canapé' : 'côté A',
			'am'     => $k === 'S' ? 'canapé' : 'côté A',
			'b'      => 'côté B',
			'bm'     => 'côté B',
			'c'      => 'côté C',
			'ch'     => 'méridienne',
			'chm'    => 'méridienne',
		)[ $r ] ?? $r;
	}
	/** Segments [x, y, largeur, profondeur, rotation] d'une forme posée en (0,0) ; $mir : sens retourné (retour ou
		méridienne de l'autre côté ; le U est symétrique). Largeur et profondeur sont celles de la pièce avant rotation.
		Même calcul que assets/planner.js. */
	static function layout( $k, $v, $mir = false ) {
		$p = $v['p'];
		if ( $k === 'L' ) {
			return $mir ? array(
				'corner' => array( $v['a'] - $p, 0, $p, $p, 90 ),
				'am'     => array( 0, 0, $v['a'] - $p, $p, 0 ),
				'bm'     => array( $v['a'] - $p, $p, $v['b'] - $p, $p, 90 ),
			)
			: array(
				'corner' => array( 0, 0, $p, $p, 0 ),
				'a'      => array( $p, 0, $v['a'] - $p, $p, 0 ),
				'b'      => array( 0, $p, $v['b'] - $p, $p, 270 ),
			);
		}
		if ( $k === 'U' ) {
			return array(
				'cl' => array( 0, 0, $p, $p, 0 ),
				'a'  => array( $p, 0, $v['a'] - 2 * $p, $p, 0 ),
				'cr' => array( $v['a'] - $p, 0, $p, $p, 90 ),
				'b'  => array( 0, $p, $v['b'] - $p, $p, 270 ),
				'c'  => array( $v['a'] - $p, $p, $v['c'] - $p, $p, 90 ),
			);
		}
		return $mir ? array(
			'chm' => array( 0, 0, $v['w'], $v['l'], 0 ),
			'am'  => array( $v['w'], 0, $v['a'] - $v['w'], $p, 0 ),
		) : array(
			'a'  => array( 0, 0, $v['a'] - $v['w'], $p, 0 ),
			'ch' => array( $v['a'] - $v['w'], 0, $v['w'], $v['l'], 0 ),
		);
	}
	/** Mesures d'une forme d'après ses segments (largeur et profondeur de chaque rôle) ; null si les segments ne
	   concordent pas. */
	static function measures( $k, $s ) {
		$eq = function ( ...$x ) {
			foreach ( $x as $y ) {
				if ( abs( $y - $x[0] ) > .01 ) {
					return false;
				}
			}
			return true;
		};
		if ( $k === 'L' ) {
			$bar = $s['a'] ?? $s['am'];
			$ret = $s['b'] ?? $s['bm'];
			$p   = $s['corner']['w'];
			if ( ! $eq( $p, $s['corner']['d'], $bar['d'], $ret['d'] ) ) {
				return null;
			}
			return array(
				'a' => $p + $bar['w'],
				'b' => $p + $ret['w'],
				'p' => $p,
			);
		}
		if ( $k === 'U' ) {
			$p = $s['cl']['w'];
			if ( ! $eq( $p, $s['cl']['d'], $s['cr']['w'], $s['cr']['d'], $s['a']['d'], $s['b']['d'], $s['c']['d'] ) ) {
				return null;
			}
			return array(
				'a' => 2 * $p + $s['a']['w'],
				'b' => $p + $s['b']['w'],
				'c' => $p + $s['c']['w'],
				'p' => $p,
			);
		}
		$bar = $s['a'] ?? $s['am'];
		$ch  = $s['ch'] ?? $s['chm'];
		$p   = $bar['d'];
		if ( $ch['d'] < $p - .01 ) {
			return null;
		}
		return array(
			'a' => $bar['w'] + $ch['w'],
			'p' => $p,
			'w' => $ch['w'],
			'l' => $ch['d'],
		);
	}

	/* ---------- contrôle du plan (planner_check) ---------- */
	/** Forme présente dans un plan contrôlé : [kind, mesures] ; null sans forme ; message d'erreur (chaîne) si elle
	   est invalide. */
	static function find( $pieces, $shapes ) {
		$kinds  = array();
		$byRole = array();
		$bad    = 'Forme sur mesure incomplète : reposez-la depuis les modèles prêts à poser.';
		/* segment = pièce marquée « custom_shape » par le catalogue (pas d'après la seule
		   référence) */
		foreach ( $pieces as $p ) {
			$k0 = (string) ( $p['custom_shape'] ?? '' );
			if ( $k0 === '' ) {
				continue;
			}
			if ( ! in_array( $k0, self::KINDS, true ) || ! preg_match( '/^~' . $k0 . ':([a-z]+)$/D', (string) ( $p['ref'] ??
				'' ), $m ) ) {
				return $bad;
			}
			$kinds[ $k0 ] = true;
			if ( isset( $byRole[ $k0 ][ $m[1] ] ) ) {
				return $bad;
			}
			$byRole[ $k0 ][ $m[1] ] = $p;
		}
		if ( ! $kinds ) {
			return null;
		}
		if ( count( $kinds ) > 1 ) {
			return 'Une seule forme sur mesure par plan.';
		}
		$k = array_keys( $kinds )[0];
		if ( ! isset( $shapes[ $k ] ) ) {
			return 'Forme sur mesure non proposée pour ce produit.';
		}
		$have = array_keys( $byRole[ $k ] );
		sort( $have );
		$ok = false;
		foreach ( self::sets( $k ) as $set ) {
			sort( $set );
			if ( $have === $set ) {
				$ok = true;
			}
		}
		if ( ! $ok ) {
			return $bad;
		}
		$v = self::measures( $k, $byRole[ $k ] );
		if ( ! $v ) {
			return 'Mesures incohérentes dans la forme sur mesure : reposez-la depuis les modèles prêts à poser.';
		}
		$cfg = is_array( $shapes[ $k ]['dims'] ?? null ) ? $shapes[ $k ]['dims'] :
				$shapes[ $k ];/* réglage enregistré, ou format transmis au simulateur (client()) */
		foreach ( self::dims( $k ) as $d ) {
			if ( ! is_array( $cfg[ $d ] ?? null ) || ! self::allowed( $cfg[ $d ], $v[ $d ] ) ) {
				return strtr(
					'Mesure non proposée pour la forme sur mesure : {label} ({value} cm).',
					array(
						'{label}' => self::dim_fr( $k, $d ),
						'{value}' => self::num( $v[ $d ] ),
					)
				);
			}
		}
		return array( $k, $v, $byRole[ $k ] );
	}
	/** Contrôle complet : forme valable, et aucun segment raccordé à une autre pièce. Retourne un message d'erreur ou
	   null. */
	static function check( $app, $pieces, $shapes ) {
		$f = self::find( $pieces, $shapes );
		if ( is_string( $f ) ) {
			return $f;
		}
		if ( $f === null ) {
			return null;
		}
		$a = self::assembly( $app, $f[0], $f[2] );
		if ( $a !== null ) {
			return $a;
		}
		foreach ( $pieces as $i => $a ) {
			foreach ( $pieces as $j => $b ) {
				if ( $j <= $i ) {
					continue;
				}
				$sa = ! empty( $a['custom_shape'] );
				$sb  = ! empty( $b['custom_shape'] );
				if ( $sa !== $sb && $app::planner_connected( $a, $b ) ) {
					return 'Forme sur mesure raccordée à une autre pièce : posez les autres pièces à distance.';
				}
			}
		}
		return null;
	}
	/** Raccords réalisés entre deux pièces : [[clé de a, clé de b, normale de a]…] (mêmes critères que
	   planner_connected). */
	static function links( $app, $a, $b ) {
		$out = array();foreach ( $app::planner_ports( $a ) as $x ) {
			foreach ( $app::planner_ports( $b ) as $y ) {
				if ( abs( $x['len'] - $y['len'] ) < .01 && abs( $x['n'][0] + $y['n'][0] ) < .01 &&
					abs( $x['n'][1] + $y['n'][1] ) < .01 && hypot( $x['mid'][0] - $y['mid'][0], $x['mid'][1] - $y['mid'][1] ) < .01 ) {
					$out[] = array( $x['key'], $y['key'], array( (int) $x['n'][0], (int) $x['n'][1] ) );
				}
			}
		}
		return $out;
	}
	/** Assemblage attendu des segments, quel que soit le sens de pose (forme tournée d'un quart de tour, ou retournée) ;
		message ou null. Raccords : L — l'angle tient le côté A et le retour ; U — la façade tient les deux angles,
		chaque angle son retour ; méridienne — le canapé tient la méridienne. Rotations relatives (celles de
		assets/planner.js, shapeLayout) : dossiers vers l'extérieur, assises vers l'intérieur ; un segment retourné ou
		tourné à part est refusé. */
	static function assembly( $app, $k, $s ) {
		$l   = function ( $a, $b ) use ( $app, $s ) {
			return (bool) self::links( $app, $s[ $a ], $s[ $b ] );
		};
		$r   = function ( $x ) use ( $s ) {
			return ( (int) $s[ $x ]['rot'] % 360 + 360 ) % 360;
		};
		$rel = function ( $x, $base, $d ) use ( $r ) {
			return $r( $x ) === ( $r( $base ) + $d ) % 360;
		};
		$bad = 'Forme sur mesure incomplète : reposez-la depuis les modèles prêts à poser.';
		if ( $k === 'L' ) {
			if ( isset( $s['a'] ) ) {
				return $l( 'corner', 'a' ) && $l( 'corner', 'b' ) && $rel( 'a', 'corner', 0 ) && $rel( 'b', 'corner', 270 ) ? null :
					$bad;
			}
			return $l( 'corner', 'am' ) && $l( 'corner', 'bm' ) && $rel( 'am', 'corner', 270 ) && $rel( 'bm', 'corner', 0 ) ?
				null : $bad;
		}
		if ( $k === 'U' ) {
			return $l( 'a', 'cl' ) && $l( 'a', 'cr' ) && $l( 'cl', 'b' ) && $l( 'cr', 'c' ) && $rel( 'a', 'cl', 0 ) &&
				$rel( 'cr', 'cl', 90 ) && $rel( 'b', 'cl', 270 ) && $rel( 'c', 'cl', 90 ) ? null : $bad;
		}
		[$bar, $ch] = isset( $s['a'] ) ? array( 'a', 'ch' ) : array( 'am', 'chm' );
		return $l( $bar, $ch ) && $rel( $ch, $bar, 0 ) ? null : $bad;
	}
	/** Ligne du résumé enregistré avec la demande (devis) ; '' sans forme. */
	static function summary( $pieces, $shapes ) {
		$f = self::find( $pieces, $shapes );
		if ( ! is_array( $f ) ) {
			return '';
		}
		[$k, $v] = $f;
		$parts    = array();
		foreach ( self::dims( $k ) as $d ) {
			$parts[] = self::dim_fr( $k, $d ) . ' ' . self::num( $v[ $d ] ) . ' cm';
		}
		$main = $k === 'U' ? self::num( $v['a'] ) . ' × ' . self::num( $v['b'] ) . ' × ' . self::num( $v['c'] ) : (
			$k === 'L' ? self::num( $v['a'] ) . ' × ' . self::num( $v['b'] ) : self::num( $v['a'] ) . ' × ' .
			self::num( $v['l'] ) );
		return self::kind_fr( $k ) . ' ' . $main . ' cm (' . implode( ', ', $parts ) .
			') — faisabilité et prix sur mesure à confirmer.';
	}
	static function num( $v ) {
		return rtrim( rtrim( number_format( (float) $v, 2, '.', '' ), '0' ), '.' );
	}
}
