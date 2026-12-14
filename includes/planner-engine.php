<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/planner-usage.php';
require_once __DIR__ . '/planner-config.php';/* 2.0.0-rc1 (D4) : chargés par la 2D elle-même */
require_once __DIR__ . '/planner-presets.php';
require_once __DIR__ .
	'/product-composition.php';/* 2.0.0-rc10 : classes de la 2D utilisées par le moteur (pièces et
   composition) */
require_once __DIR__ . '/planner-shapes.php';
require_once __DIR__ .
	'/planner-preview.php';/* 2.0.0-rc10 : aperçu du plan, chargé par la 2D elle-même (avant : par le fichier principal
   du chat) */
/**
 * 2.0.0-rc10 (lot 5, étape 1 : « Réalise rc10 » du 2026-11-23) : moteur du simulateur 2D, classe propre à la 2D.
 * Contenu repris à l'identique de l'ancien trait du chat (trait-planner.php), qui ne fait plus que déléguer ici. La
 * 2D appelle cette classe directement et ne cite plus la classe du chat. 2.0.0-rc11 : noms FurniConcierge (préfixe
 * FurniC_ / furnic_).
 */
final class FurniC_Planner_Engine {
	/** 2.0.0-rc1 (séparation, D8) : coloris acceptés sur le plan = clés de la palette FINISHES de assets/planner.js ;
	   filtre « furnic_planner_finishes ». */
	static function planner_finishes() {
		$l = array( 'beige', 'grege', 'gris', 'blanc', 'noir', 'marron', 'bleu', 'vert' );
		$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_finishes', $l ) : $l;
		return is_array( $f ) ? array_values( array_filter( $f, 'is_string' ) ) : $l;
	}
	static function planner_measure_rules( $r ) {
		$seats     = min( 30, absint( $r['seats'] ?? 0 ) );
		$seat      = ( $r['type'] ?? '' ) === 'seat';
		$w         = (float) ( $r['w'] ?? 0 );
		$d         = (float) ( $r['d'] ?? 0 );
		$edit      = ( $r['width_edit'] ?? 'no' ) === 'yes' && ( $r['type'] ?? '' ) !== 'coffee' && ! ( $seats >= 1 &&
			$seats <= 3 ) && ! ( $seat && ! $seats );
		$depth     = ( $r['depth_edit'] ?? 'no' ) === 'yes' && ( $r['type'] ?? '' ) === 'dormeuse' && ! $seats;
		$min       = $r['w_min'] ?? '';
		$max       = $r['w_max'] ?? '';
		$specified = $min !== '' || $max !== '';
		$valid     = is_numeric( $min ) && is_numeric( $max ) && is_finite( (float) $min ) && is_finite( (float) $max ) &&
			(float) $min >= 1 && (float) $max <= 500 && (float) $min <= (float) $max && $w >= (float) $min && $w <= (float) $max;
		if ( ( $specified || $seats >= 4 || $seat ) && ! $valid ) {
			$edit = false;
		}
		return array(
			'usage_sofa'         => $seat && ! $seats && (bool) preg_match( '/canap[eé]|sofa/ui', (string) ( $r['label'] ??
				'' ) ),
			'seats'              => $seats,
			'replacement_family' => mb_substr( sanitize_key( (string) ( $r['replacement_family'] ?? ( $seat ? 'assises' :
				'' ) ) ), 0, 60 ),
			'available'          => ( $r['plan_available'] ?? 'yes' ) !== 'no',
			'width_edit'         => $edit,
			'depth_edit'         => $depth,
			'w_min'              => $edit ? ( $valid ? (float) $min : 1 ) : $w,
			'w_max'              => $edit ? ( $valid ? (float) $max : 500 ) : $w,
			'd_min'              => $depth ? 1 : $d,
			'd_max'              => $depth ? 500 : $d,
		);
	}
	static function planner_rules( $r ) {
		return self::planner_rule_check( $r )['rules'];
	}
	/**
	 * rc100 : seule logique de validité d'une pièce. 'rules' = résultat de planner_rules (inchangé depuis rc99) ;
	 * 'issues' = codes des raisons pour lesquelles la pièce n'est pas prête (écran et import) : ports_value,
	 * ports_type, standalone, bevel_type, bevel_cut, join_missing, join_depth, not_marked_ready.
	 */
	static function planner_rule_check( $r ) {
		$type = $r['type'] ?? 'other';
		if ( $type === 'seat' ) {
			$r['standalone'] = 'yes';
			$r['plan_shape'] = 'rect';
			$r['plan_ports'] = 'none';
		}
		$ports = (string) ( $r['plan_ports'] ?? '' );
		$issues = array();
		$valid  = in_array( $ports, array( 'LR', 'L', 'R', 'BR', 'none' ), true );
		if ( ! $valid ) {
			$issues[] = 'ports_value';
		}
		if ( in_array( $type, array( 'middle', 'coffee' ), true ) && $ports !== 'LR' ) {
			$valid    = false;
			$issues[] = 'ports_type';
		}
		if ( in_array( $type, array( 'end', 'dormeuse' ), true ) && ! in_array( $ports, array( 'L', 'R' ), true ) ) {
			$valid    = false;
			$issues[] = 'ports_type';
		}
		if ( $type === 'corner' && $ports !== 'BR' ) {
			$valid    = false;
			$issues[] = 'ports_type';
		}
		if ( $ports === 'none' ) {
			$valid  = ( $r['standalone'] ?? 'no' ) === 'yes';
			$issues = $valid ? array() : array( 'standalone' );
		}
		$shape = ( $r['plan_shape'] ?? 'rect' ) === 'bevel' ? 'bevel' : 'rect';
		$cx    = (float) ( $r['plan_cut_x'] ?? 0 );
		$cy    = (float) ( $r['plan_cut_y'] ?? 0 );
		$join  = (float) ( $r['plan_join'] ?? 0 );
		if ( $shape === 'bevel' && ( $type !== 'corner' || $cx <= 0 || $cy <= 0 || $cx >= (float) $r['w'] ||
			$cy >= (float) $r['d'] ) ) {
			$valid    = false;
			$issues[] = $type !== 'corner' ? 'bevel_type' : 'bevel_cut';
		}
		if ( $ports !== 'none' && ( $join <= 0 || $join > (float) $r['d'] ) ) {
			$valid    = false;
			$issues[] = $join <= 0 ? 'join_missing' : 'join_depth';
		}
		if ( ( $r['plan_ready'] ?? 'no' ) !== 'yes' ) {
			$issues[] = 'not_marked_ready';
		}
		return array(
			'rules'  => array(
				'shape'    => $shape,
				'cut_x'    => $cx,
				'cut_y'    => $cy,
				'ports'    => $ports === 'none' ? '' : $ports,
				'join'     => $join,
				'rotation' => in_array( (int) ( $r['plan_rotation'] ?? 0 ), array( 0, 90, 180, 270 ), true ) ?
					(int) ( $r['plan_rotation'] ?? 0 ) : 0,
				'ready'    => $valid && ( $r['plan_ready'] ?? 'no' ) === 'yes',
			),
			'issues' => array_values( array_unique( $issues ) ),
		);
	}
	/** Liste des pièces proposables d'un produit, depuis ses données 2D ($data) : modules, sinon composition chiffrée
	   (pièces rectangulaires autonomes « composition-N »), puis places liées et segments de formes sur mesure.
	   Toutes les pièces reçoivent un minimum de 0. */
	static function planner_catalog( $data ) {
		$items = array();
		if ( ! empty( $data['modules'] ) ) {
			foreach ( $data['modules'] as $m ) {
				$m['min'] = 0;
				$items[]  = $m;
			}
		} elseif ( ! empty( $data['composition'] ) ) {
			foreach ( $data['composition'] as $i => $m ) {
				$items[] = array_merge(
					$m,
					array(
						'ref'        => 'composition-' . $i,
						'type'       => 'seat',
						'usage_sofa' => (bool) preg_match( '/canap[eé]|sofa/ui', $m['label'] ),
						'min'        => 0,
						'max'        => $m['qty'],
						'width_edit' => false,
						'depth_edit' => false,
						'standalone' => true,
						'shape'      => 'rect',
						'cut_x'      => 0,
						'cut_y'      => 0,
						'ports'      => '',
						'join'       => 0,
						'rotation'   => 0,
						'ready'      => true,
					)
				);
			}
		}
		// A footprint without module measurements remains a schematic, not a verified assembly.
		/* 1.9.0-rc2 : places séparées des produits du même modèle (aucune au départ ; quantité maximale du produit
				   d'origine) */
		foreach ( is_array( $data['linked'] ?? null ) ? $data['linked'] : array() as $m ) {
			$m['min'] = 0;
			$items[]  = $m;
		}
		/* 1.10.0-rc1 : segments des formes sur mesure (jamais proposés seuls ; mesures contrôlées par
				   FurniC_Planner_Shapes::check) */
		foreach ( is_array( $data['shape_modules'] ?? null ) ? $data['shape_modules'] : array() as $m ) {
			$m['min'] = 0;
			$items[]  = $m;
		}
		return $items;
	}
	static function planner_point( $p, $x, $y ) {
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
	static function planner_poly( $p ) {
		if ( in_array( $p['shape'] ?? 'rect', array( 'round', 'oval' ), true ) ) {
			$v = array();
			$n = 64;
			$k = 1 / cos( M_PI / $n );for ( $i = 0;$i < $n;$i++ ) {
				$a   = ( $i + .5 ) * 2 * M_PI / $n;
				$v[] = self::planner_point( $p, $p['w'] / 2 + $p['w'] / 2 * $k * cos( $a ),
					$p['d'] / 2 + $p['d'] / 2 * $k * sin( $a ) );
			}
			return $v;
		}
		$v = array( array( 0, 0 ), array( $p['w'], 0 ) );
		if ( $p['shape'] === 'bevel' ) {
			$v[] = array( $p['w'], $p['d'] - $p['cut_y'] );
			$v[] = array( $p['w'] - $p['cut_x'], $p['d'] );
		} else {
			$v[] = array( $p['w'], $p['d'] );
		}
		$v[] = array( 0, $p['d'] );
		return array_map(
			function ( $a ) use ( $p ) {
				return self::planner_point( $p, $a[0], $a[1] );
			},
			$v
		);
	}
	static function planner_cut( $z, $room ) {
		return FurniC_Plan_Preview::cut_points( $z, $room );
	}
	static function planner_overlap( $a, $b ) {
		foreach ( array( $a, $b ) as $poly ) {
			for ( $i = 0;$i < count( $poly );$i++ ) {
				$q    = $poly[ $i ];
				$r    = $poly[ ( $i + 1 ) % count( $poly ) ];
				$axis = array( $q[1] - $r[1], $r[0] - $q[0] );
				$len  = hypot( $axis[0], $axis[1] );
				if ( ! $len ) {
					continue;
				}
				$project = function ( $v ) use ( $axis, $len ) {
					return ( $v[0] * $axis[0] + $v[1] * $axis[1] ) / $len;
				};
				$A        = array_map( $project, $a );
				$B        = array_map( $project, $b );
				if ( max( $A ) <= min( $B ) + .01 || max( $B ) <= min( $A ) + .01 ) {
					return false;
				}
			}
		}
		return true;
	}
	static function planner_touching( $a, $b ) {
		for ( $i = 0;$i < count( $a );$i++ ) {
			for ( $j = 0;$j < count( $b );$j++ ) {
				$u   = $a[ $i ];
				$v   = $a[ ( $i + 1 ) % count( $a ) ];
				$q   = $b[ $j ];
				$r   = $b[ ( $j + 1 ) % count( $b ) ];
				$dx  = $v[0] - $u[0];
				$dy  = $v[1] - $u[1];
				$len = hypot( $dx, $dy );
				if ( ! $len ) {
					continue;
				}
				$cross = function ( $t ) use ( $dx, $dy, $u, $len ) {
					return abs( $dx * ( $t[1] - $u[1] ) - $dy * ( $t[0] - $u[0] ) ) / $len;
				};
				if ( $cross( $q ) > .01 || $cross( $r ) > .01 ) {
					continue;
				}
				$proj = function ( $t ) use ( $dx, $dy, $u, $len ) {
					return ( ( $t[0] - $u[0] ) * $dx + ( $t[1] - $u[1] ) * $dy ) / $len;
				};
				$x     = $proj( $q );
				$y     = $proj( $r );
				if ( min( $len, max( $x, $y ) ) - max( 0, min( $x, $y ) ) > .01 ) {
					return true;
				}
			}
		}
		return false;
	}
	static function planner_connected( $p, $q ) {
		foreach ( self::planner_ports( $p ) as $a ) {
			foreach ( self::planner_ports( $q ) as $b ) {
				if ( abs( $a['len'] - $b['len'] ) < .01 && abs( $a['n'][0] + $b['n'][0] ) < .01 &&
					abs( $a['n'][1] + $b['n'][1] ) < .01 && hypot( $a['mid'][0] - $b['mid'][0], $a['mid'][1] - $b['mid'][1] ) < .01 ) {
					return true;
				}
			}
		}
		return false;
	}
	static function planner_ports( $p ) {
		$k    = $p['join'] ?: $p['d'];
		$defs = array(
			'L' => array( array( 0, 0 ), array( 0, min( $k, $p['d'] ) ), array( -1, 0 ) ),
			'R' => array( array( $p['w'], 0 ), array( $p['w'], min( $k, $p['shape'] === 'bevel' ? $p['d'] - $p['cut_y'] :
				$p['d'] ) ), array( 1, 0 ) ),
			'B' => array( array( 0, $p['d'] ), array( $p['shape'] === 'bevel' ? $p['w'] - $p['cut_x'] : $p['w'], $p['d'] ),
				array( 0, 1 ) ),
			'T' => array( array( 0, 0 ), array( $p['w'], 0 ), array( 0, -1 ) ),
		);
		$out  = array();
		foreach ( str_split( $p['ports'] ) as $key ) {
			if ( ! isset( $defs[ $key ] ) ) {
				continue;
			}
			[$u, $v, $n] = $defs[ $key ];
			$a            = self::planner_point( $p, $u[0], $u[1] );
			$b            = self::planner_point( $p, $v[0], $v[1] );
			$t            = deg2rad( $p['rot'] );
			$out[]        = array(
				'key' => $key,
				'len' => hypot( $a[0] - $b[0], $a[1] - $b[1] ),
				'mid' => array( ( $a[0] + $b[0] ) / 2, ( $a[1] + $b[1] ) / 2 ),
				'n'   => array( round( $n[0] * cos( $t ) - $n[1] * sin( $t ) ), round( $n[0] * sin( $t ) + $n[1] * cos( $t ) ) ),
			);
		}
		return $out;
	}
	static function planner_num( $a, $key, $min, $max ) {
		return isset( $a[ $key ] ) && ( is_int( $a[ $key ] ) || is_float( $a[ $key ] ) ) && is_finite( (float) $a[ $key ] ) &&
			$a[ $key ] >= $min && $a[ $key ] <= $max;
	}
	/** 2.0.0-rc7 (D18) : erreur par clé du catalogue du simulateur et valeurs (texte français encore accepté : règles
	 * d'usage, formes, import) ; texte dans la langue de la demande ou du site ; i18n = clé et valeurs, traduits par le
	 * navigateur. */
	static function planner_error( $key, $values = array() ) {
		$d = FurniC_Planner_Config::describe( $key, $values );
		return new WP_Error(
			'furnic_plan_invalid',
			$d ? FurniC_Planner_Config::message( $d['key'], $d['values'] ) : (string) $key,
			array(
				'status' => 400,
				'i18n'   => $d,
			)
		);
	}
	/* 1.9.0-rc3 : $data = données du simulateur déjà calculées (éditeur de l'administration : brouillon contrôlé
	   avant écriture) ; sinon lues comme avant.
	   2.1.4 : découpé en contrôles successifs (même ordre, mêmes erreurs) ; signature et sorties inchangées (contrat du Pro). */
	static function planner_check( $raw, $id, $data = null ) {
		if ( ! is_array( $raw ) || ( $raw['version'] ?? 0 ) !== 2 || ( $raw['productId'] ?? 0 ) !== $id ) {
			return self::planner_error( 'plan_product' );
		}
		if ( ! is_array( $data ) ) {
			$data = self::planner_check_data( $id );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		}
		$catalog = self::planner_catalog( $data );/* calculé avant l'exemple, comme en 2.1.3 */
		$example = $data['example'] ?? null;
		$error   = self::planner_check_example( $raw, $example );
		if ( $error ) {
			return $error;
		}
		$refs = self::planner_check_refs( $catalog );
		if ( is_wp_error( $refs ) ) {
			return $refs;
		}
		$room = $raw['room'] ?? null;
		$ps   = $raw['pieces'] ?? null;
		$zs   = $raw['zones'] ?? array();
		if ( ! is_array( $room ) || ! self::planner_num( $room, 'w', 150, 1200 ) || ! self::planner_num( $room, 'h', 150,
			1200 ) || ! is_array( $ps ) || ! count( $ps ) || count( $ps ) > 100 || ! is_array( $zs ) || count( $zs ) > 30 ) {
			return self::planner_error( 'bad_count' );
		}
		$pieces = self::planner_check_pieces( $ps, $refs );
		if ( is_wp_error( $pieces ) ) {
			return $pieces;
		}
		[$out, $counts] = $pieces;
		$error          = self::planner_check_quantities( $refs, $counts );
		if ( $error ) {
			return $error;
		}
		$zoned = self::planner_check_zones( $zs, $room );
		if ( is_wp_error( $zoned ) ) {
			return $zoned;
		}
		[$zones, $zonePolys] = $zoned;
		$error               = self::planner_check_zone_conflicts( $zones, $zonePolys );
		if ( $error ) {
			return $error;
		}
		$usage = FurniC_Plan_Usage::errors( $out );
		if ( $usage ) {
			return self::planner_error( $usage[0] );
		}
		$error = self::planner_check_placement( $out, $room, $zonePolys );
		if ( $error ) {
			return $error;
		}
		$error = self::planner_check_links( $out );
		if ( $error ) {
			return $error;
		}
		/* 1.10.0-rc1 : forme sur mesure — mesures permises par le réglage du produit, segments non raccordés aux autres
		   pièces */
		$shapes     = is_array( $data['shapes'] ?? null ) ? $data['shapes'] : array();
		$shapeError = FurniC_Planner_Shapes::check( __CLASS__, $out, $shapes );
		if ( $shapeError !== null ) {
			return self::planner_error( $shapeError );
		}
		$checked   = array(
			'version'   => 2,
			'productId' => $id,
			'room'      => array(
				'w' => $room['w'],
				'h' => $room['h'],
			),
			'pieces'    => $out,
			'zones'     => $zones,
			'example'   => $example,
		);
		$shapeLine = FurniC_Planner_Shapes::summary( $out, $shapes );
		if ( $shapeLine !== '' ) {
			$checked['custom_shape'] = $shapeLine;
		}
		// rc44 : coloris d'aperçu accepté seulement s'il est une couleur du dictionnaire du chat ; sinon ignoré (ne bloque jamais le devis).
		$finish = is_string( $raw['finish'] ?? null ) ? $raw['finish'] : '';
		if ( $finish !== '' && in_array( $finish, self::planner_finishes(), true ) ) {
			$checked['finish'] = $finish;/* 2.0.0-rc1 (D8) : liste propre à la 2D */
		}
		return $checked;
	}
	/** 2.1.4 : données du simulateur lues pour le produit (comme la route planner-product) ; WP_Error si le produit manque. */
	private static function planner_check_data( $id ) {
		$req = new WP_REST_Request( 'GET' );
		$req->set_param( 'product_id', $id );
		$res = self::planner_product( $req );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return $res->get_data();
	}
	/** 2.1.4 : le plan reprend l'exemple du produit tel qu'il est enregistré, ou aucun exemple si le produit n'en a pas. */
	private static function planner_check_example( $raw, $example ) {
		if ( $example && ( ( $raw['example']['signature'] ?? '' ) !== $example['signature'] ||
			( $raw['example']['source_product'] ?? 0 ) !== $example['source_product'] ) ) {
			return self::planner_error( 'example_changed' );
		}
		if ( ! $example && ! empty( $raw['example'] ) ) {
			return self::planner_error( 'example_mismatch' );
		}
		return null;
	}
	/** 2.1.4 : catalogue indexé par référence ; WP_Error si une référence est vide ou en double. */
	private static function planner_check_refs( $catalog ) {
		$refs = array();
		foreach ( $catalog as $m ) {
			if ( ! $m['ref'] || isset( $refs[ $m['ref'] ] ) ) {
				return self::planner_error( 'bad_refs' );
			}
			$refs[ $m['ref'] ] = $m;
		}
		return $refs;
	}
	/** 2.1.4 : pièces contrôlées une à une (référence, identifiant, mesures, position, rotation, bornes du module) ;
	 * renvoie [pièces vérifiées (module du catalogue + mesures et position du plan), nombre par référence] ou la première
	 * erreur. */
	private static function planner_check_pieces( $ps, $refs ) {
		$out    = array();
		$counts = array();
		$ids    = array();
		foreach ( $ps as $p ) {
			if ( ! is_array( $p ) || ! isset( $p['ref'] ) || ! is_string( $p['ref'] ) || ! isset( $refs[ $p['ref'] ] ) ||
				! isset( $p['id'] ) || ! is_int( $p['id'] ) || $p['id'] < 1 || isset( $ids[ $p['id'] ] ) ) {
				return self::planner_error( 'unknown_piece' );
			}
			$m               = $refs[ $p['ref'] ];
			$ids[ $p['id'] ] = true;
			$error           = self::planner_check_piece( $p, $m );
			if ( $error ) {
				return $error;
			}
			$counts[ $p['ref'] ] = ( $counts[ $p['ref'] ] ?? 0 ) + 1;
			$out[]               = array_merge(
				$m,
				array(
					'id'  => $p['id'],
					'w'   => $p['w'],
					'd'   => $p['d'],
					'x'   => $p['x'],
					'y'   => $p['y'],
					'rot' => $p['rot'],
				)
			);
		}
		return array( $out, $counts );
	}
	/** 2.1.4 : une pièce comparée à son module du catalogue ; null si elle est valable. */
	private static function planner_check_piece( $p, $m ) {
		foreach ( array( 'w', 'd' ) as $k ) {
			if ( ! self::planner_num( $p, $k, 1, 500 ) ) {
				return self::planner_error( 'bad_piece_measure' );
			}
		}
		foreach ( array( 'x', 'y' ) as $k ) {
			if ( ! self::planner_num( $p, $k, 0, 1200 ) ) {
				return self::planner_error( 'bad_position' );
			}
		}
		if ( ! in_array( $p['rot'] ?? null, array( 0, 90, 180, 270 ), true ) ) {
			return self::planner_error( 'bad_rotation' );
		}
		if ( $p['w'] < ( $m['w_min'] ?? 1 ) - .01 || $p['w'] > ( $m['w_max'] ?? 500 ) + .01 || $p['d'] < ( $m['d_min'] ??
			1 ) - .01 || $p['d'] > ( $m['d_max'] ?? 500 ) + .01 ) {
			return self::planner_error( 'out_bounds' );
		}
		if ( ! $m['ready'] ) {
			return self::planner_error( 'ready_server', array( 'label' => $m['label'] ) );
		}
		if ( ( ! $m['width_edit'] && abs( $p['w'] - $m['w'] ) > .01 ) || ( ! $m['depth_edit'] &&
			abs( $p['d'] - $m['d'] ) > .01 ) ) {
			return self::planner_error( 'fixed_changed' );
		}
		if ( $m['shape'] === 'bevel' && ( $p['w'] <= $m['cut_x'] || $p['d'] <= $m['cut_y'] ) ) {
			return self::planner_error( 'bad_bevel' );
		}
		if ( $m['join'] > $p['d'] ) {
			return self::planner_error( 'join_big' );
		}
		return null;
	}
	/** 2.1.4 : quantité de chaque module entre son minimum et son maximum ; au plus deux angles (hors formes sur mesure). */
	private static function planner_check_quantities( $refs, $counts ) {
		$corners = 0;
		foreach ( $refs as $ref => $m ) {
			$n = $counts[ $ref ] ?? 0;
			if ( $n < $m['min'] || $n > $m['max'] ) {
				return self::planner_error( 'quantity', array( 'label' => $m['label'] ) );
			}
			if ( $m['type'] === 'corner' && empty( $m['custom_shape'] ) ) {
				$corners += $n;
			}/* 1.10.0-rc1 : angles des formes sur mesure non comptés */
		}
		if ( $corners > 2 ) {
			return self::planner_error( 'max_corner_config' );
		}
		return null;
	}
	/** 2.1.4 : zones contrôlées une à une ; renvoie [zones nettoyées, contours] ou la première erreur. */
	private static function planner_check_zones( $zs, $room ) {
		$zones     = array();
		$zonePolys = array();
		foreach ( $zs as $z ) {
			$zone = self::planner_check_zone( $z, $room );
			if ( is_wp_error( $zone ) ) {
				return $zone;
			}
			$zones[]     = $zone[0];
			$zonePolys[] = $zone[1];
		}
		return array( $zones, $zonePolys );
	}
	/** 2.1.4 : une zone (porte, obstacle, passage, meuble TV, table, coin coupé, mur libre) ; renvoie [zone nettoyée,
	 * contour] ou une erreur. */
	private static function planner_check_zone( $z, $room ) {
		if ( ! is_array( $z ) || ! in_array( $z['type'] ?? '', array( 'door', 'obstacle', 'passage', 'tv', 'table', 'cut',
			'partition' ), true ) ) {
			return self::planner_error( 'unknown_zone' );
		}
		$type  = $z['type'];
		$clean = array(
			'type'  => $type,
			'label' => sanitize_text_field( is_string( $z['label'] ?? null ) ? substr( $z['label'], 0, 120 ) : $type ),
		);
		if ( $type === 'table' ) {
			$zone = self::planner_check_table( $z, $clean );
		}
		// rc93 : meuble TV libre (centre, angle quelconque) ; l'ancien format (mur + décalage) reste accepté.
		elseif ( $type === 'tv' && ! isset( $z['wall'] ) ) {
			$zone = self::planner_check_free_tv( $z, $clean );
		} elseif ( $type === 'tv' ) {
			$zone = self::planner_check_wall_tv( $z, $clean, $room );
		} elseif ( $type === 'door' ) {
			$zone = self::planner_check_door( $z, $clean, $room );
		}
		// rc83 : coin coupé (mur en biais) — triangle retiré de la pièce, deux longueurs sur les murs du coin.
		// rc84 : mur libre (cloison) — rectangle tourné, épaisseur centrée sur le trait.
		elseif ( $type === 'partition' ) {
			$zone = self::planner_check_partition( $z, $clean );
		} elseif ( $type === 'cut' ) {
			$zone = self::planner_check_corner_cut( $z, $clean, $room );
		} else {
			$zone = self::planner_check_box( $z, $clean );
		}
		if ( is_wp_error( $zone ) ) {
			return $zone;
		}
		[$clean, $poly, $x, $y, $w, $d] = $zone;
		if ( $x < -.01 || $y < -.01 || $x + $w > $room['w'] + .01 || $y + $d > $room['h'] + .01 ) {
			return self::planner_error( 'zone_out' );
		}
		if ( $poly === null ) {
			$poly = array( array( $x, $y ), array( $x + $w, $y ), array( $x + $w, $y + $d ), array( $x, $y + $d ) );
		}
		return array( $clean, $poly );
	}
	/** 2.1.4 : rectangle englobant d'un contour : [x, y, largeur, profondeur]. */
	private static function planner_check_bounds( $poly ) {
		$xs = array_column( $poly, 0 );
		$ys = array_column( $poly, 1 );
		$x  = min( $xs );
		$y  = min( $ys );
		return array( $x, $y, max( $xs ) - $x, max( $ys ) - $y );
	}
	/** 2.1.4 : table (rectangle, ronde ou ovale, tournée d'un quart de tour) ; contour réel. */
	private static function planner_check_table( $z, $clean ) {
		foreach ( array( 'x', 'y', 'w', 'd' ) as $k ) {
			if ( ! self::planner_num( $z, $k, in_array( $k, array( 'x', 'y' ), true ) ? 0 : 1, in_array( $k, array( 'w', 'd' ),
				true ) ? 500 : 1200 ) ) {
				return self::planner_error( 'table_invalid' );
			}
		}
		if ( ! in_array( $z['shape'] ?? 'rect', array( 'rect', 'round', 'oval' ), true ) || ! in_array( $z['rot'] ?? 0,
			array( 0, 90, 180, 270 ), true ) ) {
			return self::planner_error( 'table_shape_invalid' );
		}
		if ( ( $z['shape'] ?? 'rect' ) === 'round' && abs( $z['w'] - $z['d'] ) > .01 ) {
			return self::planner_error( 'circle_invalid' );
		}
		$clean         += array_intersect_key( $z, array_flip( array( 'x', 'y', 'w', 'd' ) ) );
		$clean['shape'] = $z['shape'] ?? 'rect';
		$clean['rot']   = $z['rot'] ?? 0;
		$poly           = self::planner_poly( $clean );
		return array_merge( array( $clean, $poly ), self::planner_check_bounds( $poly ) );
	}
	/** 2.1.4 : meuble TV libre (centre et angle quelconque) ; contour réel. */
	private static function planner_check_free_tv( $z, $clean ) {
		if ( ! self::planner_num( $z, 'cx', 0, 1200 ) || ! self::planner_num( $z, 'cy', 0, 1200 ) ||
			! self::planner_num( $z, 'w', 1, 1200 ) || ! self::planner_num( $z, 'd', 1, 1200 ) || ! self::planner_num( $z,
			'rot', -360, 360 ) ) {
			return self::planner_error( 'bad_tv' );
		}
		$clean += array_intersect_key( $z, array_flip( array( 'cx', 'cy', 'w', 'd', 'rot' ) ) );
		$poly   = FurniC_Plan_Preview::tv_points( $clean );
		return array_merge( array( $clean, $poly ), self::planner_check_bounds( $poly ) );
	}
	/** 2.1.4 : meuble TV contre un mur (ancien format : mur + décalage) ; rectangle. */
	private static function planner_check_wall_tv( $z, $clean, $room ) {
		if ( ! in_array( $z['wall'] ?? '', array( 'top', 'right', 'bottom', 'left' ), true ) || ! self::planner_num( $z,
			'offset', 0, 1200 ) || ! self::planner_num( $z, 'w', 1, 1200 ) || ! self::planner_num( $z, 'd', 1, 1200 ) ) {
			return self::planner_error( 'bad_tv' );
		}
		$clean += array_intersect_key( $z, array_flip( array( 'wall', 'offset', 'w', 'd' ) ) );
		$x      = $z['offset'];
		$y      = $z['wall'] === 'bottom' ? $room['h'] - $z['d'] : 0;
		$w      = $z['w'];
		$d      = $z['d'];
		if ( in_array( $z['wall'], array( 'left', 'right' ), true ) ) {
			$x = $z['wall'] === 'left' ? 0 : $room['w'] - $z['d'];
			$y = $z['offset'];
			$w = $z['d'];
			$d = $z['w'];
		}
		return array( $clean, null, $x, $y, $w, $d );
	}
	/** 2.1.4 : porte (mur, décalage, largeur, dégagement au moins égal à la largeur ou au minimum réglé) ; rectangle. */
	private static function planner_check_door( $z, $clean, $room ) {
		if ( ! in_array( $z['wall'] ?? '', array( 'top', 'right', 'bottom', 'left' ), true ) || ! self::planner_num( $z,
			'offset', 0, 1200 ) || ! self::planner_num( $z, 'w', 1, 500 ) || ! self::planner_num( $z, 'clearance', 1, 1200 ) ||
			$z['clearance'] < min( $z['w'], FurniC_Planner_Config::door_min() ) ) {
			return self::planner_error( 'bad_door', array( 'min' => FurniC_Plan_Preview::number( min( $z['w'],
				FurniC_Planner_Config::door_min() ) ) ) );
		}
		$clean += array_intersect_key( $z, array_flip( array( 'wall', 'offset', 'w', 'clearance' ) ) );
		$x      = $z['offset'];
		$y      = 0;
		$w      = $z['w'];
		$d      = $z['clearance'];
		if ( $z['wall'] === 'bottom' ) {
			$y = $room['h'] - $d;
		}
		if ( $z['wall'] === 'left' || $z['wall'] === 'right' ) {
			$x = $z['wall'] === 'left' ? 0 : $room['w'] - $z['clearance'];
			$y = $z['offset'];
			$w = $z['clearance'];
			$d = $z['w'];
		}
		return array( $clean, null, $x, $y, $w, $d );
	}
	/** 2.1.4 : mur libre (cloison) ; contour réel. */
	private static function planner_check_partition( $z, $clean ) {
		if ( ! self::planner_num( $z, 'x', 0, 1200 ) || ! self::planner_num( $z, 'y', 0, 1200 ) || ! self::planner_num( $z,
			'length', 1, 1200 ) || ! self::planner_num( $z, 'thickness', 1, 50 ) || ! self::planner_num( $z, 'angle', -360,
			360 ) ) {
			return self::planner_error( 'bad_partition' );
		}
		$clean += array_intersect_key( $z, array_flip( array( 'x', 'y', 'length', 'angle', 'thickness' ) ) );
		$poly   = FurniC_Plan_Preview::partition_points( $clean );
		return array_merge( array( $clean, $poly ), self::planner_check_bounds( $poly ) );
	}
	/** 2.1.4 : coin coupé (mur en biais) ; contour réel (triangle). */
	private static function planner_check_corner_cut( $z, $clean, $room ) {
		if ( ! in_array( $z['corner'] ?? '', array( 'tl', 'tr', 'bl', 'br' ), true ) || ! self::planner_num( $z, 'a', 1,
			1200 ) || ! self::planner_num( $z, 'b', 1, 1200 ) ) {
			return self::planner_error( 'bad_cut' );
		}
		$clean += array_intersect_key( $z, array_flip( array( 'corner', 'a', 'b' ) ) );
		$poly   = self::planner_cut( $clean, $room );
		return array_merge( array( $clean, $poly ), self::planner_check_bounds( $poly ) );
	}
	/** 2.1.4 : obstacle ou passage (rectangle posé) ; rectangle. */
	private static function planner_check_box( $z, $clean ) {
		foreach ( array( 'x', 'y', 'w', 'd' ) as $k ) {
			if ( ! self::planner_num( $z, $k, in_array( $k, array( 'x', 'y' ), true ) ? 0 : 1, 1200 ) ) {
				return self::planner_error( 'bad_zone_measure' );
			}
		}
		$clean += array_intersect_key( $z, array_flip( array( 'x', 'y', 'w', 'd' ) ) );
		return array( $clean, null, $z['x'], $z['y'], $z['w'], $z['d'] );
	}
	/** 2.1.4 : conflits entre zones : mur libre sur porte / passage / TV / table, coins coupés croisés ou posés sur une
	 * porte / TV / table, TV ou table sur une autre zone. */
	private static function planner_check_zone_conflicts( $zones, $zonePolys ) {
		foreach ( $zones as $i => $z ) {
			foreach ( $zones as $j => $q ) {
				if ( $j > $i && ( $z['type'] === 'partition' || $q['type'] === 'partition' ) && in_array(
					$z['type'] === 'partition' ? $q['type'] : $z['type'], array( 'door', 'passage', 'tv', 'table' ), true ) &&
					self::planner_overlap( $zonePolys[ $i ], $zonePolys[ $j ] ) ) {
					return self::planner_error( 'partition_blocked' );
				}
			}
		}
		foreach ( $zones as $i => $z ) {
			foreach ( $zones as $j => $q ) {
				if ( $j > $i && ( $z['type'] === 'cut' || $q['type'] === 'cut' ) && self::planner_overlap( $zonePolys[ $i ],
					$zonePolys[ $j ] ) ) {
					$o = $z['type'] === 'cut' ? $q['type'] : $z['type'];
					if ( $o === 'cut' ) {
						return self::planner_error( 'cut_overlap' );
					}
					if ( in_array( $o, array( 'door', 'tv', 'table' ), true ) ) {
						return self::planner_error( 'cut_blocked' );
					}
				}
			}
		}
		foreach ( $zones as $i => $z ) {
			foreach ( $zones as $j => $q ) {
				if ( $j > $i && ( in_array( $z['type'], array( 'tv', 'table' ), true ) || in_array( $q['type'], array( 'tv',
					'table' ), true ) ) && self::planner_overlap( $zonePolys[ $i ], $zonePolys[ $j ] ) ) {
					return self::planner_error( 'zone_overlap' );
				}
			}
		}
		return null;
	}
	/** 2.1.4 : pièces dans la pièce, sans chevauchement, contacts seulement par un raccord, hors des zones. */
	private static function planner_check_placement( $out, $room, $zonePolys ) {
		$polys = array_map( array( __CLASS__, 'planner_poly' ), $out );
		foreach ( $polys as $i => $v ) {
			foreach ( $v as $pt ) {
				if ( $pt[0] < -.01 || $pt[1] < -.01 || $pt[0] > $room['w'] + .01 || $pt[1] > $room['h'] + .01 ) {
					return self::planner_error( 'piece_out' );
				}
			}
			foreach ( $polys as $j => $q ) {
				if ( $j > $i ) {
					if ( self::planner_overlap( $v, $q ) ) {
						return self::planner_error( 'piece_overlap' );
					}
					if ( self::planner_touching( $v, $q ) && ! self::planner_connected( $out[ $i ], $out[ $j ] ) ) {
						return self::planner_error( 'bad_contact' );
					}
				}
			}
			foreach ( $zonePolys as $q ) {
				if ( self::planner_overlap( $v, $q ) ) {
					return self::planner_error( 'piece_forbidden' );
				}
			}
		}
		return null;
	}
	/** 2.1.4 : raccords : chaque module non autonome raccordé, chaque côté de raccord utilisé au plus une fois. */
	private static function planner_check_links( $out ) {
		foreach ( $out as $i => $p ) {
			$ports = self::planner_ports( $p );
			$links = array();
			foreach ( $ports as $a ) {
				$links[ $a['key'] ] = 0;
				foreach ( $out as $j => $q ) {
					if ( $i !== $j ) {
						foreach ( self::planner_ports( $q ) as $b ) {
							if ( abs( $a['len'] - $b['len'] ) < .01 && abs( $a['n'][0] + $b['n'][0] ) < .01 &&
								abs( $a['n'][1] + $b['n'][1] ) < .01 && hypot( $a['mid'][0] - $b['mid'][0],
								$a['mid'][1] - $b['mid'][1] ) < .01 ) {
								$links[ $a['key'] ]++;
							}
						}
					}
				}
			}
			if ( $p['standalone'] && array_sum( $links ) === 0 ) {
				continue;
			}
			if ( ! $p['standalone'] && array_sum( $links ) === 0 ) {
				return self::planner_error( 'connect', array( 'label' => $p['label'] ) );
			}
			if ( ! $ports ) {
				return self::planner_error( 'missing_ports' );
			}
			foreach ( $links as $n ) {
				if ( $n > 1 ) {
					return self::planner_error( 'assembly', array( 'label' => $p['label'] ) );
				}
			}
		}
		return null;
	}
	/** Indique si le plan s'écarte de la composition standard du produit : vrai pour un exemple, un produit illisible,
	   une pièce inconnue ou redimensionnée, une quantité différente, ou des mesures qui ne suivent plus la composition.
	   Faux seulement si le plan reproduit exactement le standard. */
	static function planner_modified( $plan ) {
		if ( ! empty( $plan['example'] ) ) {
			return true;
		}
		$req = new WP_REST_Request( 'GET' );
		$req->set_param( 'product_id', $plan['productId'] );
		$res = self::planner_product( $req );
		if ( is_wp_error( $res ) ) {
			return true;
		}
		$catalog = self::planner_catalog( $res->get_data() );
		$counts   = array();
		foreach ( $plan['pieces'] as $p ) {
			$counts[ $p['ref'] ] = ( $counts[ $p['ref'] ] ?? 0 ) + 1;
			$m                   = null;
			foreach ( $catalog as $candidate ) {
				if ( $candidate['ref'] === $p['ref'] ) {
					$m = $candidate;
					break;
				}
			}
			if ( ! $m || abs( $p['w'] - $m['w'] ) > .01 || abs( $p['d'] - $m['d'] ) > .01 ) {
				return true;
			}
		}
		foreach ( $catalog as $m ) {
			if ( ( $counts[ $m['ref'] ] ?? 0 ) !== $m['qty'] ) {
				return true;
			}
		}
		$data = $res->get_data();
		if ( ! empty( $data['modules'] ) && ! empty( $data['composition'] ) && ! array_filter(
			$plan['pieces'],
			function ( $p ) {
				return ! $p['standalone'];
			}
		) ) {
			$expected = array();
			$actual   = array();
			foreach ( $data['composition'] as $c ) {
				$k              = $c['w'] . ':' . $c['d'];
				$expected[ $k ] = ( $expected[ $k ] ?? 0 ) + $c['qty'];
			}
			foreach ( $plan['pieces'] as $p ) {
				$k            = $p['w'] . ':' . $p['d'];
				$actual[ $k ] = ( $actual[ $k ] ?? 0 ) + 1;
			}
			ksort( $expected );
			ksort( $actual );
			if ( $expected !== $actual ) {
				return true;
			}
		}
		return false;
	}
	/* 2.0.0-rc7 (D1, D2, D18) : accès et limiteur de la 2D (FurniC_Planner_Server) ; messages dans la langue de la
	   demande */
	static function planner_validate( $req ) {
		$id     = absint( $req->get_param( 'product' ) );
		$lang   = $req->get_param( 'language' );
		$before = FurniC_Planner_Config::$language;
		FurniC_Planner_Config::$language = is_string( $lang ) ? $lang : null;
		try {
			if ( ! FurniC_Planner_Server::allowed( $id ) ) {
				return FurniC_Planner_Server::error( 'disabled', 'product_disabled', 403 );
			}
			if ( ! FurniC_Planner_Server::rate( 'planner_validate', FurniC_Planner_Server::limit( 'planner_validate' ) ) ) {
				return FurniC_Planner_Server::rate_error( 'limit', 'wait_validate' );
			}
			$result = self::planner_check( $req->get_param( 'plan' ), $id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$response = array(
				'ok'                   => true,
				'warnings'             => FurniC_Plan_Usage::warnings( $result['pieces'] ),
				'composition_modified' => self::planner_modified( $result ),
				'preview_svg'          => FurniC_Plan_Preview::render( $result, wc_get_product( $id )->get_name(),
					$req->get_param( 'language' ) ),
			);
			/* 2.2.0 (G2, G3) : choix d'une extension transmis sans être lus ; l'extension ajoute des clés à la réponse
			   d'un plan vérifié, sans pouvoir retirer ni remplacer les clés de la 2D. */
			return rest_ensure_response(
				self::planner_extend(
					$response,
					self::planner_safe(
						function () use ( $response, $result, $id, $req, $lang ) {
							return apply_filters(
								'furnic_planner_validated_response',
								$response,
								$result,
								$id,
								self::planner_extensions( $req->get_param( 'extensions' ) ),
								is_string( $lang ) ? $lang : ''
							);
						},
						$response
					),
					array( 'code', 'message', 'data', 'i18n' )
				)
			);
		} finally {
			FurniC_Planner_Config::$language = $before;
		}
	}
	/** 2.2.0 (G1, G3) : clés ajoutées par une extension ; celles de la 2D restent intactes, de même que les clés que la 2D
	 * peut ajouter plus tard ou sous condition ($reserved). */
	static function planner_extend( $base, $filtered, $reserved = array() ) {
		if ( ! is_array( $filtered ) ) {
			return $base;
		}
		foreach ( $filtered as $k => $v ) {
			if ( ! array_key_exists( $k, $base ) && ! in_array( $k, $reserved, true ) ) {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}
	/** 2.2.0 : appel du filtre d'une extension ; une erreur de l'extension ne casse pas le simulateur (valeur
	 * d'origine). */
	static function planner_safe( $run, $fallback ) {
		try {
			return $run();
		} catch ( Throwable $e ) {
			return $fallback;
		}
	}
	/** 2.2.0 (G2) : choix d'une extension (objet JSON de 8 Ko au plus), sinon tableau vide ; jamais interprétés. */
	static function planner_extensions( $raw ) {
		if ( ! is_array( $raw ) || ! $raw || array_keys( $raw ) === range( 0, count( $raw ) - 1 ) ) {
			return array();
		}
		$json = wp_json_encode( $raw );
		return is_string( $json ) && strlen( $json ) <= 8192 ? $raw : array();
	}
	/** 2.0.0-rc7 (D14) : résumé du plan par clés du catalogue, dans la langue du site (ou $lang) ; site en français :
	   texte identique à la rc6. */
	static function planner_summary( $plan, $lang = null ) {
		$lang = is_string( $lang ) && $lang !== '' ? $lang : FurniC_Planner_Config::site_language();
		$t    = function ( $k, $v = array() ) use ( $lang ) {
			return FurniC_Planner_Config::message( $k, $v, $lang );
		};
		$s    = ( self::planner_modified( $plan ) ? $t( 'summary_modified' ) . ' ' : '' ) . $t(
			'summary_plan',
			array(
				'id' => $plan['productId'],
				'w'  => $plan['room']['w'],
				'h'  => $plan['room']['h'],
			)
		) . ( ! empty( $plan['finish'] ) ? ' ' . $t( 'summary_finish', array( 'finish' => $plan['finish'] ) ) : '' );
		if ( ! empty( $plan['example'] ) ) {
			$s .= "\n" . $t( 'summary_example', array( 'ref' => $plan['example']['source_product'] ?:
				$t( 'summary_library' ) ) );
		}
		if ( ! empty( $plan['custom_shape'] ) && is_string( $plan['custom_shape'] ) ) {
			$s .= "\n" . $plan['custom_shape'];
		}
		/* 1.10.0-rc1 */foreach ( $plan['pieces'] as $p ) {
			$s .= "\n" . $t(
				'summary_piece',
				array(
					'label' => $p['label'],
					'ref'   => $p['ref'],
					'w'     => $p['w'],
					'd'     => $p['d'],
					'x'     => $p['x'],
					'y'     => $p['y'],
					'rot'   => $p['rot'],
				)
			);
		}
		foreach ( FurniC_Plan_Usage::warnings( $plan['pieces'] ) as $warning ) {
			$w  = FurniC_Planner_Config::describe( $warning );
			$s .= "\n" . $t( 'summary_warning', array( 'text' => $w ? $t( $w['key'], $w['values'] ) : $warning ) );
		}
		foreach ( $plan['zones'] as $z ) {
			$s .= "\n" . $t(
				'summary_zone',
				array(
					'label' => $z['label'],
					'data'  => wp_json_encode( $z, JSON_UNESCAPED_UNICODE ),
				)
			);
		}
		return $s;
	}
	/* ---------- 2.0.0-rc1 (séparation, D4) : données du simulateur, déplacées depuis trait-api.php (même contenu)
	   ---------- */
	static function planner_product( $req ) {
		$res = self::planner_native_data( $req );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res->get_data();
		if ( ! $data['modules'] && ! $data['composition'] && ! $data['layout'] ) {
			$p        = wc_get_product( (int) $data['id'] );
			$template = FurniC_Planner_Config::template( __CLASS__, $p );/* 2.0.0-rc7 (D5) : catégories de la 2D */
			if ( $template ) {
				$data['modules'] = $template['modules'];
				$data['example'] = $template['example'];
			}
		}
		/* 1.9.0-rc2 : modèles réglés et places des produits du même modèle (rien n'est ajouté si le produit n'a pas de
		   réglage) */
		$data = FurniC_Planner_Presets::extend( __CLASS__, $data );
		/* 2.2.0 (G1) : données d'une extension pour ce produit (clés ajoutées seulement) */
		if ( function_exists( 'has_filter' ) && has_filter( 'furnic_planner_product_data' ) ) {
			$data = self::planner_extend(
				$data,
				self::planner_safe(
					function () use ( $data ) {
						return apply_filters( 'furnic_planner_product_data', $data, wc_get_product( (int) $data['id'] ) );
					},
					$data
				),
				array( 'layout', 'modules', 'composition', 'linked', 'shape_modules', 'shapes', 'presets', 'example', 'custom_shape', 'start' )
			);
		}
		return rest_ensure_response( $data );
	}
	static function planner_native_data( $req ) {
		$id = absint( $req->get_param( 'product_id' ) );
		$p  = self::public_product( $id );
		if ( ! $p || $p->get_status() !== 'publish' || ! $p->is_visible() ) {
			return FurniC_Planner_Server::error( 'furnic_invalid_product', 'product_missing', 404 );/* 2.0.0-rc7 (D18) */
		}
		return rest_ensure_response( self::planner_native_product( $p ) );
	}
	/** rc102 : données du simulateur d'un produit déjà chargé (sans contrôle de visibilité : l'écran
	   d'administration lit aussi les produits non publics). */
	static function planner_native_product( $p ) {
		$id       = $p->get_id();
		$layout   = FurniC_Product_Pieces::layout( $p );/* rc100 : lecteur unique (méta du plugin, puis fiche produit) */
		$layout   = is_array( $layout ) ? $layout : array();
		$shape    = in_array( ( $layout['shape'] ?? '' ), array( 'L', 'U' ), true ) ? $layout['shape'] : '';
		$verified = ( $layout['verified'] ?? '' ) === 'yes';
		$sides    = array();
		if ( $shape && $verified ) {
			foreach ( ( $shape === 'U' ? array( 'a', 'b', 'c' ) : array( 'a', 'b' ) ) as $key ) {
				$v = $layout[ $key ] ?? '';
				if ( ! is_numeric( $v ) || (float) $v <= 0 ) {
					$verified = false;
					break;
				}
				$sides[ $key ] = (float) $v;
			}
		}
		$modules = array();
		$raw     = FurniC_Product_Pieces::modules( $p );
		// Independent sofa libraries also apply to classic compositions.
		$modular = FurniC_Product_Pieces::modular( $p );
		if ( is_array( $raw ) ) {
			foreach ( array_slice( $raw, 0, FurniC_Product_Pieces::limit( 'pieces' ) ) as $r ) {
				if ( ! $modular && ( ! is_array( $r ) || ( $r['type'] ?? '' ) !== 'seat' ) ) {
					continue;
				}
				if ( ! is_array( $r ) ) {
					continue;
				}
				foreach ( array( 'w', 'd' ) as $dimension ) {
					$r[ $dimension ] = str_replace( ',', '.', (string) ( $r[ $dimension ] ?? 0 ) );
				}
				$w   = (float) ( $r['w'] ?? 0 );
				$d   = (float) ( $r['d'] ?? 0 );
				$qty = min( 20, absint( $r['qty'] ?? 0 ) );
				if ( $w <= 0 || $d <= 0 || ! is_finite( $w ) || ! is_finite( $d ) || $w > 500 || $d > 500 ||
					( ( $r['plan_available'] ?? 'yes' ) === 'no' && ! $qty ) ) {
					continue;
				}
				$type      = in_array( ( $r['type'] ?? '' ), array( 'seat', 'middle', 'end', 'corner', 'coffee', 'dormeuse',
					'other' ), true ) ? $r['type'] : 'other';
				$modules[] = self::planner_measure_rules( $r ) + self::planner_rules( $r ) + array(
					'ref'        => sanitize_text_field( (string) ( $r['ref'] ?? '' ) ),
					'label'      => sanitize_text_field( (string) ( $r['label'] ?? $type ) ),
					'type'       => $type,
					'w'          => $w,
					'd'          => $d,
					'qty'        => $qty,
					'max'        => ( $r['plan_available'] ?? 'yes' ) === 'no' ? $qty : max( 1, $qty, min( 99, absint( $r['max'] ??
						max( 1, $qty ) ) ) ),
					'width_edit' => ( $r['width_edit'] ?? 'no' ) === 'yes' && $type !== 'coffee',
					'depth_edit' => ( $r['depth_edit'] ?? 'no' ) === 'yes' && $type === 'dormeuse',
					'standalone' => $type === 'seat' || ( $r['standalone'] ?? 'no' ) === 'yes',
					'plan_order' => max( 1, absint( $r['plan_order'] ?? ( count( $modules ) + 1 ) ) ),
					'plan_side'  => in_array( ( $r['plan_side'] ?? 'auto' ), array( 'left', 'top', 'right', 'free', 'auto' ), true ) ?
						( $r['plan_side'] ?? 'auto' ) : 'auto',
				);
			}
		}
		$composition = array();
		$rows        = FurniC_Product_Composition::rows( $p );
		if ( is_array( $rows ) ) {
			foreach ( array_slice( $rows, 0, 30 ) as $r ) {
				if ( ! is_array( $r ) ) {
					continue;
				}
				$w   = (float) ( $r['l'] ?? 0 );
				$d   = (float) ( $r['d'] ?? 0 );
				$qty = min( 20, absint( $r['qty'] ?? 0 ) );
				if ( $w > 0 && $d > 0 && $qty ) {
					$composition[] = array(
						'label' => sanitize_text_field( (string) ( $r['type'] ?? 'Élément' ) ),
						'w'     => $w,
						'd'     => $d,
						'qty'   => $qty,
					);
				}
			}
		}
		if ( $composition && $modules ) {
			$expected = array();
			$actual   = array();
			foreach ( $composition as $c ) {
				$key              = $c['w'] . ':' . $c['d'];
				$expected[ $key ] = ( $expected[ $key ] ?? 0 ) + $c['qty'];
			}
			foreach ( $modules as $m ) {
				if ( $m['qty'] ) {
					$key            = $m['w'] . ':' . $m['d'];
					$actual[ $key ] = ( $actual[ $key ] ?? 0 ) + $m['qty'];
				}
			}
			ksort( $expected );
			ksort( $actual );
			if ( $expected !== $actual && array_filter(
				$modules,
				function ( $m ) {
					return $m['type'] === 'seat';
				}
			) ) {
				$modules = array();
			}
		}
		return array(
			'id'          => $id,
			'name'        => $p->get_name(),
			'layout'      => ( $verified && $shape ) ? array(
				'shape'      => $shape,
				'sides'      => $sides,
				'seat_depth' => is_numeric( $layout['seat_depth'] ?? null ) ? (float) $layout['seat_depth'] : null,
			) : null,
			'modules'     => $modules,
			'composition' => $composition,
		);
	}
	static function public_product( $id ) {
		$id = absint( $id );
		$p  = $id && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
		return $p && $p->get_status() === 'publish' && $p->is_visible() && ( ! function_exists( 'post_password_required' ) ||
			! post_password_required( $id ) ) ? $p : null;
	}
}
