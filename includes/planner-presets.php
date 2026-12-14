<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/planner-standard.php';/* 1.9.0-rc3 : bibliothèque de pièces standards */
require_once __DIR__ . '/planner-names.php';/* 2.0.0-rc9 : « Corriger les noms » */
require_once __DIR__ . '/planner-editor.php';/* 1.9.0-rc3 : éditeur glisser-déposer */
require_once __DIR__ . '/planner-admin-ui.php';/* 1.9.0-rc9 : écrans des pièces au design Paramètres */
require_once __DIR__ . '/planner-shapes.php';/* 1.10.0-rc1 : formes sur mesure (lot 5) */
/**
 * 1.9.0-rc2 (lot 1b, « Réalise » du 2026-11-17) : réglage des modèles prêts à poser du simulateur 2D, par produit.
 * - Modèles automatiques masquables (canapés raccordés : droit, angle, U, avec ou sans méridienne ; ensembles de
 * canapés séparés : en L, en U, face à face).
 * - Modèles ajoutés par le marchand : nom, disposition (L, U, face à face), passage, pièces et quantités.
 * - Produits du même modèle : les places séparées d'un autre produit (ex. canapés séparés d'un modèle pour son ensemble séjour)
 * peuvent être ajoutées au plan. Référence « @<produit>:<pièce> » ; le serveur les contrôle comme les pièces
 * du produit (quantité maximale du produit d'origine). Les modèles sont calculés et vérifiés dans le navigateur
 * (assets/planner/geometry.js, presets) ; un modèle irréalisable n'est pas proposé, et tout plan reste contrôlé
 * par planner_check avant le devis. Le prix n'est pas calculé ici (lot « calcul du prix » à venir). Une seule méta
 * par produit, écrite par l'API CRUD de WooCommerce ; aucune donnée de la fiche produit n'est modifiée.
 */
final class FurniC_Planner_Presets {
	const META        = '_furnic_layout_presets';
	const NONCE       = 'furnic_pieces_presets';
	const KINDS       = array( 'straight', 'straight_chaise', 'corner', 'corner_chaise', 'u', 'u_chaise', 'set_l', 'set_u',
		'set_face' );
	const LAYOUTS     = array( 'L', 'U', 'face' );
	const MAX_CUSTOM  = 12;
	const MAX_LINKED  = 5;
	const PASSAGE_MIN = 150;/* règle d'usage : deux canapés face à face, 150 cm libres au minimum */
	const PASSAGE_MAX = 400;

	/** Réglages enregistrés, nettoyés : ['hidden'=>[kind…],
	   'custom'=>[[id,name,layout,passage,items=>[[ref,qty]…]]…], 'linked'=>[id…]]. */
	static function get( $p ) {
		$raw    = is_object( $p ) && is_callable( array( $p, 'get_meta' ) ) ? $p->get_meta( self::META, true ) : null;
		$raw    = is_array( $raw ) ? $raw : array();
		$hidden = array_values( array_intersect( self::KINDS, is_array( $raw['hidden'] ?? null ) ? $raw['hidden'] :
			array() ) );
		$linked = array();
		foreach ( is_array( $raw['linked'] ?? null ) ? $raw['linked'] : array() as $id ) {
			if ( is_int( $id ) && $id > 0 && count( $linked ) < self::MAX_LINKED && ! in_array( $id, $linked, true ) ) {
				$linked[] = $id;
			}
		}
		$custom = array();
		foreach ( is_array( $raw['custom'] ?? null ) ? $raw['custom'] : array() as $m ) {
			if ( ! is_array( $m ) || count( $custom ) >= self::MAX_CUSTOM ) {
				continue;
			}
			$items = array();
			foreach ( is_array( $m['items'] ?? null ) ? $m['items'] : array() as $it ) {
				if ( is_array( $it ) && is_string( $it['ref'] ?? null ) && is_int( $it['qty'] ?? null ) && $it['qty'] >= 1 &&
					$it['qty'] <= 20 ) {
					$items[] = array(
						'ref' => $it['ref'],
						'qty' => $it['qty'],
					);
				}
			}
			$name = is_string( $m['name'] ?? null ) ? $m['name'] : '';
			if ( $name === '' || ! $items ) {
				continue;
			}
			$one = array(
					'id'      => is_string( $m['id'] ?? null ) ? $m['id'] : 'm' . ( count( $custom ) + 1 ),
					'name'    => $name,
					'layout'  => in_array( $m['layout'] ?? '', self::LAYOUTS, true ) ? $m['layout'] : 'face',
					'passage' => is_int( $m['passage'] ?? null ) ? max( self::PASSAGE_MIN, min( self::PASSAGE_MAX, $m['passage'] ) ) :
						self::PASSAGE_MIN,
					'items'   => $items,
				);
			$pos = self::pos( $m['pos'] ?? null, $items );
			if ( $pos ) {
				$one['pos'] = $pos;
			}
			$custom[] = $one;
		}
		return array(
			'hidden' => $hidden,
			'custom' => $custom,
			'linked' => $linked,
			'shapes' => FurniC_Planner_Shapes::clean( $raw['shapes'] ?? null ),
		);/* 1.10.0-rc1 */
	}
	/** 1.9.0-rc3 : positions dessinées d'un modèle (éditeur visuel) : [['ref','x','y','rot']…], gardées seulement si
		elles reprennent exactement les pièces et quantités du modèle (sinon le modèle est posé automatiquement, comme en
		rc2). */
	static function pos( $list, $items ) {
		if ( ! is_array( $list ) || ! $list || count( $list ) > 60 ) {
			return null;
		}
		$want = array();
		foreach ( $items as $it ) {
			$want[ $it['ref'] ] = ( $want[ $it['ref'] ] ?? 0 ) + $it['qty'];
		}
		$got = array();
		$out  = array();
		foreach ( $list as $q ) {
			if ( ! is_array( $q ) || ! is_string( $q['ref'] ?? null ) || ! in_array( $q['rot'] ?? null, array( 0, 90, 180, 270 ),
				true ) ) {
				return null;
			}
			foreach ( array( 'x', 'y' ) as $k ) {
				if ( ! is_numeric( $q[ $k ] ?? null ) || (float) $q[ $k ] < 0 || (float) $q[ $k ] > 1200 ) {
					return null;
				}
			}
			$got[ $q['ref'] ] = ( $got[ $q['ref'] ] ?? 0 ) + 1;
			$out[]            = array(
				'ref' => $q['ref'],
				'x'   => 0 + $q['x'],
				'y'   => 0 + $q['y'],
				'rot' => $q['rot'],
			);
		}
		ksort( $want );
		ksort( $got );
		return $want === $got ? $out : null;
	}
	static function empty_config( $c ) {
		return ! $c['hidden'] && ! $c['custom'] && ! $c['linked'] && empty( $c['shapes'] );
	}

	/**
	 * Places séparées des produits reliés, au format du simulateur. $public : produit d'origine publié et visible
	 * (simulateur, contrôle du plan) ; sinon tout produit lisible (écran d'administration). Seules les places autonomes
	 * prêtes, disponibles, sont reprises.
	 */
	static function linked_modules( $app, $p, $public = true, $taken = array(), $ids = null ) {
		$out   = array();
		$order = 100;
		$taken = array_fill_keys( array_map( 'strval', $taken ), true );
		foreach ( $ids !== null ? $ids : self::get( $p )['linked'] as $lid ) {
			if ( $lid === (int) $p->get_id() ) {
				continue;
			}
			$lp = $public ? $app::public_product( $lid ) : ( function_exists( 'wc_get_product' ) ? wc_get_product( $lid ) :
				null );
			if ( ! $lp || ( is_callable( array( $lp, 'is_type' ) ) && $lp->is_type( 'variation' ) ) ) {
				continue;
			}
			$data = $app::planner_native_product( $lp );
			foreach ( is_array( $data['modules'] ?? null ) ? $data['modules'] : array() as $m ) {
				/* seulement les places séparées (assise, sans raccord) ; un module raccordable, même
				« autonome », ne s'assemble jamais avec les pièces d'un autre produit */
				if ( ( $m['type'] ?? '' ) !== 'seat' || (string) ( $m['ports'] ?? '' ) !== '' || empty( $m['ready'] ) ||
					empty( $m['available'] ) || (string) ( $m['ref'] ?? '' ) === '' ) {
					continue;
				}
				$ref = '@' . $lid . ':' . $m['ref'];
				if ( isset( $taken[ $ref ] ) ) {
					continue;
				}
				$taken[ $ref ] = true;/* jamais deux références identiques (planner_check refuse) */
				$out[]          = array_merge(
					$m,
					array(
						'ref'            => $ref,
						'label'          => $m['label'] . ' — ' . $lp->get_name(),
						'qty'            => 0,
						'plan_order'     => ++$order,
						'source_product' => $lid,
					)
				);
			}
		}
		return $out;
	}
	/** Données du simulateur (planner_product) : ajoute 'linked' et 'presets' seulement s'ils sont réglés (sinon
	   réponse inchangée). */
	static function extend( $app, $data ) {
		$p = function_exists( 'wc_get_product' ) ? wc_get_product( (int) ( $data['id'] ?? 0 ) ) : null;
		if ( ! $p ) {
			return $data;
		}
		/* 1.9.0-rc3 : plan de départ dessiné dans l'éditeur (le simulateur le reprend s'il correspond aux pièces ; sinon
		   pose automatique) */
		$start = FurniC_Planner_Editor::start( $p );
		if ( $start ) {
			$data['start'] = $start;
		}
		$c = self::get( $p );
		if ( self::empty_config( $c ) ) {
			return $data;
		}
		$refs = array();
		foreach ( is_array( $data['modules'] ?? null ) ? $data['modules'] : array() as $m ) {
			$refs[] = (string) ( $m['ref'] ?? '' );
		}
		$linked = self::linked_modules( $app, $p, true, $refs );
		if ( $linked ) {
			$data['linked'] = $linked;
		}
		if ( $c['hidden'] || $c['custom'] ) {
			$data['presets'] = array(
				'hidden' => $c['hidden'],
				'custom' => $c['custom'],
			);
		}
		/* 1.10.0-rc1 : formes sur mesure (réglage pour la saisie du client ; segments ajoutés au catalogue contrôlé par
		   planner_check) */
		if ( ! empty( $c['shapes'] ) ) {
			$data['shapes']        = FurniC_Planner_Shapes::client( $c['shapes'] );
			$data['shape_modules'] = FurniC_Planner_Shapes::modules( $c['shapes'] );
		}
		return $data;
	}

	/* ---------- enregistrement ---------- */
	/** Catalogue lisible par l'administration : pièces du produit (simulateur) puis places des produits reliés. */
	static function admin_catalog( $p, $config = null ) {
		$app    = FurniC_Planner_Engine::class;
		$own    = $app::planner_native_product( $p )['modules'];
		$refs   = array_map(
			function ( $m ) {
				return (string) $m['ref'];
			},
			$own
		);
		$linked = self::linked_modules( $app, $p, false, $refs, $config !== null ? $config['linked'] :
			null );/* produits reliés saisis, sans écrire */
		return array_merge( $own, $linked );
	}
	/** Saisie du formulaire → [config, erreurs]. Aucun enregistrement partiel : une erreur et rien n'est écrit. */
	static function parse( $p, $in ) {
		$in     = is_array( $in ) ? $in : array();
		$errors = array();
		$show   = is_array( $in['show'] ?? null ) ? array_map( 'strval', $in['show'] ) : array();
		$hidden = array_values( array_diff( self::KINDS, $show ) );
		$linked = array();
		$txt    = is_scalar( $in['linked'] ?? null ) ? (string) $in['linked'] : '';
		foreach ( preg_split( '/[\s,;]+/', trim( $txt ), -1, PREG_SPLIT_NO_EMPTY ) as $tok ) {
			if ( ! preg_match( '/^[1-9][0-9]{0,18}$/D', $tok ) ) {
				$errors[] = array( 'linked_id', $tok );
				continue;
			}
			$id = (int) $tok;
			if ( $id === (int) $p->get_id() ) {
				$errors[] = array( 'linked_self', $tok );
				continue;
			}
			$lp = wc_get_product( $id );
			if ( ! $lp || ( is_callable( array( $lp, 'is_type' ) ) && $lp->is_type( 'variation' ) ) ) {
				$errors[] = array( 'linked_missing', $tok );
				continue;
			}
			if ( ! in_array( $id, $linked, true ) ) {
				$linked[] = $id;
			}
		}
		if ( count( $linked ) > self::MAX_LINKED ) {
			$errors[] = array( 'linked_many', (string) self::MAX_LINKED );
		}
		[$shapes, $shapeErrors] = FurniC_Planner_Shapes::parse( $in['shapes'] ?? null );
		$errors                 = array_merge( $errors, $shapeErrors );/* 1.10.0-rc1 */
		$config                 = array(
			'hidden' => $hidden,
			'custom' => array(),
			'linked' => array_slice( $linked, 0, self::MAX_LINKED ),
			'shapes' => $shapes,
		);
		$catalog                = array();
		foreach ( self::admin_catalog( $p, $config ) as $m ) {
			$catalog[ (string) $m['ref'] ] = $m;
		}
		$n = 0;
		foreach ( is_array( $in['custom'] ?? null ) ? $in['custom'] : array() as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$n++;
			$name = mb_substr( trim( sanitize_text_field( is_scalar( $m['name'] ?? null ) ? (string) $m['name'] : '' ) ), 0,
					60 );
			if ( ! empty( $m['remove'] ) ) {
				continue;/* un modèle retiré l'est même si une de ses pièces n'existe plus */
			}
			$items = array();
			$bad          = false;/* une ligne refusée : une seule erreur par cause, pas de « aucune pièce » en plus */
			foreach ( is_array( $m['qty'] ?? null ) ? $m['qty'] : array() as $key => $q ) {
				$q = is_scalar( $q ) ? trim( (string) $q ) : '';
				if ( $q === '' || $q === '0' ) {
					continue;
				}
				/* référence transmise en hexadécimal (« k… ») — une référence contenant « ]
				   » reste utilisable */
				$ref = self::ref_decode( (string) $key );
				if ( ! preg_match( '/^[0-9]{1,2}$/D', $q ) || (int) $q > 20 ) {
					$errors[] = array( 'qty', $name !== '' ? $name : '#' . $n );
					$bad      = true;
					continue;
				}
				if ( ! isset( $catalog[ $ref ] ) ) {
					$errors[] = array( 'piece_missing', $name !== '' ? $name : '#' . $n );
					$bad      = true;
					continue;
				}
				if ( (int) $q > (int) $catalog[ $ref ]['max'] ) {
					$errors[] = array( 'qty_max', ( $name !== '' ? $name : '#' . $n ) . ' — ' . $catalog[ $ref ]['label'] );
					$bad      = true;
					continue;
				}
				$items[] = array(
					'ref' => $ref,
					'qty' => (int) $q,
				);
			}
			if ( $bad || ( $name === '' && ! $items ) ) {
				continue;/* erreur déjà notée, ou ligne « nouveau modèle » laissée vide */
			}
			if ( $name === '' ) {
				$errors[] = array( 'name', '#' . $n );
				continue;
			}
			if ( ! $items ) {
				$errors[] = array( 'no_piece', $name );
				continue;
			}
			$layout = in_array( $m['layout'] ?? '', self::LAYOUTS, true ) ? $m['layout'] : 'face';
			$pass   = is_scalar( $m['passage'] ?? null ) && preg_match( '/^[0-9]{1,3}$/D', trim( (string) $m['passage'] ) ) ?
				(int) $m['passage'] : self::PASSAGE_MIN;
			if ( $pass < self::PASSAGE_MIN || $pass > self::PASSAGE_MAX ) {
				$errors[] = array( 'passage', $name );
				continue;
			}
			$id  = is_scalar( $m['id'] ?? null ) && preg_match( '/^m[0-9]{1,6}$/D', (string) $m['id'] ) ? (string) $m['id'] : '';
			$one = array(
				'id'      => $id,
				'name'    => $name,
				'layout'  => $layout,
				'passage' => $pass,
				'items'   => $items,
			);
			$pos = self::pos( FurniC_Planner_Input::pos_list( $m['pos'] ?? null ), $items );/* 2.3.15 : JSON borné et nettoyé */
			if ( $pos ) {
				$one['pos'] = $pos;
			}
			$config['custom'][] = $one;
		}
		if ( count( $config['custom'] ) > self::MAX_CUSTOM ) {
			$errors[] = array( 'custom_many', (string) self::MAX_CUSTOM );
		}
		$ids = array();
		foreach ( $config['custom'] as $m ) {
			if ( $m['id'] !== '' ) {
				$ids[ $m['id'] ] = true;
			}
		}
		foreach ( $config['custom'] as $i => $m ) {
			if ( $m['id'] === '' ) {
				for ($k = 1;isset( $ids[ 'm' . $k ] );$k++);
				$config['custom'][ $i ]['id'] = 'm' . $k;
				$ids[ 'm' . $k ]              = true;
			}
		}
		return array( $config, $errors );
	}
	static function ref_encode( $ref ) {
		return 'k' . bin2hex( (string) $ref );
	}
	static function ref_decode( $key ) {
		return preg_match( '/^k((?:[0-9a-f]{2})+)$/D', $key, $m ) ? (string) hex2bin( $m[1] ) : $key;
	}
	static function save( $p, $config ) {
		if ( self::empty_config( $config ) ) {
			$p->delete_meta_data( self::META );
		} else {
			$p->update_meta_data( self::META, $config );
		}
		$p->save();
	}

	/* ---------- gestionnaire (admin-post) ---------- */
	static function key() {
		return 'furnic_presets_form_' . get_current_user_id();
	}
	static function post() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$id = FurniC_Planner_Pieces_Admin::id( $_POST['product'] ?? 0 );
		$p  = $id ? wc_get_product( $id ) :
			null;
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! $p || ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) ||
			! current_user_can( 'edit_product', $id ) ) {
			wp_die( esc_html__( 'Not allowed to edit this product.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau nettoyé aussitôt par FurniC_Planner_Input::presets() (clés connues, texte nettoyé), puis validé champ par champ.
		$in                = FurniC_Planner_Input::presets( is_array( $_POST['presets'] ?? null ) ? wp_unslash( $_POST['presets'] ) : array() );
		[$config, $errors] = self::parse( $p,
			$in );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $errors ) {
			self::save( $p, $config );
		}
		set_transient(
			self::key(),
			array(
				'product' => $id,
				'errors'  => $errors,
				'input'   => $errors ? $in : null,
			),
			600
		);
		wp_safe_redirect( FurniC_Planner_Pieces_Admin::url( array( 'product' => $id ) ) . '#furnic-presets' );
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
	static function error_text( $e ) {
		$shape = FurniC_Planner_Shapes::error_text( $e );
		if ( $shape !== null ) {
			return $shape;/* 1.10.0-rc1 */
		}
		$l = array(
			/* translators: %s: value entered */
			'linked_id'      =>__( 'Linked product: « %s » is not a product ID.',
				'furniconcierge-room-planner' ),
			/* translators: %s: product ID */
			'linked_self'    =>__( 'Linked product: %s is this product.',
				'furniconcierge-room-planner' ),
			/* translators: %s: product ID */
			'linked_missing' =>__( 'Linked product: product %s not found.',
				'furniconcierge-room-planner' ),
			/* translators: %s: maximum number of linked products */
			'linked_many'    =>__( 'At most %s linked products.',
				'furniconcierge-room-planner' ),
			/* translators: %s: layout number */
			'qty'            =>__(
				'Layout %s: quantities must be whole numbers from 0 to 20.', 'furniconcierge-room-planner' ),
			/* translators: %s: layout number */
			'piece_missing'  =>__( 'Layout %s: a piece no longer exists.',
				'furniconcierge-room-planner' ),
			/* translators: %s: layout number */
			'qty_max'        =>__( 'Layout %s: quantity above the maximum.',
				'furniconcierge-room-planner' ),
			/* translators: %s: layout number */
			'name'           =>__( 'Layout %s: give it a name.',
				'furniconcierge-room-planner' ),
			/* translators: %s: layout number */
			'no_piece'       =>__( 'Layout %s: choose at least one piece.',
				'furniconcierge-room-planner' ),
			/* translators: %s: layout number */
			'passage'        =>__( 'Layout %s: the passage must be between 150 and 400 cm.',
				'furniconcierge-room-planner' ),
			/* translators: %s: maximum number of added layouts */
			'custom_many'    =>__( 'At most %s added layouts.',
				'furniconcierge-room-planner' ),
		);
		return sprintf( $l[ $e[0] ] ?? '%s', (string) $e[1] );
	}

	/* ---------- affichage (fiche du produit, écran « Pièces du simulateur ») ---------- */
	static function kind_label( $k ) {
		$l = array(
			'straight'        => __( 'Straight sofa', 'furniconcierge-room-planner' ),
			'straight_chaise' => __( 'Straight with chaise longue', 'furniconcierge-room-planner' ),
			'corner'          => __( 'Corner sofa', 'furniconcierge-room-planner' ),
			'corner_chaise'   => __( 'Corner with chaise longue', 'furniconcierge-room-planner' ),
			'u'               => __( 'U-shape', 'furniconcierge-room-planner' ),
			'u_chaise'        => __( 'U-shape with chaise longue', 'furniconcierge-room-planner' ),
			'set_l'           => __( 'L-shaped set (separate sofas)', 'furniconcierge-room-planner' ),
			'set_u'           => __( 'U-shaped set (separate sofas)', 'furniconcierge-room-planner' ),
			'set_face'        => __( 'Face to face (separate sofas)', 'furniconcierge-room-planner' ),
		);
		return $l[ $k ] ?? $k;
	}
	static function layout_label( $k ) {
		$l = array(
			'L'    => __( 'L: one piece on the right', 'furniconcierge-room-planner' ),
			'U'    => __( 'U: pieces on the right and on the left', 'furniconcierge-room-planner' ),
			'face' => __( 'Face to face', 'furniconcierge-room-planner' ),
		);
		return $l[ $k ] ?? $k;
	}
	/** Affiche le formulaire des dispositions toutes faites du produit $p : modèles de la boutique (cartes), formes sur mesure,
	   modèles automatiques affichés, produits du même modèle. Après un refus, la saisie envoyée est réaffichée avec les erreurs.
	   Une carte vide permet d'ajouter un modèle tant que le maximum n'est pas atteint ; envoi vers admin-post signé. */
	static function render( $p ) {
		$flash     = self::flash( $p->get_id() );
		$failed    = $flash && $flash['errors'];
		$saved     = self::get( $p );
		$in        = $failed && is_array( $flash['input'] ) ? $flash['input'] : null;
		$show      = $in ? ( is_array( $in['show'] ?? null ) ? array_map( 'strval', $in['show'] ) : array() ) :
			array_values( array_diff( self::KINDS, $saved['hidden'] ) );
		$linkedTxt = $in ? ( is_scalar( $in['linked'] ?? null ) ? (string) $in['linked'] : '' ) : implode( ', ',
			$saved['linked'] );
		$models    = array();
		if ( $in ) {
			foreach ( is_array( $in['custom'] ?? null ) ? $in['custom'] : array() as $m ) {
				if ( is_array( $m ) ) {
					$models[] = $m;
				}
			}
		} else {
			foreach ( $saved['custom'] as $m ) {
				$q = array();
				foreach ( $m['items'] as $it ) {
					$q[ $it['ref'] ] = (string) $it['qty'];
				}
				$models[] = array(
					'id'      => $m['id'],
					'name'    => $m['name'],
					'layout'  => $m['layout'],
					'passage' => (string) $m['passage'],
					'qty'     => $q,
					'pos'     => isset( $m['pos'] ) ? wp_json_encode( $m['pos'] ) : '',
				);
			}
		}
		if ( count( $models ) < self::MAX_CUSTOM ) {
			$models[] = array(
				'id'      => '',
				'name'    => '',
				'layout'  => 'face',
				'passage' => (string) self::PASSAGE_MIN,
				'qty'     => array(),
				'new'     => true,
			);
		}
		$catalog = self::admin_catalog( $p );
		$pid     = (int) $p->get_id();
		/* 1.9.0-rc9 (maquette validée) : titre porté par la rubrique ; modèles ajoutés en cartes (vignette, nom, «
		Modifier dans l'éditeur », retirer) ; quantités et disposition repliées (« sans dessin ») ; encadré « calcul
		du prix » retiré ; modèles « canapés séparés » cachés quand le produit n'a aucune place séparée (leur case
		reste envoyée telle quelle) ; même formulaire, même enregistrement. */
		echo '<span id="furnic-presets" class="furnic-pieces-anchor"></span>';
		if ( $flash && ! $failed ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Layouts saved.',
				'furniconcierge-room-planner' ) . '</p></div>';
		}
		if ( $failed ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Nothing was saved:',
				'furniconcierge-room-planner' ) . '</p><ul>';
			foreach ( array_slice( $flash['errors'], 0, 10 ) as $e ) {
				echo '<li>' . esc_html( self::error_text( $e ) ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '<form method="post" class="furnic-presets-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'" data-catalog="' . esc_attr( wp_json_encode( $catalog ) ) . '" data-i18n="' . esc_attr(
			wp_json_encode(
				array(
					/* translators: %s: measures */
					'ok'      =>__( 'Can be built: %s cm', 'furniconcierge-room-planner' ),
					'no'      => __( 'Not offered for this product (pieces, quantities or fit).', 'furniconcierge-room-planner' ),
					'bad'     => __( 'Cannot be built with these pieces (assembly, quantities or use).',
						'furniconcierge-room-planner' ),
					'reasons' => array(
						'sheet'            => __( 'Same as the product page composition (already offered).',
							'furniconcierge-room-planner' ),
						'no_corner'        => __( 'Missing piece: a corner.', 'furniconcierge-room-planner' ),
						'corner_max'       => __( 'The corner must be allowed twice (maximum 2) for a U.',
							'furniconcierge-room-planner' ),
						'no_start'         => __( 'Missing piece: an end joined on the right (left arm).',
							'furniconcierge-room-planner' ),
						'no_end'           => __( 'Missing piece: an end joined on the left (right arm).',
							'furniconcierge-room-planner' ),
						'no_lounge'        => __( 'Missing piece: a chaise longue.', 'furniconcierge-room-planner' ),
						'separate_product' => __( 'For joined pieces; this product only has separate seats.',
							'furniconcierge-room-planner' ),
						'joined_product'   => __( 'For products made only of separate seats.', 'furniconcierge-room-planner' ),
						'seats'            => __( 'Not enough separate seats (pieces or maximum).', 'furniconcierge-room-planner' ),
						'too_narrow'       => __(
							'Too narrow: less than 150 cm between the two arms, even with the elements allowed (add elements or raise their maximum).',
							'furniconcierge-room-planner' ),
						'qty_limit'        => __(
							'More elements are needed for this shape than their maximum allows (raise the maximum).',
							'furniconcierge-room-planner' ),
						'invalid'          => __(
							'The pieces do not assemble into this shape (joins, measures or use).',
							'furniconcierge-room-planner'
						),
					),
				)
			)
		) . '">';
		echo '<input type="hidden" name="action" value="furnic_pieces_presets"><input type="hidden" name="product" value="' .
			(int) $pid . '">';
		wp_nonce_field( self::NONCE );
		/* ----- vos modèles ----- */
		echo '<h3 class="furnic-pieces-subtitle">' . esc_html__( 'Your layouts', 'furniconcierge-room-planner' ) . '</h3>';
		if ( ! $catalog ) {
			echo '<p>' . esc_html__( 'No piece usable by the simulator yet.', 'furniconcierge-room-planner' ) . '</p>';
		}
		$known = array();
		foreach ( $catalog as $c ) {
			$known[ (string) $c['ref'] ] = true;
		}
		$over   = array();/* 2.3.11 : pièces du modèle en cours au-dessus de leur maximum (rempli par $fields) */
		$fields = function ( $i, $m, $val, $q ) use ( $catalog, $known, &$over ) {
			/* disposition et quantités d'un modèle (formulaire d'origine, replié) */
			echo '<p class="furnic-pieces-inline"><label>' . esc_html__( 'Separate pieces', 'furniconcierge-room-planner' ) .
				' <select name="presets[custom][' . (int) $i . '][layout]">';
			foreach ( self::LAYOUTS as $l ) {
				echo '<option value="' . esc_attr( $l ) . '"' . ( $val( 'layout' ) === $l ? ' selected' : '' ) . '>' .
					esc_html( self::layout_label( $l ) ) . '</option>';
			}
			echo '</select></label> ';
			echo '<label>' . esc_html__( 'Face-to-face passage (cm)', 'furniconcierge-room-planner' ) .
				' <input type="number" min="150" max="400" step="1" style="width:6em" name="presets[custom][' . (int) $i .
				'][passage]" value="' . esc_attr( $val( 'passage' ) !== '' ? $val( 'passage' ) : (string) self::PASSAGE_MIN ) .
				'"></label></p>';
			echo '<table class="widefat striped furnic-presets-pieces"><thead><tr><th>' . esc_html__( 'Piece',
				'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Width × depth (cm)', 'furniconcierge-room-planner' ) .
				'</th><th>' . esc_html__( 'Quantity', 'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
			foreach ( $catalog as $c ) {
				$r   = (string) $c['ref'];
				$cap = (int) min( 20, $c['max'] );
				/* 2.3.11 : quantité au-dessus du maximum actuel (maximum baissé après coup) — gardée telle quelle et signalée ; le
				   maximum du champ la suit pour ne pas bloquer tout le formulaire (l'enregistrement la refuse : qty_max) */
				$cur = is_scalar( $q[ $r ] ?? null ) && preg_match( '/^[0-9]{1,3}$/D', trim( (string) $q[ $r ] ) ) ?
					(int) $q[ $r ] : 0;
				if ( $cur > $cap ) {
					$over[] = (string) $c['label'];
				}
				echo '<tr><td>' . esc_html( $c['label'] ) . '</td><td>' . esc_html( $c['w'] . ' × ' . $c['d'] ) .
					'</td><td><input type="number" min="0" max="' . (int) max( $cap, $cur ) .
					'" step="1" style="width:5em" name="presets[custom][' . (int) $i . '][qty][' . esc_attr( self::ref_encode( $r ) ) .
					']" data-ref="' . esc_attr( $r ) . '"' . ( $cur > $cap ? ' aria-invalid="true"' : '' ) . ' value="' .
					esc_attr( is_scalar( $q[ $r ] ?? null ) ? (string) $q[ $r ] : '' ) . '"></td></tr>';
			}
			echo '</tbody></table><p class="furnic-pieces-help">' . esc_html__(
				'Joined pieces are assembled (start, elements shared out on each side of the corners, end); separate pieces are placed 10 cm away, or facing with the passage chosen.',
				'furniconcierge-room-planner' ) . '</p>';
			/* pièce d'un modèle qui n'existe plus — gardée dans la saisie (l'enregistrement la
			   refuse) et signalée */
			$gone = array();
			foreach ( $q as $r => $x ) {
				if ( ! isset( $known[ (string) $r ] ) && is_scalar( $x ) && trim( (string) $x ) !== '' &&
					trim( (string) $x ) !== '0' ) {
					$gone[] = (string) $r;
					echo '<input type="hidden" name="presets[custom][' . (int) $i . '][qty][' .
						esc_attr( self::ref_encode( (string) $r ) ) . ']" value="' . esc_attr( (string) $x ) . '">';
				}
			}
			return $gone;
		};
		echo '<div class="furnic-presets-cards">';
		foreach ( $models as $i => $m ) {
			$val = function ( $k ) use ( $m ) {
				return is_scalar( $m[ $k ] ?? null ) ? (string) $m[ $k ] : '';
			};
			$q   = array();
			foreach ( is_array( $m['qty'] ?? null ) ? $m['qty'] : array() as $k => $x ) {
				$q[ self::ref_decode( (string) $k ) ] = $x;
			}
			$new = ! empty( $m['new'] );
			if ( $new ) {
				echo '<div class="furnic-presets-model furnic-presets-new" data-preset-custom="' . (int) $i .
					'"><p><button type="button" class="button button-primary" data-editor-target="new">' .
					esc_html__( '+ New layout (editor)', 'furniconcierge-room-planner' ) . '</button></p>';
				echo '<details><summary>' . esc_html__( 'Create without the editor', 'furniconcierge-room-planner' ) .
					'</summary><input type="hidden" name="presets[custom][' . (int) $i .
					'][id]" value=""><input type="hidden" name="presets[custom][' . (int) $i . '][pos]" value="">';
				echo '<p><label>' . esc_html__( 'Name shown to the customer', 'furniconcierge-room-planner' ) .
					' <input type="text" maxlength="60" name="presets[custom][' . (int) $i . '][name]" value="' .
					esc_attr( $val( 'name' ) ) . '"></label></p>';
				$fields( $i, $m, $val, $q );
				echo '<p class="furnic-presets-view" data-preset-status></p></details></div>';
				continue;
			}
			echo '<div class="furnic-presets-model" data-preset-custom="' . (int) $i .
				'"><input type="hidden" name="presets[custom][' . (int) $i . '][id]" value="' . esc_attr( $val( 'id' ) ) .
				'"><input type="hidden" name="presets[custom][' . (int) $i . '][pos]" value="' . esc_attr( $val( 'pos' ) ) . '">';
			echo '<div class="furnic-presets-view furnic-presets-plan" data-preset-status></div>';
			echo '<p><label class="screen-reader-text" for="furnic-preset-name-' . (int) $i . '">' . esc_html__(
				'Name shown to the customer', 'furniconcierge-room-planner' ) .
				'</label><input type="text" class="furnic-presets-name" id="furnic-preset-name-' . (int) $i .
				'" maxlength="60" name="presets[custom][' . (int) $i . '][name]" value="' . esc_attr( $val( 'name' ) ) . '"></p>';
			echo '<p class="furnic-pieces-muted">' . esc_html( $val( 'pos' ) !== '' ? __( 'Drawn in the visual editor',
				'furniconcierge-room-planner' ) : self::layout_label( $val( 'layout' ) !== '' ? $val( 'layout' ) : 'face' ) ) .
				'</p>';
			echo '<p class="furnic-pieces-inline">' . ( $val( 'id' ) !== '' ?
				'<button type="button" class="button" data-editor-target="' . esc_attr( $val( 'id' ) ) . '">' .
				esc_html__( 'Edit in the editor', 'furniconcierge-room-planner' ) . '</button> ' : '' ) .
				'<label class="furnic-pieces-danger-text"><input type="checkbox" name="presets[custom][' . (int) $i .
				'][remove]" value="1"' . ( ! empty( $m['remove'] ) ? ' checked' : '' ) . '> ' . esc_html__( 'Remove this layout',
				'furniconcierge-room-planner' ) . '</label></p>';
			echo '<details><summary>' . esc_html__( 'Quantities and arrangement (without drawing)',
				'furniconcierge-room-planner' ) . '</summary>';
			if ( $val( 'pos' ) !== '' ) {
				echo '<p class="furnic-pieces-help">' . esc_html__(
					'Drawn in the visual editor: positions kept while the pieces and quantities stay the same.',
					'furniconcierge-room-planner' ) . '</p>';
			}
			$over = array();
			$gone = $fields( $i, $m, $val, $q );
			echo '</details>';
			if ( $over ) {
				/* 2.3.11 : même texte que le refus à l'enregistrement (qty_max), visible hors du bloc replié */
				echo '<p class="furnic-pieces-limit" role="alert">' . esc_html( sprintf(
					/* translators: %s: layout number */
					__( 'Layout %s: quantity above the maximum.', 'furniconcierge-room-planner' ),
					( $val( 'name' ) !== '' ? $val( 'name' ) : '#' . ( (int) $i + 1 ) ) . ' — ' . implode( ', ', $over ) ) ) . '</p>';
			}
			if ( $gone ) {
				/* translators: %s: list of missing pieces */
				echo '<p class="furnic-pieces-limit">' . esc_html( sprintf(__(
					'This layout uses pieces that no longer exist (%s): change it or tick « Remove this layout ».',
					'furniconcierge-room-planner' ), implode( ', ', $gone ) ) ) . '</p>';
			}
			echo '</div>';
		}
		echo '</div>';
		FurniC_Planner_Shapes::render_admin( $saved['shapes'], $in !== null ? ( is_array( $in['shapes'] ?? null ) ?
			$in['shapes'] : array() ) : null );/* 1.10.0-rc1 : formes sur mesure */
		/* ----- modèles automatiques ----- */
		self::render_automatic( $catalog, $c, $k, $show );
		/* ----- produits du même modèle (même enregistrement que les modèles) ----- */
		$app     = FurniC_Planner_Engine::class;
		$offered = array();
		foreach ( self::linked_modules( $app, $p, true ) as $lm ) {
			$offered[ (int) $lm['source_product'] ] = true;
		}
		echo '<details class="furnic-pieces-adv"' . ( $linkedTxt !== '' || $failed ? ' open' : '' ) . '><summary>' .
			esc_html__( 'Products of the same model', 'furniconcierge-room-planner' ) . '</summary>';
		echo '<p><label>' . esc_html__( 'Product IDs (comma-separated, at most 5)', 'furniconcierge-room-planner' ) .
			' <input type="text" name="presets[linked]" value="' . esc_attr( $linkedTxt ) .
			'" placeholder="123"></label></p><p class="furnic-pieces-help">' . esc_html__(
			'Example: link « Sofa A » (separate sofas) to « Living room A ». The customer can then add a separate sofa or armchair of the same model to the plan; the quote names the product it comes from.',
			'furniconcierge-room-planner' ) . '</p>';
		$ext = array_values(
			array_filter(
				$catalog,
				function ( $m ) {
					return isset( $m['source_product'] );
				}
			)
		);
		if ( $ext ) {
			echo '<ul>';
			foreach ( $ext as $m ) {
				echo '<li>' . esc_html( $m['label'] . ' — ' . $m['w'] . ' × ' . $m['d'] . ' cm (max ' . $m['max'] . ')' ) . '</li>';
			}
			echo '</ul>';
		}
		/* un produit relié dont aucune place n'est proposée au client est signalé */
		foreach ( $saved['linked'] as $lid ) {
			if ( empty( $offered[ $lid ] ) ) {
				/* translators: %s: product */
				echo '<p class="furnic-pieces-limit">' . esc_html( sprintf(__(
					'Product %s: no separate seat is offered to customers (product not published, or no ready seat without joins).',
					'furniconcierge-room-planner' ), (string) $lid ) ) . '</p>';
			}
		}
		echo '</details>';
		echo '<p class="furnic-pieces-actions"><button class="button button-primary">' . esc_html__( 'Save the layouts',
			'furniconcierge-room-planner' ) . '</button></p></form>';
	}
	/** Modèles automatiques proposés par le simulateur (2.1.3 : extrait de render(), même code) */
	private static function render_automatic( &$catalog, &$c, &$k, &$show ) {
		$separate = false;
		foreach ( $catalog as $c ) {
			if ( (string) ( $c['ports'] ?? '' ) === '' ) {
				$separate = true;
				break;
			}
		}
		echo '<h3 class="furnic-pieces-subtitle">' . esc_html__( 'Automatic layouts', 'furniconcierge-room-planner' ) .
			'</h3><ul class="furnic-presets-kinds furnic-presets-cards">';
		foreach ( self::KINDS as $k ) {
			$on = in_array( $k, $show, true );
			if ( ! $separate && strpos( $k, 'set_' ) === 0 ) {
				if ( $on ) {
					echo '<input type="hidden" name="presets[show][]" value="' . esc_attr( $k ) . '">';
				}
				continue;
			}
			/* 1.11.0-rc2 : une carte par modèle, aperçu en haut (même zone que « Vos modèles »), case en bas */
			echo '<li class="furnic-presets-kind"><div class="furnic-presets-view furnic-presets-plan" data-preset-kind="' .
				esc_attr( $k ) . '"></div><label><input type="checkbox" name="presets[show][]" value="' . esc_attr( $k ) . '"' .
				( $on ? ' checked' : '' ) . '> <strong>' . esc_html( self::kind_label( $k ) ) . '</strong></label></li>';
		}
		echo '</ul>';
	}
}
