<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 1.9.0-rc3 (« C, Réalise » du 2026-11-18) : bibliothèque de pièces standards, commune à tous les produits.
 * - Pièces par défaut courantes en ameublement (angle 130 × 130, accoudoirs, rallonge, pause
 * café, dormeuses, canapés séparés), dimensions adaptables dans une plage (ex. angle 110 × 110).
 * - Copie avec lien : une pièce posée dans un produit y est COPIÉE (champs std_id, std_version, std_adapted).
 * Modifier la bibliothèque ne change aucun produit : l'écran propose « Mise à jour disponible » ; « Appliquer aux
 * produits » (après aperçu, produits cochés) met à jour les copies non adaptées ; une copie adaptée (dimensions
 * changées à la pose) n'est mise à jour que si elle est cochée. Stockage : option `furnic_layout_standard` (non
 * chargée automatiquement). Écritures des produits par FurniC_Planner_Piece_Editor::write (contrôle, composition
 * recalculée, données de la fiche produit jamais modifiées).
 */
final class FurniC_Planner_Standard {
	const OPTION = FurniC_Product_Pieces::PREFIX . '_standard';
	const NONCE  = 'furnic_pieces_standard';
	const SLUG   = 'furniconcierge-standard';
	const MAX    = 60;
	const FIELDS = array( 'label', 'type', 'ports', 'join', 'shape', 'cut_x', 'cut_y', 'w', 'd', 'w_min', 'w_max', 'd_min',
		'd_max', 'max' );
	/** Pièces par défaut (mesures courantes de salons d'angle, séjours et canapés séparés, relevées le 2026-11-17).
		2.0.0-rc9 (décision A4, réponses du 2026-11-22) : liste A4, noms sources anglais traduits à l'affichage (FR / AR) ;
		identifiants gardés (lien des copies déjà posées) ; nouvelles pièces : canapé 1 place, angle droit, pouf, table
		basse, meuble TV. */
	static function defaults() {
		$j = function ( $id, $label, $type, $ports, $w, $d, $wr, $dr, $max, $x = array() ) {
			return array_merge(
				array(
					'id'      => $id,
					'label'   => $label,
					'type'    => $type,
					'ports'   => $ports,
					'join'    => $ports === 'none' ? 0 : 95,
					'shape'   => 'rect',
					'cut_x'   => 0,
					'cut_y'   => 0,
					'w'       => $w,
					'd'       => $d,
					'w_min'   => $wr[0],
					'w_max'   => $wr[1],
					'd_min'   => $dr[0],
					'd_max'   => $dr[1],
					'max'     => $max,
					'version' => 1,
				),
				$x
			);
		};
		/* noms dans la langue du site (une pièce posée garde son nom, vu par les visiteurs),
		   pas celle du profil */
		return FurniC_Planner_Names::in_site_locale(
			/* construit la liste des pièces standard par défaut ; appelée dans la langue du site pour traduire les noms */
			function () use ( $j ) {
				return array(
					$j( 's-canape-1', __( '1-seat sofa', 'furniconcierge-room-planner' ), 'seat', 'none', 100, 95, array( 80, 130 ),
						array( 80, 110 ), 6 ),
					$j( 's-canape-2', __( '2-seat sofa', 'furniconcierge-room-planner' ), 'seat', 'none', 180, 95, array( 150, 220 ),
						array( 80, 110 ), 5 ),
					$j( 's-canape-3', __( '3-seat sofa', 'furniconcierge-room-planner' ), 'seat', 'none', 220, 95, array( 180, 260 ),
						array( 80, 110 ), 5 ),
					$j( 's-fauteuil', __( 'Armchair', 'furniconcierge-room-planner' ), 'seat', 'none', 80, 65, array( 60, 110 ),
						array( 60, 100 ), 6 ),
					$j( 's-angle-droit', __( 'Corner', 'furniconcierge-room-planner' ), 'corner', 'BR', 95, 95, array( 80, 130 ),
						array( 80, 130 ), 2 ),
					$j(
						's-angle',
						__( 'Bevelled corner', 'furniconcierge-room-planner' ),
						'corner',
						'BR',
						130,
						130,
						array( 100, 160 ),
						array( 100, 160 ),
						2,
						array(
							'shape' => 'bevel',
							'cut_x' => 35,
							'cut_y' => 35,
						)
					),
					$j( 's-rallonge', __( 'Module without arm', 'furniconcierge-room-planner' ), 'middle', 'LR', 85, 95, array( 60,
						120 ), array( 95, 95 ), 10 ),
					$j( 's-accoudoir-g', __( 'Element with left arm (join on the right)', 'furniconcierge-room-planner' ), 'end', 'R',
						120, 95, array( 80, 150 ), array( 95, 95 ), 2 ),
					$j( 's-accoudoir-d', __( 'Element with right arm (join on the left)', 'furniconcierge-room-planner' ), 'end', 'L',
						120, 95, array( 80, 150 ), array( 95, 95 ), 2 ),
					$j( 's-dormeuse-d', __( 'Right chaise longue (join on the left)', 'furniconcierge-room-planner' ), 'dormeuse', 'L',
						120, 180, array( 90, 130 ), array( 150, 220 ), 1 ),
					$j( 's-dormeuse-g', __( 'Left chaise longue (join on the right)', 'furniconcierge-room-planner' ), 'dormeuse', 'R',
						120, 180, array( 90, 130 ), array( 150, 220 ), 1 ),
					$j( 's-pause-cafe', __( 'Console', 'furniconcierge-room-planner' ), 'coffee', 'LR', 30, 95, array( 20, 60 ),
						array( 95, 95 ), 2 ),
					$j( 's-pouf', __( 'Pouf', 'furniconcierge-room-planner' ), 'seat', 'none', 60, 60, array( 40, 100 ), array( 40,
						100 ), 6 ),
					$j( 's-table-basse', __( 'Coffee table', 'furniconcierge-room-planner' ), 'other', 'none', 110, 60, array( 60,
						140 ), array( 40, 90 ), 2 ),
					$j( 's-meuble-tv', __( 'TV unit', 'furniconcierge-room-planner' ), 'other', 'none', 180, 40, array( 100, 250 ),
						array( 30, 60 ), 2 ),
				);
			}
		);
	}
	/** Bibliothèque : enregistrée, sinon pièces par défaut (rien n'est écrit tant que le marchand ne modifie pas). */
	static function all() {
		$v    = function_exists( 'get_option' ) ? get_option( self::OPTION, null ) : null;
		$list = is_array( $v ) && is_array( $v['pieces'] ?? null ) ? $v['pieces'] : self::defaults();
		$out  = array();
		foreach ( $list as $r ) {
			$c = self::clean( $r );
			if ( $c && ! isset( $out[ $c['id'] ] ) ) {
				$out[ $c['id'] ] = $c;
			}
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}
	static function get( $id ) {
		$a = self::all();
		return $a[ $id ] ?? null;
	}
	/** Ligne nettoyée, ou null si invalide (mêmes règles de raccords qu'une pièce de produit : planner_rule_check). */
	static function clean( $r ) {
		if ( ! is_array( $r ) ) {
			return null;
		}
		$id = is_string( $r['id'] ?? null ) ? $r['id'] : '';
		if ( ! preg_match( '/^s-[a-z0-9-]{1,40}$/D', $id ) ) {
			return null;
		}
		$n   = function ( $k, $def = 0 ) use ( $r ) {
			$v = $r[ $k ] ?? $def;
			return is_numeric( $v ) && is_finite( (float) $v ) ? 0 + $v : null;
		};
		$row = array(
			'id'      => $id,
			'label'   => mb_substr( sanitize_text_field( is_scalar( $r['label'] ?? null ) ? (string) $r['label'] : '' ), 0,
				100 ),
			'type'    => in_array( $r['type'] ?? '', FurniC_Product_Pieces::TYPES, true ) ? $r['type'] : '',
			'ports'   => in_array( $r['ports'] ?? '', FurniC_Planner_Piece_Editor::PORTS, true ) ? $r['ports'] : '',
			'shape'   => ( $r['shape'] ?? 'rect' ) === 'bevel' ? 'bevel' : 'rect',
			'version' => max( 1, (int) ( $r['version'] ?? 1 ) ),
		);
		foreach ( array( 'join', 'cut_x', 'cut_y', 'w', 'd', 'w_min', 'w_max', 'd_min', 'd_max', 'max' ) as $k ) {
			$v = $n( $k );
			if ( $v === null ) {
				return null;
			}
			$row[ $k ] = $v;
		}
		if ( $row['label'] === '' || $row['type'] === '' || $row['ports'] === '' ) {
			return null;
		}
		if ( $row['type'] === 'seat' ) {
			$row['ports'] = 'none';
		}
		if ( $row['ports'] === 'none' ) {
			$row['join'] = 0;
		}
		if ( $row['shape'] === 'rect' ) {
			$row['cut_x'] = 0;
			$row['cut_y'] = 0;
		}
		foreach ( array( array( 'w', 'w_min', 'w_max' ), array( 'd', 'd_min', 'd_max' ) ) as [$k, $lo, $hi] ) {
			if ( $row[ $lo ] < 1 || $row[ $hi ] > 500 || $row[ $lo ] > $row[ $hi ] || $row[ $k ] < $row[ $lo ] ||
				$row[ $k ] > $row[ $hi ] ) {
				return null;
			}
		}
		if ( $row['max'] < 1 || $row['max'] > 99 ) {
			return null;
		}
		$row['max'] = (int) $row['max'];
		return self::rule_ok( $row, $row['w'], $row['d'] ) ? $row : null;
	}
	/** Pièce valide pour le simulateur avec ces dimensions (raccords, biseau, profondeur du raccord). */
	static function rule_ok( $s, $w, $d ) {
		$r = FurniC_Planner_Engine::planner_rule_check( self::row_fields( $s, $w, $d ) );
		return $r['rules']['ready'];
	}
	static function row_fields( $s, $w, $d ) {
		$row = array(
			'label'      => $s['label'],
			'type'       => $s['type'],
			'w'          => (string) ( 0 + $w ),
			'd'          => (string) ( 0 + $d ),
			'plan_ports' => $s['ports'],
			'standalone' => $s['ports'] === 'none' ? 'yes' : 'no',
			'plan_shape' => $s['shape'],
			'plan_ready' => 'yes',
		);
		if ( $s['ports'] !== 'none' ) {
			$row['plan_join'] = (string) ( 0 + min( $s['join'], $d ) );
		}
		/* angle biseauté redimensionné : le biseau suit la taille pour que chaque côté garde la profondeur du raccord
		   (130 → 35, 110 → 15) */
		if ( $s['shape'] === 'bevel' ) {
			$cx = $s['type'] === 'corner' && $s['join'] > 0 ? $w - $s['join'] : $s['cut_x'];
			$cy = $s['type'] === 'corner' && $s['join'] > 0 ? $d - $s['join'] : $s['cut_y'];
			if ( $cx > 0 && $cy > 0 ) {
				$row['plan_cut_x'] = (string) ( 0 + $cx );
				$row['plan_cut_y'] = (string) ( 0 + $cy );
			} else {
				$row['plan_shape'] = 'rect';
			}
		}
		return $row;
	}
	/** Dimensions acceptées pour une pose (dans la plage de la pièce standard, pièce valide). */
	static function dims_ok( $s, $w, $d ) {
		return is_numeric( $w ) && is_numeric( $d ) && $w >= $s['w_min'] - .01 && $w <= $s['w_max'] + .01 &&
			$d >= $s['d_min'] - .01 && $d <= $s['d_max'] + .01 && self::rule_ok( $s, $w, $d );
	}
	/** Copie de la pièce standard pour un produit (ligne de pièce au format d'écriture), avec son lien. */
	static function module( $s, $w, $d, $ref, $order, $qty = 0, $max = null ) {
		return array_merge(
			self::row_fields( $s, $w, $d ),
			array(
				'ref'         => $ref,
				'qty'         => (string) (int) $qty,
				'max'         => (string) (int) max( (int) $qty, $max ?? $s['max'], 1 ),
				'plan_order'  => (string) (int) $order,
				'std_id'      => $s['id'],

				'std_version' => (string) $s['version'],

				'std_adapted' => ( abs( $w - $s['w'] ) > .01 || abs( $d - $s['d'] ) > .01 ) ? 'yes' : 'no',
			)
		);
	}

	/* ---------- copie avec lien : mise à jour proposée ---------- */
	/** Produits qui utilisent une pièce standard (recherche dans la méta des pièces du simulateur). */
	static function product_ids_using( $id ) {
		if ( ! class_exists( 'WP_Query' ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- recherche des produits qui utilisent une pièce standard (administration, 200 au plus).
		$q = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'     => FurniC_Product_Pieces::META,
						'value'   => '"' . $id . '"',
						'compare' => 'LIKE',
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					),
				),
			)
		);
		return array_values( array_map( 'intval', is_array( $q->posts ) ? $q->posts : array() ) );
	}
	/** Aperçu : pour chaque produit, les copies de la pièce et leur état (à jour, mise à jour possible, adaptée). */
	static function preview( $id, $pids = null ) {
		$s = self::get( $id );
		if ( ! $s ) {
			return array();
		}
		$out = array();
		foreach ( $pids ?? self::product_ids_using( $id ) as $pid ) {
			$p = wc_get_product( $pid );
			if ( ! $p ) {
				continue;
			}
			$own = FurniC_Product_Pieces::own( $p );
			if ( ! $own ) {
				continue;
			}
			foreach ( $own['modules'] as $r ) {
				if ( is_array( $r ) && ( $r['std_id'] ?? '' ) === $id ) {
					$cur                   = (int) ( $r['std_version'] ?? 0 );
					$out[] = array(
										'product'  => $pid,
										'name'     => $p->get_name(),
										'ref'      => (string) ( $r['ref'] ?? '' ),
										'w'        => (float) ( $r['w'] ?? 0 ),
										'd'        => (float) ( $r['d'] ?? 0 ),
										'adapted'  => ( $r['std_adapted'] ?? 'no' ) === 'yes',
										'outdated' => $cur < $s['version'],
									);
				}
			}
		}
		return $out;
	}
	/** Applique la version actuelle aux produits choisis ; une copie adaptée garde ses dimensions sauf si $force contient
	   le produit. */
	static function apply( $id, $pids, $force = array() ) {
		$s       = self::get( $id );
		$done    = 0;
		$refused = array();
		if ( ! $s ) {
			return array(
				'done'    => 0,
				'refused' => array(),
			);
		}
		foreach ( array_unique( array_map( 'intval', $pids ) ) as $pid ) {
			$p   = wc_get_product( $pid );
			$own = $p ? FurniC_Product_Pieces::own( $p ) : null;
			if ( ! $own || ! current_user_can( 'edit_product', $pid ) ) {
				$refused[] = $pid;
				continue;
			}
			$rec     = $own;
			$changed = false;
			$blocked = false;
			foreach ( $rec['modules'] as $i => $r ) {
				if ( ! is_array( $r ) || ( $r['std_id'] ?? '' ) !== $id ) {
					continue;
				}
				$keep = ( $r['std_adapted'] ?? 'no' ) === 'yes' && ! in_array( $pid, $force, true );
				$w     = $keep ? (float) $r['w'] : $s['w'];
				$d     = $keep ? (float) $r['d'] : $s['d'];
				/* une copie adaptée dont les mesures sortent de la nouvelle plage n'est jamais
				   remplacée sans être cochée */
				if ( $keep && ! self::dims_ok( $s, $w, $d ) ) {
					$blocked = true;
					break;
				}
				$new = array_merge(
					$r,
					self::row_fields( $s, $w, $d ),
					array(
						'label'       => (string) ( $r['label'] ?? $s['label'] ),
						'std_version' => (string) $s['version'],
						'std_adapted' => $keep ? 'yes' : 'no',
					)
				);
				/* nom de la copie gardé */if ( $s['ports'] === 'none' ) {
					unset( $new['plan_join'] );
				}
				if ( $s['shape'] === 'rect' ) {
					unset( $new['plan_cut_x'], $new['plan_cut_y'] );
				}
				$rec['modules'][ $i ] = $new;
				$changed              = true;
			}
			if ( $blocked ) {
				$refused[] = $pid;
				continue;
			}
			if ( ! $changed ) {
				continue;
			}
			/* la nouvelle version doit encore s'assembler dans ce produit (avertissement
			   d'assemblage = refus, rien n'est écrit) */
			$pl  = FurniC_Planner_Piece_Editor::plan( $p, $rec );
			$asm = function ( $r ) {
				$x           = FurniC_Product_Pieces::prepare( $r )['record'];
				$x['layout'] = array();
				return array_map(
					function ( $w ) {
						return $w[1];
					},
					FurniC_Planner_Templates::assembly( $x )
				);
			};
			if ( $pl['errors'] || array_diff( $asm( $rec ), $asm( $own ) ) ) {
				$refused[] = $pid;
				continue;
			}/* seuls les NOUVEAUX défauts d'assemblage bloquent */
			$w = FurniC_Planner_Piece_Editor::write( $p, $rec );
			if ( $w['errors'] ) {
				$refused[] = $pid;
			} else {
				$done++;
			}
		}
		return array(
			'done'    => $done,
			'refused' => $refused,
		);
	}

	/* ---------- écran « Pièces standards » ---------- */
	static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 31 );
		add_action( 'admin_post_furnic_pieces_standard', array( __CLASS__, 'post' ) );
		FurniC_Planner_Names::init();/* 2.0.0-rc9 */
	}
	static function menu() {
		add_submenu_page( FurniC_Planner_Admin::SETTINGS/* 2.0.0-rc5 */, __( 'Standard pieces',
			'furniconcierge-room-planner' ), __( 'Standard pieces', 'furniconcierge-room-planner' ), 'manage_woocommerce',
			self::SLUG, array( __CLASS__, 'page' ) );
	}
	static function url( $a = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $a ), admin_url( 'admin.php' ) );
	}
	static function key() {
		return 'furnic_standard_flash_' . get_current_user_id();
	}
	/** Enregistre la bibliothèque ; garde la plus haute version connue de chaque identifiant (une pièce retirée puis
	   recréée ne repart pas à 1). */
	static function save_all( $list ) {
		$old  = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$seen = is_array( $old['versions'] ?? null ) ? $old['versions'] : array();
		foreach ( $list as $s ) {
			$seen[ $s['id'] ] = max( (int) ( $seen[ $s['id'] ] ?? 0 ), (int) $s['version'] );
		}
		update_option(
			self::OPTION,
			array(
				'version'  => 1,
				'pieces'   => array_values( $list ),
				'versions' => $seen,
			),
			false
		);
	}
	static function known_version( $id ) {
		$o = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return (int) ( ( $o['versions'][ $id ] ?? 0 ) );
	}
	/** Saisie d'une pièce → [ligne, erreur]. $prev : pièce modifiée (version +1 si une mesure ou un raccord change). */
	static function from_input( $in, $prev = null, $taken = null ) {
		$in = is_array( $in ) ? $in : array();
		/* 1.9.0-rc9 (formulaire allégé) : raccords déduits du type et du côté de l'accoudoir, raccord par défaut
		(pièce modifiée, sinon 95), biseau d'un angle = largeur − raccord ; une saisie complète (import, anciens
		formulaires) reste prise telle quelle */
		if ( ! array_key_exists( 'ports', $in ) && isset( $in['type'] ) && is_scalar( $in['type'] ) ) {
			$U = 'FurniC_Planner_Admin_UI';
			$t = (string) $in['type'];
			/* pièce sans raccord cochée, raccords gardés si le type ne change pas */
			$in['ports'] = $U::ports_from_form( $t, is_scalar( $in['arm'] ?? null ) ? (string) $in['arm'] : '', (
				is_scalar( $in['free'] ?? null ) ? (string) $in['free'] : '' ) === 'yes', (string) ( $prev['type'] ?? '' ),
				(string) ( $prev['ports'] ?? '' ) );
			if ( ! array_key_exists( 'join', $in ) || trim( (string) $in['join'] ) === '' ) {
				$in['join'] = $in['ports'] === 'none' ? '0' : (string) ( $prev && (float) ( $prev['join'] ?? 0 ) > 0 ?
					$prev['join'] : 95 );
			}
			if ( $in['ports'] === 'none' ) {
				$in['join'] = '0';
			}
			/* biseau enregistré gardé si le type, les mesures et le raccord ne changent pas
			   (version inchangée) */
			if ( ! array_key_exists( 'shape', $in ) ) {
				$same = $prev && (string) $prev['type'] === $t;
				foreach ( array( 'w', 'd', 'join' ) as $k ) {
					if ( $same && (float) $prev[ $k ] !== (float) ( $U::num( $in[ $k ] ?? '' ) ?? -1 ) ) {
						$same = false;
					}
				}
				if ( $same ) {
					$in['shape'] = $prev['shape'];
					$in['cut_x'] = (string) $prev['cut_x'];
					$in['cut_y'] = (string) $prev['cut_y'];
				} else {
					$b                       = $U::bevel_for( $t, $U::num( $in['w'] ?? '' ) ?? 0, $U::num( $in['d'] ?? '' ) ?? 0,
						$U::num( $in['join'] ) ?? 0 );
					$in['shape'] = $b['shape'];
					$in['cut_x'] = (string) $b['cut_x'];
					$in['cut_y'] = (string) $b['cut_y'];
				}
			}
		}
		$v   = function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? trim( str_replace( ',', '.',
				sanitize_text_field( (string) $in[ $k ] ) ) ) : '';
		};
		$row = array(
			'id'      => $prev['id'] ?? '',
			'version' => $prev['version'] ?? 1,
		);
		foreach ( self::FIELDS as $k ) {
			$row[ $k ] = $v( $k );
		}
		foreach ( array( 'join', 'cut_x', 'cut_y' ) as $k ) {
			if ( $row[ $k ] === '' ) {
				$row[ $k ] = '0';
			}
		}
		foreach ( array( array( 'w_min', 'w' ), array( 'w_max', 'w' ), array( 'd_min', 'd' ), array( 'd_max', 'd' ) ) as [$k,
			$b] ) {
			if ( $row[ $k ] === '' ) {
				$row[ $k ] = $row[ $b ];
			}
		}
		if ( $row['max'] === '' ) {
			$row['max'] = '1';
		}
		/* base tronquée AVANT le suffixe, identifiant final jamais déjà pris (aucune pièce
		   écrasée) */
		if ( $row['id'] === '' ) {
			$used = array_fill_keys( $taken ?? array_keys( self::all() ), true );
			$base = substr( 's-' . FurniC_Planner_Piece_Editor::slug( $row['label'] ), 0, 36 );
			$base = rtrim( $base, '-' );
			$id   = $base;for ( $k = 2;isset( $used[ $id ] );$k++ ) {
				$id = $base . '-' . $k;
			}
			$row['id']     = $id;
			$row['version'] = self::known_version( $id ) + 1;
		}
		$c = self::clean( $row );
		if ( ! $c ) {
			return array( null, 'invalid' );
		}
		if ( $prev ) {
			foreach ( array( 'type', 'ports', 'join', 'shape', 'cut_x', 'cut_y', 'w', 'd' ) as $k ) {
				if ( (string) $prev[ $k ] !== (string) $c[ $k ] ) {
					$c['version'] = $prev['version'] + 1;
					break;
				}
			}
		}
		return array( $c, '' );
	}
	/** Clé de doublon à l'import : type, raccords, mesures, profondeur du raccord et coupe (2.0.0-rc9 : un angle biseauté 95 × 95 raccord 75 n'est plus écarté comme doublon de l'angle droit 95 × 95). */
	static function import_key( $type, $ports, $w, $d, $join, $shape, $cx, $cy ) {
		$n     = function ( $v ) {
			return is_numeric( $v ) ? (string) ( 0 + $v ) : '0';
		};
		$bevel = $shape === 'bevel';
		return implode( '|', array( (string) $type, (string) $ports, $n( $w ), $n( $d ), $ports === 'none' ? '0' :
			$n( $join ), $bevel ? 'bevel' : 'rect', $bevel ? $n( $cx ) : '0', $bevel ? $n( $cy ) : '0' ) );
	}
	/** Gestionnaire admin-post de la bibliothèque standard ($_POST op) : save, remove, import des pièces d'un produit
	   (doublons ignorés, 60 pièces au plus) ou apply aux produits cochés. Nonce et capacité vérifiés (403 sinon).
	   Garde le message 10 minutes puis redirige vers l'écran ; ne retourne pas. */
	static function post() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$op    = is_string( $_POST['op'] ?? null ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id    = is_string( $_POST['std'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['std'] ) ) : '';
		$all   = self::all();
		$msg   = '';
		$err   = '';
		$extra = array();
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		if ( $op === 'save' ) {
			[$row, $err] = self::from_input( FurniC_Planner_Input::standard_piece( wp_unslash( $_POST['piece'] ?? array() ) ), $id !== '' && isset( $all[ $id ] ) ?
				$all[ $id ] : null );
			if ( $row ) {
				if ( $id === '' && isset( $all[ $row['id'] ] ) ) {
					$err = 'invalid';
				} elseif ( count( $all ) >= self::MAX && ! isset( $all[ $row['id'] ] ) ) {
					$err = 'many';
				} else {
					$all[ $row['id'] ] = $row;
					self::save_all( $all );
					$msg = 'saved';
					// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				}
			}
		}
		elseif ( $op === 'remove' && isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			self::save_all( $all );
			$msg = 'removed';
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		} elseif ( $op === 'import' ) {
			$p         = wc_get_product( FurniC_Planner_Pieces_Admin::id( $_POST['product'] ?? 0 ) );
			$n = 0;
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			if ( ! $p || ! current_user_can( 'edit_product', $p->get_id() ) ) {
				$err = 'product';
			} else {
				$data = FurniC_Planner_Engine::planner_native_product( $p );
				$seen = array();
				foreach ( $all as $s ) {
					$seen[ self::import_key( $s['type'], $s['ports'], $s['w'], $s['d'], $s['join'], $s['shape'], $s['cut_x'],
						$s['cut_y'] ) ] = true;
				}
				foreach ( $data['modules'] as $m ) {
					$ports = $m['ports'] === '' ? 'none' : $m['ports'];
					$k     = self::import_key( $m['type'], $ports, $m['w'], $m['d'], $m['join'], $m['shape'], $m['cut_x'],
						$m['cut_y'] );
					if ( isset( $seen[ $k ] ) || count( $all ) >= self::MAX ) {
						continue;
					}
					[$row] = self::from_input(
						array(
							'label' => $m['label'],
							'type'  => $m['type'],
							'ports' => $ports,
							'join'  => $m['join'],
							'shape' => $m['shape'],
							'cut_x' => $m['cut_x'],
							'cut_y' => $m['cut_y'],
							'w'     => $m['w'],
							'd'     => $m['d'],
							'max'   => $m['max'],
						),
						null,
						array_keys( $all )
					);
					if ( $row ) {
						$all[ $row['id'] ] = $row;
						$seen[ $k ]        = true;
						$n++;
					}
				}
				self::save_all( $all );
				$msg        = 'imported';
				$extra['n'] = $n;
			}
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		} elseif ( $op === 'apply' && isset( $all[ $id ] ) ) {
			$pids  = FurniC_Planner_Pieces_Admin::ids( is_array( $_POST['products'] ?? null ) ? $_POST['products'] : array() );
			$force = FurniC_Planner_Pieces_Admin::ids( is_array( $_POST['force'] ?? null ) ? $_POST['force'] :
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				array() );
			$r = self::apply( $id, $pids, $force );
			$msg   = 'applied';
			$extra = $r;
		} else {
			$err = 'invalid';
		}
		set_transient(
				self::key(),
				array(
					'msg' => $msg,
					'err' => $err,
				) + $extra,
				600
			);
		wp_safe_redirect( self::url( $id !== '' && $op !== 'remove' ? array( 'std' => $id ) : array() ) );
		exit;
	}
	/** 1.9.0-rc9 (maquette validée) : design de l'écran Paramètres ; tableau avec vignettes dessinées ; même
	   formulaire allégé que les pièces d'un produit. */
	static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- paramètres d'affichage (aucune écriture) : « view » comparé à « names », « std » nettoyé par sanitize_text_field(), sortie échappée.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ( is_string( $_GET['view'] ?? null ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '' ) === 'names' ) {
			FurniC_Planner_Names::page();
			return;
		}
		/* 2.0.0-rc9 : « Corriger les noms » */$f = get_transient( self::key() );
		if ( $f ) {
			delete_transient( self::key() );
		}
		$all = self::all();
		$cur  = is_string( $_GET['std'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['std'] ) ) : '';
		$U    = 'FurniC_Planner_Admin_UI';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		echo '<div class="wrap furnic-settings furnic-pieces"><div class="furnic-sh">';
		$U::header( __( 'ROOM PLANNER · STANDARD PIECES', 'furniconcierge-room-planner' ), __( 'Shared library',
			'furniconcierge-room-planner' ), esc_html__( 'Pieces reusable in all products (copied with a link).',
			'furniconcierge-room-planner' ) . ' · <a href="' . esc_url( FurniC_Planner_Pieces_Admin::url() ) . '">' .
			esc_html__( 'Simulator pieces', 'furniconcierge-room-planner' ) . '</a> · <a href="' .
			esc_url( self::url( array( 'view' => 'names' ) ) ) . '">' . esc_html__( 'Correct the names',
			'furniconcierge-room-planner' ) . '</a>' );
		if ( is_array( $f ) ) {
			$t = array(
				'saved'    => __( 'Piece saved.', 'furniconcierge-room-planner' ),
				'removed'  => __( 'Piece removed from the library (copies in products are kept).', 'furniconcierge-room-planner' ),
				/* translators: %d: number of pieces imported */
				'imported' => sprintf(__( '%d piece(s) imported.',
					'furniconcierge-room-planner' ), (int) ( $f['n'] ?? 0 ) ),
				/* translators: 1: number of products updated, 2: number of products refused */
				'applied'  => sprintf(__(
					'%1$d product(s) updated, %2$d refused.', 'furniconcierge-room-planner' ), (int) ( $f['done'] ?? 0 ),
					count( $f['refused'] ?? array() ) ),
			);
			$e = array(
				'invalid' => __( 'Invalid piece: check type, joins, measures and ranges.', 'furniconcierge-room-planner' ),
				'many'    => __( 'The library is full (60 pieces).', 'furniconcierge-room-planner' ),
				'product' => __( 'Product not found.', 'furniconcierge-room-planner' ),
			);
			if ( $f['err'] !== '' ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $e[ $f['err'] ] ?? $e['invalid'] ) . wp_kses( FurniC_Docs::what_to_do( 'room-planner/pieces-standards' ), FurniC_Docs::allowed_html() ) . '</p></div>';
			} elseif ( isset( $t[ $f['msg'] ] ) ) {
				echo '<div class="notice notice-success"><p>' . esc_html( $t[ $f['msg'] ] ) . '</p></div>';
			}
		}
		$U::card_open( __( 'Standard pieces', 'furniconcierge-room-planner' ), __(
			'Pieces shared by all products. A piece placed in a product (visual editor) is copied there and stays linked: changing it here changes no product; « Apply to products » updates the copies you choose, after a preview.',
			'furniconcierge-room-planner' ) );
		echo '<table class="furnic-pieces-table"><thead><tr><th><span class="screen-reader-text">' . esc_html__( 'Drawing',
			'furniconcierge-room-planner' ) . '</span></th><th>' . esc_html__( 'Piece', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Default measure', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'Allowed range', 'furniconcierge-room-planner' ) . '</th><th><span class="screen-reader-text">' .
			esc_html__( 'Actions', 'furniconcierge-room-planner' ) . '</span></th></tr></thead><tbody>';
		foreach ( $all as $s ) {
			$range = ( $s['w_min'] == $s['w_max'] ? $s['w_min'] : $s['w_min'] . '–' . $s['w_max'] ) . ' × ' . (
				$s['d_min'] == $s['d_max'] ? $s['d_min'] : $s['d_min'] . '–' . $s['d_max'] ) . ' cm';
			echo wp_kses(
				'<tr' . ( $s['id'] === $cur ? ' class="is-current"' : '' ) . '><td class="furnic-pieces-art">' . $U::thumb(
					array(
						'type'  => $s['type'],
						'w'     => $s['w'],
						'd'     => $s['d'],
						'ports' => $s['ports'],
						'join'  => $s['join'],
						'shape' => $s['shape'],
						'cut_x' => $s['cut_x'],
						'cut_y' => $s['cut_y'],
					)
				) . '</td><td><strong>' . esc_html( $s['label'] ) . '</strong><br><small class="furnic-pieces-muted">' .
					esc_html( FurniC_Planner_Pieces_Admin::type_label( $s['type'] ) ) . '</small></td><td>' . esc_html( $s['w'] .
					' × ' . $s['d'] . ' cm' ) . '</td><td>' . esc_html( $range ) .
					'</td><td class="furnic-pieces-row-actions"><a href="' . esc_url( self::url( array( 'std' => $s['id'] ) ) ) .
					'#furnic-std-form">' . esc_html__(
					'Edit / products',
					'furniconcierge-room-planner'
				) . '</a></td></tr>',
				FurniC_Planner_Admin_UI::allowed_html()
			);
		}
		echo '</tbody></table>';
		$U::card_close();
		$s = $cur !== '' ? ( $all[ $cur ] ?? null ) : null;
		self::render_form( $s );
		if ( $s ) {
			$U::card_open();
			self::render_usage( $s );
			$U::card_close();
		}
		$U::card_open( __( 'Import the pieces of a product', 'furniconcierge-room-planner' ) );
		echo '<form method="post" class="furnic-pieces-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'"><input type="hidden" name="action" value="furnic_pieces_standard"><input type="hidden" name="op" value="import">';
		wp_nonce_field( self::NONCE );
		echo wp_kses( '<label>' . esc_html__( 'Product ID', 'furniconcierge-room-planner' ) .
			' <input type="number" min="1" name="product" id="furnic-standard-product"></label>' .
			$U::product_search( 'furnic-standard-product' ) . ' <button class="button">' . esc_html__(
			'Import (duplicates skipped)', 'furniconcierge-room-planner' ) . '</button></form>',
			FurniC_Planner_Admin_UI::allowed_html() );
		$U::card_close();
		echo '</div></div>';
	}
	/** Affiche le formulaire d'une pièce standard : modification de $s, ou ajout si $s est null.
	   Champs essentiels (nom, type, mesures et plages, maximum), réglages avancés repliés ; « Retirer » seulement en modification. */
	static function render_form( $s ) {
		$v = function ( $k ) use ( $s ) {
			return $s ? (string) $s[ $k ] : '';
		};
		$U = 'FurniC_Planner_Admin_UI';
		/* translators: %s: piece name */
		$U::card_open( $s ? sprintf(__( 'Edit « %s »', 'furniconcierge-room-planner' ),
			$s['label'] ) : __( 'Add a standard piece', 'furniconcierge-room-planner' ), __(
			'Only the essentials: the rest is deduced from the type.', 'furniconcierge-room-planner' ) );
		echo '<form method="post" id="furnic-std-form" class="furnic-pieces-form" action="' .
			esc_url( admin_url( 'admin-post.php' ) ) .
			'"><input type="hidden" name="action" value="furnic_pieces_standard"><input type="hidden" name="op" value="save"><input type="hidden" name="std" value="' .
			esc_attr( $s['id'] ?? '' ) . '">';
		wp_nonce_field( self::NONCE );
		echo wp_kses( $U::row( __( 'Name', 'furniconcierge-room-planner' ),
			'<input type="text" class="regular-text" required maxlength="100" name="piece[label]" value="' .
			esc_attr( $v( 'label' ) ) . '">' ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::type_and_arm( 'piece', $v( 'type' ) !== '' ? $v( 'type' ) : 'middle', $U::arm_of( $v( 'ports' ) ) ),
			FurniC_Planner_Admin_UI::allowed_html() );
		$range = function ( $k, $label ) use ( $v, $U ) {
			return '<span class="furnic-pieces-inline">' . esc_html( $label ) . ' ' . $U::number( 'piece', $k, $v( $k ), 1,
				500 ) . ' cm · ' . esc_html__( 'allowed from', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', $k .
				'_min', $v( $k . '_min' ), 1, 500, 'min' ) . ' ' . esc_html__( 'to', 'furniconcierge-room-planner' ) . ' ' .
				$U::number( 'piece', $k . '_max', $v( $k . '_max' ), 1, 500, 'max' ) . ' cm</span>';
		};
		echo wp_kses( $U::row( __( 'Width', 'furniconcierge-room-planner' ), $range( 'w', __( 'Default',
			'furniconcierge-room-planner' ) ), __( 'Range left empty: fixed measure.', 'furniconcierge-room-planner' ) ),
			FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::row( __( 'Depth', 'furniconcierge-room-planner' ), $range( 'd', __( 'Default',
			'furniconcierge-room-planner' ) ) ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::row( __( 'Sale', 'furniconcierge-room-planner' ), '<span class="furnic-pieces-inline">' .
			esc_html__( 'Maximum the customer can add', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'max',
			$v( 'max' ), 1, 99 ) . '</span>' ), FurniC_Planner_Admin_UI::allowed_html() );
		echo '<details class="furnic-pieces-adv"><summary>' . esc_html__( 'Advanced settings (rarely needed)',
			'furniconcierge-room-planner' ) . '</summary>';
		echo wp_kses( $U::row( __( 'Join', 'furniconcierge-room-planner' ), '<span class="furnic-pieces-inline">' .
			esc_html__( 'Join depth', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'join', $s ? $v( 'join' ) :
			'95', 0, 500 ) . ' cm</span>' . FurniC_Docs::help_icon( 'room-planner/pieces-standards', '', __( 'Join depth', 'furniconcierge-room-planner' ) ), __( 'Corner: bevel calculated automatically (width − join).',
			'furniconcierge-room-planner' ) ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::free_box( 'piece', $s && $s['ports'] === 'none' && $s['type'] !== 'seat' ),
			FurniC_Planner_Admin_UI::allowed_html() );
		if ( $s ) {
			echo wp_kses( $U::row( __( 'Version', 'furniconcierge-room-planner' ), '<span>' . (int) $s['version'] . '</span>',
				__( 'Goes up by one when a measure or a join changes; copies in products then show « Update available ».',
				'furniconcierge-room-planner' ) ), FurniC_Planner_Admin_UI::allowed_html() );
		}
		echo '</details>';
		echo '<p class="furnic-pieces-actions"><button class="button button-primary">' . esc_html__( 'Save the piece',
			'furniconcierge-room-planner' ) . '</button>' . ( $s ? ' <a class="button" href="' . esc_url( self::url() ) . '">' .
			esc_html__( 'Cancel', 'furniconcierge-room-planner' ) . '</a>' : '' ) . '</p></form>';
		if ( $s ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-confirm="' . esc_attr__(
				'Remove this piece from the library? Copies already placed in products are kept.', 'furniconcierge-room-planner' ) .
				'"><input type="hidden" name="action" value="furnic_pieces_standard"><input type="hidden" name="op" value="remove"><input type="hidden" name="std" value="' .
				esc_attr( $s['id'] ) . '">';
			wp_nonce_field( self::NONCE );
			echo '<p><button class="button-link furnic-pieces-danger-text">' . esc_html__( 'Remove from the library',
				'furniconcierge-room-planner' ) . '</button></p></form>';
		}
		$U::card_close();
	}
	/** Produits qui utilisent la pièce, mise à jour disponible, application après aperçu (cases à cocher). */
	static function render_usage( $s ) {
		$rows = self::preview( $s['id'] );
		echo '<h2>' . esc_html__( 'Products using this piece', 'furniconcierge-room-planner' ) . '</h2>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No product uses this piece yet.', 'furniconcierge-room-planner' ) . '</p>';
			return;
		}
		$out = count(
			array_filter(
				$rows,
				function ( $r ) {
					return $r['outdated'];
				}
			)
		);
		if ( $out ) {
			echo '<p class="furnic-pieces-limit">' . esc_html( sprintf(
/* translators: 1: number of outdated copies, 2: number of copies */
__(
				'Update available: %1$d of %2$d copies use an older version.', 'furniconcierge-room-planner' ), $out,
				count( $rows ) ) ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'"><input type="hidden" name="action" value="furnic_pieces_standard"><input type="hidden" name="op" value="apply"><input type="hidden" name="std" value="' .
			esc_attr( $s['id'] ) . '">';
		wp_nonce_field( self::NONCE );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Update', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Product', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Copy',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'After update', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Adapted copy: replace its measures', 'furniconcierge-room-planner' ) .
			'</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td><input type="checkbox" name="products[]" value="' . (int) $r['product'] . '"' . ( $r['outdated'] &&
				! $r['adapted'] ? ' checked' : '' ) . '></td><td>' . esc_html( $r['name'] . ' (#' . $r['product'] . ')' ) .
				'</td><td>' . esc_html( $r['w'] . ' × ' . $r['d'] . ( $r['outdated'] ? ' — ' . __( 'older version',
				'furniconcierge-room-planner' ) : ' — ' . __( 'up to date', 'furniconcierge-room-planner' ) ) ) . '</td><td>' .
				esc_html( $r['adapted'] ? $r['w'] . ' × ' . $r['d'] . ' (' . __( 'adapted, kept', 'furniconcierge-room-planner' ) .
				')' : $s['w'] . ' × ' . $s['d'] ) . '</td><td>' . ( $r['adapted'] ?
				'<input type="checkbox" name="force[]" value="' . (int) $r['product'] . '">' : '—' ) . '</td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__(
			'A product is refused, and nothing is written to it, when its adapted copy falls outside the new range (tick « replace its measures ») or when the new version no longer assembles with its other pieces.',
			'furniconcierge-room-planner' ) . '</p><p><button class="button button-primary">' . esc_html__(
			'Apply to the ticked products', 'furniconcierge-room-planner' ) . '</button></p></form>';
	}
}
