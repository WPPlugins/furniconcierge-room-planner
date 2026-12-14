<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 1.9.0-rc3 (« C, Réalise » du 2026-11-18) : éditeur glisser-déposer de l'écran « Pièces du simulateur »
 * (fiche d'un produit). On dessine soit la composition de la fiche (quantités = pièces dessinées ; plan de départ
 * du client = positions dessinées), soit un modèle ajouté (positions exactes, pièces séparées comprises). Pièces
 * : celles du produit, les places des produits reliés (modèles seulement) et les pièces standards (copiées dans le
 * produit avec leur lien, FurniC_Planner_Standard::module). Enregistrement tout ou rien : le dessin est contrôlé par
 * la vraie vérification du simulateur (planner_check) sur un brouillon, avant toute écriture. Données de la fiche produit jamais
 * modifiées (FurniC_Planner_Piece_Editor::write).
 */
final class FurniC_Planner_Editor {
	const NONCE      = 'furnic_pieces_editor';
	const START      = '_' . FurniC_Product_Pieces::PREFIX . '_start';
	const MAX_PIECES = 60;

	/** Plan de départ dessiné (méta), nettoyé : [['ref','x','y','rot']…] ou null. */
	static function start( $p ) {
		$v = is_object( $p ) && is_callable( array( $p, 'get_meta' ) ) ? $p->get_meta( self::START, true ) : null;
		if ( ! is_array( $v ) || ! is_array( $v['pieces'] ?? null ) ) {
			return null;
		}
		$out = array();
		foreach ( $v['pieces'] as $r ) {
			if ( ! is_array( $r ) || ! is_string( $r['ref'] ?? null ) || ! in_array( $r['rot'] ?? null, array( 0, 90, 180, 270 ),
				true ) ) {
				return null;
			}
			foreach ( array( 'x', 'y' ) as $k ) {
				if ( ! is_numeric( $r[ $k ] ?? null ) || (float) $r[ $k ] < 0 || (float) $r[ $k ] > 1200 ) {
					return null;
				}
			}
			$out[] = array(
				'ref' => $r['ref'],
				'x'   => 0 + $r['x'],
				'y'   => 0 + $r['y'],
				'rot' => $r['rot'],
			);
		}
		return $out && count( $out ) <= self::MAX_PIECES ? $out : null;
	}

	/**
	 * Après toute écriture des pièces (pièce modifiée, mise à jour depuis la
	 * bibliothèque…), le plan de départ dessiné est revérifié par planner_check ; s'il ne correspond plus (mesures,
	 * quantités, règles d'usage), il est retiré : le client retrouve la pose automatique. Retourne true si un plan a
	 * été retiré.
	 */
	static function revalidate_start( $p ) {
		$st = self::start( $p );
		if ( ! $st ) {
			return false;
		}
		$app            = FurniC_Planner_Engine::class;
		$data            = $app::planner_native_product( $p );
		$data['example'] = null;
		$by              = array();
		foreach ( $data['modules'] as $m ) {
			$by[ $m['ref'] ] = $m;
		}
		$raw  = array(
			'version'   => 2,
			'productId' => (int) $p->get_id(),
			'room'      => array(
				'w' => 1200,
				'h' => 1200,
			),
			'zones'     => array(),
			'example'   => null,
			'pieces'    => array(),
		);
		$need = array();
		foreach ( $data['modules'] as $m ) {
			$need[ $m['ref'] ] = (int) $m['qty'];
		}
		$got = array();
		$ok   = true;
		$W    = 0;
		$H    = 0;
		foreach ( $st as $i => $q ) {
			if ( ! isset( $by[ $q['ref'] ] ) ) {
				$ok = false;
				break;
			}
			$m               = $by[ $q['ref'] ];
			$got[ $q['ref'] ] = ( $got[ $q['ref'] ] ?? 0 ) + 1;
			$b                = self::box(
				array(
					'x'   => $q['x'],
					'y'   => $q['y'],
					'w'   => (float) $m['w'],
					'd'   => (float) $m['d'],
					'rot' => $q['rot'],
				)
			);
			$W                = max( $W, $b[2] );
			$H                = max( $H, $b[3] );
			$raw['pieces'][]  = array(
				'id'  => $i + 1,
				'ref' => $q['ref'],
				'w'   => (float) $m['w'],
				'd'   => (float) $m['d'],
				'x'   => $q['x'] + 20.0,
				'y'   => $q['y'] + 20.0,
				'rot' => $q['rot'],
			);
		}
		if ( $ok ) {
			$need = array_filter( $need );
			ksort( $need );
			ksort( $got );
			$ok = $need === $got && $W <= 1160 && $H <= 1160;
		}
		if ( $ok ) {
			$raw['room'] = array(
				'w' => max( 150, ceil( $W ) + 40 ),
				'h' => max( 150, ceil( $H ) + 40 ),
			);
			$ok          = ! is_wp_error( $app::planner_check( $raw, (int) $p->get_id(), $data ) );
		}
		if ( $ok ) {
			return false;
		}
		$p->delete_meta_data( self::START );
		$p->save();
		return true;
	}
	/* ---------- enregistrement ---------- */
	/** Dessin reçu (JSON) → [cible, nom, pièces] ou erreur. */
	static function read( $json ) {
		$d = is_array( $json ) ? $json : FurniC_Planner_Input::drawing( $json );/* 2.3.15 : JSON borné et nettoyé (clés connues) */
		if ( ! is_array( $d ) || ! is_array( $d['pieces'] ?? null ) ) {
			return 'drawing';
		}
		$target = is_string( $d['target'] ?? null ) && preg_match( '/^(sheet|new|m[0-9]{1,6})$/D', $d['target'] ) ?
			$d['target'] : '';
		if ( $target === '' ) {
			return 'drawing';
		}
		$ps = array();
		foreach ( $d['pieces'] as $r ) {
			if ( ! is_array( $r ) || ! is_string( $r['ref'] ?? null ) || ! in_array( $r['rot'] ?? null, array( 0, 90, 180, 270 ),
				true ) ) {
				return 'drawing';
			}
			foreach ( array( 'w', 'd', 'x', 'y' ) as $k ) {
				if ( ! is_numeric( $r[ $k ] ?? null ) || ! is_finite( (float) $r[ $k ] ) ) {
					return 'drawing';
				}
			}
			$ps[] = array(
					'ref'  => mb_substr( $r['ref'], 0, 120 ),
					'w'    => round( (float) $r['w'], 2 ),
					'd'    => round( (float) $r['d'], 2 ),
					'x'    => round( (float) $r['x'], 2 ),
					'y'    => round( (float) $r['y'], 2 ),
					'rot'  => $r['rot'],
					'from' => is_string( $r['from'] ?? null ) ? mb_substr( $r['from'], 0, 120 ) : '',
						/* 1.9.0-rc7 : copie du produit remplacée par une nouvelle mesure */
				);
		}
		if ( ! $ps ) {
			return 'empty';
		}
		if ( count( $ps ) > self::MAX_PIECES ) {
			return 'too_many';
		}
		return array(
			'target' => $target,
			'name'   => mb_substr( trim( sanitize_text_field( is_scalar( $d['name'] ?? null ) ? (string) $d['name'] : '' ) ), 0,
				60 ),
			'pieces' => $ps,
		);
	}
	/**
	 * Dessin → plan contrôlé, sans écriture : ['errors'=>[code…], 'record'=>config des pièces, 'plan'=>pièces
	 * [ref,x,y,rot] ramenées à l'origine, 'counts'=>[ref=>n], 'added'=>bool].
	 */
	static function plan( $p, $draw ) {
		$app = FurniC_Planner_Engine::class;
		$rec = FurniC_Planner_Piece_Editor::base( $p );
		if ( ! empty( $draw['force_modular'] ) ) {
			$rec['mode'] = 'modular';
		}
		/* 1.11.0-rc1 : mode modulaire vérifié sur le brouillon, rien n'est écrit avant */$modules = $rec['modules'];
		$sheet = $draw['target'] === 'sheet';
		$byRef = array();
		foreach ( $modules as $i => $r ) {
			if ( is_array( $r ) ) {
				$byRef[ (string) ( $r['ref'] ?? '' ) ] = $i;
			}
		}
		$known = $byRef;
		$order  = 1;
		foreach ( $modules as $r ) {
			$order = max( $order, (int) ( $r['plan_order'] ?? 0 ) + 1 );
		}
		/* places des produits reliés (modèles seulement), comme le simulateur */
		$linked = array();
		if ( ! $sheet ) {
			foreach ( FurniC_Planner_Presets::linked_modules( $app, $p, true, array_keys( $byRef ) ) as $m ) {
				$linked[ $m['ref'] ] = $m;
			}
		}
		$errors = array();
		$added  = false;
		$ps     = array();
		$from   = array();
		foreach ( $draw['pieces'] as $q ) {
			$ref = $q['ref'];
			if ( strpos( $ref, 'std:' ) === 0 ) {
				$s = FurniC_Planner_Standard::get( substr( $ref, 4 ) );
				if ( ! $s ) {
					$errors[] = 'std_missing';
					continue;
				}
				if ( ! FurniC_Planner_Standard::dims_ok( $s, $q['w'], $q['d'] ) ) {
					$errors[] = 'std_size';
					continue;
				}
				$found = null;
				foreach ( $modules as $i => $r ) {
					if ( is_array( $r ) && ( $r['std_id'] ?? '' ) === $s['id'] && (string) ( $r['std_version'] ??
						'' ) === (string) $s['version']/* seule une copie à jour est réutilisée */ &&
						abs( (float) ( $r['w'] ?? 0 ) - $q['w'] ) < .01 && abs( (float) ( $r['d'] ?? 0 ) - $q['d'] ) < .01 ) {
						$found = (string) $r['ref'];
						break;
					}
				}
				if ( $found === null ) {
					$found               = FurniC_Planner_Piece_Editor::ref( '', $s['label'], $modules );
					$modules[]       = FurniC_Planner_Standard::module( $s, $q['w'], $q['d'], $found, $order++ );
					$byRef[ $found ] = count( $modules ) - 1;
					$added           = true;
				}
				if ( ( $q['from'] ?? '' ) !== '' && $q['from'] !== $found ) {
					$from[ $q['from'] ] = $s['id'];
				}
				$ref = $found;
			} elseif ( strpos( $ref, '@' ) === 0 ) {
				if ( $sheet ) {
					$errors[] = 'linked_in_sheet';
					continue;
				}
				if ( ! isset( $linked[ $ref ] ) ) {
					$errors[] = 'piece_missing';
					continue;
				}
			} elseif ( ! isset( $byRef[ $ref ] ) ) {
				$errors[] = 'piece_missing';
				continue;
			}
			$ps[] = array(
				'ref' => $ref,
				'w'   => $q['w'],
				'd'   => $q['d'],
				'x'   => $q['x'],
				'y'   => $q['y'],
				'rot' => $q['rot'],
			);
		}
		if ( $errors ) {
			return array( 'errors' => array_values( array_unique( $errors ) ) );
		}
		$counts = array();
		foreach ( $ps as $q ) {
			$counts[ $q['ref'] ] = ( $counts[ $q['ref'] ] ?? 0 ) + 1;
		}
		foreach ( $modules as $i => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$ref     = (string) ( $r['ref'] ?? '' );
			$n        = $counts[ $ref ] ?? 0;
			$isNewStd = ! empty( $r['std_id'] ) && ! isset( $known[ $ref ] );
			if ( $isNewStd && $n > (int) ( $r['max'] ?? 1 ) ) {
				$modules[ $i ]['max'] = (string) $n;
			} elseif ( $n > max( (int) ( $r['max'] ?? 1 ), $sheet ? 0 : (int) ( $r['qty'] ?? 0 ) ) ) {
				$errors[] = 'qty_max';/* maximum jamais relevé sans le dire */
			}
			if ( $sheet ) {
				$modules[ $i ]['qty'] = (string) $n;
			}
		}
		foreach ( $linked as $ref => $m ) {
			if ( ( $counts[ $ref ] ?? 0 ) > $m['max'] ) {
				$errors[] = 'qty_max';
			}
		}
		if ( $errors ) {
			return array( 'errors' => array_values( array_unique( $errors ) ) );
		}
		/* 1.9.0-rc7 : la copie avec lien remplacée par une nouvelle mesure est retirée si plus rien
		ne l'utilise (ni ce dessin, ni la fiche, ni un autre modèle ajouté) ; sinon elle resterait proposée au client
		(quantité 0, maximum gardé). Seulement une copie de la même pièce standard ; les pièces saisies dans le tableau
		ne sont jamais retirées ici. */
		if ( $from ) {
			$keep = array();
			foreach ( FurniC_Planner_Presets::get( $p )['custom'] as $m ) {
				if ( ( $m['id'] ?? '' ) !== $draw['target'] ) {
					foreach ( ( $m['items'] ?? array() ) as $it ) {
						$keep[ (string) ( $it['ref'] ?? '' ) ] = true;
					}
				}
			}
			foreach ( $modules as $i => $r ) {
				$ref = is_array( $r ) ? (string) ( $r['ref'] ?? '' ) : '';
				if ( ! isset( $from[ $ref ] ) || ( $r['std_id'] ?? '' ) !== $from[ $ref ] || isset( $counts[ $ref ] ) ||
					isset( $keep[ $ref ] ) || ! isset( $known[ $ref ] ) ) {
					continue;
				}
				if ( $sheet || (int) ( $r['qty'] ?? 0 ) === 0 ) {
					unset( $modules[ $i ] );
					$added = true;
				}
			}
			$modules = array_values( $modules );
		}
		$rec['modules'] = $modules;
		/* fiche → composition vendue recalculée comme write() ; modèle → composition et
		   forme L / U inchangées */
		if ( $sheet ) {
			$rec['composition'] = FurniC_Planner_Templates::composition( $rec );
			$rec['layout']      = array();
		}
		$prep = FurniC_Product_Pieces::prepare( $rec );
		if ( $prep['errors'] ) {
			return array( 'errors' => array( 'pieces' ) );
		}
		/* brouillon lu comme le simulateur, puis vraie vérification du plan (positions ramenées à 20 cm des murs) */
		$data            = $app::planner_native_product( new FurniC_Pieces_Draft( $prep['record'] ) );
		$data['example'] = null;
		if ( $linked ) {
			$data['linked'] = array_values( $linked );
		}
		$minX = min(
			array_map(
				function ( $q ) {
					return self::box( $q )[0];
				},
				$ps
			)
		);
		$minY = min(
			array_map(
				function ( $q ) {
						return self::box( $q )[1];
				},
				$ps
			)
		);
		$W    = 0;
		$H    = 0;
		foreach ( $ps as $i => $q ) {
			$ps[ $i ]['x'] = round( $q['x'] - $minX, 2 );
			$ps[ $i ]['y'] = round( $q['y'] - $minY, 2 );
			$b             = self::box( $ps[ $i ] );
			$W             = max( $W, $b[2] );
			$H             = max( $H, $b[3] );
		}
		if ( $W > 1160 || $H > 1160 ) {
			return array( 'errors' => array( 'too_big' ) );
		}
		$raw = array(
			'version'   => 2,
			'productId' => (int) $p->get_id(),
			'room'      => array(
				'w' => max( 150, ceil( $W ) + 40 ),
				'h' => max( 150, ceil( $H ) + 40 ),
			),
			'zones'     => array(),
			'example'   => null,
			'pieces'    => array(),
		);
		foreach ( $ps as $i => $q ) {
			$raw['pieces'][] = array(
				'id'  => $i + 1,
				'ref' => $q['ref'],
				'w'   => $q['w'] + 0.0,
				'd'   => $q['d'] + 0.0,
				'x'   => $q['x'] + 20.0,
				'y'   => $q['y'] + 20.0,
				'rot' => $q['rot'],
			);
		}
		$chk = $app::planner_check( $raw, (int) $p->get_id(), $data );
		if ( is_wp_error( $chk ) ) {
			return array(
				'errors'  => array( 'check' ),
				'message' => $chk->get_error_message(),
			);
		}
		return array(
			'errors' => array(),
			'record' => $prep['record'],
			'plan'   => array_map(
				function ( $q ) {
					return array(
						'ref' => $q['ref'],
						'x'   => $q['x'],
						'y'   => $q['y'],
						'rot' => $q['rot'],
					);
				},
				$ps
			),
			'counts' => $counts,
			'added'  => $added,
		);
	}
	/** Emprise [x, y, droite, bas] d'une pièce posée (rotation 90 / 270 : largeur et profondeur échangées). */
	static function box( $q ) {
		$sw = in_array( $q['rot'], array( 90, 270 ), true );
		$w  = $sw ? $q['d'] : $q['w'];
		$d  = $sw ? $q['w'] : $q['d'];
		return array( $q['x'], $q['y'], $q['x'] + $w, $q['y'] + $d );
	}
	/** Écriture après contrôle. */
	static function save( $p, $draw ) {
		$pl = self::plan( $p, $draw );
		if ( $pl['errors'] ) {
			return $pl;
		}
		$warnings = array();
		/* écriture des pièces (composition de la fiche, pièce standard ajoutée,
		passage en modulaire) sur un produit de la fiche produit → copie dans le simulateur seulement après confirmation ; avis
		de copie ensuite */
		$copy = FurniC_Planner_Piece_Editor::premium( $p ) && ( $draw['target'] === 'sheet' || $pl['added'] ||
			! empty( $draw['force_modular'] ) );
		if ( $copy && FurniC_Planner_Piece_Editor::premium_refused( $p ) ) {
			return array( 'errors' => array( 'premium_confirm' ) );
		}
		if ( $draw['target'] === 'sheet' ) {
			$w = FurniC_Planner_Piece_Editor::write( $p, $pl['record'] );
			if ( $w['errors'] ) {
				return array( 'errors' => array( 'pieces' ) );
			}
			$warnings = array_merge( $w['warnings'], $warnings );
			$p         = wc_get_product( $p->get_id() ) ?: $p;
			$p->update_meta_data(
				self::START,
				array(
					'version' => 1,
					'pieces'  => $pl['plan'],
				)
			);
			$p->save();
			if ( $copy && FurniC_Product_Pieces::own( $p ) ) {
				$warnings[] = array( 0, 'premium_copied' );/* avis seulement si la copie a eu lieu */
			}
			return array(
				'errors'   => array(),
				'warnings' => $warnings,
			);
		}
		$cfg = FurniC_Planner_Presets::get( $p );
		$i   = null;
		foreach ( $cfg['custom'] as $k => $m ) {
			if ( $m['id'] === $draw['target'] ) {
				$i = $k;
			}
		}
		if ( $draw['target'] !== 'new' && $i === null ) {
			return array( 'errors' => array( 'model_missing' ) );
		}
		$name = $draw['name'] !== '' ? $draw['name'] : ( $i !== null ? $cfg['custom'][ $i ]['name'] : '' );
		if ( $name === '' ) {
			return array( 'errors' => array( 'name' ) );
		}
		if ( $i === null && count( $cfg['custom'] ) >= FurniC_Planner_Presets::MAX_CUSTOM ) {
			return array( 'errors' => array( 'custom_many' ) );
		}
		if ( $pl['added'] ||
			! empty( $draw['force_modular'] )/* 1.11.0-rc1 : mode modulaire écrit avec le modèle (composition et forme
   gardées) */ ) {
			$sv = FurniC_Product_Pieces::save( $p, $pl['record'] );
			if ( is_wp_error( $sv ) ) {
				return array( 'errors' => array( 'pieces' ) );
			}
			$p = wc_get_product( $p->get_id() ) ?: $p;
		}/* pièce standard ajoutée (quantité 0), composition et forme gardées */
		$items = array();
		foreach ( $pl['counts'] as $ref => $n ) {
			$items[] = array(
				'ref' => (string) $ref,
				'qty' => $n,
			);
		}
		$model = array(
			'id'      => $i !== null ? $cfg['custom'][ $i ]['id'] : '',
			'name'    => $name,
			'layout'  => $i !== null ? $cfg['custom'][ $i ]['layout'] : 'face',
			'passage' => $i !== null ? $cfg['custom'][ $i ]['passage'] : FurniC_Planner_Presets::PASSAGE_MIN,
			'items'   => $items,
			'pos'     => $pl['plan'],
		);
		if ( $i === null ) {
			$ids = array_column( $cfg['custom'], 'id' );for ($k = 1;in_array( 'm' . $k, $ids, true );$k++);
			$model['id']     = 'm' . $k;
			$cfg['custom'][] = $model;
		} else {
			$cfg['custom'][ $i ] = $model;
		}
		if ( $copy && FurniC_Product_Pieces::own( $p ) ) {
			$warnings[] = array( 0, 'premium_copied' );
		}
		FurniC_Planner_Presets::save( $p, $cfg );
		return array(
			'errors'   => array(),
			'warnings' => $warnings,
			'model'    => $model['id'],
		);
	}

	/* ---------- gestionnaire (admin-post) ---------- */
	static function key() {
		return 'furnic_editor_flash_' . get_current_user_id();
	}
	static function post() {
		/* 1.11.0-rc1 : « ajax » = réponse JSON affichée dans la carte de l'éditeur, sans rechargement ; « switch_mode
		» = passer le produit en mode modulaire puis enregistrer (décision du propriétaire du 2026-11-20 : proposé, jamais
		automatique) ; mode rétabli si le dessin est refusé. Sans « ajax » : comportement d'avant (redirection). */
		$ajax = ! empty( $_POST['ajax'] );
		$deny = function ( $t ) use ( $ajax ) {
			if ( $ajax ) {
				wp_send_json_error( array( 'errors' => array( $t ) ), 403 );
			}
			wp_die( esc_html( $t ), '', array( 'response' => 403 ) );
		};
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) ) {
			$deny( __( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$id = FurniC_Planner_Pieces_Admin::id( $_POST['product'] ?? 0 );
		$p  = $id ? wc_get_product( $id ) :
			null;
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! $p || ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) ||
			! current_user_can( 'edit_product', $id ) ) {
			$deny( __( 'Not allowed to edit this product.', 'furniconcierge-room-planner' ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$clean = FurniC_Planner_Input::drawing( is_string( $_POST['drawing'] ?? null ) ? wp_unslash( $_POST['drawing'] ) : '' );
		$draw  = self::read( $clean ?? '' );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		/* le passage en modulaire est vérifié sur le brouillon avec le dessin (plan()) ;
		rien n'est écrit si le dessin est refusé, et rien n'est écrit deux fois (plus de set_mode puis retour) */
		$switched = is_array( $draw ) && ! empty( $_POST['switch_mode'] ) && ! FurniC_Product_Pieces::modular( $p );
		if ( $switched ) {
			$draw['force_modular'] = true;
		}
		$r = is_array( $draw ) ? self::save( $p, $draw ) : array( 'errors' => array( $draw ) );
		if ( $r['errors'] ) {
			$switched = false;
		}
		if ( $ajax ) {
			$p       = wc_get_product( $id ) ?: $p;
			$classic = ! FurniC_Product_Pieces::modular( $p );
			if ( $r['errors'] ) {
				wp_send_json_error(
					array(
						'errors'  => array_map(
							function ( $c ) use ( $r ) {
								return self::error_text( $c ) . ( $c === 'check' && ( $r['message'] ?? '' ) !== '' ? ' ' . $r['message'] : '' );
							},
							$r['errors']
						),
						'classic' => $classic,
						'premium' => in_array( 'premium_confirm', $r['errors'], true ), /* 1.11.1-rc1 */
					),
					200
				);
			}
			$notes = array( __( 'Drawing saved and checked.', 'furniconcierge-room-planner' ) );
			if ( $switched ) {
				$notes[] = __( 'Simulator mode switched to modular.', 'furniconcierge-room-planner' );
			}
			foreach ( $r['warnings'] ?? array() as $w ) {
				if ( in_array( $w[1], array( 'composition_recalculated', 'classic_ignored', 'start_reset', 'premium_copied' ),
					true ) ) {
					$notes[] = FurniC_Planner_Pieces_Admin::error_text( $w );
				}
			}
			wp_send_json_success(
				array(
					'notices' => $notes,
					'target'  => is_array( $draw ) ? $draw['target'] : '',
					'model'   => $r['model'] ?? '',
					'classic' => $classic,
				)
			);
		}
		set_transient(
			self::key(),
			array(
				'product'  => $id,
				'errors'   => $r['errors'],
				'message'  => $r['message'] ?? '',
				'warnings' => $r['warnings'] ?? array(),
				'drawing'  => $r['errors'] ? ( $clean !== null ? (string) wp_json_encode( $clean ) : '' ) : null,/* 2.3.15 : version nettoyée, jamais la saisie brute */
				'target'   => is_array( $draw ) ? $draw['target'] : '',
			),
			600
		);
		wp_safe_redirect( FurniC_Planner_Pieces_Admin::url( array( 'product' => $id ) ) . '#furnic-editor' );
		exit;
	}
	static function flash( $id ) {
		$k = self::key();
		$v = get_transient( $k );
		if ( ! is_array( $v ) || (int) ( $v['product'] ?? 0 ) !== (int) $id ) {
			return null;
		}
		delete_transient( $k );
		return $v;
	}
	static function error_text( $code ) {
		$l = array(
			'premium_confirm'         => FurniC_Planner_Pieces_Admin::error_text( array( 0, 'premium_confirm' ) ),
			/* 1.11.1-rc1 */'drawing' => __( 'The drawing could not be read: reload the page.', 'furniconcierge-room-planner' ),
			'empty'                   => __( 'Place at least one piece.', 'furniconcierge-room-planner' ),
			'too_many'                => __( 'At most 60 pieces.', 'furniconcierge-room-planner' ),
			'std_missing'             => __( 'A standard piece no longer exists in the library.',
				'furniconcierge-room-planner' ),
			'std_size'                => __( 'A standard piece is outside its allowed measures.',
				'furniconcierge-room-planner' ),
			'linked_in_sheet'         => __(
				'Pieces of a linked product can only be used in an added layout, not in the product page composition.',
				'furniconcierge-room-planner' ),
			'piece_missing'           => __( 'A piece no longer exists: reload the page.', 'furniconcierge-room-planner' ),
			'qty_max'                 => __( 'A piece is used more times than its maximum.', 'furniconcierge-room-planner' ),
			'pieces'                  => __( 'The pieces could not be saved (check the pieces table).',
				'furniconcierge-room-planner' ),
			'too_big'                 => __( 'The drawing is larger than 11.6 m.', 'furniconcierge-room-planner' ),
			'check'                   => __( 'The plan is refused by the simulator check:', 'furniconcierge-room-planner' ),
			'model_missing'           => __( 'This added layout no longer exists.', 'furniconcierge-room-planner' ),
			'name'                    => __( 'Give the layout a name.', 'furniconcierge-room-planner' ),
			'custom_many'             => __( 'At most 12 added layouts.', 'furniconcierge-room-planner' ),
		);
		return $l[ $code ] ?? $l['drawing'];
	}

	/* ---------- affichage ---------- */
	static function render( $p ) {
		$app  = FurniC_Planner_Engine::class;
		$f    = self::flash( $p->get_id() );
		$own  = $app::planner_native_product( $p )['modules'];
		$refs = array_map(
			function ( $m ) {
				return (string) $m['ref'];
			},
			$own
		);
		/* 1.9.0-rc7 : lien vers la pièce standard (copie avec lien) transmis à l'éditeur, pour modifier ses mesures dans
		   la plage de la bibliothèque */
		$links = array();
		foreach ( FurniC_Planner_Piece_Editor::base( $p )['modules'] as $r ) {
			if ( is_array( $r ) && ! empty( $r['std_id'] ) ) {
				$links[ (string) ( $r['ref'] ?? '' ) ] = (string) $r['std_id'];
			}
		}
		foreach ( $own as $k => $m ) {
			if ( isset( $links[ (string) $m['ref'] ] ) ) {
				$own[ $k ]['std_id'] = $links[ (string) $m['ref'] ];
			}
		}
		$cfg    = FurniC_Planner_Presets::get( $p );
		$linked = FurniC_Planner_Presets::linked_modules( $app, $p, true, $refs );
		$std    = array_values( FurniC_Planner_Standard::all() );
		$models = array_map(
			function ( $m ) {
				return array(
					'id'      => $m['id'],
					'name'    => $m['name'],
					'layout'  => $m['layout'],
					'passage' => $m['passage'],
					'items'   => $m['items'],
					'pos'     => $m['pos'] ?? null,
				);
			},
			$cfg['custom']
		);
		$data   = array(
			'own'     => $own,
			'linked'  => $linked,
			'std'     => $std,
			'start'   => self::start( $p ),
			'models'  => $models,
			'retry'   => $f && $f['errors'] ? array(
				'target'  => $f['target'],
				'drawing' => $f['drawing'],
			) : null,
			'mode'    => FurniC_Product_Pieces::modular( $p ) ? 'modular' : 'classic', /* 1.11.0-rc1 */
			'premium' => FurniC_Planner_Piece_Editor::premium( $p ) ? FurniC_Planner_Piece_Editor::premium_warning() : '',
				/* 1.11.1-rc1 */
			'i18n'    => array(
				/* 1.11.0-rc1 : brouillon non enregistré, mode classique, enregistrement sans rechargement */
				'unsaved'     => __( 'Unsaved changes', 'furniconcierge-room-planner' ),
				'classic'     => __(
					'This product is in classic mode: corners, extensions and other joined pieces need the modular mode.',
					'furniconcierge-room-planner' ),
				'switch'      => __( 'Switch to modular mode and save', 'furniconcierge-room-planner' ),
				'saving'      => __( 'Saving…', 'furniconcierge-room-planner' ),
				'failed'      => __( 'Saving failed: reload the page and try again.', 'furniconcierge-room-planner' ),
				'notsaved'    => __( 'Nothing was saved:', 'furniconcierge-room-planner' ),
				'sheet'       => __( 'Product page composition', 'furniconcierge-room-planner' ),
				'new'         => __( 'New added layout', 'furniconcierge-room-planner' ),
				'own'         => __( 'Pieces of the product', 'furniconcierge-room-planner' ),
				'linked'      => __( 'Linked products', 'furniconcierge-room-planner' ),
				'std'         => __( 'Standard pieces', 'furniconcierge-room-planner' ),
				/* translators: 1: number of pieces, 2: plan measures */
				'ok'          =>__( 'Valid plan · %1$d pieces · %2$s cm',
					'furniconcierge-room-planner' ),
				'empty'       => __( 'Drag pieces onto the plan.', 'furniconcierge-room-planner' ),
				'rotate'      => __( 'Rotate 90°', 'furniconcierge-room-planner' ),
				'remove'      => __( 'Remove', 'furniconcierge-room-planner' ),
				'undo'        => __( 'Undo', 'furniconcierge-room-planner' ),
				'redo'        => __( 'Redo', 'furniconcierge-room-planner' ),
				'add'         => __( 'Add', 'furniconcierge-room-planner' ),
				'size'        => __( 'Size', 'furniconcierge-room-planner' ),
				'max'         => __( 'Maximum reached for this piece.', 'furniconcierge-room-planner' ),
				'linkedSheet' => __( 'Linked products: added layouts only.', 'furniconcierge-room-planner' ),
				'stale'       => __( 'The saved drawing no longer matches the pieces: the automatic layout is shown.',
					'furniconcierge-room-planner' ),
				/* 1.9.0-rc7 : pièces dessinées, cotes, panneau de la pièce sélectionnée, double-clic */
				'dims'        => __( 'Dimensions', 'furniconcierge-room-planner' ),
				/* 2.3.0 : dire qu'on ajoute une pièce de plus, et où elle va */
				'dblclick'    => __( 'Drag a piece onto the plan or double-click it: one more piece is added, joined to the selected piece (no piece selected: at the end of the composition). To change the order, drag the pieces on the plan.',
					'furniconcierge-room-planner' ),
				'width'       => __( 'Width', 'furniconcierge-room-planner' ),
				'depth'       => __( 'Depth', 'furniconcierge-room-planner' ),
				/* translators: 1: minimum measure, 2: maximum measure */
				'between'     =>__( 'from %1$s to %2$s cm',
					'furniconcierge-room-planner' ),
				/* translators: 1: minimum measure, 2: maximum measure */
				'range'       =>__(
					'Outside the allowed measures (%1$s to %2$s cm): measure kept.', 'furniconcierge-room-planner' ),
				'fixed'       => __( 'Measures of this product piece: change them in the pieces table below.',
					'furniconcierge-room-planner' ),
				'refused'     => __( 'This measure no longer fits the joined pieces: measure kept.',
					'furniconcierge-room-planner' ),
				'name'        => __( 'Layout name', 'furniconcierge-room-planner' ),
			),
			'defs'    => FurniC_Plan_Symbols::defs(),
		);
		echo '<span id="furnic-editor" class="furnic-pieces-anchor"></span>';/* 1.9.0-rc9 : titre porté par la rubrique «
   Éditeur visuel » */
		if ( $f && ! $f['errors'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Drawing saved and checked.',
				'furniconcierge-room-planner' ) . '</p></div>';
			foreach ( $f['warnings'] as $w ) {
				if ( in_array( $w[1], array( 'composition_recalculated', 'classic_ignored', 'start_reset' ), true ) ) {
					echo '<div class="notice notice-info"><p>' . esc_html( FurniC_Planner_Pieces_Admin::error_text( $w ) ) .
						'</p></div>';
				}
			}
		}
		if ( $f && $f['errors'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Nothing was saved:', 'furniconcierge-room-planner' ) .
				wp_kses( FurniC_Docs::what_to_do( 'room-planner/editeur-visuel' ), FurniC_Docs::allowed_html() ) . '</p><ul>';
			foreach ( $f['errors'] as $c ) {
				echo '<li>' . esc_html( self::error_text( $c ) . ( $c === 'check' ? ' ' . $f['message'] : '' ) ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '<div class="furnic-editor" data-editor="' . esc_attr( wp_json_encode( $data ) ) . '"><noscript>' . esc_html__(
			'The visual editor needs JavaScript; the tables below remain available.', 'furniconcierge-room-planner' ) .
			'</noscript></div>';
		echo '<form method="post" class="furnic-editor-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'"><input type="hidden" name="action" value="furnic_pieces_editor"><input type="hidden" name="product" value="' .
			(int) $p->get_id() . '"><input type="hidden" name="drawing" value="">';
		wp_nonce_field( self::NONCE );
		echo '<p><button class="button button-primary" disabled>' . esc_html__( 'Save the drawing',
			'furniconcierge-room-planner' ) . '</button></p></form>';
	}
}
