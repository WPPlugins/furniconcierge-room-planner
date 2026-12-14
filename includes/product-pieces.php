<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * rc100 (pièces du simulateur, lot 1) : lecteur unique des pièces d'un produit, utilisé par le simulateur 2D, la
 * composition, la recherche guidée et le chat.
 *
 * Ordre de lecture : 1. données propres à ce plugin (META) ; 2. données fournies par une autre extension au filtre
 * EXTERNAL (2.0.0-rc1, décision A1 du 2026-11-20 : aucune clé d'une autre extension n'est lue ici ; une extension de
 * fiche produit peut s'y brancher par ce filtre) ; 3. le modèle de repli (FurniC_Planner_Config::template(), appliqué
 * par le simulateur). Une seule source est lue : aucune fusion entre la méta du plugin et l'autre extension ; aucune
 * copie automatique.
 *
 * Noms des données : changer seulement PREFIX ci-dessous (rc101 ; 2.0.0-rc11 : préfixe furnic_) ;
 * META, TEMPLATES_OPTION et HOOK en sont dérivés.
 */
final class FurniC_Product_Pieces {
	/** Seul nom à changer pour renommer la méta, l'option des modèles et les filtres. */
	const PREFIX = 'furnic_layout';
	/** Méta produit propre au plugin : ['version'=>1,'mode'=>'modular'|'classic','modules'=>[…],'layout'=>[…]]. */
	const META = '_' . self::PREFIX;
	/** Option des modèles de pièces enregistrés par le marchand. */
	const TEMPLATES_OPTION = self::PREFIX . '_templates';
	/** Préfixe des filtres : HOOK.'_limit'. */
	const HOOK = self::PREFIX;
	/** 2.0.0-rc1 (décision A1) : filtre des pièces fournies par une autre extension quand le produit n'a pas de données
		propres. Entrée : null, WC_Product. Sortie : null (rien) ou ['source'=>code non vide si pièces ou forme, sinon '',
		'modules'=>lignes brutes (format META), 'modular'=>bool, 'layout'=>forme brute, 'composition'=>lignes vendues].
		Lecture seule : rien n'est copié ici. */
	const EXTERNAL = 'furnic_planner_external_pieces';
	/** Valeurs par défaut, chacune modifiable par le filtre HOOK.'_limit' ($valeur, $nom) : aucun quota imposé. */
	const LIMITS = array(
		'pieces'          => 40,
		'templates'       => 50,
		'file_bytes'      => 2097152,
		'csv_rows'        => 5000,
		'batch'           => 25,
		'seat_depth_min'  => 50,
		'seat_depth_max'  => 150,
		'analyse_seconds' => 20,
	);
	/** 2.3.2 : nombre total de pièces qu'un plan peut contenir (simulateur, plan de départ, planner_check). */
	const MAX_UNITS = 100;

	/** rc101 : entier positif représentable, sinon la valeur par défaut (INF, NAN, « 1e99 »,
	   texte, tableau…). */
	static function limit( $name ) {
		$default = self::LIMITS[ $name ] ?? 1;
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- nom préfixé par la constante HOOK (furnic_layout).
		$value   = function_exists( 'apply_filters' ) ? apply_filters( self::HOOK . '_limit', $default, $name ) :
			$default;
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		if ( is_string( $value ) && is_numeric( $value ) ) {
			$value = 0 + $value;
		}
		if ( is_int( $value ) ) {
			return $value >= 1 ? $value : $default;
		}
		if ( is_float( $value ) && is_finite( $value ) && $value >= 1 && $value < PHP_INT_MAX ) {
			return (int) $value;
		}
		return $default;
	}
	/**
	 * Données propres au plugin si elles existent et sont lisibles, sinon null.
	 * rc101 : lecture défensive. Lignes qui ne sont pas des tableaux ignorées ; seuls les champs
	 * texte, entiers et nombres finis sont gardés (un champ invalide est retiré : sa valeur par défaut s'applique) ;
	 * mode et forme invalides ignorés.
	 */
	static function own( $p ) {
		if ( ! $p || ! is_callable( array( $p, 'get_meta' ) ) ) {
			return null;
		}
		$v = $p->get_meta( self::META, true );
		if ( ! is_array( $v ) || ! isset( $v['modules'] ) || ! is_array( $v['modules'] ) ) {
			return null;
		}
		$modules = array();
		foreach ( $v['modules'] as $row ) {
			if ( is_array( $row ) ) {
				$modules[] = self::scalars( $row );
			}
		}
		$layout = is_array( $v['layout'] ?? null ) ? self::scalars( $v['layout'] ) : array();
		/* un champ retiré ne devient jamais plus permissif ; forme vérifiée seulement si
		   'verified' vaut 'yes' */
		/* rc102 : 'legacy' = forme copiée d'une fiche produit sans champ « verified » ; le champ
		reste absent, pour se comporter exactement comme la source (affichée dans le chat, refusée par le simulateur). Toute
		autre valeur que 'yes' / 'legacy' vaut 'no'. */
		if ( $layout ) {
			$raw = $v['layout']['verified'] ?? '';
			if ( $raw === 'legacy' ) {
				unset( $layout['verified'] );
			} else {
				$layout['verified'] = $raw === 'yes' ? 'yes' : 'no';
			}
		}
		$composition = array();
		foreach ( is_array( $v['composition'] ?? null ) ? $v['composition'] : array() as $row ) {
			if ( is_array( $row ) ) {
				$composition[] = self::scalars( $row );/* rc102 : composition vendue (copie) */
			}
		}
		return array(
			'version'     => is_int( $v['version'] ?? null ) ? $v['version'] : 1,
			'mode'        => is_string( $v['mode'] ?? null ) ? $v['mode'] : 'modular',
			'modules'     => $modules,
			'layout'      => $layout,
			'composition' => $composition,
		);
	}
	private static function scalars( $row ) {
		$out = array();
		foreach ( $row as $k => $x ) {
			if ( is_string( $k ) && ( is_string( $x ) || is_int( $x ) || ( is_float( $x ) && is_finite( $x ) ) ) ) {
				$out[ $k ] = $x;
			}
		}
		return $out;
	}
	/** 2.0.0-rc1 (décision A1) : données d'une autre extension (filtre EXTERNAL), contrôlées ; null si rien ou
	   réponse invalide. */
	static function external( $p ) {
		if ( ! $p || ! is_callable( array( $p, 'get_meta' ) ) || ! function_exists( 'apply_filters' ) ) {
			return null;
		}
		/* pendant une route REST seulement (chat, simulateur public…), la réponse est
		gardée par objet produit (le filtre était relancé 3 à 10 fois par produit) et vidée à la fin de la route ; hors
		REST (administration, imports, tâches), aucune mémoire : une fiche produit modifiée dans le même processus est
		toujours relue. Coût : resultats/v200rc1/perf-v200rc1.md */
		/* une route interrompue par une exception rattrapée laisserait le compteur à 1 dans un
		long processus (tâches, WP-CLI) : au-delà de 60 s, la mémoire s'éteint d'elle-même */
		if ( self::$scope > 0 && time() - self::$since > 60 ) {
			self::$scope    = 0;
			self::$external = array();
		}
		$k = spl_object_id( $p );
		if ( self::$scope > 0 && isset( self::$external[ $k ] ) && self::$external[ $k ][0] === $p ) {
			return self::$external[ $k ][1];
		}
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- nom préfixé par la constante EXTERNAL (furnic_layout…).
		$v   = apply_filters( self::EXTERNAL, null, $p );
		$out = null;
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		if ( is_array( $v ) ) {
			$src = is_string( $v['source'] ?? null ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $v['source'] ) ) : '';
			if ( $src === 'sales' ) {
				$src = '';/* même nettoyage que sanitize_key */
			}      /* forme et composition nettoyées comme les données propres (objets et sous-tableaux
   retirés) */
			$layout = $v['layout'] ?? '';
			$layout = is_array( $layout ) ? self::scalars( $layout ) : ( is_scalar( $layout ) ? $layout : '' );
			$comp   = array();
			foreach ( is_array( $v['composition'] ?? null ) ? $v['composition'] : array() as $r ) {
				if ( is_array( $r ) ) {
					$comp[] = self::scalars( $r );
				}
			}
			$mod = $v['modules'] ?? '';
			$out = array(
				'source'      => $src,
				'modules'     => is_array( $mod ) || is_scalar( $mod ) ? $mod : '',
				'modular'     => ( $v['modular'] ?? false ) === true,
				'layout'      => $layout,
				'composition' => $comp,
			);
		}
		if ( self::$scope > 0 ) {
			if ( count( self::$external ) > 2000 ) {
				self::$external = array();
			}
			self::$external[ $k ] = array( $p, $out );
		}
		return $out;
	}
	/** @var array<int,array> réponses du filtre EXTERNAL par objet produit (objet gardé : pas de réutilisation
	   d'identifiant). */
	private static $external = array();
	/** Profondeur des routes REST en cours (rest_request_before_callbacks / rest_request_after_callbacks, toujours
	   appelés par paire). */
	private static $scope = 0;
	private static $since = 0;
	static function rest_begin( $response = null ) {
		if ( self::$scope === 0 ) {
			self::$since = time();
		}
		self::$scope++;
		return $response;
	}
	static function rest_end( $response = null ) {
		if ( self::$scope > 0 && --self::$scope === 0 ) {
			self::$external = array();
		}
		return $response;
	}
	/** Oublie les réponses gardées (un produit, ou toutes). */
	static function forget( $p = null ) {
		if ( $p === null ) {
			self::$external = array();
		} elseif ( is_object( $p ) ) {
			unset( self::$external[ spl_object_id( $p ) ] );
		}
	}
	/** 2.0.0-rc1 : l'autre extension fournit des pièces, une forme ou une composition (non vides). */
	static function has_external( $p ) {
		$e = self::external( $p );
		if ( ! $e ) {
			return false;
		}
		foreach ( array( 'modules', 'layout', 'composition' ) as $k ) {
			if ( is_array( $e[ $k ] ) && $e[ $k ] ) {
				return true;
			}
		}
		return false;
	}
	/** Source des pièces : 'sales' (ce plugin), le code de l'autre extension (ex. 'premium') ou '' (aucune). Le modèle
	   de repli est signalé par le simulateur. */
	static function source( $p ) {
		if ( self::own( $p ) ) {
			return 'sales';
		}
		$e = self::external( $p );
		return $e ? $e['source'] : '';
	}
	/** Lignes de pièces brutes (format META) ; valeur de l'autre extension rendue telle quelle (peut ne pas être un
	   tableau). */
	static function modules( $p ) {
		$own = self::own( $p );
		if ( $own ) {
			return $own['modules'];
		}
		$e = self::external( $p );
		return $e ? $e['modules'] : '';
	}
	/** Mode modulaire : toutes les pièces ; sinon (classique) seules les places autonomes servent au simulateur. */
	static function modular( $p ) {
		$own = self::own( $p );
		if ( $own ) {
			return $own['mode'] !== 'classic';/* seul 'classic' est classique */
		}
		$e = self::external( $p );
		return $e ? $e['modular'] : false;/* 2.0.0-rc1 (A1) */
	}
	/** Forme L / U et ses côtés ['shape','a','b','c','seat_depth','verified']. */
	static function layout( $p ) {
		$own = self::own( $p );
		if ( $own ) {
			return $own['layout'];
		}
		$e = self::external( $p );
		return $e ? $e['layout'] : '';
	}

	/* ---------- rc102 : écriture (écran, puis modèles et import). Seul chemin d'écriture de META ; la fiche produit n'est
	   jamais écrite. ---------- */
	const TYPES = array( 'seat', 'middle', 'end', 'corner', 'coffee', 'dormeuse', 'other' );
	/** Message interne de l'administration (jamais envoyé aux visiteurs) ; les raisons lisibles viennent des codes
	   'errors'. */
	const INVALID     = 'Invalid pieces.';
	const TEXT_FIELDS = array( 'ref', 'label', 'type', 'plan_ports', 'plan_shape', 'plan_side', 'replacement_family',
		'standalone', 'plan_available', 'width_edit', 'depth_edit', 'std_id',
		'std_adapted' );/* 1.9.0-rc3 : lien vers la bibliothèque de pièces standards */
	/** Nombres qui décident de la pièce : invalides → refus. */
	const NUMBER_FIELDS = array( 'w', 'd', 'qty', 'plan_join', 'plan_cut_x', 'plan_cut_y' );
	/** Nombres secondaires : invalides → retirés, comme le font les lecteurs (« h » = «
	   85 cm », « max » texte). */
	const SOFT_NUMBER_FIELDS = array( 'h', 'max', 'seats', 'plan_rotation', 'w_min', 'w_max', 'plan_order',
		'std_version' );
	/**
	 * Contrôle et normalise une configuration avant écriture. Renvoie ['record'=>…, 'errors'=>[[ligne, code], …]] ;
	 * une seule erreur suffit à refuser l'écriture (tout ou rien). « plan_ready » est recalculé par les règles du
	 * simulateur, jamais recopié. Codes : too_many, not_a_row, ref_missing, ref_duplicate, type, number, size, qty, et
	 * les codes de planner_rule_check.
	 */
	static function prepare( $record ) {
		$record = is_array( $record ) ? $record : array();
		$rows   = is_array( $record['modules'] ?? null ) ? array_values( $record['modules'] ) : array();
		$errors = array();
		$out    = array();
		$refs   = array();
		$units  = 0;
		if ( count( $rows ) > self::limit( 'pieces' ) ) {
			$errors[] = array( 0, 'too_many' );
		}
		foreach ( $rows as $i => $r ) {
			$n = $i + 1;
			if ( ! is_array( $r ) ) {
				$errors[] = array( $n, 'not_a_row' );
				continue;
			}
			$row       = array();
			$rowErrors = array();
			foreach ( self::TEXT_FIELDS as $k ) {
				if ( isset( $r[ $k ] ) && is_scalar( $r[ $k ] ) && ! is_bool( $r[ $k ] ) ) {
					$row[ $k ] = mb_substr( sanitize_text_field( (string) $r[ $k ] ), 0, 100 );
				}
			}
			foreach ( array_merge( self::NUMBER_FIELDS, self::SOFT_NUMBER_FIELDS ) as $k ) {
				if ( isset( $r[ $k ] ) && $r[ $k ] !== '' ) {
					$v = is_string( $r[ $k ] ) ? str_replace( ',', '.', trim( $r[ $k ] ) ) : $r[ $k ];
					if ( ( ! is_int( $v ) && ! is_float( $v ) && ! ( is_string( $v ) && is_numeric( $v ) ) ) ||
						! is_finite( (float) $v ) ) {
						if ( in_array( $k, self::NUMBER_FIELDS, true ) ) {
							$rowErrors[] = 'number';
						}
						continue;
					}
					$row[ $k ] = (string) ( 0 + $v );
				}
			}
			/* en mode classique, le simulateur ignore les pièces qui ne sont pas des
			   places : gardées telles quelles, sans contrôle */
			$ignored = ( $record['mode'] ?? '' ) === 'classic' && ( $row['type'] ?? '' ) !== 'seat';
			if ( ! $ignored ) {
				/* « 0 » vaut une référence absente pour le simulateur et la composition
				   (test !$ref) */
				if ( ( $row['ref'] ?? '' ) === '' || $row['ref'] === '0' ) {
					$rowErrors[] = 'ref_missing';
				} elseif ( isset( $refs[ $row['ref'] ] ) ) {
					$rowErrors[] = 'ref_duplicate';
				} else {
					$refs[ $row['ref'] ] = true;
				}
				if ( ! in_array( $row['type'] ?? '', self::TYPES, true ) ) {
					$rowErrors[] = 'type';
				}
				foreach ( array( 'w', 'd' ) as $k ) {
					if ( ! isset( $row[ $k ] ) || (float) $row[ $k ] < 1 || (float) $row[ $k ] > 500 ) {
						$rowErrors[] = 'size';
					}
				}
			}
			/* quantité absente = 0 (variante optionnelle), comme les lecteurs ; jamais 1 par
			   défaut */
			$qty = $row['qty'] ?? '0';
			if ( (float) $qty != floor( (float) $qty ) || (float) $qty < 0 || (float) $qty > 20 ) {
				$rowErrors[] = 'qty';
			} else {
				$row['qty'] = (string) (int) $qty;
			}
			if ( isset( $row['w'], $row['d'] ) && ! $ignored ) {
				$rules = FurniC_Planner_Engine::planner_rule_check( array_merge( $row, array( 'plan_ready' => 'yes' ) ) );
				foreach ( $rules['issues'] as $code ) {
					$rowErrors[] = $code;
				}
			}
			if ( ! $ignored ) {
				foreach ( array_unique( $rowErrors ) as $code ) {
					$errors[] = array( $n, $code );
				}
				if ( ! in_array( 'qty', $rowErrors, true ) ) {
					$units += (int) $row['qty'];
				}
			}
			$row['plan_ready'] = 'yes';
			$out[]             = $row;
		}
		/* 2.3.2 : le simulateur dessine 100 pièces au plus (plan de départ, contrôle serveur) ; au-delà, refus
		   explicite au lieu d'un plan coupé sans avis. */
		if ( $units > self::MAX_UNITS ) {
			$errors[] = array( 0, 'qty_total' );
		}
		$layout = array();
		$raw    = is_array( $record['layout'] ?? null ) ? $record['layout'] : array();
		if ( in_array( $raw['shape'] ?? '', array( 'L', 'U' ), true ) ) {
			$layout['shape'] = $raw['shape'];
			foreach ( array( 'a', 'b', 'c', 'seat_depth' ) as $k ) {
				if ( isset( $raw[ $k ] ) && is_numeric( $raw[ $k ] ) && is_finite( (float) $raw[ $k ] ) &&
					(float) $raw[ $k ] > 0 ) {
					$layout[ $k ] = (string) ( 0 + $raw[ $k ] );
				}
			}
			$layout['verified'] = in_array( $raw['verified'] ?? '', array( 'yes', 'legacy' ), true ) ? $raw['verified'] : 'no';
		}
		/* composition vendue (ce que comprend le prix affiché), reprise à la copie pour que
		   la cible réponde comme la source */
		$composition = array();foreach ( is_array( $record['composition'] ?? null ) ? array_values( $record['composition'] ) :
			array() as $i => $c ) {
			if ( ! is_array( $c ) ) {
				$errors[] = array( 'c' . ( $i + 1 ), 'not_a_row' );
				continue;
			}
			$qty = $c['qty'] ?? 0;
			$l   = str_replace( ',', '.', (string) ( is_scalar( $c['l'] ?? null ) ? $c['l'] : '' ) );
			$d   = str_replace( ',', '.', (string) ( is_scalar( $c['d'] ?? null ) ? $c['d'] : '' ) );
			if ( ! is_numeric( $qty ) || (int) $qty < 1 ) {
				continue;
			}
			/* une ligne de composition sans mesures (« Pouf × 2 ») est gardée, comme le
			   chat l'affiche ; des mesures données doivent être valides */
			/* « 220 cm » est lu 220, comme le lecteur du simulateur (conversion du nombre en
			   tête) */
			$num = function ( $x ) {
				if ( $x === '' ) {
					return '';
				}
				if ( is_numeric( $x ) ) {
					return (string) ( 0 + $x );
				}
				return preg_match( '/^\s*([0-9]+(?:\.[0-9]+)?)/', $x, $m ) ? (string) ( 0 + $m[1] ) : null;
			};
			$l   = $num( $l );
			$d   = $num( $d );
			$bad = function ( $x ) {
				return $x === null || ( $x !== '' && ( (float) $x < 1 || (float) $x > 500 ) );
			};
			if ( $bad( $l ) || $bad( $d ) ) {
				$errors[] = array( 'c' . ( $i + 1 ), 'size' );
				continue;
			}
			$composition[] = array(
				'type' => mb_substr( sanitize_text_field( is_scalar( $c['type'] ?? null ) ? (string) $c['type'] : '' ), 0, 100 ),
				'qty'  => (string) min( 20, (int) $qty ),
				'l'    => $l === '' ? '' : (string) ( 0 + $l ),
				'd'    => $d === '' ? '' : (string) ( 0 + $d ),
				'h'    => is_numeric( $c['h'] ?? null ) ? (string) ( 0 + $c['h'] ) : '',
			);
		}
		return array(
			'record' => array(
				'version'     => 1,
				'mode'        => ( $record['mode'] ?? '' ) === 'classic' ? 'classic' : 'modular',
				'modules'     => $out,
				'layout'      => $layout,
				'composition' => $composition,
			),
			'errors' => $errors,
		);
	}
	/** Configuration résolue d'un produit (pièces du plugin ou fiche produit), au format d'écriture, pour la copie. */
	static function export( $p ) {
		$raw  = self::modules( $p );
		$rows = array();
		foreach ( is_array( $raw ) ? array_slice( $raw, 0, self::limit( 'pieces' ) ) : array() as $r ) {
			if ( is_array( $r ) ) {
				$rows[] = $r;
			}
		}
		$layout = self::layout( $p );
		/* forme de la fiche produit sans « verified » : 'legacy' (même comportement que la source
		   après copie) */
		if ( is_array( $layout ) && $layout ) {
			$layout['verified'] = ! array_key_exists( 'verified', $layout ) ? 'legacy' : ( ( $layout['verified'] ??
				'' ) === 'yes' ? 'yes' : 'no' );
		}/* une valeur « legacy » saisie à la main vaut « no » */
		$composition = FurniC_Product_Composition::rows( $p );
		return array(
			'version'     => 1,
			'mode'        => self::modular( $p ) ? 'modular' : 'classic',
			'modules'     => $rows,
			'layout'      => is_array( $layout ) ? $layout : array(),
			'composition' => is_array( $composition ) ? $composition : array(),
		);
	}
	/** Écrit la configuration (après prepare) sur le produit ; WP_Error si elle est refusée. Aucune écriture partielle. */
	static function save( $p, $record ) {
		$prep = self::prepare( $record );
		if ( $prep['errors'] ) {
			return new WP_Error( 'furnic_pieces_invalid', self::INVALID, array( 'errors' => $prep['errors'] ) );
		}
		$p->update_meta_data( self::META, $prep['record'] );
		$p->save();
		self::forget( $p );
		return $prep['record'];
	}
	/** Supprime les pièces propres au plugin (retour aux données de la fiche produit) ; la fiche produit n'est pas touchée. */
	static function remove( $p ) {
		$p->delete_meta_data( self::META );
		$p->save();
		self::forget( $p );
	}
}
/* 2.0.0-rc1 : mémoire des réponses du filtre limitée à l'exécution d'une route REST */
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'rest_request_before_callbacks', array( 'FurniC_Product_Pieces', 'rest_begin' ), 1 );
	add_filter( 'rest_request_after_callbacks', array( 'FurniC_Product_Pieces', 'rest_end' ), 999 );
}
