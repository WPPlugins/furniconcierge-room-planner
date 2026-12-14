<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/product-pieces.php';
/** Standard quantities only; optional variants never become priced set members. */
final class FurniC_Product_Composition {
	/** Composition vendue du produit $p : lignes type, qty (20 au plus), l, d, h. Pièces propres : composition enregistrée,
	   sinon assises standard prêtes (toutes valides, sinon liste vide). Sans pièces propres : composition de l'autre extension,
	   sauf si les assises standard valides du produit en comptent davantage. */
	static function rows( $p ) {
		$raw   = FurniC_Product_Pieces::modules( $p );
		$out   = array();
		$refs  = array();
		$valid = true;/* rc100 : lecteur unique (méta du plugin, puis fiche produit) */
		foreach ( is_array( $raw ) ? array_slice( $raw, 0, FurniC_Product_Pieces::limit( 'pieces' ) ) : array() as $r ) {
			if ( ! is_array( $r ) || ! absint( $r['qty'] ?? 0 ) ) {
				continue;
			}
			$ref = (string) ( $r['ref'] ?? '' );
			$w   = str_replace( ',', '.', (string) ( $r['w'] ?? '' ) );
			$d   = str_replace( ',', '.', (string) ( $r['d'] ?? '' ) );
			if ( ( $r['type'] ?? '' ) !== 'seat' || ( $r['plan_ready'] ?? 'no' ) !== 'yes' || ! $ref || isset( $refs[ $ref ] ) ||
				! is_numeric( $w ) || ! is_numeric( $d ) || min( (float) $w, (float) $d ) <= 0 || max( (float) $w,
				(float) $d ) > 500 ) {
				$valid = false;
				break;
			}
			$refs[ $ref ] = true;
			$out[]        = array(
				'type' => self::label( sanitize_text_field( (string) ( $r['label'] ?? 'Canapé' ) ) ),
				'qty'  => min( 20, absint( $r['qty'] ) ),
				'l'    => $w,
				'd'    => $d,
				'h'    => is_numeric( $r['h'] ?? null ) ? (string) $r['h'] : '',
			);
		}
		if ( $own = FurniC_Product_Pieces::own( $p ) ) {
			/* rc102 : composition vendue enregistrée avec les pièces (copie) : elle fait foi, comme la
			   composition vendue d'une autre extension */
			if ( $own['composition'] ) {
				$list = array();
				foreach ( $own['composition'] as $c ) {
					if ( absint( $c['qty'] ?? 0 ) ) {
						$row = array(
							'type' => self::label( (string) ( $c['type'] ?? '' ) ),
							'qty'  => min( 20, absint( $c['qty'] ) ),
							'l'    => (string) ( $c['l'] ?? '' ),
							'd'    => (string) ( $c['d'] ?? '' ),
						);
						if ( (string) ( $c['h'] ?? '' ) !== '' ) {
							$row['h'] = (string) $c['h'];
						}
						$list[] = $row;
					}
				}
				return $list;
			}
			return $valid ? $out : array();
		}/* pièces du plugin, jamais mélangées avec la composition de la fiche produit */
		$ext  = FurniC_Product_Pieces::external( $p );
		$rows = is_array( $ext['composition'] ?? null ) ? $ext['composition'] : array();
		/* 2.0.0-rc1 (décision A1) : composition d'une autre extension, par filtre */$count = 0;
		foreach ( $rows as $r ) {
			if ( is_array( $r ) ) {
				$count += absint( $r['qty'] ?? 0 );
			}
		}
		if ( $valid && $out && array_sum( array_column( $out, 'qty' ) ) > $count ) {
			return $out;
		}
		foreach ( $rows as &$r ) {
			if ( is_array( $r ) && is_string( $r['type'] ?? null ) ) {
				$r['type'] = self::label( $r['type'] );
			}
		}
		unset( $r );
		return $rows;
	}
	/** rc43 : libellé de pièce affiché correctement (« canape 4 places » → « canapé 4 places ») ; la donnée
	   de la fiche produit n'est pas modifiée. */
	/** 2.0.0-rc1 (séparation, D7) : libellé par filtre « furnic_planner_piece_label » (le chat corrige les accents) ;
	   brut sans extension. */
	static function label( $type ) {
		$t = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_piece_label', $type ) : $type;
		return is_string( $t ) ? $t : $type;
	}
}
