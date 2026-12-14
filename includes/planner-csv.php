<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * rc105 : import / export CSV des pièces du simulateur (plan validé par le propriétaire le 2026-11-16). Une ligne
 * par pièce ; produit désigné par son SKU, ou par son ID si le SKU est vide ; en-têtes français ou anglais, ordre
 * libre ; séparateur « ; », « , » ou tabulation détecté ; UTF-8 avec ou sans BOM (Windows-1252 d'Excel converti,
 * avec avertissement) ; virgule décimale acceptée. Deux temps : analyse sans écriture (statut par ligne et par
 * produit ; le fichier n'est jamais gardé, seule l'analyse l'est 1 heure pour ce compte), puis import par paquets des
 * seuls produits prêts, « remplacer » ou « ajouter ». Écriture : prepare() + contrôle d'assemblage (tout ou rien
 * par produit) ; composition recalculée ; données de la fiche produit jamais écrites. Export au même
 * format : UTF-8 avec BOM, « ; », cellules commençant par = + - @ neutralisées (injection de formule).
 */
final class FurniC_Planner_CSV {
	const NONCE_EXPORT  = 'furnic_pieces_csv_export';
	const NONCE_ANALYSE = 'furnic_pieces_csv_analyse';
	const NONCE_IMPORT  = 'furnic_pieces_csv_import';
	/** Colonne => [en-tête français, en-tête anglais], dans l'ordre de l'export. */
	const COLUMNS = array(
		'sku'                => array( 'sku', 'sku' ),
		'product_id'         => array( 'product_id', 'product_id' ),
		'mode'               => array( 'mode', 'mode' ),
		'ref'                => array( 'ref', 'ref' ),
		'label'              => array( 'label', 'label' ),
		'type'               => array( 'type', 'type' ),
		'w'                  => array( 'largeur_cm', 'width_cm' ),
		'd'                  => array( 'profondeur_cm', 'depth_cm' ),
		'h'                  => array( 'hauteur_cm', 'height_cm' ),
		'qty'                => array( 'qte', 'qty' ),
		'max'                => array( 'qte_max', 'max_qty' ),
		'plan_ports'         => array( 'jonctions', 'ports' ),
		'plan_join'          => array( 'jonction_cm', 'join_cm' ),
		'plan_shape'         => array( 'forme', 'shape' ),
		'plan_cut_x'         => array( 'coupe_x_cm', 'cut_x_cm' ),
		'plan_cut_y'         => array( 'coupe_y_cm', 'cut_y_cm' ),
		'standalone'         => array( 'autonome', 'standalone' ),
		'seats'              => array( 'places', 'seats' ),
		'w_min'              => array( 'largeur_min_cm', 'min_width_cm' ),
		'w_max'              => array( 'largeur_max_cm', 'max_width_cm' ),
		'width_edit'         => array( 'largeur_reglable', 'width_editable' ),
		'depth_edit'         => array( 'longueur_reglable', 'length_editable' ),
		'plan_available'     => array( 'disponible', 'available' ),
		'replacement_family' => array( 'famille', 'family' ),
		'plan_side'          => array( 'cote', 'side' ),
		'plan_order'         => array( 'ordre', 'order' ),
		'plan_rotation'      => array( 'rotation', 'rotation' ),
	);
	const NUMBERS = array( 'w', 'd', 'h', 'qty', 'max', 'plan_join', 'plan_cut_x', 'plan_cut_y', 'seats', 'w_min', 'w_max',
		'plan_order', 'plan_rotation' );
	const YESNO   = array( 'standalone', 'width_edit', 'depth_edit', 'plan_available' );
	const TEXTS   = array( 'sku', 'ref', 'label', 'replacement_family' );
	/** Lecture du fichier envoyé (remplaçable par les tests : un vrai envoi passe par is_uploaded_file). */
	public static $reader = null;

	/* ---------- export ---------- */
	/** Cellule sûre pour un tableur : formule neutralisée par une apostrophe ; guillemets si besoin. */
	static function cell( $v ) {
		$v = (string) $v;
		if ( $v !== '' && strpos( "=+-@\t\r", $v[0] ) !== false ) {
			$v = "'" . $v;
		}
		return preg_match( '/[;"\r\n]/', $v ) ? '"' . str_replace( '"', '""', $v ) . '"' : $v;
	}
	static function line( $cells ) {
		return implode( ';', array_map( array( __CLASS__, 'cell' ), $cells ) ) . "\r\n";
	}
	static function lang( $lang ) {
		return $lang === 'en' ? 1 : 0;
	}
	static function header( $lang ) {
		$l = self::lang( $lang );
		return array_map(
			function ( $c ) use ( $l ) {
				return $c[ $l ];
			},
			self::COLUMNS
		);
	}
	/** Valeurs d'une pièce dans la langue du fichier. */
	static function values( $p, $mode, $row, $lang ) {
		$fr  = self::lang( $lang ) === 0;
		$out = array();
		foreach ( array_keys( self::COLUMNS ) as $k ) {
			if ( $k === 'sku' ) {
				$v = is_callable( array( $p, 'get_sku' ) ) ? (string) $p->get_sku() : '';
			} elseif ( $k === 'product_id' ) {
				$v = (string) $p->get_id();
			} elseif ( $k === 'mode' ) {
				$v = $mode === 'classic' ? ( $fr ? 'classique' : 'classic' ) : ( $fr ? 'modulaire' : 'modular' );
			} else {
				$v = $row[ $k ] ?? '';
				$v = is_scalar( $v ) ? (string) $v : '';
				if ( $k === 'qty' && $v === '' ) {
					$v = '0';/* absente = 0 pour le lecteur */
				}
				if ( in_array( $k, self::YESNO, true ) && $v !== '' ) {
					$v = $v === 'yes' ? ( $fr ? 'oui' : 'yes' ) : ( $fr ? 'non' : 'no' );
				} elseif ( in_array( $k, self::NUMBERS, true ) && $fr ) {
					$v = str_replace( '.', ',', $v );
				}
			}
			$out[] = $v;
		}
		return $out;
	}
	/** Fichier CSV des pièces des produits $ids (pièces du simulateur, sinon celles de la fiche produit). */
	static function export( $ids, $lang = 'fr' ) {
		$o = "\xEF\xBB\xBF" . self::line( self::header( $lang ) );
		foreach ( (array) $ids as $id ) {
			$p = wc_get_product( (int) $id );
			if ( ! $p || ! current_user_can( 'edit_product', (int) $id ) ) {
				continue;
			}
			$rec = FurniC_Product_Pieces::export( $p );
			foreach ( $rec['modules'] as $row ) {
				if ( is_array( $row ) ) {
					$o .= self::line( self::values( $p, $rec['mode'], $row, $lang ) );
				}
			}
		}
		return $o;
	}
	/** Fichier exemple (un canapé d'angle en L assemblable et un canapé seul), neutre. */
	static function sample( $lang = 'fr' ) {
		$fr   = self::lang( $lang ) === 0;
		$o    = "\xEF\xBB\xBF" . self::line( self::header( $lang ) );
		$m    = $fr ? 'modulaire' : 'modular';
		$y    = $fr ? 'oui' : 'yes';
		$n    = $fr ? 'non' : 'no';
		$rows = array(
			array( 'EXEMPLE-ANGLE', '', $m, 'end', $fr ? 'Élément d’extrémité' : 'End element', 'end', '120', '95', '85', '1',
				'1', 'R', '95', 'rect', '', '', $n, '', '', '', '', '', '', '', 'top', '1', '0' ),
			array( 'EXEMPLE-ANGLE', '', $m, 'element', $fr ? 'Élément' : 'Element', 'middle', '85', '95', '85', '1', '5', 'LR',
				'95', 'rect', '', '', $n, '', '', '', '', '', '', '', 'top', '2', '0' ),
			array( 'EXEMPLE-ANGLE', '', $m, 'chaise', $fr ? 'Méridienne' : 'Chaise longue', 'dormeuse', '120', '180', '85', '1',
				'1', 'L', '95', 'rect', '', '', $n, '', '', '', '', '', '', '', 'top', '3', '0' ),
			array( 'EXEMPLE-CANAPE', '', $m, 'sofa', $fr ? 'Canapé 3 places' : '3-seat sofa', 'seat', '220', '95', '85', '1',
				'1', 'none', '', 'rect', '', '', $y, '3', '', '', '', '', '', '', '', '', '' ),
		);
		foreach ( $rows as $r ) {
			$o .= self::line( $r );
		}
		return $o;
	}

	/* ---------- lecture ---------- */
	/** ['error'=>code|'', 'warnings'=>[codes], 'rows'=>[['line'=>n, 'data'=>[colonne=>valeur]]]] ; aucun accès au
	   catalogue. */
	static function parse( $content ) {
		$out     = array(
			'error'    => '',
			'warnings' => array(),
			'rows'     => array(),
		);
		$content = is_string( $content ) ? $content : '';
		if ( strlen( $content ) > FurniC_Product_Pieces::limit( 'file_bytes' ) ) {
			$out['error'] = 'too_big';
			return $out;
		}
		if ( strncmp( $content, "\xFF\xFE", 2 ) === 0 || strncmp( $content, "\xFE\xFF", 2 ) === 0 ) {
			$c = mb_convert_encoding( substr( $content, 2 ), 'UTF-8', $content[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE' );
			if ( ! mb_check_encoding( $c, 'UTF-8' ) ) {
				$out['error'] = 'not_text';
				return $out;
			}
			$content          = $c;
			$out['warnings'][] = 'encoding_utf16';
		}
		if ( strncmp( $content, "\xEF\xBB\xBF", 3 ) === 0 ) {
			$content = substr( $content, 3 );
		}
		if ( trim( $content ) === '' ) {
			$out['error'] = 'empty';
			return $out;
		}
		if ( strpos( $content, "\0" ) !== false ) {
			$out['error'] = 'not_text';
			return $out;
		}
		if ( ! mb_check_encoding( $content, 'UTF-8' ) ) {
			/* du texte déjà en UTF-8 mêlé à de l'ancien encodage serait abîmé par la
			   conversion : refus */
			if ( preg_match( '/[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}/', $content ) ) {
				$out['error'] = 'encoding_mixed';
				return $out;
			}
			$content           = mb_convert_encoding( $content, 'UTF-8', 'Windows-1252' );
			$out['warnings'][] = 'encoding';
		}
		if ( strpos( $content, "\r" ) !== false && strpos( $content, "\n" ) === false ) {
			$content = str_replace( "\r", "\n", $content );/* fins de ligne CR seules (anciens Mac) */
		}
		$first = strtok( $content, "\r\n" );
		$sep        = ';';
		$best       = -1;
		foreach ( array( ';', ',', "\t" ) as $s ) {
			$n = substr_count( (string) $first, $s );
			if ( $n > $best ) {
				$best = $n;
				$sep  = $s;
			}
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- flux php://temp en mémoire pour fgetcsv(), aucun fichier.
		$h = fopen( 'php://temp', 'r+' );
		fwrite( $h, $content );
		rewind( $h );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$head  = fgetcsv( $h, 0, $sep, '"', '' );
		$map   = array();
		$names = array();
		foreach ( self::COLUMNS as $k => $c ) {
			$names[ $c[0] ] = $k;
			$names[ $c[1] ] = $k;
		}
		$unknown = false;
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- flux php://temp en mémoire.
		foreach ( (array) $head as $i => $name ) {
			$name = mb_strtolower( trim( (string) $name ) );
			if ( isset( $names[ $name ] ) ) {
				if ( in_array( $names[ $name ], $map, true ) ) {
					fclose( $h );
					$out['error'] = 'columns_duplicate';
					return $out;
				}
				$map[ $i ] = $names[ $name ];
			} elseif ( $name !== '' ) {
				$unknown = true;
				// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
		}
		$width = count( (array) $head );
		if ( $unknown ) {
			$out['warnings'][] = 'unknown_columns';
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- flux php://temp en mémoire.
		$have = array_flip( $map );
		if ( ( ! isset( $have['sku'] ) && ! isset( $have['product_id'] ) ) || array_diff( array( 'ref', 'label', 'type', 'w',
			'd' ), array_keys( $have ) ) ) {
			fclose( $h );
			$out['error'] = 'columns';
			return $out;
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$max  = FurniC_Product_Pieces::limit( 'csv_rows' );
		$line = 1;
		while ( ( $cells = fgetcsv( $h, 0, $sep, '"', '' ) ) !== false ) {
			$line++;
			if ( $cells === array( null ) || ! array_filter(
				$cells,
				function ( $c ) {
						return trim( (string) $c ) !== '';
				}
			) ) {
				continue;
			}
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- flux php://temp en mémoire.
			if ( count( $out['rows'] ) >= $max ) {
				fclose( $h );
				return array(
					'error'    => 'too_many_rows',
					'warnings' => $out['warnings'],
					'rows'     => array(),
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				);
			}
			$data = array();
			foreach ( $map as $i => $k ) {
				$v = trim( (string) ( $cells[ $i ] ?? '' ) );
				if ( preg_match( "/^'[=+\\-@\t\r]/", $v ) ) {
					$v = substr( $v, 1 );
				}
				$data[ $k ] = $v;
			}
			foreach ( array_slice( $cells, $width ) as $c ) {
				if ( trim( (string) $c ) !== '' ) {
					$data['_extra'] = true;
					break;
				}
			}
			foreach ( $cells as $c ) {
				if ( strpbrk( (string) $c, "\r\n" ) !== false ) {
					$data['_break'] = true;
					break;
				}
			}
			$out['rows'][] = array(
				'line' => $line,
				'data' => $data,
			);
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- flux php://temp en mémoire.
		fclose( $h );
		return $out;
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}
	/** Ligne du fichier → pièce (format des pièces). Les champs vides ne sont pas écrits (valeurs par défaut). */
	static function piece( $d ) {
		$row = array();
		foreach ( array( 'ref', 'label', 'type', 'replacement_family' ) as $k ) {
			if ( ( $d[ $k ] ?? '' ) !== '' ) {
				$row[ $k ] = $k === 'type' ? mb_strtolower( $d[ $k ] ) : $d[ $k ];
			}
		}
		foreach ( self::NUMBERS as $k ) {
			if ( ( $d[ $k ] ?? '' ) !== '' ) {
				$row[ $k ] = str_replace( ',', '.', $d[ $k ] );
			}
		}
		foreach ( self::YESNO as $k ) {
			if ( ( $d[ $k ] ?? '' ) !== '' ) {
				$v         = mb_strtolower( $d[ $k ] );
				$row[ $k ] = in_array( $v, array( 'oui', 'yes', '1', 'true', 'vrai' ), true ) ? 'yes' : ( in_array( $v,
					array( 'non', 'no', '0', 'false', 'faux' ), true ) ? 'no' : '?' );
			}
		}
		if ( ( $d['plan_ports'] ?? '' ) !== '' ) {
			$v                 = strtoupper( $d['plan_ports'] );
			$row['plan_ports'] = in_array( $v, array( 'NONE', 'AUCUN', 'AUCUNE', '-' ), true ) ? 'none' : $v;
		}
		if ( ( $d['plan_shape'] ?? '' ) !== '' ) {
			$v                 = mb_strtolower( $d['plan_shape'] );
			$row['plan_shape'] = in_array( $v, array( 'bevel', 'biseau', 'biseauté', 'biseautée', 'biseaute', 'biseautee' ),
				true ) ? 'bevel' : ( in_array( $v, array( 'rect', 'droite', 'droit', 'straight' ), true ) ? 'rect' : $v );
		}
		if ( ( $d['plan_side'] ?? '' ) !== '' ) {
			$v                = mb_strtolower( $d['plan_side'] );
			$row['plan_side'] = array(
				'haut'   => 'top',
				'gauche' => 'left',
				'droite' => 'right',
				'libre'  => 'free',
			)[ $v ] ?? $v;
		}
		if ( ! isset( $row['standalone'] ) && ( $row['plan_ports'] ?? '' ) === 'none' ) {
			$row['standalone'] = 'yes';
		}
		if ( ! isset( $row['qty'] ) ) {
			$row['qty'] = '1';
		}
		return $row;
	}
	static function mode( $v ) {
		$v = mb_strtolower( trim( (string) $v ) );
		return in_array( $v, array( 'classique', 'classic' ), true ) ? 'classic' : ( in_array( $v, array( 'modulaire',
			'modular' ), true ) ? 'modular' : ( $v === '' ? '' : '?' ) );
	}

	/* ---------- analyse (aucune écriture) ---------- */
	static function analyse( $content ) {
		$parsed = self::parse( $content );
		$out    = array(
			'error'    => $parsed['error'],
			'warnings' => $parsed['warnings'],
			'products' => array(),
			'lines'    => array(),
		);
		if ( $parsed['error'] ) {
			return $out;
		}
		$skus = array();
		foreach ( $parsed['rows'] as $r ) {
			$d    = $r['data'];
			$sku  = $d['sku'] ?? '';
			$pid  = $d['product_id'] ?? '';
			$id   = 0;
			$code = '';
			if ( $sku !== '' ) {
				$id = $skus[ $sku ] ?? ( $skus[ $sku ] = (int) wc_get_product_id_by_sku( $sku ) );
				if ( ! $id ) {
					$code = 'sku';
				} elseif ( $pid !== '' && FurniC_Planner_Pieces_Admin::id( $pid ) !== $id ) {
					$code = 'product_mismatch';
				}
			} elseif ( $pid !== '' ) {
				$id = FurniC_Planner_Pieces_Admin::id( $pid );
				if ( ! $id || ! wc_get_product( $id ) ) {
					$code = 'product';
				}
			} else {
				$code = 'product_missing';
			}
			$p = ! $code ? wc_get_product( $id ) : null;
			if ( $p && is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) {
				$code = 'variation';
			}
			if ( $code ) {
				$out['lines'][] = array(
					'line'   => $r['line'],
					'ref'    => $d['ref'] ?? '',
					'label'  => $d['label'] ?? '',
					'status' => 'error',
					'codes'  => array( $code ),
				);
				continue;
			}
			if ( ! isset( $out['products'][ $id ] ) ) {
				$out['products'][ $id ] = array(
					'id'     => $id,
					'name'   => $p->get_name(),
					'sku'    => is_callable( array( $p, 'get_sku' ) ) ? (string) $p->get_sku() : '',
					'status' => FurniC_Planner_Pieces_Admin::status( $p ),
					'lines'  => array(),
					'rows'   => array(),
					'refs'   => array(),
					'mode'   => '',
					'modes'  => array(),
				);
			}
			$pr    =&$out['products'][ $id ];
			$row   = self::piece( $d );
			$codes = array();
			if ( ! current_user_can( 'edit_product', $id ) ) {
				$codes[] = 'forbidden';
			}
			if ( ! empty( $d['_extra'] ) ) {
				$codes[] = 'extra_cells';
			}
			if ( ! empty( $d['_break'] ) ) {
				$codes[] = 'line_break';
			}
			foreach ( self::YESNO as $k ) {
				if ( ( $row[ $k ] ?? '' ) === '?' ) {
					$codes[] = 'yesno';
				}
			}
			$m = self::mode( $d['mode'] ?? '' );
			if ( $m === '?' ) {
				$codes[] = 'mode';
			} elseif ( $m !== '' ) {
				$pr['modes'][ $m ] = true;
			}
			$prep = FurniC_Product_Pieces::prepare(
					array(
						'mode'    => $m ?: 'modular',
						'modules' => array( $row ),
					)
				);
			foreach ( $prep['errors'] as $e ) {
				if ( $e[1] !== 'ref_duplicate' ) {
					$codes[] = $e[1];
				}
			}
			$ref = (string) ( $row['ref'] ?? '' );
			if ( $ref !== '' && isset( $pr['refs'][ $ref ] ) ) {
				$codes[] = 'ref_duplicate';
			}
			$pr['refs'][ $ref ] = true;
			$pr['lines'][]       = array(
				'line'   => $r['line'],
				'ref'    => $ref,
				'label'  => (string) ( $row['label'] ?? '' ),
				'status' => $codes ? 'error' : 'ready',
				'codes'  => array_values( array_unique( $codes ) ),
			);
			$pr['rows'][]        = $row + array( '_line' => $r['line'] );
			unset( $pr );
		}
		/* un fichier de très grosses configurations peut dépasser le temps
		d'exécution du serveur : au-delà de la limite « analyse_seconds » (20 s par défaut, filtre), l'analyse s'arrête
		proprement et demande de découper le fichier */
		$start  = microtime( true );
		$budget = FurniC_Product_Pieces::limit( 'analyse_seconds' );
		foreach ( $out['products'] as $id => &$pr ) {
			if ( microtime( true ) - $start > $budget ) {
				unset( $pr );
				return array(
					'error'    => 'too_slow',
					'warnings' => $out['warnings'],
					'products' => array(),
					'lines'    => array(),
				);
			}
			if ( count( $pr['modes'] ) > 1 ) {
				foreach ( $pr['lines'] as &$l ) {
					$l['codes'][] = 'mode_mixed';
					$l['status']  = 'error';
				}
			}
			unset( $l );
			$pr['mode'] = count( $pr['modes'] ) === 1 ? (string) array_key_first( $pr['modes'] ) : '';
			unset( $pr['modes'], $pr['refs'] );
			$lineErr = false;
			foreach ( $pr['lines'] as $l ) {
				if ( $l['status'] === 'error' ) {
					$lineErr = true;
				}
			}
			/* sans pièces actuelles, « ajouter » donne la même configuration que «
			   remplacer » : un seul contrôle */
			$p     = wc_get_product( $id );
			$empty = ! FurniC_Planner_Piece_Editor::base( $p )['modules'];
			foreach ( array( 'replace', 'add' ) as $c ) {
				$pr[ $c ] = $lineErr ? array(
					'errors'   => array(),
					'warnings' => array(),
				) : ( $c === 'add' && $empty ? $pr['replace'] : self::check( $p, $pr['rows'], $c, $pr['mode'] ) );
			}
			$pr['ok']        = ! $lineErr && ( ! $pr['replace']['errors'] || ! $pr['add']['errors'] );
			$pr['choice']    = ! $pr['replace']['errors'] ? 'replace' : 'add';
			$pr['unchanged'] = ! $lineErr && ! empty( $pr['replace']['unchanged'] );
		}
		unset( $pr );
		return $out;
	}
	/** Configuration qui serait écrite (« replace » : seulement les pièces du fichier ; « add » : pièces actuelles
	   + celles du fichier). */
	static function build( $p, $rows, $choice, $mode ) {
		$base           = FurniC_Planner_Piece_Editor::base( $p );
		$rec            = $base;
		$rec['modules'] = $choice === 'add' ? $base['modules'] : array();
		foreach ( $rows as $r ) {
			unset( $r['_line'] );
			$rec['modules'][] = $r;
		}
		/* sans colonne « mode », « remplacer » écrit en modulaire (les pièces du fichier
		font le produit) ; « ajouter » garde le mode du produit */
		if ( $mode !== '' ) {
			$rec['mode'] = $mode;
		} elseif ( $choice !== 'add' ) {
			$rec['mode'] = 'modular';
		}
		return array( $rec, $choice === 'add' ? count( $base['modules'] ) : 0 );
	}
	/**
	 * Contrôle sans écriture (règle du formulaire : FurniC_Planner_Piece_Editor::plan) ; ici le plan de départ du
	 * simulateur refusé BLOQUE (l'ensemble arrive d'un bloc). Erreurs avec le numéro de ligne du fichier quand la pièce
	 * en vient ; 'unchanged' = rien à écrire.
	 */
	static function check( $p, $rows, $choice, $mode ) {
		[$rec, $offset] = self::build( $p, $rows, $choice, $mode );
		$pl             = FurniC_Planner_Piece_Editor::plan( $p, $rec );
		$info           = array( 'composition_recalculated', 'classic_ignored' );
		$errors         = $pl['errors'];
		$warnings       = array();
		foreach ( $pl['warnings'] as $w ) {
			if ( in_array( $w[1], $info, true ) ) {
				$warnings[] = $w;
			} else {
				$errors[] = $w;
			}
		}
		$map = function ( $e ) use ( $rows, $offset ) {
			$n = is_int( $e[0] ) ? $e[0] - 1 - $offset : -1;
			return array( $n >= 0 && isset( $rows[ $n ]['_line'] ) ? $rows[ $n ]['_line'] : 0, $e[1] );
		};
		return array(
			'errors'    => array_map( $map, $errors ),
			'warnings'  => array_map( $map, $warnings ),
			'unchanged' => ! $errors && $pl['unchanged'],
			'record'    => $errors ? null : $pl['record'],
		);
	}
	/** Import d'un produit (après confirmation) : contrôlé à nouveau, tout ou rien ; rien n'est écrit si les pièces
	   sont inchangées. */
	static function import( $id, $rows, $choice, $mode = '' ) {
		$p = wc_get_product( (int) $id );
		if ( ! $p || ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) ) {
			return array(
				'errors'   => array( array( 0, 'missing' ) ),
				'warnings' => array(),
			);
		}
		if ( ! current_user_can( 'edit_product', (int) $id ) ) {
			return array(
				'errors'   => array( array( 0, 'forbidden' ) ),
				'warnings' => array(),
			);
		}
		$c = self::check( $p, $rows, $choice === 'add' ? 'add' : 'replace', $mode );
		if ( $c['errors'] || $c['unchanged'] ) {
			return array(
				'errors'    => $c['errors'],
				'warnings'  => array(),
				'unchanged' => $c['unchanged'],
			);
		}
		$r = FurniC_Product_Pieces::save( $p, $c['record'] );
		return is_wp_error( $r ) ? array(
			'errors'   => array( array( 0, 'number' ) ),
			'warnings' => array(),
		) : array(
			'errors'   => array(),
			'warnings' => $c['warnings'],
		);
	}
	/* ---------- analyse gardée (1 heure, ce compte), import par paquets ---------- */
	static function key( $token ) {
		return 'furnic_pieces_csv_' . get_current_user_id() . '_' . $token;
	}
	static function store( $a ) {
		$token = bin2hex( random_bytes( 16 ) );
		$keep  = array();
		foreach ( $a['products'] as $id => $pr ) {
			if ( $pr['ok'] ) {
				$keep[ $id ] = array(
					'rows'   => $pr['rows'],
					'mode'   => $pr['mode'],
					'choice' => $pr['choice'],
				);
			}
		}
		set_transient( self::key( $token ), $keep, 3600 );
		return $token;
	}
	/** Réponse AJAX de l'import CSV confirmé : un paquet de produits ($_POST page) de l'analyse gardée ($_POST token).
	   $_POST choices : remplacer, ajouter ou ignorer par produit ; un produit déjà traité n'est pas réécrit si le paquet est rejoué.
	   Retourne done, refused et finished ; l'analyse gardée est supprimée après le dernier paquet. Erreur 403 sans droit ou nonce. */
	static function ajax_import() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_ajax_nonce'] ) &&
			is_string( $_POST['_ajax_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_ajax_nonce'] ) ) : '',
			self::NONCE_IMPORT ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Verification refused: reload the page.',
				'furniconcierge-room-planner' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce vérifié plus haut ; jeton accepté seulement s'il suit le motif [a-f0-9]{32}.
		$token = is_string( $_POST['token'] ?? null ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
		$token = preg_match( '/^[a-f0-9]{32}$/D', $token ) ? $token : '';
		$data  = $token ? get_transient( self::key( $token ) ) :
			false;
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => FurniC_Planner_Pieces_Admin::reason( 'csv_expired' ) ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$raw     = is_string( $_POST['choices'] ?? null ) ? FurniC_Planner_Input::csv_choices( wp_unslash( $_POST['choices'] ) ) : array();/* 2.3.15 : JSON borné, liste blanche */
		$choices = is_array( $raw ) ? $raw :
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			array();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$page    = max( 1, FurniC_Planner_Pieces_Admin::id( $_POST['page'] ?? 1 ) ?: 1 );
		$size    = FurniC_Product_Pieces::limit( 'batch' );
		$ids     = array_keys( $data );
		$slice   = array_slice( $ids, ( $page - 1 ) * $size,
			$size );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$done    = 0;
		$refused = array();
		/* un paquet rejoué après une erreur réseau ne réécrit pas les produits déjà
		   traités */
		foreach ( $slice as $id ) {
			if ( ! empty( $data[ $id ]['done'] ) ) {
				continue;
			}
			$data[ $id ]['done'] = 1;
			$c                    = $choices[ $id ] ?? $choices[ (string) $id ] ?? $data[ $id ]['choice'];
			if ( $c === 'skip' ) {
				continue;
			}
			$r = self::import( $id, $data[ $id ]['rows'], in_array( $c, array( 'replace', 'add' ), true ) ? $c :
				$data[ $id ]['choice'], $data[ $id ]['mode'] );
			if ( $r['errors'] ) {
				$p         = wc_get_product( $id );
				/* translators: 1: product name, 2: reason the product was refused */
				$refused[] = sprintf(__( '%1$s: %2$s',
					'furniconcierge-room-planner' ), $p ? $p->get_name() : '#' . $id,
					FurniC_Planner_Pieces_Admin::error_text( $r['errors'][0] ) );
			} else {
				$done++;
			}
		}
		$finished = $page * $size >= count( $ids );
		if ( $finished ) {
			delete_transient( self::key( $token ) );
		} else {
			set_transient( self::key( $token ), $data, 3600 );
		}
		wp_send_json_success(
			array(
				'done'     => $done,
				'refused'  => $refused,
				'finished' => $finished,
			)
		);
	}

	/* ---------- gestionnaires d'export (admin-post) ---------- */
	static function download( $name, $body ) {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- fichier CSV téléchargé (text/csv, nosniff), pas du HTML ; cellules protégées contre les formules.
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $body;
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
	static function post_export() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_REQUEST['_wpnonce'] ) &&
			is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '',
			self::NONCE_EXPORT ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce vérifié plus haut ; langue limitée à en / fr.
		$lang = ( is_string( $_REQUEST['lang'] ?? null ) ? sanitize_key( wp_unslash( $_REQUEST['lang'] ) ) : '' ) === 'en' ? 'en' :
			'fr';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( isset( $_REQUEST['sample'] ) ) {
			self::download( 'pieces-exemple-' . $lang . '.csv', self::sample( $lang ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$one = FurniC_Planner_Pieces_Admin::id( $_REQUEST['product'] ?? 0 );
		$ids = $one ? array( $one ) : self::ids_with_pieces( FurniC_Planner_Pieces_Admin::id( $_REQUEST['cat'] ??
			0 ) );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		self::download( 'pieces-' . gmdate( 'Y-m-d' ) . '.csv', self::export( $ids, $lang ) );
	}
	/** Produits (tous statuts, sauf variantes) qui ont des pièces, d'une catégorie ou de toute la boutique. */
	static function ids_with_pieces( $cat ) {
		$out = array();for ( $page = 1;$page <= 1000;$page++ ) {
			$l = FurniC_Planner_Pieces_Admin::product_ids(
				array(
					'cat'      => $cat,
					'paged'    => $page,
					'per_page' => 200,
				)
			);
			foreach ( $l['ids'] as $id ) {
				$p = wc_get_product( $id );
				if ( $p && FurniC_Product_Pieces::source( $p ) !== '' ) {
					$out[] = $id;
				}
			}
			if ( $page >= $l['pages'] ) {
				break;
			}
		}
		return $out;
	}

	/* ---------- écran ---------- */
	/** Contenu du fichier envoyé, ou le code de refus. Le fichier n'est ni déplacé ni gardé (PHP le supprime à la fin
	   de la requête). */
	static function read_upload( $f ) {
		if ( ! is_array( $f ) || (int) ( $f['error'] ?? 1 ) !== 0 ) {
			return 'upload';
		}
		if ( ! preg_match( '/\.(csv|txt)$/iD', (string) ( $f['name'] ?? '' ) ) ) {
			return 'file_type';
		}
		if ( (int) ( $f['size'] ?? 0 ) > FurniC_Product_Pieces::limit( 'file_bytes' ) ) {
			return 'too_big';
		}
		$tmp = (string) ( $f['tmp_name'] ?? '' );
		if ( self::$reader ) {
			$c = ( self::$reader )( $tmp );
			return is_string( $c ) ? array( 'content' => $c ) : 'upload';
		}
		if ( $tmp === '' || ! is_uploaded_file( $tmp ) ) {
			return 'upload';
		}
		if ( function_exists( 'finfo_open' ) ) {
			$fi   = finfo_open( FILEINFO_MIME_TYPE );
			$mime = $fi ? (string) finfo_file( $fi, $tmp ) : '';
			if ( $fi ) {
				finfo_close( $fi );
			}
			if ( $mime !== '' && strpos( $mime, 'text/' ) !== 0 && ! in_array( $mime, array( 'application/csv',
				'application/vnd.ms-excel', 'application/octet-stream' ), true ) ) {
				return 'file_type';
			}
		}
		$c = file_get_contents( $tmp, false, null, 0, FurniC_Product_Pieces::limit( 'file_bytes' ) + 1 );
		return is_string( $c ) ? array( 'content' => $c ) : 'upload';
	}
	static function status_label( $s ) {
		return $s === 'error' ? __( 'Error', 'furniconcierge-room-planner' ) : ( $s === 'warning' ? __( 'Warning',
			'furniconcierge-room-planner' ) : __( 'Ready', 'furniconcierge-room-planner' ) );
	}
	/** Affiche l'écran CSV des pièces : envoi d'un fichier à analyser, fichiers d'exemple (fr / en), export par catégorie.
	   Après un envoi vérifié (nonce, capacité, fichier), affiche seulement l'analyse ; refus affiché en message. */
	static function render_page() {
		$A = 'FurniC_Planner_Pieces_Admin';
		echo '<p><a href="' . esc_url( $A::url() ) . '">' . esc_html__( 'Back to the list', 'furniconcierge-room-planner' ) .
			'</a></p><h2>' . esc_html__( 'CSV import and export', 'furniconcierge-room-planner' ) . '</h2>';
		if ( ! empty( $_POST['furnic_pieces_csv_analyse'] ) ) {
			if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
				is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
				self::NONCE_ANALYSE ) ) ) {
				echo '<p class="furnic-pieces-limit">' . esc_html__( 'Verification refused: reload the page.',
					'furniconcierge-room-planner' ) . '</p>';
			} else {
				// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce vérifié juste avant ; fichier contrôlé par read_upload() (envoi, taille, contenu).
				$f = self::read_upload( $_FILES['csv'] ?? null );
				if ( is_string( $f ) ) {
					echo '<p class="furnic-pieces-limit">' . esc_html( $A::reason( $f ) ) . wp_kses( FurniC_Docs::what_to_do( 'room-planner/csv' ), FurniC_Docs::allowed_html() ) . '</p>';
				} else {
					self::render_analysis( self::analyse( $f['content'] ) );
					// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					return;
				}
			}
		}
		/* envoi du fichier */
		echo '<h3>' . esc_html__( 'Import', 'furniconcierge-room-planner' ) .
			'</h3><form method="post" enctype="multipart/form-data" action="' . esc_url( $A::url( array( 'csv' => 1 ) ) ) . '">';
		wp_nonce_field( self::NONCE_ANALYSE );
		echo '<p><input type="file" name="csv" accept=".csv,.txt,text/csv" required> <button class="button button-primary" name="furnic_pieces_csv_analyse" value="1">' .
			esc_html__( 'Analyse the file', 'furniconcierge-room-planner' ) . '</button></p><p class="description">' . esc_html(
			/* translators: 1: maximum size in MB, 2: maximum lines */
			sprintf( __(
			'One line per piece; product given by its SKU, or its ID when the SKU is empty. At most %1$s MB and %2$d lines. Nothing is written before your confirmation.',
			'furniconcierge-room-planner' ), round( FurniC_Product_Pieces::limit( 'file_bytes' ) / 1048576, 1 ),
			FurniC_Product_Pieces::limit( 'csv_rows' ) ) ) . '</p></form>';
		$link = function ( $lang, $txt ) {
			return '<a class="button" href="' . esc_url(
				add_query_arg(
					array(
						'action'   => 'furnic_pieces_csv_export',
						'sample'   => 1,
						'lang'     => $lang,
						'_wpnonce' => wp_create_nonce( self::NONCE_EXPORT ),
					),
					admin_url( 'admin-post.php' )
				)
			) . '">' . esc_html( $txt ) . '</a>';
		};
		echo wp_kses( '<p>' . esc_html__( 'Download the sample file', 'furniconcierge-room-planner' ) . ' : ' . $link( 'fr',
			__( 'French', 'furniconcierge-room-planner' ) ) . ' ' . $link( 'en', __( 'English',
			'furniconcierge-room-planner' ) ) . '</p>', FurniC_Planner_Admin_UI::allowed_html() );
		/* export */
		echo '<h3>' . esc_html__( 'Export', 'furniconcierge-room-planner' ) . '</h3><form method="post" action="' .
			esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="furnic_pieces_csv_export">';
		wp_nonce_field( self::NONCE_EXPORT );
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		echo '<p><label for="furnic-csv-cat">' . esc_html__( 'Products with pieces', 'furniconcierge-room-planner' ) .
			'</label> <select id="furnic-csv-cat" name="cat"><option value="0">' . esc_html__( 'All',
			'furniconcierge-room-planner' ) . '</option>';
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			if ( is_object( $t ) ) {
				echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>';
			}
		}
		echo '</select> <label for="furnic-csv-lang">' . esc_html__( 'Column names', 'furniconcierge-room-planner' ) .
			'</label> <select id="furnic-csv-lang" name="lang"><option value="fr">' . esc_html__( 'French',
			'furniconcierge-room-planner' ) . '</option><option value="en">' . esc_html__( 'English',
			'furniconcierge-room-planner' ) . '</option></select> <button class="button">' . esc_html__( 'Export',
			'furniconcierge-room-planner' ) . '</button></p></form>';
	}
	/** Affiche le résultat de l'analyse CSV ($a de analyse()) : avertissements, lignes par produit, erreurs, choix proposés.
	   Rien n'est écrit : si un produit est importable, l'analyse est gardée (store) et le bouton « Confirmer » porte son jeton. */
	static function render_analysis( $a ) {
		$A    = 'FurniC_Planner_Pieces_Admin';
		$back = '<p><a class="button" href="' . esc_url( $A::url( array( 'csv' => 1 ) ) ) . '">' . esc_html__( 'Back',
			'furniconcierge-room-planner' ) . '</a></p>';
		echo '<h3>' . esc_html__( 'File analysis', 'furniconcierge-room-planner' ) . ' <span class="furnic-docs-guide">' . wp_kses( FurniC_Docs::link( 'room-planner/csv-analyse' ), FurniC_Docs::allowed_html() ) . '</span></h3>';
		if ( $a['error'] ) {
			echo wp_kses( '<p class="furnic-pieces-limit">' . esc_html( $A::reason( $a['error'] ) ) . FurniC_Docs::what_to_do( 'room-planner/csv-analyse' ) . '</p>' . $back,
				FurniC_Planner_Admin_UI::allowed_html() );
			return;
		}
		foreach ( $a['warnings'] as $w ) {
			echo '<p class="furnic-pieces-limit">' . esc_html( $A::reason( $w ) ) . wp_kses( FurniC_Docs::what_to_do( 'room-planner/csv-analyse' ), FurniC_Docs::allowed_html() ) . '</p>';
		}
		$ok = 0;
		foreach ( $a['products'] as $pr ) {
			if ( $pr['ok'] ) {
				$ok++;
			}
		}
		/* translators: 1: importable products, 2: products */
		echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d product(s) can be imported. Nothing has been written yet.',
			'furniconcierge-room-planner' ), $ok, count( $a['products'] ) ) ) . '</p>';
		$lines = function ( $ls ) use ( $A ) {
			$o = '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Line', 'furniconcierge-room-planner' ) .
				'</th><th>' . esc_html__( 'Reference', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Name',
				'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'State', 'furniconcierge-room-planner' ) .
				'</th></tr></thead><tbody>';
			foreach ( $ls as $l ) {
				$o .= '<tr><td>' . (int) $l['line'] . '</td><td>' . esc_html( $l['ref'] ) . '</td><td>' . esc_html( $l['label'] ) .
					'</td><td><span class="furnic-pieces-status is-' . ( $l['status'] === 'error' ? 'incomplete' : 'ready' ) . '">' .
					esc_html( self::status_label( $l['status'] ) ) . '</span> ' . esc_html( implode( ' ', array_map( array( $A,
					'reason' ), $l['codes'] ) ) ) . '</td></tr>';
			}
			return $o . '</tbody></table>';
		};
		foreach ( $a['products'] as $id => $pr ) {
			/* translators: 1: product, 2: SKU or ID */
			echo wp_kses( '<h4>' . esc_html( sprintf( __( '%1$s (%2$s)', 'furniconcierge-room-planner' ), $pr['name'],
				/* translators: 1: number of pieces, 2: source of the pieces */
				$pr['sku'] !== '' ? $pr['sku'] : '#' . $id ) ) . '</h4><p>' . esc_html( sprintf( __( 'Current pieces: %1$d (%2$s)',
				'furniconcierge-room-planner' ), (int) $pr['status']['pieces'], $A::source_label( $pr['status']['source'] ) ) ) .
				'</p>' . $lines( $pr['lines'] ), FurniC_Planner_Admin_UI::allowed_html() );
			if ( $pr['unchanged'] ) {
				echo '<p>' . esc_html( $A::reason( 'unchanged' ) ) . '</p>';
			}
			foreach ( $pr[ $pr['choice'] ]['warnings'] ?? array() as $w ) {
				echo '<p class="furnic-pieces-limit">' . esc_html( $A::error_text( $w ) ) . '</p>';
			}
			foreach ( array( 'replace', 'add' ) as $c ) {
				if ( $pr[ $c ]['errors'] && ! $pr['ok'] ) {
					foreach ( array_slice( $pr[ $c ]['errors'], 0, 5 ) as $e ) {
						echo '<p class="furnic-pieces-limit">' . esc_html( ( $c === 'replace' ? __( 'Replace:',
											'furniconcierge-room-planner' ) : __( 'Add:', 'furniconcierge-room-planner' ) ) . ' ' .
											$A::error_text( $e ) ) . '</p>';
					}
				}
			}
			if ( $pr['ok'] ) {
				echo '<p>';
				foreach ( array(
					'replace' => __( 'Replace the pieces', 'furniconcierge-room-planner' ),
					'add'     => __( 'Add to the current pieces', 'furniconcierge-room-planner' ),
					'skip'    => __( 'Do not import', 'furniconcierge-room-planner' ),
				) as $c => $t ) {
					$dis = $c !== 'skip' && $pr[ $c ]['errors'];
					/* choix désactivé : la raison est affichée */
					echo wp_kses( '<label><input type="radio" name="furnic-csv-choice-' . (int) $id . '" data-csv-product="' .
						(int) $id . '" value="' . $c . '"' . ( $c === $pr['choice'] ? ' checked' : '' ) . ( $dis ? ' disabled' : '' ) .
						'> ' . esc_html( $t ) . ( $dis ? ' (' . $A::error_text( $pr[ $c ]['errors'][0] ) . ')' : '' ) . '</label> ',
						FurniC_Planner_Admin_UI::allowed_html() );
				}
				echo '</p>';
			} else {
				echo '<p class="furnic-pieces-limit">' . esc_html__(
					'This product will not be imported: correct the file and analyse it again.', 'furniconcierge-room-planner' ) .
					'</p>';
			}
		}
		if ( $a['lines'] ) {
			echo wp_kses( '<h4>' . esc_html__( 'Lines without a product', 'furniconcierge-room-planner' ) . '</h4>' .
				$lines( $a['lines'] ), FurniC_Planner_Admin_UI::allowed_html() );
		}
		if ( $ok ) {
			$token = self::store( $a );
			echo '<p><button type="button" class="button button-primary" data-csv-token="' . esc_attr( $token ) . '">' .
				esc_html__( 'Confirm the import', 'furniconcierge-room-planner' ) . '</button> <a class="button" href="' .
				esc_url( $A::url( array( 'csv' => 1 ) ) ) . '">' . esc_html__( 'Cancel', 'furniconcierge-room-planner' ) .
				'</a> <span id="furnic-csv-result" role="status" aria-live="polite"></span></p>';
		} else {
			echo wp_kses( $back, FurniC_Planner_Admin_UI::allowed_html() );
		}
	}
}
