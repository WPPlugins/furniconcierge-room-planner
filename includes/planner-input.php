<?php
/**
 * 2.3.15 (revue WordPress.org) : nettoyage des saisies de l'administration, appelé juste après wp_unslash() ou json_decode(),
 * avant toute validation, tout traitement et tout stockage. Une fonction par structure : seules les clés attendues sont gardées,
 * chacune nettoyée selon son type ; tableaux imbriqués limités en profondeur et en taille. La validation métier (bornes, pièces
 * existantes, messages d'erreur) reste celle de chaque écran, inchangée.
 *
 * Schéma : 'text' (sanitize_text_field), 'key' (sanitize_key), 'int', 'num' (nombre fini, entier gardé entier), 'bool',
 * array( 'enum' => [...] ) (liste blanche), array( '*' => schéma ) (tableau à clés libres mais sûres), array( '#' => schéma )
 * (liste), 'tree' (récursion générique : clés sûres, valeurs texte), sinon tableau clé => schéma (clés connues seulement).
 *
 * @package FurniConcierge_Room_Planner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FurniC_Planner_Input {
	/** Profondeur maximale d'un tableau reçu. */
	const MAX_DEPTH = 6;
	/**
	 * Nombre maximal d'éléments gardés à chaque niveau d'un plan reçu par une route publique (data()), où les limites métier
	 * sont fixes (100 pièces, 30 zones). Les saisies de l'administration ne sont jamais tronquées (limites relevables par filtre) :
	 * elles restent bornées par MAX_JSON et max_input_vars.
	 */
	const MAX_ITEMS = 500;
	/** Taille maximale d'une chaîne JSON reçue (octets). */
	const MAX_JSON = 262144;
	/**
	 * Longueur maximale d'une clé de tableau, en octets (référence de pièce, identifiant, nom de champ). Une référence fait au
	 * plus 100 caractères (400 octets) ; sa clé hexadécimale de quantité (« k » + hex) au plus 801 octets.
	 */
	const KEY_MAX = 1024;

	/** Valeur nettoyée selon son schéma ; null = valeur refusée (retirée du tableau parent). */
	static function clean( $v, $schema, $depth = 0 ) {
		if ( is_string( $schema ) ) {
			switch ( $schema ) {
				case 'text':
					return is_scalar( $v ) && ! is_bool( $v ) ? sanitize_text_field( (string) $v ) : null;
				case 'key':
					return is_scalar( $v ) && ! is_bool( $v ) ? sanitize_key( (string) $v ) : null;
				case 'int':
					return is_numeric( $v ) ? (int) $v : null;
				case 'num':
					if ( is_int( $v ) || ( is_float( $v ) && is_finite( $v ) ) ) {
						return $v;
					}
					if ( is_string( $v ) && is_numeric( trim( $v ) ) && is_finite( (float) $v ) ) {
						return 0 + trim( $v );
					}
					return null;
				case 'bool':
					return is_scalar( $v ) ? (bool) $v : null;
				case 'tree':
					return self::tree( $v, $depth );
			}
			return null;
		}
		if ( ! is_array( $schema ) ) {
			return null;
		}
		if ( isset( $schema['enum'] ) ) {
			return is_scalar( $v ) && in_array( (string) $v, $schema['enum'], true ) ? (string) $v : null;
		}
		if ( ! is_array( $v ) || $depth >= self::MAX_DEPTH ) {
			return null;
		}
		$out = array();
		if ( isset( $schema['*'] ) || isset( $schema['#'] ) ) {
			$list = isset( $schema['#'] );
			$sub  = $list ? $schema['#'] : $schema['*'];
			foreach ( $v as $k => $x ) {
				if ( ! $list && ! self::safe_key( $k ) ) {
					continue;
				}
				$c = self::clean( $x, $sub, $depth + 1 );
				if ( $c === null ) {
					continue;
				}
				if ( $list ) {
					$out[] = $c;
				} else {
					$out[ $k ] = $c;
				}
			}
			return $out;
		}
		foreach ( $schema as $k => $sub ) {
			if ( array_key_exists( $k, $v ) ) {
				$c = self::clean( $v[ $k ], $sub, $depth + 1 );
				if ( $c !== null ) {
					$out[ $k ] = $c;
				}
			}
		}
		return $out;
	}
	/**
	 * Clé gardée : entier, ou texte court déjà propre (inchangé par sanitize_text_field : ni balise, ni saut de ligne, ni
	 * caractère de contrôle). Une référence de pièce avec espace ou accent reste utilisable.
	 */
	private static function safe_key( $k ) {
		if ( is_int( $k ) ) {
			return true;
		}
		$k = (string) $k;
		return $k !== '' && strlen( $k ) <= self::KEY_MAX && sanitize_text_field( $k ) === $k;
	}
	/** Profondeur maximale d'un plan reçu par la route publique (pièce, contour, point, coordonnée). */
	const DATA_DEPTH = 12;
	/**
	 * Données publiques d'un plan (routes REST) : nombres et booléens gardés tels quels (contrôle géométrique fait ensuite
	 * par planner_check), textes nettoyés, clés sûres, profondeur et taille bornées ; null si ce n'est pas un tableau.
	 */
	static function data( $v, $depth = 0 ) {
		if ( ! is_array( $v ) || $depth >= self::DATA_DEPTH ) {
			return null;
		}
		$out = array();
		foreach ( $v as $k => $x ) {
			if ( count( $out ) >= self::MAX_ITEMS ) {
				break;
			}
			if ( ! self::safe_key( $k ) ) {
				continue;
			}
			if ( is_array( $x ) ) {
				$x = self::data( $x, $depth + 1 );
			} elseif ( is_string( $x ) ) {
				$x = sanitize_text_field( $x );
			} elseif ( is_float( $x ) && ! is_finite( $x ) ) {
				$x = null;
			} elseif ( ! is_int( $x ) && ! is_float( $x ) && ! is_bool( $x ) ) {
				$x = null;
			}
			if ( $x !== null ) {
				$out[ $k ] = $x;
			}
		}
		return $out;
	}
	/*
	 * Rappels « validate_callback » des routes REST : type seulement ; une valeur du bon type mais incorrecte (produit absent,
	 * plan impossible, langue inconnue) reçoit l'erreur traduite de la route, comme avant.
	 */
	/** Identifiant : nombre ou texte (refusé ensuite par la route s'il n'est pas un produit public). */
	static function rest_is_scalar( $v ) {
		return is_scalar( $v );
	}
	/** Plan, choix d'une extension : objet JSON. */
	static function rest_is_object( $v ) {
		return is_array( $v );
	}
	/** Langue : texte. */
	static function rest_is_string( $v ) {
		return is_string( $v );
	}
	/** Rappel « sanitize_callback » des routes REST pour un objet (plan, choix d'une extension). */
	static function rest_data( $v ) {
		return self::data( $v ) ?? array();
	}
	/** Récursion générique : clés sûres, valeurs texte, profondeur et taille bornées. */
	private static function tree( $v, $depth ) {
		if ( ! is_array( $v ) ) {
			return self::clean( $v, 'text', $depth );
		}
		return self::clean( $v, array( '*' => 'tree' ), $depth );
	}
	/**
	 * Chaîne JSON reçue → tableau nettoyé par son schéma, ou null (pas une chaîne, trop longue, JSON invalide ou pas un
	 * tableau).
	 */
	static function json( $raw, $schema, $max = self::MAX_JSON ) {
		$d = self::decode( $raw, $max );
		return $d === null ? null : self::clean( $d, $schema );
	}
	/**
	 * Décodage borné seul (taille, profondeur, erreur JSON, type tableau), pour une structure dont chaque valeur est ensuite
	 * nettoyée par une liste fermée de clés (personnalisation des textes de la 2D).
	 */
	static function decode( $raw, $max = self::MAX_JSON ) {
		if ( ! is_string( $raw ) || strlen( $raw ) > $max ) {
			return null;
		}
		$d = json_decode( $raw, true, self::MAX_DEPTH + 2 );
		return json_last_error() === JSON_ERROR_NONE && is_array( $d ) ? $d : null;
	}

	/* ---------- une fonction par structure ---------- */

	/** Modèles prêts d'un produit (presets[…]) : cases affichées, produits liés, formes, modèles personnalisés. */
	static function presets( $in ) {
		return self::clean( $in, array(
			'show'   => array( '#' => 'text' ),
			'linked' => 'text',
			'shapes' => array( '*' => 'tree' ),
			'custom' => array(
				'*' => array(
					'id'      => 'text',
					'name'    => 'text',
					'remove'  => 'text',
					'layout'  => 'text',
					'passage' => 'text',
					'pos'     => 'text',/* JSON relu par pos_list() */
					'qty'     => array( '*' => 'text' ),
				),
			),
		) ) ?? array();
	}
	/**
	 * Positions d'un modèle prêt (JSON) : [{ref, x, y, rot}]. Borne générale MAX_JSON : 100 positions (MAX_UNITS) à références de
	 * 100 caractères encodées en \uXXXX par wp_json_encode() font environ 70 Ko.
	 */
	static function pos_list( $raw ) {
		return self::json( $raw, array(
			'#' => array(
				'ref' => 'text',
				'x'   => 'num',
				'y'   => 'num',
				'rot' => 'num',
			),
		) );
	}
	/** Formulaire d'une pièce (piece[…]) de l'éditeur de pièces. */
	static function piece( $in ) {
		$s = array();
		foreach ( array( 'label', 'type', 'ref', 'arm', 'free', 'plan_ports', 'plan_shape', 'plan_side', '_flags', 'width_edit',
			'depth_edit' ) as $k ) {
			$s[ $k ] = 'text';
		}
		foreach ( FurniC_Planner_Piece_Editor::NUMBERS as $k ) {
			$s[ $k ] = 'text';
		}
		return self::clean( $in, $s ) ?? array();
	}
	/** Pièce de la bibliothèque standard (piece[…]). */
	static function standard_piece( $in ) {
		$s = array(
			'arm'  => 'text',
			'free' => 'text',
		);
		foreach ( FurniC_Planner_Standard::FIELDS as $k ) {
			$s[ $k ] = 'text';
		}
		return self::clean( $in, $s ) ?? array();
	}
	/** Ajustements d'un modèle (adjust[réf][w|d|qty|max|depth]) envoyés par le formulaire. */
	static function adjust( $in ) {
		return self::clean( $in, array( '*' => array( '*' => 'text' ) ) ) ?? array();
	}
	/** Mêmes ajustements envoyés en JSON (application par paquets) ; null si la chaîne est invalide. */
	static function adjust_json( $raw ) {
		return self::json( $raw, array( '*' => array( '*' => 'text' ) ) );
	}
	/** Choix de l'import CSV par produit (JSON) : remplacer, ajouter ou ignorer ; null si la chaîne est invalide. */
	static function csv_choices( $raw ) {
		/* Bornes alignées sur l'import (csv_rows produits au plus, 64 octets par choix), pas sur MAX_ITEMS : le navigateur
		   envoie tous les choix en une fois. Clé : identifiant de produit (entier positif). */
		$max = FurniC_Product_Pieces::limit( 'csv_rows' );
		$d   = self::decode( $raw, max( 65536, $max * 64 ) );
		if ( $d === null ) {
			return null;
		}
		$out = array();
		foreach ( $d as $k => $v ) {
			if ( count( $out ) >= $max ) {
				break;
			}
			if ( is_int( $k ) && $k > 0 && is_string( $v ) && in_array( $v, array( 'replace', 'add', 'skip' ), true ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}
	/** Dessin de l'éditeur (JSON) : cible, nom, pièces [ref, from, w, d, x, y, rot] ; null si la chaîne est invalide. */
	static function drawing( $raw ) {
		return self::json( $raw, array(
			'target' => 'text',
			'name'   => 'text',
			'pieces' => array(
				'#' => array(
					'ref'  => 'text',
					'from' => 'text',
					'w'    => 'num',
					'd'    => 'num',
					'x'    => 'num',
					'y'    => 'num',
					'rot'  => 'num',
				),
			),
		) );
	}
	/** Noms des pièces : corrections par produit (fix[id][]) ; pièces de la bibliothèque (std[], add[]). */
	static function name_fixes( $in ) {
		return self::clean( $in, array( '*' => array( '*' => 'text' ) ) ) ?? array();
	}
	/** Liste de textes simples. */
	static function texts( $in ) {
		return self::clean( $in, array( '*' => 'text' ) ) ?? array();
	}
}
