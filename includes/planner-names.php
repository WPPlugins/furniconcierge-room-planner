<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 2.0.0-rc9 (décision A4, réponse 5c et « Oui, avec cases » du 2026-11-22) : écran « Corriger les noms » des pièces.
 * - Propose, sans rien écrire : orthographe (accents des mots connus, nom tout en majuscules, chiffre collé : «
 * 1place » → « 1 place », première lettre en majuscule) et renommages A4 reconnus par le nom (rallonge → module
 * sans accoudoir, dormeuse → méridienne, pause café → console, accoudoir → élément avec accoudoir, côté
 * d'après le raccord).
 * - Écrit seulement les lignes cochées, après nonce + `manage_woocommerce` (+ `edit_product` pour un produit) ; la
 * correction est recalculée à l'écriture (le nom envoyé par le navigateur n'est jamais écrit) ; seul le champ «
 * label » change dans la méta (reste repris à l'identique) ; la composition vendue suit le nouveau nom quand toutes
 * les pièces de l'ancien nom le reçoivent.
 * - Noms proposés dans la langue du site ; accents français seulement pour un site en français.
 * - Pièces d'une autre extension (fiche produit d'une autre extension) : listées en lecture seule, jamais écrites.
 * - Bibliothèque déjà enregistrée : mêmes corrections + ajout des pièces par défaut manquantes ; bibliothèque
 * non enregistrée : rien à faire (la liste par défaut est déjà à jour).
 * Mots reconnus : constantes ci-dessous, complétables par le filtre « furnic_planner_name_words » (règle
 * générale, pas de cas en dur).
 */
final class FurniC_Planner_Names {
	const NONCE        = 'furnic_pieces_names';
	const ACTION       = 'furnic_pieces_names';
	const MAX_PRODUCTS = 300;
	/** Accents des mots de pièce saisis sans accent (mot entier, insensible à la casse) ; appliqués seulement quand le
	   site est en français. */
	const ACCENTS = array(
		'canape'      => 'canapé',
		'canapes'     => 'canapés',
		'meridienne'  => 'méridienne',
		'meridiennes' => 'méridiennes',
		'cafe'        => 'café',
		'element'     => 'élément',
		'elements'    => 'éléments',
	);
	/** Mots de pièce connus (sans accent) : un nom tout en majuscules n'est remis en minuscules que s'il n'est fait que
		de ces mots et de nombres (« CANAPE 3 PLACES » → « Canapé 3 places » ; « CANAPE XL », « SALON MODELE-X »
		gardés) ; la première lettre n'est mise en majuscule que si le nom commence par l'un d'eux (« iPhone » gardé).
		. */
	const KNOWN = array(
		'canape',
		'canapes',
		'place',
		'places',
		'fauteuil',
		'fauteuils',
		'rallonge',
		'rallonges',
		'accoudoir',
		'accoudoirs',
		'angle',
		'angles',
		'meridienne',
		'meridiennes',
		'dormeuse',
		'dormeuses',
		'pouf',
		'poufs',
		'table',
		'basse',
		'meuble',
		'module',
		'modules',
		'element',
		'elements',
		'console',
		'pause',
		'cafe',
		'gauche',
		'droite',
		'droit',
		'sans',
		'avec',
		'seul',
		'seule',
		'et',
		'de',
		'd',
		'a',
	);
	/** Anciens noms → nom A4 (clé sans accent, minuscules ; type de pièce exigé). Nom : un des noms de name(), ou
	   'arm' (côté d'après le raccord). */
	const A4 = array(
		'rallonge'         => array( 'middle', 'Module without arm' ),
		'extension'        => array( 'middle', 'Module without arm' ),
		'pause cafe'       => array( 'coffee', 'Console' ),
		'coffee break'     => array( 'coffee', 'Console' ),
		'dormeuse'         => array( 'dormeuse', 'Chaise longue' ),
		'dormeuse droite'  => array( 'dormeuse', 'Right chaise longue' ),
		'dormeuse gauche'  => array( 'dormeuse', 'Left chaise longue' ),
		'accoudoir'        => array( 'end', 'arm' ),
		'accoudoir gauche' => array( 'end', 'Element with left arm' ),
		'accoudoir droit'  => array( 'end', 'Element with right arm' ),
		'accoudoir droite' => array( 'end', 'Element with right arm' ),
	);
	/** Nom A4 traduit (appels littéraux : textes relevés par les outils de traduction). */
	static function name( $k ) {
		switch ( $k ) {
			case 'Module without arm':
			return __( 'Module without arm', 'furniconcierge-room-planner' );
			case 'Console':
			return __( 'Console', 'furniconcierge-room-planner' );
			case 'Chaise longue':
			return __( 'Chaise longue', 'furniconcierge-room-planner' );
			case 'Right chaise longue':
			return __( 'Right chaise longue', 'furniconcierge-room-planner' );
			case 'Left chaise longue':
			return __( 'Left chaise longue', 'furniconcierge-room-planner' );
			case 'Element with arm':
			return __( 'Element with arm', 'furniconcierge-room-planner' );
			case 'Element with left arm':
			return __( 'Element with left arm', 'furniconcierge-room-planner' );
			case 'Element with right arm':
			return __( 'Element with right arm', 'furniconcierge-room-planner' );
		}
		return null;
	}
	static function words() {
		$w = array(
			'accents' => self::ACCENTS,
			'a4'      => self::A4,
			'known'   => self::KNOWN,
		);
		$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_name_words', $w ) : $w;
		return array(
			'accents' => is_array( $f['accents'] ?? null ) ? $f['accents'] : self::ACCENTS,
			'a4'      => is_array( $f['a4'] ?? null ) ? $f['a4'] : self::A4,
			'known'   => is_array( $f['known'] ?? null ) ? $f['known'] : self::KNOWN,
		);
	}
	/** Langue du site (pas celle du profil de l'administrateur) : les noms écrits sont vus par les visiteurs. */
	static function site_locale() {
		return function_exists( 'get_locale' ) ? (string) get_locale() : '';
	}
	static $in_site = 0;/* une seule bascule de langue par relevé, pas une par pièce */
	static function in_site_locale( $fn ) {
		if ( self::$in_site > 0 ) {
			return $fn();
		}
		$sw = function_exists( 'switch_to_locale' ) && self::site_locale() !== '' && switch_to_locale( self::site_locale() );
		self::$in_site++;
		try {
			return $fn();
		} finally {
			self::$in_site--;
			if ( $sw && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
		}
	}
	/** Clé de comparaison : minuscules, sans accents, espaces simples. */
	static function key( $s ) {
		$s = mb_strtolower( trim( (string) $s ) );
		$s = strtr(
			$s,
			array(
				'é' => 'e',
				'è' => 'e',
				'ê' => 'e',
				'ë' => 'e',
				'à' => 'a',
				'â' => 'a',
				'î' => 'i',
				'ï' => 'i',
				'ô' => 'o',
				'ù' => 'u',
				'û' => 'u',
				'ç' => 'c',
			)
		);
		return preg_replace( '/\s+/u', ' ', $s );
	}
	static function ucfirst( $s ) {
		return mb_strtoupper( mb_substr( $s, 0, 1 ) ) . mb_substr( $s, 1 );
	}
	/** Orthographe seule (aucun changement de sens). */
	static function spelling( $label ) {
		$s = preg_replace( '/\s+/u', ' ', trim( (string) $label ) );
		if ( $s === '' ) {
			return $s;
		}
		$W    = self::words();
		$known = array_fill_keys( array_merge( array_map( 'strval', $W['known'] ), array_map( 'strval',
			array_keys( $W['accents'] ) ) ), true );
		$fr    = self::site_locale() === '' || stripos( self::site_locale(),
			'fr' ) === 0;/* accents français seulement pour un site en français */
		preg_match_all( '/\p{L}+/u', $s, $m );
		$words = array_map(
			function ( $w ) {
				return self::key( $w );
			},
			$m[0]
		);
		if ( $words && ! preg_match( '/\p{Ll}/u', $s ) && preg_match( '/\p{L}{4,}/u', $s ) && ! array_diff( $words,
			array_keys( $known ) ) ) {
			$s = mb_strtolower( $s );
		}
		if ( $fr ) {
			$s = preg_replace_callback(
				'/(?<![\p{L}\p{N}])(\p{L}+)(?![\p{L}\p{N}])/u',
				function ( $m ) use ( $W ) {
					$k = mb_strtolower( $m[1] );
					if ( ! isset( $W['accents'][ $k ] ) || ! is_string( $W['accents'][ $k ] ) ) {
						return $m[1];
					}
					$w = $W['accents'][ $k ];
					return preg_match( '/^\p{Lu}/u', $m[1] ) ? self::ucfirst( $w ) : $w;
				},
				$s
			);
		}
		$s = preg_replace( '/(\p{N})(places?)(?![\p{L}\p{N}])/iu', '$1 $2',
			$s );/* « 1place » → « 1 place » (seulement devant « place ») */
		return $words && isset( $known[ $words[0] ] ) && preg_match( '/^\p{Ll}/u', $s ) ? self::ucfirst( $s ) : $s;
	}
	/** Nom A4 pour un ancien nom reconnu (numéro et précision entre parenthèses gardés), sinon null. $ports : raccords
	   de la pièce. */
	static function a4( $label, $type, $ports = '' ) {
		if ( ! preg_match( '/^(.*?)\s*(\d+)?\s*(\([^()]*\))?$/u', trim( (string) $label ), $m ) ) {
			return null;
		}
		$base = self::key( $m[1] );
		$A    = self::words()['a4'];
		if ( ! isset( $A[ $base ] ) || ! is_array( $A[ $base ] ) ) {
			return null;
		}
		[$need, $name] = $A[ $base ] + array( null, null );
		if ( ! is_string( $name ) || ( $need !== null && $need !== $type ) ) {
			return null;
		}
		/* raccord à droite (R) = accoudoir à gauche : côté écrit (nom ou parenthèse)
		   contraire au raccord → rien proposé */
		$side = $ports === 'R' ? 'left' : ( $ports === 'L' ? 'right' : '' );
		$par  = self::key( $m[3] ?? '' );
		if ( $side !== '' && ( ( $name === 'Element with left arm' && $side !== 'left' ) ||
			( $name === 'Element with right arm' && $side !== 'right' ) || ( $side === 'left' && strpos( $par,
			'raccord a gauche' ) !== false ) || ( $side === 'right' && strpos( $par, 'raccord a droite' ) !== false ) ) ) {
			return null;
		}
		if ( $name === 'arm' ) {
			$name = $side === 'left' ? 'Element with left arm' : ( $side === 'right' ? 'Element with right arm' :
				'Element with arm' );
		}
		$out = self::name( $name );
		if ( $out === null ) {
			return null;
		}
		if ( ( $m[2] ?? '' ) !== '' ) {
			$out .= ' ' . $m[2];
		}
		if ( ( $m[3] ?? '' ) !== '' ) {
			$out .= ' ' . $m[3];
		}
		return $out;
	}
	/** Correction proposée : ['label'=>nouveau nom, 'kind'=>'a4'|'spelling'], ou null si rien à changer (ou nom proposé
		de plus de 100 caractères, longueur maximale d'un nom). Noms dans la langue du site. */
	static function suggest( $label, $type, $ports = '' ) {
		return self::in_site_locale(
			function () use ( $label, $type, $ports ) {
				$label = (string) $label;
				$sp    = self::spelling( $label );
				$a     = self::a4( $sp, (string) $type, (string) $ports );
				$new   = $a !== null ? self::spelling( $a ) : $sp;
				return $new !== '' && $new !== $label && mb_strlen( $new ) <= 100 ? array(
					'label' => $new,
					'kind'  => $a !== null ? 'a4' : 'spelling',
				) : null;
			}
		);
	}
	static function ports_of( $r ) {
		$p = (string) ( $r['plan_ports'] ?? ( $r['ports'] ?? '' ) );
		return $p;
	}
	static function strs( $v ) {
		return array_values( array_filter( array_map( 'strval', array_filter( is_array( $v ) ? $v : array(), 'is_scalar' ) ),
			'strlen' ) );
	}

	/* ---------- relevé (lecture seule) ---------- */
	/** Produits qui ont des pièces : [id => ['name','source','rows'=>[[ref,label,new,kind]]]] (lignes à corriger
	   seulement). */
	static function products( $ids = null ) {
		if ( $ids === null ) {
			if ( ! class_exists( 'WP_Query' ) ) {
				return array();
			}
			$q         = new WP_Query(
				array(
					'post_type'      => 'product',
					'post_status'    => 'any',
					'posts_per_page' => self::MAX_PRODUCTS,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
			$ids        = is_array( $q->posts ) ? $q->posts : array();
			self::$more = (int) $q->found_posts > count( $ids );
		}
		$out = array();
		foreach ( $ids as $pid ) {
			$p = wc_get_product( (int) $pid );
			if ( ! $p ) {
				continue;
			}
			$src = FurniC_Product_Pieces::source( $p );
			if ( $src === '' ) {
				continue;
			}
			$rows = array();
			$mods = $src === 'sales' ? ( FurniC_Product_Pieces::own( $p )['modules'] ?? array() ) :
				FurniC_Product_Pieces::modules( $p );
			foreach ( is_array( $mods ) ? $mods : array() as $r ) {
				if ( ! is_array( $r ) ) {
					continue;
				}
				$s = self::suggest( $r['label'] ?? '', $r['type'] ?? '', self::ports_of( $r ) );
				if ( $s ) {
					$rows[] = array(
						'ref'   => (string) ( $r['ref'] ?? '' ),
						'label' => (string) ( $r['label'] ?? '' ),
						'new'   => $s['label'],
						'kind'  => $s['kind'],
					);
				}
			}
			if ( $rows ) {
				$out[ (int) $pid ] = array(
					'name'   => $p->get_name(),
					'source' => $src,
					'rows'   => $rows,
				);
			}
		}
		return $out;
	}
	/** Plus de produits que MAX_PRODUCTS : l'écran le dit. */
	static $more = false;
	/** Bibliothèque enregistrée : corrections et pièces par défaut manquantes ; rien si la bibliothèque n'est pas
	   enregistrée. */
	static function library() {
		$o = function_exists( 'get_option' ) ? get_option( FurniC_Planner_Standard::OPTION, null ) : null;
		if ( ! is_array( $o ) || ! is_array( $o['pieces'] ?? null ) ) {
			return array(
				'saved'   => false,
				'rows'    => array(),
				'missing' => array(),
			);
		}
		$all  = FurniC_Planner_Standard::all();
		$rows = array();
		foreach ( $all as $s ) {
			$x = self::suggest( $s['label'], $s['type'], $s['ports'] );
			if ( $x ) {
				$rows[] = array(
					'id'    => $s['id'],
					'label' => $s['label'],
					'new'   => $x['label'],
					'kind'  => $x['kind'],
				);
			}
		}
		$missing = array();
		foreach ( FurniC_Planner_Standard::defaults() as $d ) {
			if ( ! isset( $all[ $d['id'] ] ) ) {
				$missing[] = $d;
			}
		}
		return array(
			'saved'   => true,
			'rows'    => $rows,
			'missing' => $missing,
		);
	}

	/* ---------- écriture (lignes cochées seulement) ---------- */
	/** Renomme les pièces cochées d'un produit à pièces du simulateur ; ['done'=>n,'error'=>''|code]. Rien d'écrit en cas de refus.
		La méta est reprise telle quelle et seul le champ « label » des lignes cochées change
		(forme « legacy », liens, plan de départ et champs inconnus gardés à l'identique) ; écrite seulement si elle ne
		crée aucune erreur de contrôle nouvelle. Une ligne de composition ne suit le nouveau nom
		que si TOUTES les pièces de l'ancien nom reçoivent le même. */
	static function apply_product( $pid, $refs ) {
		$p = wc_get_product( (int) $pid );
		if ( ! $p || ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) ||
			! current_user_can( 'edit_product', (int) $pid ) ) {
			return array(
				'done'  => 0,
				'error' => 'denied',
			);/* même règle que l'éditeur de pièces */
		}
		if ( ! FurniC_Product_Pieces::own( $p ) ) {
			return array(
				'done'  => 0,
				'error' => 'other_source',
			);/* pièces d'une autre extension : jamais écrites */
		}
		$raw = $p->get_meta( FurniC_Product_Pieces::META, true );
		if ( ! is_array( $raw ) || ! is_array( $raw['modules'] ?? null ) ) {
			return array(
				'done'  => 0,
				'error' => 'invalid',
			);
		}
		$refs = self::strs( $refs );
		$new  = $raw;
		$done = 0;
		$by   = array();
		foreach ( $raw['modules'] as $i => $r ) {
			if ( ! is_array( $r ) || ! is_scalar( $r['label'] ?? null ) ) {
				continue;
			}
			$old              = (string) $r['label'];
			$by[ $old ]['all'] = ( $by[ $old ]['all'] ?? 0 ) + 1;
			if ( ! is_scalar( $r['ref'] ?? null ) || ! in_array( (string) $r['ref'], $refs, true ) ) {
				continue;
			}
			$s = self::suggest( $old, is_scalar( $r['type'] ?? null ) ? (string) $r['type'] : '', is_scalar( $r['plan_ports'] ??
				null ) ? (string) $r['plan_ports'] : '' );
			if ( ! $s ) {
				continue;
			}
			$new['modules'][ $i ]['label'] = $s['label'];
			$done++;
			$by[ $old ]['to'][ $s['label'] ] = ( $by[ $old ]['to'][ $s['label'] ] ?? 0 ) + 1;
		}
		if ( ! $done ) {
			return array(
				'done'  => 0,
				'error' => '',
			);
		}
		if ( is_array( $raw['composition'] ?? null ) ) {
			foreach ( $raw['composition'] as $i => $c ) {
				$t  = is_array( $c ) && is_scalar( $c['type'] ?? null ) ? (string) $c['type'] : null;
				$to = $t !== null ? ( $by[ $t ]['to'] ?? array() ) : array();
				if ( count( $to ) === 1 && array_sum( $to ) === $by[ $t ]['all'] ) {
					$new['composition'][ $i ]['type'] = array_keys( $to )[0];
				}
			}
		}
		$err = function ( $x ) {
			return array_map( 'json_encode', FurniC_Product_Pieces::prepare( $x )['errors'] );
		};
		if ( array_diff( $err( $new ), $err( $raw ) ) ) {
			return array(
				'done'  => 0,
				'error' => 'invalid',
			);
		}
		$p->update_meta_data( FurniC_Product_Pieces::META, $new );
		$p->save();
		FurniC_Product_Pieces::forget( $p );
		return array(
			'done'  => $done,
			'error' => '',
		);
	}
	/** Bibliothèque enregistrée : renomme les pièces cochées, ajoute les pièces par défaut cochées (bibliothèque
	   pleine : ajout compté à part). */
	static function apply_library( $ids, $add ) {
		$lib = self::library();
		if ( ! $lib['saved'] ) {
			return array(
				'done' => 0,
				'full' => 0,
			);
		}
		$all = FurniC_Planner_Standard::all();
		$n    = 0;
		$full = 0;
		$add  = self::strs( $add );
		foreach ( self::strs( $ids ) as $id ) {
			if ( ! isset( $all[ $id ] ) ) {
				continue;
			}
			$s = self::suggest( $all[ $id ]['label'], $all[ $id ]['type'], $all[ $id ]['ports'] );
			if ( $s ) {
				$all[ $id ]['label'] = $s['label'];
				$n++;
			}
		}
		foreach ( $lib['missing'] as $d ) {
			if ( in_array( $d['id'], $add, true ) ) {
				if ( count( $all ) >= FurniC_Planner_Standard::MAX ) {
					$full++;
					continue;
				}
				$d['version'] = max( 1, FurniC_Planner_Standard::known_version( $d['id'] ) + 1 );
				$c             = FurniC_Planner_Standard::clean( $d );
				if ( $c ) {
					$all[ $c['id'] ] = $c;
					$n++;
				}
			}
		}
		if ( $n ) {
			FurniC_Planner_Standard::save_all( $all );
		}
		return array(
			'done' => $n,
			'full' => $full,
		);
	}
	static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'post' ) );
	}
	static function key_flash() {
		return 'furnic_names_flash_' . get_current_user_id();
	}
	static function post() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$done    = 0;
		$refused = 0;
		$sel     = is_array( $_POST['fix'] ?? null ) ? FurniC_Planner_Input::name_fixes( wp_unslash( $_POST['fix'] ) ) :
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			array();
		foreach ( $sel as $pid => $refs ) {
			$pid = FurniC_Planner_Pieces_Admin::id( (string) $pid );
			if ( ! $pid ) {
				continue;
			}
			$r    = self::apply_product( $pid, $refs );
			$done += $r['done'];
			if ( $r['error'] !== '' ) {
				$refused++;
			}
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$lib   = self::apply_library( is_array( $_POST['std'] ?? null ) ? FurniC_Planner_Input::texts( wp_unslash( $_POST['std'] ) ) : array(),
			is_array( $_POST['add'] ?? null ) ? FurniC_Planner_Input::texts( wp_unslash( $_POST['add'] ) ) : array() );
		$done += $lib['done'];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		set_transient(
			self::key_flash(),
			array(
				'done'    => $done,
				'refused' => $refused,
				'full'    => $lib['full'],
			),
			600
		);
		wp_safe_redirect( FurniC_Planner_Standard::url( array( 'view' => 'names' ) ) );
		exit;
	}

	/* ---------- écran ---------- */
	static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$U = 'FurniC_Planner_Admin_UI';
		$f  = get_transient( self::key_flash() );
		if ( $f ) {
			delete_transient( self::key_flash() );
		}
		echo '<div class="wrap furnic-settings furnic-pieces"><div class="furnic-sh">';
		$U::header( __( 'ROOM PLANNER · STANDARD PIECES', 'furniconcierge-room-planner' ), __( 'Correct the names',
			'furniconcierge-room-planner' ), esc_html__( 'Nothing is changed until you tick a line and confirm.',
			'furniconcierge-room-planner' ) . ' · <a href="' . esc_url( FurniC_Planner_Standard::url() ) . '">' .
			esc_html__( 'Standard pieces', 'furniconcierge-room-planner' ) . '</a>' );
		if ( is_array( $f ) ) {
			echo '<div class="notice notice-' . ( (int) ( $f['refused'] ?? 0 ) ? 'warning' : 'success' ) . '"><p>' . esc_html(
				/* translators: 1: number of names corrected, 2: number of products refused */
				sprintf(__(
				'%1$d name(s) corrected, %2$d product(s) refused.', 'furniconcierge-room-planner' ), (int) ( $f['done'] ?? 0 ),
				(int) ( $f['refused'] ?? 0 ) ) ) . '</p></div>';
		}
		[$prod, $lib] = self::in_site_locale(
			function () {
				return array( self::products(), self::library() );
			}
		);
		if ( self::$more ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf(
/* translators: %d: number of products listed */
__( 'Only the first %d products are listed.',
				'furniconcierge-room-planner' ), self::MAX_PRODUCTS ) ) . '</p></div>';
		}
		if ( is_array( $f ) && (int) ( $f['full'] ?? 0 ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'The library is full (60 pieces).',
				'furniconcierge-room-planner' ) . '</p></div>';
		}
		$own  = array_filter(
			$prod,
			function ( $x ) {
				return $x['source'] === 'sales';
			}
		);
		$other = array_diff_key( $prod, $own );
		$kind  = function ( $k ) {
			return $k === 'a4' ? __( 'New standard name', 'furniconcierge-room-planner' ) : __( 'Spelling',
				'furniconcierge-room-planner' );
		};
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
			'"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::NONCE );
		$U::card_open( __( 'Pieces of the products', 'furniconcierge-room-planner' ), __(
			'Tick the names to correct. Visitors see the new name on the product only after you confirm.',
			'furniconcierge-room-planner' ) );
		if ( ! $own ) {
			echo '<p>' . esc_html__( 'No name to correct.', 'furniconcierge-room-planner' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Correct', 'furniconcierge-room-planner' ) .
				'</th><th>' . esc_html__( 'Product', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Current name',
				'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Proposed name', 'furniconcierge-room-planner' ) .
				'</th><th>' . esc_html__( 'Reason', 'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
			foreach ( $own as $pid => $x ) {
				foreach ( $x['rows'] as $r ) {
					echo '<tr><td><input type="checkbox" name="fix[' . (int) $pid . '][]" value="' . esc_attr( $r['ref'] ) .
						'"></td><td>' . esc_html( $x['name'] . ' (#' . $pid . ')' ) . '</td><td>' . esc_html( $r['label'] ) .
						'</td><td><strong>' . esc_html( $r['new'] ) . '</strong></td><td>' . esc_html( $kind( $r['kind'] ) ) .
						'</td></tr>';
				}
			}
			echo '</tbody></table>';
		}
		$U::card_close();
		if ( $lib['saved'] && ( $lib['rows'] || $lib['missing'] ) ) {
			$U::card_open( __( 'Saved library', 'furniconcierge-room-planner' ), __(
				'Your library was saved before this version: its names are not changed automatically.',
				'furniconcierge-room-planner' ) );
			echo '<table class="widefat striped"><tbody>';
			foreach ( $lib['rows'] as $r ) {
				echo '<tr><td><input type="checkbox" name="std[]" value="' . esc_attr( $r['id'] ) . '"></td><td>' .
					esc_html( $r['label'] ) . '</td><td><strong>' . esc_html( $r['new'] ) . '</strong></td><td>' .
					esc_html( $kind( $r['kind'] ) ) . '</td></tr>';
			}
			foreach ( $lib['missing'] as $d ) {
				echo '<tr><td><input type="checkbox" name="add[]" value="' . esc_attr( $d['id'] ) .
					'"></td><td>—</td><td><strong>' . esc_html( $d['label'] ) . '</strong> (' . esc_html( $d['w'] . ' × ' . $d['d'] .
					' cm' ) . ')</td><td>' . esc_html__( 'Add the standard piece', 'furniconcierge-room-planner' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			$U::card_close();
		}
		echo '<p class="furnic-pieces-actions"><button class="button button-primary">' .
			esc_html__( 'Correct the ticked names', 'furniconcierge-room-planner' ) . '</button></p></form>';
		if ( $other ) {
			$U::card_open( __( 'Pieces from another extension', 'furniconcierge-room-planner' ), __(
				'These names come from another extension (product sheet): correct them there. Nothing is written here.',
				'furniconcierge-room-planner' ) );
			echo '<table class="widefat striped"><tbody>';
			foreach ( $other as $pid => $x ) {
				foreach ( $x['rows'] as $r ) {
					echo '<tr><td>' . esc_html( $x['name'] . ' (#' . $pid . ')' ) . '</td><td>' . esc_html( $r['label'] ) .
						'</td><td>' . esc_html( $r['new'] ) . '</td></tr>';
				}
			}
			echo '</tbody></table>';
			$U::card_close();
		}
		echo '</div></div>';
	}
}
