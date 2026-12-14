<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * rc105 : ajouter, modifier ou retirer une pièce d'un produit depuis l'écran « Pièces du simulateur » (plan
 * validé par le propriétaire le 2026-11-16, « Réalise » avec ses 3 recommandations). Seul chemin d'écriture :
 * FurniC_Product_Pieces::save() / remove() ; les données de la fiche produit (autre extension) ne sont jamais
 * écrites : un produit qui n'a que celles-ci reçoit d'abord une copie dans le simulateur. Composition vendue recalculée
 * (pièces de quantité positive, FurniC_Planner_Templates::composition). Un défaut d'assemblage n'empêche pas
 * l'écriture (on construit un ensemble pièce par pièce) : il est signalé et le produit reste « Incomplet »
 * jusqu'à ce qu'il soit corrigé.
 */
final class FurniC_Planner_Piece_Editor {
	const NONCE = 'furnic_pieces_piece';
	/** Raccords proposés (planner_rule_check accepte LR, L, R, BR, none). */
	const PORTS   = array( 'none', 'L', 'R', 'LR', 'BR' );
	const SIDES   = array( 'auto', 'top', 'left', 'right', 'free' );
	const NUMBERS = array( 'w', 'd', 'h', 'seats', 'qty', 'max', 'plan_join', 'plan_cut_x', 'plan_cut_y', 'plan_order',
		'plan_rotation', 'w_min', 'w_max' );

	/** Configuration de départ : pièces du simulateur ; sinon copie des pièces de la fiche produit ; sinon vide
	   (mode modulaire). */
	static function base( $p ) {
		$own = FurniC_Product_Pieces::own( $p );
		if ( $own ) {
			return $own;
		}
		if ( FurniC_Product_Pieces::source( $p ) === '' ) {
			return array(
				'version'     => 1,
				'mode'        => 'modular',
				'modules'     => array(),
				'layout'      => array(),
				'composition' => array(),
			);
		}
		return FurniC_Product_Pieces::export( $p );
	}
	/** Jonction commune des pièces raccordées (valeur par défaut d'une nouvelle pièce raccordée), sinon ''. */
	static function common_join( $rec ) {
		$j = array();
		foreach ( is_array( $rec['modules'] ?? null ) ? $rec['modules'] : array() as $r ) {
			if ( FurniC_Planner_Templates::connected( $r ) && is_numeric( $r['plan_join'] ?? null ) ) {
				$j[ (string) ( 0 + $r['plan_join'] ) ] = true;
			}
		}
		return count( $j ) === 1 ? (string) array_key_first( $j ) : '';
	}
	/** Une ligne de pièce à partir du formulaire ; $prev = pièce modifiée (champs non présents dans le formulaire
	   gardés). */
	static function row( $in, $prev = array() ) {
		$in      = is_array( $in ) ? $in : array();
		$row     = is_array( $prev ) ? $prev : array();
		$oldSide = is_scalar( $row['plan_side'] ?? null ) ? (string) $row['plan_side'] : '';
		$s       = function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) && ! is_bool( $in[ $k ] ) ?
				trim( sanitize_text_field( (string) $in[ $k ] ) ) : '';
		};
		foreach ( array( 'label', 'type' ) as $k ) {
			$row[ $k ] = mb_substr( $s( $k ), 0, 100 );
		}
		/* 1.9.0-rc9 (formulaire allégé) : un champ absent du formulaire garde sa valeur ; un champ envoyé vide la retire,
		   comme avant */
		foreach ( self::NUMBERS as $k ) {
			if ( ! array_key_exists( $k, $in ) ) {
				continue;
			}
			$v = str_replace( ',', '.', $s( $k ) );
			if ( $v === '' ) {
				unset( $row[ $k ] );
			} else {
				$row[ $k ] = $v;
			}
		}
		/* 1.9.0-rc9 : raccords déduits du type et du côté de l'accoudoir quand le formulaire ne les envoie pas
		   (FurniC_Planner_Admin_UI::ports_for) */
		$prevPorts = is_scalar( $prev['plan_ports'] ?? null ) ? (string) $prev['plan_ports'] : '';
		if ( $prevPorts === '' && is_array( $prev ) && $prev ) {
			$prevPorts = 'none';/* 1.9.0-rc10 : pièce existante sans raccords enregistrés = libre, comme
   FurniC_Planner_Templates::connected() */
		}
		$ports        = array_key_exists( 'plan_ports', $in ) ? $s( 'plan_ports' ) :
			FurniC_Planner_Admin_UI::ports_from_form( $row['type'], $s( 'arm' ), $s( 'free' ) === 'yes',
			is_scalar( $prev['type'] ?? null ) ? (string) $prev['type'] : '', $prevPorts );
		$row['plan_ports'] = $ports === '' ? 'none' : $ports;
		$row['standalone'] = $row['plan_ports'] === 'none' ? 'yes' : 'no';
		if ( $row['plan_ports'] === 'none' ) {
			unset( $row['plan_join'] );
		}
		if ( array_key_exists( 'plan_shape', $in ) ) {
			$row['plan_shape'] = $s( 'plan_shape' ) === 'bevel' ? 'bevel' : 'rect';
			if ( $row['plan_shape'] === 'rect' ) {
				unset( $row['plan_cut_x'], $row['plan_cut_y'] );
			}
		} else { /* 1.9.0-rc9 : biseau d'un angle calculé (largeur − raccord) ; forme enregistrée gardée si le type, les
   mesures et le raccord ne changent pas */
			$same = is_array( $prev ) && $prev && ( $prev['type'] ?? '' ) === $row['type'];
			foreach ( array( 'w', 'd' ) as $k ) {
				if ( $same && (string) ( $prev[ $k ] ?? '' ) !== (string) ( $row[ $k ] ?? '' ) ) {
					$same = false;
				}
			}
			/* 1.9.0-rc10 : sans raccord, la profondeur de raccord ne compte pas (ancienne valeur
			   inutilisée ignorée) */
			$jn = function ( $r ) {
				return in_array( (string) ( $r['plan_ports'] ?? '' ), array( '', 'none' ), true ) ? '' :
					(string) ( $r['plan_join'] ?? '' );
			};
			if ( $same && $jn( $prev ) !== $jn( $row ) ) {
				$same = false;
			}
			if ( $same && isset( $prev['plan_shape'] ) ) {
				$row['plan_shape'] = $prev['plan_shape'] === 'bevel' ? 'bevel' : 'rect';
			} else {
				$b                 = FurniC_Planner_Admin_UI::bevel_for( $row['type'], $row['w'] ?? 0, $row['d'] ?? 0,
					$row['plan_join'] ?? 0 );
				$row['plan_shape'] = $b['shape'];
				if ( $b['shape'] === 'bevel' ) {
					$row['plan_cut_x'] = (string) $b['cut_x'];
					$row['plan_cut_y'] = (string) $b['cut_y'];
				}
			}
			if ( $row['plan_shape'] === 'rect' ) {
				unset( $row['plan_cut_x'], $row['plan_cut_y'] );
			}
		}
		if ( array_key_exists( 'plan_side', $in ) ) {
			$side = $s( 'plan_side' );
			if ( $side === '' || $side === 'auto' ) {
				unset( $row['plan_side'] );
			} else {
				$row['plan_side'] = in_array( $side, self::SIDES, true ) || $side === $oldSide ? $side : 'auto';
			}
		}
		/* 1.9.0-rc9 : cases à cocher du formulaire allégé (marqueur _flags) ; « longueur choisie » réservée à la
			   méridienne, sinon gardée */
		if ( array_key_exists( '_flags', $in ) ) {
			$row['width_edit'] = $s( 'width_edit' ) === 'yes' ? 'yes' : 'no';
			$row['depth_edit'] = $row['type'] === 'dormeuse' ? ( $s( 'depth_edit' ) === 'yes' ? 'yes' : 'no' ) : ( (
				( $prev['type'] ?? '' ) !== 'dormeuse' && ( $prev['depth_edit'] ?? 'no' ) === 'yes' ) ? 'yes' : 'no' );
		}/* une méridienne devenue autre chose perd la longueur au choix */
		else {
			foreach ( array( 'width_edit', 'depth_edit' ) as $k ) {
				$row[ $k ] = $s( $k ) === 'yes' ? 'yes' : 'no';
			}
		}
		return $row;
	}
	/** Référence unique : celle saisie (si libre), sinon tirée du nom (« Élément » → « element », puis « element-2 »…). */
	static function ref( $wanted, $label, $modules, $except = -1 ) {
		$taken = array();
		foreach ( $modules as $i => $r ) {
			if ( $i !== $except && is_array( $r ) ) {
				$taken[ (string) ( $r['ref'] ?? '' ) ] = true;
			}
		}
		$wanted = mb_substr( trim( sanitize_text_field( is_scalar( $wanted ) ? (string) $wanted : '' ) ), 0, 60 );
		if ( $wanted === '0' ) {
			$wanted = '';
		}
		if ( $wanted !== '' && ! isset( $taken[ $wanted ] ) ) {
			return $wanted;
		}
		$base = $wanted !== '' ? $wanted : self::slug( (string) $label );
		$ref  = $base;for ( $n = 2;isset( $taken[ $ref ] );$n++ ) {
			$ref = $base . '-' . $n;
		}
		return $ref;
	}
	static function slug( $s ) {
		$s = strtr(
			mb_strtolower( $s ),
			array(
				'à' => 'a',
				'â' => 'a',
				'ä' => 'a',
				'á' => 'a',
				'ç' => 'c',
				'é' => 'e',
				'è' => 'e',
				'ê' => 'e',
				'ë' => 'e',
				'î' => 'i',
				'ï' => 'i',
				'í' => 'i',
				'ô' => 'o',
				'ö' => 'o',
				'ó' => 'o',
				'ù' => 'u',
				'û' => 'u',
				'ü' => 'u',
				'ú' => 'u',
				'ÿ' => 'y',
				'œ' => 'oe',
				'æ' => 'ae',
				'’' => '-',
				"'" => '-',
			)
		);
		$s = trim( preg_replace( '/[^a-z0-9]+/', '-', $s ), '-' );
		return $s === '' || $s === '0' ? 'piece' : substr( $s, 0, 40 );/* « 0 » : référence absente pour le simulateur */
	}
	static function find( $rec, $ref ) {
		foreach ( $rec['modules'] as $i => $r ) {
			if ( is_array( $r ) && (string) ( $r['ref'] ?? '' ) === (string) $ref ) {
				return $i;
			}
		}
		return -1;
	}

	/* ---------- opérations : ['errors'=>[[ligne, code]…], 'warnings'=>[[ligne, code]…]] ; rien n'est écrit s'il y a
	   des erreurs ---------- */
	static function add( $p, $in ) {
		$rec = self::base( $p );
		$row = self::row( $in );
		if ( ! isset( $row['qty'] ) ) {
			$row['qty'] = '1';
		}
		$row['ref'] = self::ref( $in['ref'] ?? '', $row['label'], $rec['modules'] );
		if ( $e = self::row_errors( $row ) ) {
			return array(
				'errors'   => array_map(
					function ( $x ) {
						return array( 0, $x[1] );
					},
					$e
				),
				'warnings' => array(),
			);
		}
		$rec['modules'][] = $row;
		return self::write( $p, $rec );
	}
	static function update( $p, $ref, $in ) {
		$rec = self::base( $p );
		$i   = self::find( $rec, $ref );
		if ( $i < 0 ) {
			return array(
				'errors'   => array( array( 0, 'piece_missing' ) ),
				'warnings' => array(),
			);
		}
		$want       = is_scalar( $in['ref'] ?? null ) && trim( (string) $in['ref'] ) !== '' ? $in['ref'] :
			$rec['modules'][ $i ]['ref'];
		$row        = self::row( $in, $rec['modules'][ $i ] );
		$row['ref'] = self::ref( $want, $row['label'], $rec['modules'], $i );
		if ( ! isset( $row['qty'] ) ) {
			$row['qty'] = '0';
		}
		if ( $e = self::row_errors( $row ) ) {
			return array(
				'errors'   => array_map(
					function ( $x ) {
						return array( 0, $x[1] );
					},
					$e
				),
				'warnings' => array(),
			);
		}
		$rec['modules'][ $i ] = $row;
		return self::write( $p, $rec );
	}
	static function remove_piece( $p, $ref ) {
		$rec = self::base( $p );
		$i   = self::find( $rec, $ref );
		if ( $i < 0 ) {
			return array(
				'errors'   => array( array( 0, 'piece_missing' ) ),
				'warnings' => array(),
			);
		}
		array_splice( $rec['modules'], $i, 1 );
		if ( ! $rec['modules'] ) {
			/* la dernière pièce de la fiche produit ne se retire pas ici (la fiche n'est jamais
			   modifiée) */
			if ( ! FurniC_Product_Pieces::own( $p ) ) {
				return array(
					'errors'   => array( array( 0, 'premium_remove' ) ),
					'warnings' => array(),
				);
			}
			/* plus aucune pièce : les pièces du simulateur sont retirées (le produit retrouve les données de la fiche produit
			   s'il en a) */
			FurniC_Product_Pieces::remove( $p );
			return array(
				'errors'   => array(),
				'warnings' => array(),
			);
		}
		return self::write( $p, $rec );
	}
	/* ---------- 1.11.0-rc1 : plusieurs pièces cochées (« Réalise les deux » du 2026-11-20) ---------- */
	/** Références cochées, nettoyées, sans doublon (60 au plus). */
	static function refs( $in ) {
		$out = array();
		foreach ( is_array( $in ) ? $in : array() as $r ) {
			if ( is_scalar( $r ) ) {
				$r = (string) $r;
				if ( $r !== '' && ! in_array( $r, $out, true ) ) {
					$out[] = $r;
				}
			}
		}
		return array_slice( $out, 0, 60 );
	}
	/** Supprime les pièces cochées en une seule écriture (tout ou rien) ; mêmes règles que remove_piece. */
	static function remove_many( $p, $refs ) {
		$refs = self::refs( $refs );
		if ( ! $refs ) {
			return array(
				'errors'   => array( array( 0, 'none_selected' ) ),
				'warnings' => array(),
			);
		}
		$rec = self::base( $p );
		foreach ( $refs as $ref ) {
			if ( self::find( $rec, $ref ) < 0 ) {
				return array(
					'errors'   => array( array( 0, 'piece_missing' ) ),
					'warnings' => array(),
				);
			}
		}
		$rec['modules'] = array_values(
			array_filter(
				$rec['modules'],
				function ( $r ) use ( $refs ) {
					return ! ( is_array( $r ) && in_array( (string) ( $r['ref'] ?? '' ), $refs, true ) );
				}
			)
		);
		if ( ! $rec['modules'] ) {
			if ( ! FurniC_Product_Pieces::own( $p ) ) {
				return array(
					'errors'   => array( array( 0, 'premium_remove' ) ),
					'warnings' => array(),
				);
			}
			FurniC_Product_Pieces::remove( $p );
			return array(
				'errors'   => array(),
				'warnings' => array(),
			);
		}
		return self::write( $p, $rec );
	}
	/** Duplique les pièces cochées : même réglage, nom « … (copie) », nouvelle référence, quantité vendue 0
		(mêmes quantités vendues ; comme toute écriture de pièces, la composition est recalculée et la forme L / U
		effacée, avec l'avertissement habituel). */
	static function duplicate_many( $p, $refs ) {
		$refs = self::refs( $refs );
		if ( ! $refs ) {
			return array(
				'errors'   => array( array( 0, 'none_selected' ) ),
				'warnings' => array(),
			);
		}
		$rec  = self::base( $p );
		$mods = $rec['modules'];
		foreach ( $refs as $ref ) {
			if ( self::find( $rec, $ref ) < 0 ) {
				return array(
					'errors'   => array( array( 0, 'piece_missing' ) ),
					'warnings' => array(),
				);
			}
		}
		if ( count( $mods ) + count( $refs ) > FurniC_Product_Pieces::limit( 'pieces' ) ) {
			return array(
				'errors'   => array( array( 0, 'too_many' ) ),
				'warnings' => array(),
			);
		}
		$order = 1;
		foreach ( $mods as $r ) {
			if ( is_array( $r ) ) {
				$order = max( $order, (int) ( $r['plan_order'] ?? 0 ) + 1 );
			}
		}
		$suffix = __( ' (copy)', 'furniconcierge-room-planner' );
		foreach ( $refs as $ref ) {
			$r               = $mods[ self::find( array( 'modules' => $mods ), $ref ) ];
			$label           = mb_substr( (string) ( $r['label'] ?? '' ), 0, max( 1, 100 - mb_strlen( $suffix ) ) ) . $suffix;
			$r['label']      = $label;
			$r['ref']        = self::ref( '', $label, $mods );
			$r['qty']        = '0';
			$r['plan_order'] = (string) $order++;
			$mods[]          = $r;
		}
		$rec['modules'] = $mods;
		return self::write( $p, $rec );
	}
	/** 1.11.1-rc1 : pièces encore lues sur la fiche produit (extension) — toute écriture les copie d'abord dans AI
	   Sales. */
	static function premium( $p ) {
		$s = FurniC_Product_Pieces::own( $p ) ? '' : FurniC_Product_Pieces::source( $p );
		return $s !== '' && $s !== 'sales';
	}/* 2.0.0-rc1 (A1) : toute autre extension */
	static function premium_warning() {
		return __(
			/* 2.3.0 : message réécrit (contenu inchangé) */
			'The pieces of this product come from another extension (product sheet). To change them here, the simulator first makes its own copy; the product sheet itself does not change. You can delete this copy at any time with « Return to the product sheet data » (Tools).',
			'furniconcierge-room-planner' );
	}
	/** 1.11.1-rc1 : la copie n'est faite qu'après la confirmation de l'avertissement (champ premium_ok envoyé par le
	   formulaire ou le script). */
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- lu par post(), ajax_bulk() et FurniC_Planner_Editor::save() après leur vérification du nonce ; comparé à « 1 ».
	static function premium_refused( $p ) {
		return self::premium( $p ) && ( is_string( $_POST['premium_ok'] ?? null ) ? sanitize_key( wp_unslash( $_POST['premium_ok'] ) ) : '' ) !== '1';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}
	/** admin-ajax « furnic_pieces_bulk » : supprimer / dupliquer sans recharger la page ; réponse en texte (avis ou
	   erreurs). */
	static function ajax_bulk() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) ) {
			wp_send_json_error( array( 'errors' => array( __( 'Verification refused: reload the page.',
				'furniconcierge-room-planner' ) ) ), 403 );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$id = FurniC_Planner_Pieces_Admin::id( $_POST['product'] ?? 0 );
		$p  = $id ? wc_get_product( $id ) : null;
		$op = is_string( $_POST['op'] ?? null ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) :
			'';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! $p || ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) ||
			! current_user_can( 'edit_product', $id ) ) {
			wp_send_json_error( array( 'errors' => array( __( 'Not allowed to edit this product.',
				'furniconcierge-room-planner' ) ) ), 403 );
		}
		if ( ! in_array( $op, array( 'remove', 'duplicate' ), true ) ) {
			wp_send_json_error( array( 'errors' => array( __( 'Verification refused: reload the page.',
				'furniconcierge-room-planner' ) ) ), 400 );
		}
		$text = function ( $w ) {
			return FurniC_Planner_Pieces_Admin::error_text( $w );
		};
		/* 1.11.1-rc1 : pas de copie dans le simulateur sans confirmation (rien n'est écrit) */
		if ( self::premium_refused( $p ) ) {
			wp_send_json_error( array( 'errors' => array( $text( array( 0, 'premium_confirm' ) ) ) ), 200 );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$copy = self::premium( $p );
		$refs = self::refs( FurniC_Planner_Input::texts( wp_unslash( $_POST['refs'] ?? array() ) ) );
		$r    = $op === 'remove' ? self::remove_many( $p, $refs ) : self::duplicate_many( $p,
			$refs );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( $r['errors'] ) {
			wp_send_json_error( array( 'errors' => array_map( $text, array_slice( $r['errors'], 0, 10 ) ) ), 200 );
		}
		/* translators: %d: number of pieces */
		$done  = sprintf( $op === 'remove' ? __( '%d piece(s) deleted.', 'furniconcierge-room-planner' ) :
			/* translators: %d: number of pieces duplicated */
			__( '%d piece(s) duplicated.', 'furniconcierge-room-planner' ), count( $refs ) );
		$notes = array_merge( array( $done ), array_map( $text, array_slice( $r['warnings'] ?? array(), 0, 10 ) ) );
		if ( $copy && FurniC_Product_Pieces::own( $p ) ) {
			$notes[] = $text( array( 0, 'premium_copied' ) );
		}
		wp_send_json_success( array( 'notices' => $notes ) );
	}
	static function set_mode( $p, $mode ) {
		$rec = self::base( $p );
		if ( ! $rec['modules'] ) {
			return array(
				'errors'   => array( array( 0, 'no_sold_piece' ) ),
				'warnings' => array(),
			);
		}
		$rec['mode'] = $mode === 'classic' ? 'classic' : 'modular';
		return self::write( $p, $rec );
	}
	/**
	 * Configuration à écrire, contrôlée, sans écriture. Décision du propriétaire du 2026-11-16
	 * (rc105) : pièces et mode identiques à ceux du produit → rien n'est écrit (composition vendue et
	 * forme L / U gardées, le chat ne change pas) ; sinon composition recalculée à partir des pièces et forme L / U
	 * vidée (les pièces dessinent la forme), avec un avertissement. Refus : erreurs de prepare(), aucune pièce vendue
	 * (no_piece). Avertissements : assemblage (le plan de départ du simulateur), composition recalculée, pièce
	 * ignorée en mode classique.
	 */
	static function plan( $p, $rec ) {
		$base               = self::base( $p );
		$bp                 = FurniC_Product_Pieces::prepare( $base )['record'];
		$rec['composition'] = FurniC_Planner_Templates::composition( $rec );
		$prep               = FurniC_Product_Pieces::prepare( $rec );
		if ( $prep['errors'] ) {
			return array(
				'errors'    => $prep['errors'],
				'warnings'  => array(),
				'record'    => null,
				'unchanged' => false,
			);
		}
		$new  = $prep['record'];
		$same = function ( $a, $b ) {
			$k = function ( $rows ) {
				return array_map(
						function ( $r ) {
								ksort( $r );
								return $r;
						},
						$rows
					);
			};
			return $k( $a ) === $k( $b );
		};/* ordre des clés sans importance */
		if ( $base['modules'] && $same( $new['modules'], $bp['modules'] ) && $new['mode'] === $bp['mode'] ) {
			return array(
				'errors'    => array(),
				'warnings'  => array(),
				'record'    => null,
				'unchanged' => true,
			);
		}
		if ( ! $new['composition'] ) {
			return array(
				'errors'    => array( array( 0, 'no_sold_piece' ) ),
				'warnings'  => array(),
				'record'    => null,
				'unchanged' => false,
			);
		}
		$new['layout'] = array();
		$warn          = FurniC_Planner_Templates::assembly( $new );
		/* avertissement seulement si le produit avait une composition vendue distincte de ses pièces, ou une forme L / U,
		   qui vont changer */
		$norm   = function ( $rows ) {
			return array_map(
				function ( $c ) {
					return array( (string) ( $c['type'] ?? '' ), (int) ( $c['qty'] ?? 0 ), (string) ( 0 + (float) ( $c['l'] ?? 0 ) ),
						(string) ( 0 + (float) ( $c['d'] ?? 0 ) ) );
				},
				is_array( $rows ) ? array_values( $rows ) : array()
			);
		};
		$old    = FurniC_Product_Composition::rows( $p );
		$layout = FurniC_Product_Pieces::layout( $p );
		if ( ( is_array( $layout ) && $layout ) || ( $old &&
			$norm( $old ) !== $norm( FurniC_Planner_Templates::composition( $base ) ) &&
			$norm( $old ) !== $norm( $new['composition'] ) ) ) {
			$warn[] = array( 0, 'composition_recalculated' );
		}
		if ( $new['mode'] === 'classic' ) {
			foreach ( $new['modules'] as $i => $r ) {
				if ( ( $r['type'] ?? '' ) !== 'seat' && (int) ( $r['qty'] ?? 0 ) > 0 ) {
					$warn[] = array( $i + 1, 'classic_ignored' );
				}
			}
		}
		return array(
			'errors'    => array(),
			'warnings'  => $warn,
			'record'    => $new,
			'unchanged' => false,
		);
	}
	/** Écriture contrôlée (tout ou rien) ; un plan non accepté par le simulateur est signalé, pas bloqué
	   (construction pièce par pièce). */
	static function write( $p, $rec ) {
		$pl = self::plan( $p, $rec );
		if ( $pl['errors'] || $pl['unchanged'] ) {
			return array(
				'errors'    => $pl['errors'],
				'warnings'  => array(),
				'unchanged' => $pl['unchanged'],
			);
		}
		$r = FurniC_Product_Pieces::save( $p, $pl['record'] );
		if ( is_wp_error( $r ) ) {
			$d = $r->get_error_data();
			return array(
				'errors'    => $d['errors'] ?? array( array( 0, 'number' ) ),
				'warnings'  => array(),
				'unchanged' => false,
			);
		}
		/* 1.9.0-rc3 : plan de départ dessiné revérifié après l'écriture ; retiré s'il ne
		   correspond plus */
		if ( class_exists( 'FurniC_Planner_Editor' ) && FurniC_Planner_Editor::revalidate_start( $p ) ) {
			$pl['warnings'][] = array( 0, 'start_reset' );
		}
		return array(
			'errors'    => array(),
			'warnings'  => $pl['warnings'],
			'unchanged' => false,
		);
	}
	/** la pièce saisie est contrôlée comme en mode modulaire, même si le produit est en
	   mode classique. */
	static function row_errors( $row ) {
		$out = array();
		foreach ( FurniC_Product_Pieces::prepare(
			array(
				'mode'    => 'modular',
				'modules' => array( $row ),
			)
		)['errors'] as $e ) {
			if ( $e[1] !== 'ref_duplicate' ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/* ---------- gestionnaire (admin-post) ---------- */
	static function key() {
		return 'furnic_pieces_form_' . get_current_user_id();
	}
	/** Gestionnaire admin-post de l'éditeur de pièces d'un produit : op add / update / remove / mode ($_POST op, piece, piece_ref).
	   Nonce, capacité et droit sur le produit vérifiés (403 sinon) ; retrait et mode refusés sans confirmation de la copie.
	   Garde le résultat 10 minutes (saisie gardée si erreur) puis redirige vers la fiche du produit ; ne retourne pas. */
	static function post() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$id = FurniC_Planner_Pieces_Admin::id( $_POST['product'] ?? 0 );
		$p  = $id ? wc_get_product( $id ) : null;
		$op = is_string( $_POST['op'] ?? null ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) :
			'';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! $p || ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) ||
			! current_user_can( 'edit_product', $id ) ) {
			wp_die( esc_html__( 'Not allowed to edit this product.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau nettoyé aussitôt par FurniC_Planner_Input::piece() (clés connues, texte nettoyé), puis validé champ par champ.
		$in      = FurniC_Planner_Input::piece( is_array( $_POST['piece'] ?? null ) ? wp_unslash( $_POST['piece'] ) : array() );
		$ref     = is_string( $_POST['piece_ref'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['piece_ref'] ) ) : '';
		$copied0 = self::premium( $p );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		if ( $op === 'add' ) {
			$r = self::add( $p, $in );
		} elseif ( $op === 'update' ) {
			$r = self::update( $p, $ref, $in );
		} elseif ( in_array( $op, array( 'remove', 'mode' ), true ) && self::premium_refused( $p ) ) {
			$r = array(
				'errors'   => array( array( 0, 'premium_confirm' ) ),
				'warnings' => array(),
			);
		} elseif ( $op === 'remove' ) {
			$r = self::remove_with_copy( $p, $ref );
		} elseif ( $op === 'mode' ) {
			$r = self::set_mode( $p, is_string( $_POST['mode'] ?? null ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '' );
		} else {
			$r = array(
				'errors'   => array( array( 0, 'number' ) ),
				'warnings' => array(),
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			);
		}       /* avis de copie après toute écriture qui a copié la fiche produit */
		if ( $copied0 && ! $r['errors'] && FurniC_Product_Pieces::own( $p ) && ! in_array(
			'premium_copied',
			array_map(
				function ( $w ) {
					return $w[1];
				},
				$r['warnings']
			),
			true
		) ) {
			$r['warnings'][] = array( 0, 'premium_copied' );
		}
		set_transient(
			self::key(),
			array(
				'product'   => $id,
				'op'        => $op,
				'unchanged' => ! empty( $r['unchanged'] ),
				'ref'       => $ref,
				'input'     => $r['errors'] ? $in : null,
				'errors'    => $r['errors'],
				'warnings'  => $r['warnings'],
			),
			600
		);
		wp_safe_redirect(
			FurniC_Planner_Pieces_Admin::url(
				array(
					'product'    => $id,
					'piece_done' => $r['errors'] ? '0' : '1',
				)
			)
			. ( ( $r['errors'] && $op !== 'remove' ) ? '#furnic-piece-form' : '' )
		);
		exit;
	}

	/* ---------- affichage (fiche du produit) ---------- */
	/** Résultat de la dernière action pour ce produit (une seule fois). */
	static function flash( $id ) {
		$k = self::key();
		$v = get_transient( $k );
		if ( ! is_array( $v ) || (int) ( $v['product'] ?? 0 ) !== (int) $id ) {
			return null;
		}
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $k );
		}
		return $v;
	}
	static function op_text( $op ) {
		$l = array(
			'add'    => __( 'Piece added.', 'furniconcierge-room-planner' ),
			'update' => __( 'Piece updated.', 'furniconcierge-room-planner' ),
			'remove' => __( 'Piece removed.', 'furniconcierge-room-planner' ),
			'mode'   => __( 'Simulator mode saved.', 'furniconcierge-room-planner' ),
		);
		return $l[ $op ] ?? '';
	}
	/** Bouton « Retirer » d'une pièce. */
	/** 1.11.1-rc1 : « Retirer » ; sur un produit de la fiche produit, l'avis signale la copie dans le simulateur. */
	static function remove_with_copy( $p, $ref ) {
		$copy = self::premium( $p );
		$r    = self::remove_piece( $p, $ref );
		if ( $copy && ! $r['errors'] && FurniC_Product_Pieces::own( $p ) ) {
			$r['warnings'][] = array( 0, 'premium_copied' );
		}
		return $r;
	}
	static function remove_button( $p, $ref ) {
		$premium = self::premium( $p );/* 1.11.1-rc1 : avertissement de copie dans la confirmation, puis confirmation envoyée */
		$o       = '<form method="post" class="furnic-piece-remove" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'" data-confirm="' . esc_attr( __( 'Remove this piece? The product sheet (extension) data is never modified.',
			'furniconcierge-room-planner' ) . ( $premium ? "\n\n" . self::premium_warning() : '' ) ) .
			'"><input type="hidden" name="action" value="furnic_pieces_piece"><input type="hidden" name="op" value="remove">' . (
			$premium ? '<input type="hidden" name="premium_ok" value="1">' : '' ) .
			'<input type="hidden" name="product" value="' . (int) $p->get_id() .
			'"><input type="hidden" name="piece_ref" value="' . esc_attr( $ref ) . '">';
		ob_start();
		wp_nonce_field( self::NONCE );
		$o .= ob_get_clean();
		return $o . '<button class="button-link">' . esc_html__( 'Remove', 'furniconcierge-room-planner' ) .
			'</button></form>';
	}
	/**
	 * Formulaire « Ajouter une pièce » ou « Modifier la pièce » ($ref), prérempli ($values) après un refus.
	 * 1.9.0-rc9 (maquette validée) : seulement l'essentiel — nom, type en vignettes, côté de l'accoudoir, mesures,
	 * quantité et maximum ; raccords et biseau déduits du type (row()) ; réglages avancés repliés (raccord, mesure au
	 * choix du client, places, référence). Les anciens champs (hauteur, côté dans le plan, ordre, rotation) ne sont
	 * plus affichés : leurs valeurs enregistrées sont gardées.
	 */
	static function render_form( $p, $ref = '', $values = null, $errors = array() ) {
		$rec     = self::base( $p );
		$i       = $ref !== '' ? self::find( $rec, $ref ) : -1;
		$edit    = $i >= 0;
		$cur     = $edit ? $rec['modules'][ $i ] : array();
		$v       = function ( $k ) use ( $values, $cur ) {
			$x = is_array( $values ) && array_key_exists( $k, $values ) ? $values[ $k ] : ( $cur[ $k ] ?? '' );
			return is_scalar( $x ) ? (string) $x : '';
		};
		$join    = self::common_join( $rec );
		$premium = self::premium( $p );
		$U       = 'FurniC_Planner_Admin_UI';
		$warn    = self::premium_warning();
		if ( $edit ) {
			/* translators: %s: piece name */
			echo '<h3 class="furnic-pieces-subtitle">' . esc_html( sprintf(__( 'Edit « %s »',
				'furniconcierge-room-planner' ), $v( 'label' ) ) ) . '</h3>';
		}
		if ( $premium ) {
			echo '<p class="furnic-pieces-limit">' . esc_html( $warn ) . '</p>';
		}
		if ( $errors ) {
			echo '<ul class="furnic-pieces-limit">';
			foreach ( array_slice( $errors, 0, 10 ) as $e ) {
				echo '<li>' . esc_html( FurniC_Planner_Pieces_Admin::error_text( $e ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<form method="post" id="furnic-piece-form" class="furnic-pieces-form" action="' .
			esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $premium ? ' data-confirm="' . esc_attr( $warn ) . '"' : '' ) .
			' data-measure-msg="' . esc_attr__( 'Width and depth must be between 1 and 500 cm.',
			'furniconcierge-room-planner' ) .
			'"><input type="hidden" name="action" value="furnic_pieces_piece"><input type="hidden" name="op" value="' . ( $edit ?
			'update' : 'add' ) . '"><input type="hidden" name="product" value="' . (int) $p->get_id() .
			'"><input type="hidden" name="piece[_flags]" value="1">';
		if ( $edit ) {
			echo '<input type="hidden" name="piece_ref" value="' . esc_attr( $ref ) . '">';
		}
		wp_nonce_field( self::NONCE );
		$type = $v( 'type' ) !== '' ? $v( 'type' ) : 'middle';
		$arm  = $v( 'arm' ) !== '' ? $v( 'arm' ) : $U::arm_of( $v( 'plan_ports' ) );
		echo wp_kses( $U::row( __( 'Name', 'furniconcierge-room-planner' ),
			'<input type="text" class="regular-text" maxlength="100" required name="piece[label]" value="' .
			esc_attr( $v( 'label' ) ) . '">' ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::type_and_arm( 'piece', $type, $arm ), FurniC_Planner_Admin_UI::allowed_html() );
		/* 1.10.1-rc1 : largeur et profondeur obligatoires (envoi bloqué par le navigateur, champs encadrés par
		   planner-pieces-admin.js) */
		echo wp_kses( $U::row( __( 'Measures', 'furniconcierge-room-planner' ), '<span class="furnic-pieces-inline">' .
			esc_html__( 'Width', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'w', $v( 'w' ), 1, 500, '',
			' required data-furnic-measure aria-label="' . esc_attr__( 'Width', 'furniconcierge-room-planner' ) . '"' ) . ' × ' .
			esc_html__( 'Depth', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'd', $v( 'd' ), 1, 500, '',
			' required data-furnic-measure aria-label="' . esc_attr__( 'Depth', 'furniconcierge-room-planner' ) . '"' ) .
			' cm</span>' ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::row( __( 'Sale', 'furniconcierge-room-planner' ), '<span class="furnic-pieces-inline">' .
			esc_html__( 'Quantity in the product page', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'qty',
			$edit || is_array( $values ) ? $v( 'qty' ) : '1', 0, 20 ) . ' ' . esc_html__( 'Maximum the customer can add',
			'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'max', $v( 'max' ), 1, 99 ) . '</span>' ),
			FurniC_Planner_Admin_UI::allowed_html() );
		echo '<details class="furnic-pieces-adv"><summary>' . esc_html__( 'Advanced settings (rarely needed)',
			'furniconcierge-room-planner' ) . '</summary>';
		echo wp_kses( $U::row( __( 'Join', 'furniconcierge-room-planner' ), '<span class="furnic-pieces-inline">' .
			esc_html__( 'Join depth', 'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'plan_join', ( $edit ||
			is_array( $values ) ) ? $v( 'plan_join' ) : ( $join !== '' ? $join : '95' ), 1, 500 ) . ' cm</span>' . FurniC_Docs::help_icon( 'room-planner/pieces-produit', '', __( 'Join depth', 'furniconcierge-room-planner' ) ), __(
			'Default: the one of the other pieces of the product. Corner: bevel calculated automatically (width − join).',
			'furniconcierge-room-planner' ) ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses(
			$U::row(
				__( 'Measure chosen by the customer', 'furniconcierge-room-planner' ),
				'<span class="furnic-pieces-inline"><label><input type="checkbox" name="piece[width_edit]" value="yes"' .
					( $v( 'width_edit' ) === 'yes' ? ' checked' : '' ) . '> ' . esc_html__( 'The customer chooses the width',
					'furniconcierge-room-planner' ) . '</label> ' . esc_html__( 'between', 'furniconcierge-room-planner' ) . ' ' .
					$U::number( 'piece', 'w_min', $v( 'w_min' ), 1, 500, 'min' ) . ' ' . esc_html__( 'and',
					'furniconcierge-room-planner' ) . ' ' . $U::number( 'piece', 'w_max', $v( 'w_max' ), 1, 500, 'max' ) . ' cm</span>' . FurniC_Docs::help_icon( 'room-planner/pieces-produit', '', __( 'Measure chosen by the customer', 'furniconcierge-room-planner' ) )
				. '<p data-dormeuse-only><label><input type="checkbox" name="piece[depth_edit]" value="yes"' .
					( $v( 'depth_edit' ) === 'yes' ? ' checked' : '' ) . '> ' . esc_html__(
					'Length chosen by the customer (chaise longue)', 'furniconcierge-room-planner' ) . '</label></p>'
			),
			FurniC_Planner_Admin_UI::allowed_html()
		);
		$pp = $v( 'plan_ports' );
		if ( $pp === '' && $edit ) {
			$pp = 'none';/* 1.9.0-rc10 : pièce existante sans raccords enregistrés = libre */
		}
		$isFree = is_array( $values ) && array_key_exists( '_flags', $values ) ? ( $values['free'] ?? '' ) === 'yes' :
			$pp === 'none';/* rc10 : après une erreur, choix posté repris */
		echo wp_kses( $U::free_box( 'piece', $isFree && $type !== 'seat' && ( $edit || is_array( $values ) ) ),
			FurniC_Planner_Admin_UI::allowed_html() );/* pièce autonome d'un autre type */
		echo wp_kses( $U::row( __( 'Seats', 'furniconcierge-room-planner' ), $U::number( 'piece', 'seats', $v( 'seats' ), 0,
			30, __( 'auto', 'furniconcierge-room-planner' ) ), __( 'For the cushions drawn on a stand-alone sofa.',
			'furniconcierge-room-planner' ) ), FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::row( __( 'Reference', 'furniconcierge-room-planner' ),
			'<input type="text" maxlength="60" name="piece[ref]" value="' . esc_attr( $edit ? $ref : $v( 'ref' ) ) .
			'" placeholder="' . esc_attr__( 'automatic', 'furniconcierge-room-planner' ) . '">', __(
			'Left empty, it is made from the name.', 'furniconcierge-room-planner' ) ),
			FurniC_Planner_Admin_UI::allowed_html() );
		echo '</details>';
		echo '<p class="furnic-pieces-actions"><button class="button button-primary">' . esc_html( $edit ?
			__( 'Save the piece', 'furniconcierge-room-planner' ) : __( 'Add the piece', 'furniconcierge-room-planner' ) ) .
			'</button>';
		if ( $edit ) {
			echo ' <a class="button" href="' . esc_url(
				FurniC_Planner_Pieces_Admin::url( array( 'product' => (int) $p->get_id() ) ) ) . '#furnic-sec-pieces">' .
				esc_html__( 'Cancel', 'furniconcierge-room-planner' ) . '</a>';
		}
		echo '</p></form>';
	}
	/** Mode du simulateur (classique : seules les places autonomes servent) — 1.9.0-rc9 : rubrique « Outils ». */
	static function render_mode( $p ) {
		$rec = self::base( $p );
		if ( ! $rec['modules'] ) {
			return '';
		}
		$m = ( $rec['mode'] ?? '' ) === 'classic' ? 'classic' : 'modular';
		ob_start();
		$premium = self::premium( $p );
		echo '<form method="post" class="furnic-pieces-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . (
			$premium ? ' data-confirm="' . esc_attr( self::premium_warning() ) . '"' : '' ) .
			'><input type="hidden" name="action" value="furnic_pieces_piece"><input type="hidden" name="op" value="mode"><input type="hidden" name="product" value="' .
			(int) $p->get_id() . '">' . ( $premium ? '<input type="hidden" name="premium_ok" value="1">' : '' );
		wp_nonce_field( self::NONCE );
		echo '<label class="screen-reader-text" for="furnic-pieces-mode">' . esc_html__( 'Simulator mode',
			'furniconcierge-room-planner' ) . '</label><select id="furnic-pieces-mode" name="mode"><option value="modular"' .
			( $m === 'modular' ? ' selected' : '' ) . '>' . esc_html__( 'Modular: all pieces are used',
			'furniconcierge-room-planner' ) . '</option><option value="classic"' . ( $m === 'classic' ? ' selected' : '' ) .
			'>' . esc_html__( 'Classic: only stand-alone seats are used', 'furniconcierge-room-planner' ) .
			'</option></select> <button class="button">' . esc_html__( 'Save the mode', 'furniconcierge-room-planner' ) .
			'</button></form>';
		return ob_get_clean();
	}
}
