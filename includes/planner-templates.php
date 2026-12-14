<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ .
	'/independent-layout.php';/* 2.0.0-rc10 : dispositions des pièces autonomes, chargées par la 2D
   elle-même */
/**
 * rc103 : bibliothèque de modèles de pièces du simulateur 2D. Modèles fournis (neutres, valeurs de départ
 * modifiables) et modèles enregistrés par le marchand (option FurniC_Product_Pieces::TEMPLATES_OPTION, limite «
 * templates » par filtre). Appliquer un modèle = FurniC_Product_Pieces::save() (contrôle tout-ou-rien) ; la
 * composition vendue enregistrée = toutes les pièces de quantité positive (décision du propriétaire du 2026-11-16)
 * ; la forme L / U n'est pas renseignée (les pièces dessinent la forme). Noms et libellés en anglais dans le code,
 * traduits dans la langue de l'administration ; les libellés deviennent des données du produit.
 */
final class FurniC_Planner_Templates {
	const ADJUSTABLE = array( 'w', 'd', 'qty', 'max' );
	/** rc104 : clé réservée des ajustements pour la profondeur d'assise commune ([SEAT]['depth']) ; jamais une clé
	   d'ajustement de pièce. */
	const SEAT = '@seat';

	/** Modèles fournis : id => ['name'=>…, 'mode'=>…, 'modules'=>[…]]. Libellés traduits au moment de l'appel. */
	static function provided() {
		$row   = function ( $ref, $label, $type, $w, $d, $extra = array() ) {
			return array_merge(
				array(
					'ref'        => $ref,
					'label'      => $label,
					'type'       => $type,
					'w'          => (string) $w,
					'd'          => (string) $d,
					'qty'        => '1',
					'max'        => '1',
					'plan_ready' => 'yes',
				),
				$extra
			);
		};
		$seat  = array(
			'standalone' => 'yes',
			'plan_ports' => 'none',
		);
		$salon = class_exists( 'FurniC_Planner_Config' ) ? FurniC_Planner_Config::default_rows() : array();
		$dim   = function ( $ref, $k, $def ) use ( $salon ) {
			$v = $salon[ $ref ][ $k ] ?? null;
			return is_numeric( $v ) && (float) $v >= 1 && (float) $v <= 500 ? (float) $v : $def;
		};
		/* structures reprises de configurations qui s'assemblent réellement dans le simulateur
		: jonction = profondeur, placement par côté (plan_side) et rotation, angle biseauté ; la méridienne profonde forme
		le retour du L. */
		$j = function ( $side, $order, $rot = 0, $extra = array() ) {
			return array_merge(
				array(
					'plan_join'     => '95',
					'plan_side'     => $side,
					'plan_order'    => (string) $order,
					'plan_rotation' => (string) $rot,
				),
				$extra
			);
		};
		return array(
			'straight'   => array(
				'name'    => __( 'Straight sofa', 'furniconcierge-room-planner' ),
				'mode'    => 'modular',
				'type'    => 'droit',
				'modules' => array(
					$row( 'sofa', __( 'Sofa', 'furniconcierge-room-planner' ), 'seat', 220, 95, $seat ),
				),
			),
			'corner_l'   => array(
				'name'    => __( 'L-shaped corner sofa', 'furniconcierge-room-planner' ),
				'mode'    => 'modular',
				'type'    => 'angle',
				'modules' => array(
					$row( 'end', __( 'End element', 'furniconcierge-room-planner' ), 'end', 120, 95, $j( 'top', 1, 0,
						array( 'plan_ports' => 'R' ) ) ),
					$row(
						'element',
						__( 'Element', 'furniconcierge-room-planner' ),
						'middle',
						85,
						95,
						$j(
							'top',
							2,
							0,
							array(
								'plan_ports' => 'LR',
								'max'        => '10',
							)
						)
					),
					$row( 'chaise', __( 'Chaise longue', 'furniconcierge-room-planner' ), 'dormeuse', 120, 180, $j( 'top', 3, 0,
						array( 'plan_ports' => 'L' ) ) ),
				),
			),
			'u_shape'    => array(
				'name'    => __( 'U-shaped sofa', 'furniconcierge-room-planner' ),
				'mode'    => 'modular',
				'type'    => 'u',
				'modules' => array(
					$row( 'end-left', __( 'Left end element', 'furniconcierge-room-planner' ), 'end', 120, 95, $j( 'left', 1, 270,
						array( 'plan_ports' => 'R' ) ) ),
					$row(
						'corner',
						__( 'Corner', 'furniconcierge-room-planner' ),
						'corner',
						130,
						130,
						$j(
							'left',
							2,
							0,
							array(
								'plan_ports' => 'BR',
								'plan_shape' => 'bevel',
								'plan_cut_x' => '35',
								'plan_cut_y' => '35',
							)
						)
					),
					$row(
						'element',
						__( 'Element', 'furniconcierge-room-planner' ),
						'middle',
						90,
						95,
						$j(
							'top',
							3,
							0,
							array(
								'plan_ports' => 'LR',
								'max'        => '5',
							)
						)
					),
					$row( 'chaise', __( 'Chaise longue', 'furniconcierge-room-planner' ), 'dormeuse', 100, 200, $j( 'top', 4, 0,
						array( 'plan_ports' => 'L' ) ) ),
				),
			),
			'set_321'    => array(
				'name'    => __( 'Separate sofas 3 + 2 + 1', 'furniconcierge-room-planner' ),
				'mode'    => 'modular',
				'type'    => 'ensemble',
				'modules' => array(
					$row( 'three', __( '3-seat sofa', 'furniconcierge-room-planner' ), 'seat', $dim( 'three', 'w', 235 ),
						$dim( 'three', 'd', 95 ), $seat + array( 'seats' => '3' ) ),
					$row( 'two', __( '2-seat sofa', 'furniconcierge-room-planner' ), 'seat', $dim( 'two', 'w', 200 ), $dim( 'two', 'd',
						95 ), $seat + array( 'seats' => '2' ) ),
					$row( 'one', __( 'Armchair', 'furniconcierge-room-planner' ), 'seat', $dim( 'one', 'w', 80 ), $dim( 'one', 'd',
						65 ), $seat + array( 'seats' => '1' ) ),
				),
			),
			'modular'    => array(
				'name'    => __( 'Modular corner sofa', 'furniconcierge-room-planner' ),
				'mode'    => 'modular',
				'type'    => 'angle',
				'modules' => array(
					$row(
						'end-left',
						__( 'Left end element', 'furniconcierge-room-planner' ),
						'end',
						120,
						95,
						$j(
							'left',
							1,
							270,
							array(
								'plan_ports' => 'R',
								'max'        => '2',
							)
						)
					),
					$row(
						'module-left',
						__( 'Left module', 'furniconcierge-room-planner' ),
						'middle',
						80,
						95,
						$j(
							'left',
							2,
							270,
							array(
								'plan_ports' => 'LR',
								'max'        => '6',
							)
						)
					),
					$row(
						'corner',
						__( 'Corner', 'furniconcierge-room-planner' ),
						'corner',
						130,
						130,
						$j(
							'left',
							3,
							0,
							array(
								'plan_ports' => 'BR',
								'plan_shape' => 'bevel',
								'plan_cut_x' => '35',
								'plan_cut_y' => '35',
							)
						)
					),
					$row(
						'module-top',
						__( 'Top module', 'furniconcierge-room-planner' ),
						'middle',
						80,
						95,
						$j(
							'top',
							4,
							0,
							array(
								'plan_ports' => 'LR',
								'qty'        => '2',
								'max'        => '6',
							)
						)
					),
					$row( 'chaise', __( 'Chaise longue', 'furniconcierge-room-planner' ), 'dormeuse', 100, 200, $j( 'top', 5, 0,
						array( 'plan_ports' => 'L' ) ) ),
				),
			),
			/* table basse libre = pièce autonome (le type « coffee » est une console de liaison
			   entre éléments) */
			'table_pouf' => array(
				'name'    => __( 'Coffee table and pouf', 'furniconcierge-room-planner' ),
				'mode'    => 'modular',
				'type'    => 'autre',
				'modules' => array(
					$row(
						'table',
						__( 'Coffee table', 'furniconcierge-room-planner' ),
						'other',
						110,
						60,
						array(
							'standalone' => 'yes',
							'plan_ports' => 'none',
						)
					),
					$row( 'pouf', __( 'Pouf', 'furniconcierge-room-planner' ), 'seat', 45, 45, $seat ),
				),
			),
		);
	}
	/** Modèles du marchand : id => ['name'=>…, 'record'=>…]. */
	static function merchant() {
		$v   = get_option( FurniC_Product_Pieces::TEMPLATES_OPTION, array() );
		$out = array();
		foreach ( is_array( $v ) ? $v : array() as $id => $t ) {
			if ( is_string( $id ) && preg_match( '/^m-[a-z0-9]{1,40}$/D', $id ) && is_array( $t ) && is_string( $t['name'] ??
				null ) && is_array( $t['record']['modules'] ?? null ) ) {
				$out[ $id ] = $t;
			}
		}
		return $out;
	}
	/** Un modèle (fourni ou du marchand) au format d'écriture, ou null. */
	/**
	 * Un modèle (fourni ou du marchand) au format d'écriture, ou null.
	 * $site_language : libellés des pièces dans la langue du site, car ils deviennent des données du produit.
	 */
	static function get( $id, $site_language = false ) {
		$id       = is_string( $id ) ? $id : '';
		$switched = $site_language && function_exists( 'switch_to_locale' ) && function_exists( 'get_locale' ) &&
			switch_to_locale( get_locale() );
		$p        = self::provided();
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( isset( $p[ $id ] ) ) {
			return array(
				'id'     => $id,
				'name'   => $p[ $id ]['name'],
				'kind'   => 'provided',
				'type'   => $p[ $id ]['type'] ?? '',
				'record' => array(
					'version' => 1,
					'mode'    => $p[ $id ]['mode'],
					'modules' => $p[ $id ]['modules'],
					'layout'  => array(),
				),
			);
		}
		$m = self::merchant();
		if ( isset( $m[ $id ] ) ) {
			return array(
				'id'     => $id,
				'name'   => $m[ $id ]['name'],
				'kind'   => 'merchant',
				'type'   => is_string( $m[ $id ]['type'] ?? null ) ? $m[ $id ]['type'] : '',
				'record' => $m[ $id ]['record'],
			);
		}
		return null;
	}
	/** Configuration à écrire : modèle + ajustements (largeur, profondeur, quantité, maximum par référence) +
	   composition vendue. */
	/** Pièce raccordée à d'autres (jonctions, non autonome). */
	static function connected( $row ) {
		return is_array( $row ) && ( $row['plan_ports'] ?? 'none' ) !== 'none' && ( $row['standalone'] ?? 'no' ) !== 'yes' &&
			( $row['type'] ?? '' ) !== 'seat';
	}
	/**
	 * Ajustements permis pour une pièce. La jonction n'est jamais
	 * ajustée : toutes les pièces raccordées gardent la même. Angle : rien (ses côtés forment les raccords).
	 * Extrémité et méridienne : une seule par bout de chaîne, quantité fixe. Profondeur des pièces raccordées
	 * seulement sans angle (avec un angle, elle déborderait sur l'autre côté).
	 */
	static function adjustable( $row, $modules, $mode = 'modular' ) {
		if ( ! self::connected( $row ) ) {
			return self::ADJUSTABLE;
		}
		$type = (string) ( $row['type'] ?? '' );
		if ( $type === 'corner' ) {
			return array();
		}
		$corner = false;
		foreach ( (array) $modules as $m ) {
			if ( is_array( $m ) && ( $m['type'] ?? '' ) === 'corner' && self::connected( $m ) ) {
				$corner = true;
			}
		}
		if ( $type === 'dormeuse' ) {
			return array( 'w', 'd' );
		}
		/* rc104 : quand la profondeur d'assise commune est proposée, la profondeur des pièces raccordées passe par elle
		   seule */
		$seat = self::seat_depth(
			array(
				'mode'    => $mode,
				'modules' => $modules,
			)
		) !== null;
		$k    = array( 'w' );
		if ( ! $corner && ! $seat ) {
			$k[] = 'd';
		}
		if ( $type === 'middle' ) {
			array_push( $k, 'qty', 'max' );
		}
		return $k;
	}
	/**
	 * rc104 (décision du propriétaire du 2026-11-16, « Rendre réglable ») : profondeur d'assise commune d'une
	 * configuration modulaire, ou null si elle ne peut pas être réglée d'un seul champ. Proposée quand toutes les
	 * pièces raccordées ont la même jonction J, qu'aucune n'est moins profonde que J et que chaque angle a ses deux
	 * côtés de raccord égaux à J (largeur − biseau, profondeur − biseau). Règle générale : modèles fournis et
	 * modèles du marchand.
	 */
	static function seat_depth( $record ) {
		if ( ! is_array( $record ) || ( $record['mode'] ?? '' ) === 'classic' ) {
			return null;
		}
		$J = null;
		foreach ( is_array( $record['modules'] ?? null ) ? $record['modules'] : array() as $r ) {
			if ( ! self::connected( $r ) ) {
				continue;
			}
			$j = is_numeric( $r['plan_join'] ?? null ) ? (float) $r['plan_join'] : 0.0;
			if ( $j <= 0 ) {
				return null;
			}
			if ( $J === null ) {
				$J = $j;
			} elseif ( abs( $J - $j ) >= .01 ) {
				return null;
			}
			if ( ( $r['type'] ?? '' ) === 'corner' ) {
				[$cx, $cy] = self::cuts( $r );
				if ( abs( self::num( $r, 'w' ) - $cx - $j ) >= .01 || abs( self::num( $r, 'd' ) - $cy - $j ) >= .01 ) {
					return null;
				}
			}
			/* seule la méridienne peut être plus profonde que J ; une autre pièce plus profonde
			   ne suivrait pas */
			elseif ( ( $r['type'] ?? '' ) === 'dormeuse' ? self::num( $r, 'd' ) < $j - .01 : abs( self::num( $r,
				'd' ) - $j ) >= .01 ) {
				return null;
			}
		}
		return $J;
	}
	/** Bornes de la profondeur d'assise (limites « seat_depth_min / max », filtre furnic_layout_limit), dans l'ordre. */
	static function seat_bounds() {
		$a = FurniC_Product_Pieces::limit( 'seat_depth_min' );
		$b = FurniC_Product_Pieces::limit( 'seat_depth_max' );
		return array( min( $a, $b ), max( $a, $b ) );
	}
	/**
	 * Profondeur d'assise saisie : '' si absente ou égale à la profondeur actuelle $current (valeur pré-remplie,
	 * toujours acceptée), sinon le nombre s'il est dans les bornes, sinon false. Virgule
	 * décimale acceptée.
	 */
	static function seat_input( $adjust, $current = null ) {
		$v = is_array( $adjust ) && is_array( $adjust[ self::SEAT ] ?? null ) ? ( $adjust[ self::SEAT ]['depth'] ?? null ) :
			null;
		if ( ! is_scalar( $v ) || is_bool( $v ) || trim( (string) $v ) === '' ) {
			return '';
		}
		$v = str_replace( ',', '.', trim( (string) $v ) );
		if ( ! preg_match( '/^[0-9]{1,4}(\.[0-9]{0,6})?$/D', $v ) ) {
			return false;
		}
		$f = round( (float) $v, 2 );/* arrondi avant les bornes */
		if ( $current !== null && abs( $f - (float) $current ) < .005 ) {
			return '';
		}
		[$min, $max] = self::seat_bounds();
		return $f >= $min && $f <= $max ? $f : false;
	}
	/** La pièce suit-elle la profondeur d'assise (jonction J) ? Angle : ses deux côtés ; autre pièce raccordée : sa
	   profondeur si elle vaut J. */
	static function follows_seat( $row, $J ) {
		$t = $row['type'] ?? '';/* la méridienne garde toujours sa longueur */
		return self::connected( $row ) && $t !== 'dormeuse' && ( $t === 'corner' || abs( self::num( $row,
			'd' ) - $J ) < .01 );
	}
	/** Applique la profondeur $D : jonction de toutes les pièces raccordées ; profondeur des pièces qui avaient celle
	   de la jonction ; côtés de l'angle (biseau gardé). */
	static function apply_seat( $modules, $J, $D ) {
		$fmt = function ( $v ) {
			return (string) ( 0 + round( $v, 2 ) );
		};
		foreach ( $modules as $i => $r ) {
			if ( ! self::connected( $r ) ) {
				continue;
			}
			$modules[ $i ]['plan_join'] = $fmt( $D );
			if ( ( $r['type'] ?? '' ) === 'corner' ) {
				[$cx, $cy]          = self::cuts( $r );
				$modules[ $i ]['w'] = $fmt( $D + $cx );
				$modules[ $i ]['d'] = $fmt( $D + $cy );
			} elseif ( self::follows_seat( $r, $J ) ) {
				$modules[ $i ]['d'] = $fmt( $D );
			}
		}
		return $modules;
	}
	private static function num( $r, $k ) {
		return is_numeric( $r[ $k ] ?? null ) ? (float) $r[ $k ] : 0.0;
	}
	private static function cuts( $r ) {
		$b = ( $r['plan_shape'] ?? 'rect' ) === 'bevel';
		return array( $b ? self::num( $r, 'plan_cut_x' ) : 0.0, $b ? self::num( $r, 'plan_cut_y' ) : 0.0 );
	}
	/**
	 * Contrôle de l'assemblage des pièces raccordées (quantité positive, mode modulaire), avant l'écriture : jonction
	 * commune, côté de raccord de l'angle égal à la jonction, au plus deux pièces de bout de chaîne, un angle entre
	 * deux côtés. Erreurs au format de prepare() : [ligne, code].
	 */
	static function assembly( $record ) {
		/* en mode classique aussi, le plan de départ (places seules) fait foi */
		if ( ( $record['mode'] ?? '' ) === 'classic' ) {
			return array_map(
				function ( $c ) {
					return array( 0, $c );
				},
				self::simulate( $record )
			);
		}
		/* le plan de départ du simulateur fait foi. S'il est accepté, aucun refus (plus
		de faux refus des règles ci-dessous) ; s'il est refusé, les raisons détaillées des règles, sinon celles du plan
		(rotation, angle droit, angles voisins…). */
		$plan = self::simulate( $record );
		if ( ! $plan ) {
			return array();
		}
		$rules = self::assembly_rules( $record );
		return $rules ?: array_map(
			function ( $c ) {
				return array( 0, $c );
			},
			$plan
		);
	}
	/**
	 * rc105 : plan de départ du simulateur, construit comme assets/planner.js (catalogue de planner_native_product trié
	 * par plan_order, une entrée par unité, 100 au plus) et assets/planner/geometry.js assemble(), puis jugé avec les
	 * règles de planner_check sur les modules : chevauchement, contact sans raccord, module à raccorder, raccord
	 * utilisé deux fois, plus de deux angles, pièce de 12 m. Pièces toutes autonomes : disposition libre du simulateur,
	 * rien à assembler. Renvoie les codes de refus (vide = plan accepté).
	 */
	static function simulate( $record, $usage = false ) {
		$draft = new FurniC_Pieces_Draft( $record );
		$data  = FurniC_Planner_Engine::planner_native_product( $draft );
		$cat   = $data['modules'];
		$sold  = false;
		foreach ( is_array( $record['modules'] ?? null ) ? $record['modules'] : array() as $r ) {
			if ( is_array( $r ) && is_numeric( $r['qty'] ?? null ) && (int) $r['qty'] > 0 ) {
				$sold = true;
			}
		}
		if ( ! $cat ) {
			return $sold ? array( 'plan_hidden' ) : array();
		}
		$cat   = self::by_plan_order( $cat );
		$items = array();foreach ( $cat as $m ) {
			for ( $i = 0;$i < $m['qty'] && count( $items ) < 100;$i++ ) {
				$items[] = $m;
			}
		}
		if ( ! $items ) {
			return array();
		}
		$alone = true;
		foreach ( $items as $m ) {
			if ( empty( $m['standalone'] ) ) {
				$alone = false;
			}
		}
		/* pièces toutes autonomes : le simulateur essaie ses dispositions libres dans sa pièce de départ, puis une ligne ;
		refus seulement si aucune ne tient géométriquement (refus certain ; ses règles d'usage ne sont pas rejouées ici,
		donc jamais de faux refus) */
		if ( $alone ) {
			$room = array(
				'w' => min(
					1200,
					max(
						400,
						max(
							array_map(
								function ( $m ) {
									return $m['w'] + 100;
								},
								$items
							)
						)
					)
				),
				'h' => min(
					1200,
					max(
						400,
						max(
							array_map(
								function ( $m ) {
									return $m['d'] * 2 + 170;
								},
								$items
							)
						)
					)
				),
			);
			foreach ( FurniC_Independent_Layout::candidates( $items, $room ) as $c ) {
				if ( self::inside( $c, $room ) ) {
					return array();
				}
			}
			return self::inside( self::assemble( $items ), $room ) ? array() : array( 'plan_room_seats' );
		}
		$A       = 'FurniC_Planner_Engine';
		$codes   = array();
		$pieces  = self::assemble( $items );
		$corners = 0;
		foreach ( $pieces as $p ) {
			if ( $p['type'] === 'corner' ) {
				$corners++;
			}
		}
		if ( $corners > 2 ) {
			$codes[] = 'plan_corners';
		}
		$polys = array_map( array( $A, 'planner_poly' ), $pieces );
		foreach ( $polys as $v ) {
			foreach ( $v as $pt ) {
				if ( $pt[0] > 1200.01 || $pt[1] > 1200.01 ) {
					$codes[] = 'plan_room';
					break 2;
				}
			}
		}
		foreach ( $polys as $i => $v ) {
			foreach ( $polys as $j => $q ) {
				if ( $j > $i ) {
					if ( $A::planner_overlap( $v, $q ) ) {
						$codes[] = 'plan_overlap';
						break 2;
					}
					if ( $A::planner_touching( $v, $q ) && ! $A::planner_connected( $pieces[ $i ], $pieces[ $j ] ) ) {
						$codes[] = 'plan_contact';
						break 2;
					}
				}
			}
		}
		foreach ( $pieces as $i => $p ) {
			if ( empty( $p['ready'] ) ) {
				$codes[] = 'plan_not_ready';
				break;
			}
			$ports = $A::planner_ports( $p );
			$links  = array();
			foreach ( $ports as $a ) {
				$links[ $a['key'] ] = 0;
				foreach ( $pieces as $j => $q ) {
					if ( $i !== $j ) {
						foreach ( $A::planner_ports( $q ) as $b ) {
							if ( self::fits( $a, $b ) ) {
								$links[ $a['key'] ]++;
							}
						}
					}
				}
			}
			if ( ! empty( $p['standalone'] ) && array_sum( $links ) === 0 ) {
				continue;
			}
			if ( empty( $p['standalone'] ) && array_sum( $links ) === 0 ) {
				$codes[] = 'plan_alone';
				break;
			}
			foreach ( $links as $n ) {
				if ( $n > 1 ) {
					$codes[] = 'plan_ports';
					break 2;
				}
			}
		}
		/* 2.3.2 : sur demande ($usage, statut du marchand), plan assemblé jugé aussi avec les règles d'usage
		   de planner_check (passages, canapés face à face) ; l'écriture et la recherche d'ordre ne l'utilisent pas. */
		if ( $usage && ! $codes && class_exists( 'FurniC_Plan_Usage' ) && FurniC_Plan_Usage::errors( $pieces ) ) {
			$codes[] = 'plan_usage';
		}
		return array_values( array_unique( $codes ) );
	}
	/**
	 * 2.3.2 : catalogue trié par plan_order (0 = 99), ordre d'origine gardé à égalité. usort n'est pas
	 * stable en PHP 7.4 au-delà de 16 éléments : l'indice d'origine départage.
	 */
	static function by_plan_order( $cat ) {
		$cat = array_values( (array) $cat );
		$idx = array_keys( $cat );
		usort(
			$idx,
			function ( $a, $b ) use ( $cat ) {
				$oa = (int) ( $cat[ $a ]['plan_order'] ?? 0 ) ?: 99;
				$ob = (int) ( $cat[ $b ]['plan_order'] ?? 0 ) ?: 99;
				return $oa <=> $ob ?: $a <=> $b;
			}
		);
		return array_map(
			function ( $i ) use ( $cat ) {
				return $cat[ $i ];
			},
			$idx
		);
	}
	/** Toutes les pièces dans la pièce et sans chevauchement. */
	private static function inside( $pieces, $room ) {
		$A     = 'FurniC_Planner_Engine';
		$polys = array();
		foreach ( $pieces as $p ) {
			$v = $A::planner_poly( $p );
			foreach ( $v as $pt ) {
				if ( $pt[0] < -.01 || $pt[1] < -.01 || $pt[0] > $room['w'] + .01 || $pt[1] > $room['h'] + .01 ) {
					return false;
				}
			}
			$polys[] = $v;
		}
		foreach ( $polys as $i => $v ) {
			foreach ( $polys as $j => $q ) {
				if ( $j > $i && $A::planner_overlap( $v, $q ) ) {
					return false;
				}
			}
		}
		return true;
	}
	private static function compatible( $a, $b ) {
		return abs( $a['len'] - $b['len'] ) < .01 && abs( $a['n'][0] + $b['n'][0] ) < .01 &&
			abs( $a['n'][1] + $b['n'][1] ) < .01;
	}
	private static function fits( $a, $b ) {
		return self::compatible( $a, $b ) && hypot( $a['mid'][0] - $b['mid'][0], $a['mid'][1] - $b['mid'][1] ) < .01;
	}
	private static function bounds( $p ) {
		$v = FurniC_Planner_Engine::planner_poly( $p );
		return array(
			'left'  => min( array_column( $v, 0 ) ),
			'right' => max( array_column( $v, 0 ) ),
			'top'   => min( array_column( $v, 1 ) ),
		);
	}
	/** Ports de $p déjà raccordés à une pièce de $placed. */
	private static function busy( $p, $placed ) {
		$out = array();
		foreach ( $placed as $q ) {
			if ( $q['id'] === $p['id'] ) {
				continue;
			}
			foreach ( FurniC_Planner_Engine::planner_ports( $p ) as $a ) {
				foreach ( FurniC_Planner_Engine::planner_ports( $q ) as $b ) {
					if ( self::fits( $a, $b ) ) {
						$out[] = $a['key'];
					}
				}
			}
		}
		return $out;
	}
	/** Portage de geometry.js assemble() (mêmes essais de rotation, même ordre, même placement). */
	static function assemble( $items ) {
		$A      = 'FurniC_Planner_Engine';
		$pieces = array();
		foreach ( array_values( $items ) as $i => $p ) {
			$p['id']  = $i + 1;
			$p['x']   = 0;
			$p['y']   = 0;
			$p['rot'] = (int) ( $p['rotation'] ?? 0 );
			$pieces[] = $p;
		}
		$ci = -1;
		foreach ( $pieces as $i => $p ) {
			if ( $p['type'] === 'corner' ) {
				$ci = $i;
				break;
			}
		}
		$placed = array();
		/* raccords occupés, raccords de la pièce voisine et contours placés calculés
		   une fois (même résultat que geometry.js, qui les recalcule à chaque essai) */
		$polys  = array();
		/* accroche la pièce $i à la pièce déjà placée $q : essaie sa rotation puis 0, 90, 180, 270 sur chaque raccord libre
		   compatible ; garde la première position sans chevauchement (vrai), sinon faux et la pièce reste non placée */
		$attach = function ( $i, $q ) use ( &$pieces, &$placed, &$polys, $A ) {
			$p      = $pieces[ $i ];
			$busy   = self::busy(
				$pieces[ $q ],
				array_map(
					function ( $k ) use ( &$pieces ) {
						return $pieces[ $k ];
					},
					$placed
				)
			);
			$qports = $A::planner_ports( $pieces[ $q ] );
			foreach ( array( (int) ( $p['rotation'] ?? 0 ), 0, 90, 180, 270 ) as $rot ) {
				$c        = $p;
				$c['rot'] = $rot;
				$cports   = $A::planner_ports( $c );
				foreach ( $qports as $b ) {
					if ( in_array( $b['key'], $busy, true ) ) {
						continue;
					}
					foreach ( $cports as $a ) {
						if ( ! self::compatible( $a, $b ) ) {
							continue;
						}
						$n     = $c;
						$n['x'] = $c['x'] + $b['mid'][0] - $a['mid'][0];
						$n['y'] = $c['y'] + $b['mid'][1] - $a['mid'][1];
						$poly   = $A::planner_poly( $n );
						$free   = true;
						foreach ( $placed as $k ) {
							if ( $A::planner_overlap( $poly, $polys[ $k ] ) ) {
								$free = false;
								break;
							}
						}
						if ( $free ) {
							$pieces[ $i ] = $n;
							$placed[]     = $i;
							$polys[ $i ]  = $poly;
							return true;
						}
					}
				}
			}
			return false;
		};
		if ( $ci >= 0 ) {
			$placed       = array( $ci );
			$polys[ $ci ] = $A::planner_poly( $pieces[ $ci ] );
			for ( $i = $ci - 1;$i >= 0;$i-- ) {
				if ( $i === $ci - 1 ) {
					$pieces[ $i ]['rotation'] = 270;
				}
				if ( ! $attach( $i, $i + 1 ) ) {
					break;
				}
			}
			for ( $i = $ci + 1;$i < count( $pieces );$i++ ) {
				if ( ! $attach( $i, $i - 1 ) ) {
					break;
				}
			}
		} else {
			foreach ( $pieces as $i => $p ) {
				if ( $i ) {
					$prev       = $pieces[ $i - 1 ];
					$p['x']     = self::bounds( $prev )['right'] + ( ! empty( $p['standalone'] ) || ! empty( $prev['standalone'] ) ?
						20 : 0 );
					$pa = null;
					foreach ( $A::planner_ports( $p ) as $x ) {
						if ( $x['key'] === 'L' ) {
							$pa = $x;
						}
					}
					$pb = null;
					foreach ( $A::planner_ports( $prev ) as $x ) {
						if ( $x['key'] === 'R' ) {
							$pb = $x;
						}
					}
					if ( $pa && $pb && self::compatible( $pa, $pb ) ) {
						$p['x'] += $pb['mid'][0] - $pa['mid'][0];
						$p['y'] += $pb['mid'][1] - $pa['mid'][1];
					}
				}
				$pieces[ $i ] = $p;
				$placed[]     = $i;
			}
		}
		$far = 20;
		foreach ( $placed as $k ) {
			$far = max( $far, self::bounds( $pieces[ $k ] )['right'] + 20 );
		}
		foreach ( $pieces as $i => $p ) {
			if ( ! in_array( $i, $placed, true ) ) {
				$p['x']       = $far;
				$p['y']       = 0;
				$pieces[ $i ] = $p;
				$far         += self::bounds( $p )['right'] - $p['x'] + 20;
			}
		}
		$minX = 0;
		$minY = 0;
		foreach ( $pieces as $p ) {
			$b    = self::bounds( $p );
			$minX = min( $minX, $b['left'] );
			$minY = min( $minY, $b['top'] );
		}
		foreach ( $pieces as $i => $p ) {
			$pieces[ $i ]['x'] += 10 - $minX;
			$pieces[ $i ]['y'] += 10 - $minY;
		}
		return $pieces;
	}
	/** Règles détaillées de rc103 / rc104 (raisons lisibles) ; seules, elles ne refusent plus un plan que le simulateur
	   accepte. */
	static function assembly_rules( $record ) {
		$out     = array();
		$joins   = array();
		$ends    = 0;
		$corners = 0;
		$sides   = array();
		foreach ( array_values( is_array( $record['modules'] ?? null ) ? $record['modules'] : array() ) as $i => $r ) {
			if ( ! self::connected( $r ) || ! is_numeric( $r['qty'] ?? null ) || (int) $r['qty'] <= 0 ) {
				continue;
			}
			$n            = $i + 1;
			$q             = (int) $r['qty'];
			$j             = (string) ( 0 + (float) ( $r['plan_join'] ?? 0 ) );
			$joins[ $j ][] = $n;
			$type          = (string) ( $r['type'] ?? '' );
			if ( in_array( $type, array( 'end', 'dormeuse' ), true ) ) {
				$ends += $q;
			}
			$sides[ (string) ( $r['plan_side'] ?? 'top' ) ] = true;
			if ( $type === 'corner' ) {
				$corners += $q;
				$bevel    = ( $r['plan_shape'] ?? 'rect' ) === 'bevel';
				/* raccords de l'angle, comme planner_ports : côté droit = min(jonction, d − biseau), côté bas = w − biseau */
				$ports      = array( min( (float) $j, (float) ( $r['d'] ?? 0 ) - ( $bevel ? (float) ( $r['plan_cut_y'] ?? 0 ) :
					0 ) ), (float) ( $r['w'] ?? 0 ) - ( $bevel ? (float) ( $r['plan_cut_x'] ?? 0 ) : 0 ) );
				$cornerAt[] = array( $n, $ports, $bevel, (float) ( $r['w'] ?? 0 ), (float) ( $r['d'] ?? 0 ) );
			}
			if ( $q > 1 && in_array( $type, array( 'end', 'dormeuse', 'corner' ), true ) ) {
				$out[] = array( $n, 'assembly_qty' );
			}
		}
		/* un angle entre deux côtés utilise ses deux raccords ; sur un seul côté, un seul suffit */
		$J = (float) array_key_first( $joins );
		foreach ( $cornerAt ?? array() as [$n, $ports, $bevel, $w, $d] ) {
			$fit = count(
				array_filter(
					$ports,
					function ( $v ) use ( $J ) {
						return abs( $v - $J ) < .01;
					}
				)
			);
			if ( $fit < ( count( $sides ) > 1 ? 2 : 1 ) ) {
				/* mesures pour le message : côtés de raccord de l'angle, jonction attendue et, pour un angle biseauté, le
				   biseau (largeur − jonction, profondeur − jonction) qui ferait correspondre les deux côtés, s'il est valable */
				$cut   = $bevel && $w - $J > 0 && $d - $J > 0 ? array( $w - $J, $d - $J ) : null;
				$out[] = array( $n, 'assembly_corner', array( 'sides' => $ports, 'join' => $J, 'cut' => $cut ) );
			}
		}
		/* une pièce raccordée seule n'a aucun partenaire (le simulateur
		   refuse « Module à raccorder ») */
		$linked = 0;
		$first  = 0;
		foreach ( $joins as $lines ) {
			$linked += count( $lines );
			$first   = $first ?: min( $lines );
		}
		$qtys = 0;
		foreach ( array_values( is_array( $record['modules'] ?? null ) ? $record['modules'] : array() ) as $r ) {
			if ( self::connected( $r ) && is_numeric( $r['qty'] ?? null ) && (int) $r['qty'] > 0 ) {
				$qtys += (int) $r['qty'];
			}
		}
		if ( $linked && $qtys < 2 ) {
			$out[] = array( $first, 'assembly_alone' );
		}
		if ( count( $joins ) > 1 ) {
			$all = array_merge( ...array_values( $joins ) );
			sort( $all );
			$out[] = array( $all[0], 'assembly_join' );
		}
		if ( $ends > 2 ) {
			$out[] = array( 0, 'assembly_ends' );
		}
		if ( $sides && $corners < count( $sides ) - 1 ) {
			$out[] = array( 0, 'assembly_sides' );
		}
		return $out;
	}
	/**
	 * Ordre des pièces proposé quand le plan de départ du simulateur est refusé : le simulateur accroche les pièces dans
	 * l'ordre de la liste, de part et d'autre du premier angle. Rejoue simulate() en déplaçant une seule pièce raccordée
	 * (avant ou après une autre) et renvoie le premier déplacement accepté : [[ligne, 'assembly_order', ['to' => ligne,
	 * 'where' => 'before'|'after', 'after_fix' => bool]]]. Un angle signalé par assembly_rules avec un biseau proposé est
	 * d'abord corrigé dans la copie ; after_fix = vrai seulement si le déplacement ne suffit pas sans cette correction. Rien
	 * (tableau vide) si le plan est déjà accepté, si l'ordre est réglé par plan_order, s'il y a moins de 2 ou plus de 8 lignes
	 * raccordées ou plus de 20 unités, si les essais dépassent 2 secondes, ou si aucun déplacement ne suffit.
	 * Affichage seulement (fiche d'un produit) : ne change aucune décision d'écriture.
	 */
	static function order_hint( $record ) {
		$mods  = array_values( is_array( $record['modules'] ?? null ) ? $record['modules'] : array() );
		$lines = array();
		foreach ( $mods as $i => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			if ( is_numeric( $r['plan_order'] ?? null ) && (float) $r['plan_order'] > 0 ) {
				return array();
			}
			if ( self::connected( $r ) && is_numeric( $r['qty'] ?? null ) && (int) $r['qty'] > 0 ) {
				$lines[] = $i;
			}
		}
		$units = 0;
		foreach ( $lines as $i ) {
			$units += (int) $mods[ $i ]['qty'];
		}
		/* coût borné : chaque essai rejoue le plan de départ ; au plus 20 unités et 2 secondes en tout */
		if ( count( $lines ) < 2 || count( $lines ) > 8 || $units > 20 ) {
			return array();
		}
		$fixedMods = $mods;
		foreach ( self::assembly_rules( $record ) as $e ) {
			if ( $e[1] === 'assembly_corner' && ! empty( $e[2]['cut'] ) && isset( $fixedMods[ $e[0] - 1 ] ) ) {
				$fixedMods[ $e[0] - 1 ]['plan_cut_x'] = (string) $e[2]['cut'][0];
				$fixedMods[ $e[0] - 1 ]['plan_cut_y'] = (string) $e[2]['cut'][1];
			}
		}
		$fixed          = $fixedMods !== $mods;
		$try            = $record;
		$try['modules'] = $fixedMods;
		if ( ! self::simulate( $try ) ) {
			return array();
		}
		$end = microtime( true ) + 2;
		/* d'abord un déplacement qui suffit seul, puis (angle corrigé) un déplacement à faire en plus de la correction */
		foreach ( $fixed ? array( false, true ) : array( false ) as $afterFix ) {
			$base = $afterFix ? $fixedMods : $mods;
			foreach ( $lines as $from ) {
				foreach ( $lines as $to ) {
					if ( $from === $to ) {
						continue;
					}
					$at = $to > $from ? $to - 1 : $to;
					foreach ( array( 'before' => $at, 'after' => $at + 1 ) as $where => $pos ) {
						$m     = $base;
						$piece = array_splice( $m, $from, 1 );
						array_splice( $m, $pos, 0, $piece );
						if ( $m === $base ) {
							continue;
						}
						if ( microtime( true ) > $end ) {
							return array();
						}
						$try['modules'] = $m;
						if ( ! self::simulate( $try ) ) {
							return array(
								array(
									$from + 1,
									'assembly_order',
									array(
										'to'        => $to + 1,
										'where'     => $where,
										'after_fix' => $afterFix,
									),
								),
							);
						}
					}
				}
			}
		}
		return array();
	}
	static function record( $template, $adjust = array() ) {
		$rec           = $template['record'];
		$rec['layout'] = array();
		$adjust        = is_array( $adjust ) ? $adjust : array();
		$modules       = $rec['modules'];
		$mode          = (string) ( $rec['mode'] ?? 'modular' );
		/* rc104 : profondeur d'assise commune d'abord (valeur hors bornes ignorée ici ; apply_preview la refuse avec sa
		   raison) */
		$J = self::seat_depth( $rec );
		$D = self::seat_input( $adjust, $J );
		if ( $J !== null && is_float( $D ) ) {
			$rec['modules'] = self::apply_seat( $rec['modules'], $J, $D );
		}
		foreach ( $rec['modules'] as $i => $row ) {
			$ref = (string) ( $row['ref'] ?? '' );
			if ( ! isset( $adjust[ $ref ] ) || ! is_array( $adjust[ $ref ] ) ) {
				continue;
			}
			foreach ( self::adjustable( $row, $modules, $mode ) as $k ) {
				if ( isset( $adjust[ $ref ][ $k ] ) && is_scalar( $adjust[ $ref ][ $k ] ) &&
					trim( (string) $adjust[ $ref ][ $k ] ) !== '' ) {
					$rec['modules'][ $i ][ $k ] = trim( (string) $adjust[ $ref ][ $k ] );
				}
			}
		}
		$rec['composition'] = self::composition( $rec );
		return $rec;
	}
	/**
	 * Décision du propriétaire (2026-11-16) : composition vendue = les pièces de quantité positive que le simulateur
	 * utilise (en mode classique, seulement les places) ; la hauteur est gardée.
	 * rc105 : même règle pour l'ajout de pièce et l'import.
	 */
	static function composition( $rec ) {
		$classic = ( $rec['mode'] ?? '' ) === 'classic';
		$out     = array();
		foreach ( is_array( $rec['modules'] ?? null ) ? $rec['modules'] : array() as $row ) {
			if ( ! is_array( $row ) || ! is_numeric( $row['qty'] ?? null ) || (int) $row['qty'] <= 0 || ( $classic &&
				( $row['type'] ?? '' ) !== 'seat' ) ) {
				continue;
			}
			$c = array(
				'type' => (string) ( $row['label'] ?? '' ),
				'qty'  => (string) (int) $row['qty'],
				'l'    => (string) ( $row['w'] ?? '' ),
				'd'    => (string) ( $row['d'] ?? '' ),
			);
			if ( is_numeric( $row['h'] ?? null ) ) {
				$c['h'] = (string) $row['h'];
			}
			$out[] = $c;
		}
		return $out;
	}
	/** Enregistre la configuration d'un produit prêt comme modèle du marchand. '' si fait, sinon le code de refus. */
	static function save_from_product( $p, $name ) {
		$name = mb_substr( sanitize_text_field( is_string( $name ) ? $name : '' ), 0, 80 );
		if ( $name === '' ) {
			return 'name';
		}
		$m = self::merchant();
		if ( count( $m ) >= FurniC_Product_Pieces::limit( 'templates' ) ) {
			return 'too_many_templates';
		}
		$prep = FurniC_Product_Pieces::prepare( FurniC_Product_Pieces::export( $p ) );
		if ( $prep['errors'] ) {
			return 'source';
		}
		/* un modèle doit garder au moins une pièce vendue */
		$sold = false;
		foreach ( $prep['record']['modules'] as $r ) {
			if ( (int) ( $r['qty'] ?? 0 ) > 0 && ( ( $prep['record']['mode'] ?? '' ) !== 'classic' || ( $r['type'] ??
				'' ) === 'seat' ) ) {
				$sold = true;
			}
		}
		if ( ! $sold ) {
			return 'no_piece';
		}
		$rec           = $prep['record'];
		$rec['layout'] = array();
		unset( $rec['composition'] );/* le modèle garde les pièces ; composition recalculée à l'application */
		/* 2.0.0-rc1 (séparation, D6) : type de meuble fourni par filtre (le chat y répond) ; vide sans extension */
		$type     = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_furniture_type', '', $p ) : '';
		$type     = is_string( $type ) ? $type : '';
		$id       = 'm-' . substr( md5( uniqid( '', true ) ), 0, 12 );
		$m[ $id ] = array(
			'name'   => $name,
			'type'   => $type,
			'record' => $rec,
		);
		update_option( FurniC_Product_Pieces::TEMPLATES_OPTION, $m, false );
		return '';
	}
	static function rename( $id, $name ) {
		$m    = self::merchant();
		$name = mb_substr( sanitize_text_field( is_string( $name ) ? $name : '' ), 0, 80 );
		if ( ! isset( $m[ $id ] ) ) {
			return 'missing';
		}
		if ( $name === '' ) {
			return 'name';
		}
		$m[ $id ]['name'] = $name;
		update_option( FurniC_Product_Pieces::TEMPLATES_OPTION, $m, false );
		return '';
	}
	static function delete( $id ) {
		$m = self::merchant();
		if ( ! isset( $m[ $id ] ) ) {
			return 'missing';
		}
		unset( $m[ $id ] );
		update_option( FurniC_Product_Pieces::TEMPLATES_OPTION, $m, false );
		return '';
	}
}
/** rc105 : produit brouillon (configuration pas encore écrite) lu par planner_native_product pour simuler le plan de
   départ. */
final class FurniC_Pieces_Draft {
	private $record;
	function __construct( $record ) {
		$this->record = is_array( $record ) ? $record : array();
	}
	function get_id() {
		return 0;
	}
	function get_name() {
		return '';
	}
	function is_type( $t ) {
		return false;
	}
	function get_meta( $k, $single = true ) {
		return $k === FurniC_Product_Pieces::META ? $this->record : '';
	}
}
