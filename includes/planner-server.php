<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 2.0.0-rc7 (séparation, lot 4c : D1, D2, D3 ; « Réalise » du 2026-11-22) : serveur propre au simulateur 2D.
 * - D3 : routes de la 2D dans son espace de noms `furnic/v1` (`planner-product`, `planner-validate`). 2.0.0-rc11 : les
 * anciennes adresses des mêmes routes sont enregistrées par l'extension qui les avait publiées (compatibilité),
 * plus par la 2D.
 * - D1 : accès propre à la 2D (case « Simulateur actif » des réglages de la 2D, cochée par défaut ; produit
 * public) ; ne dépend plus de « chat activé ». Filtre `furnic_planner_allowed`.
 * - D2 : limiteur de requêtes de la 2D, service commun qu'une autre extension peut réutiliser. Clés de compteur
 * `furnic_rate_…`, verrou `furnic_lock_…` (2.0.0-rc11 : compteurs du jour repartis de zéro à la mise à jour).
 * Limite de la validation : 120 par jour et par adresse, réglable par le filtre `furnic_planner_rate_limit` (aucun
 * champ dans l'écran). Les fonctions du simulateur sont dans le moteur de la 2D (HOST = FurniC_Planner_Engine,
 * 2.0.0-rc10). Noms définitifs depuis la 2.0.0-rc11 (préfixe furnic_, lot 5, D17).
 */
final class FurniC_Planner_Server {
	const NS             = 'furnic/v1';
	const HOST           = 'FurniC_Planner_Engine';/* 2.0.0-rc10 : moteur de la 2D */
	const LIMITS         = array( 'planner_validate' => 120 );
	private static $busy = false;
	static function init() {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		}
	}
	static function routes() {
		self::register( self::NS );
	}
	/** Routes de la 2D dans un espace de noms (2.0.0-rc11 : aussi appelé par une extension pour ses anciennes adresses). */
	static function register( $ns ) {
		/* 2.1.2 : paramètres déclarés (schéma public de l'API). 2.3.15 (revue WordPress.org) : nettoyage et validation explicites ;
		la validation contrôle le type (FurniC_Planner_Input::rest_is_*), les erreurs de contenu restent celles, traduites, de
		la route ; le nettoyage garde les nombres du plan (contrôle géométrique ensuite par planner_check) et nettoie les textes. */
		$id = array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'validate_callback' => array( 'FurniC_Planner_Input', 'rest_is_scalar' ),
		);
		$object = array(
			'type'              => 'object',
			'sanitize_callback' => array( 'FurniC_Planner_Input', 'rest_data' ),
			'validate_callback' => array( 'FurniC_Planner_Input', 'rest_is_object' ),
		);
		register_rest_route(
			$ns,
			'/planner-product',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'product' ),
				'permission_callback' => '__return_true',
				'args'                => array( 'product_id' => $id + array( 'description' => 'Public product ID.' ) ),
			)
		);
		register_rest_route(
			$ns,
			'/planner-validate',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::HOST, 'planner_validate' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'product'  => $id + array( 'description' => 'Public product ID.' ),
					'plan'     => $object + array( 'description' => 'Plan to check (version 2): room, pieces, zones.' ),
					'language' => array(
						'type'              => 'string',
						'description'       => 'Language of the messages (optional).',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( 'FurniC_Planner_Input', 'rest_is_string' ),
					),
					/* 2.2.0 (G2) : choix d'une extension, transmis sans être lus par la 2D */
					'extensions' => $object + array( 'description' => 'Choices of an extension, passed through unread (optional).' ),
				),
			)
		);
	}
	/** Case « Simulateur actif » des réglages de la 2D (cochée par défaut). */
	static function enabled() {
		return ! empty( FurniC_Planner_Config::options()['planner_enabled'] );
	}
	/** Validation d'un plan permise : simulateur actif et produit public (publié, visible, sans mot de passe). */
	static function allowed( $id ) {
		$host = self::HOST;
		$ok   = self::enabled() && $host::public_product( $id ) !== null;
		return (bool) ( function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_allowed', $ok, absint( $id ) ) :
			$ok );
	}
	/** Route publique des données d'un produit ; simulateur désactivé : produit non disponible. */
	static function product( $req ) {
		if ( ! self::enabled() ) {
			return self::error( 'furnic_invalid_product', 'product_missing', 404 );
		}
		$host = self::HOST;
		return $host::planner_product( $req );
	}
	/** Limite par jour et par adresse d'un type de requête de la 2D (filtre « furnic_planner_rate_limit »). */
	static function limit( $kind ) {
		$l = self::LIMITS[ $kind ] ?? 120;
		$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_rate_limit', $l, $kind ) : $l;
		return is_numeric( $f ) && is_finite( (float) $f ) ? max( 1, min( 100000, (int) $f ) ) : $l;
	}
	/** Erreur de la 2D : texte dans la langue de la demande ou du site, clé et valeurs pour la traduction dans le
	   navigateur. */
	static function error( $code, $key, $status, $values = array() ) {
		$values = array_map( 'strval', array_filter( (array) $values, 'is_scalar' ) );
		return new WP_Error(
			$code,
			FurniC_Planner_Config::message( $key, $values ),
			array(
				'status' => $status,
				'i18n'   => array(
					'key'    => $key,
					'values' => $values,
				),
			)
		);
	}
	/** Dernier refus dû au verrou ou à l'enregistrement du compteur (service occupé) plutôt qu'à la limite. */
	static function busy() {
		return self::$busy;
	}
	static function rate_error( $code, $key ) {
		return self::$busy ? self::error( 'rate_busy', 'service_busy', 503 ) : self::error( $code, $key, 429 );
	}
	/** 2.3.2 : horloge du quota (time()) ; remplaçable seulement par les tests (callable). */
	public static $clock = null;
	static function now() {
		return (int) ( is_callable( self::$clock ) ? call_user_func( self::$clock ) : time() );
	}
	/** Serialize quota read/increment across PHP workers; never wait or sleep. (Déplacé tel quel depuis trait-api.php.) */
	static function rate( $kind, $limit ) {
		global $wpdb;
		self::$busy = false;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb,
			'get_var' ) ) {
			self::$busy = true;
			return false;
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ?
			sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key  = 'furnic_rate_' . md5( $kind . '|' . $ip );
		$lock = 'furnic_lock_' . substr( hash( 'sha256', ( $wpdb->options ?? '' ) . '|' . $key ), 0, 40 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- verrou MySQL (GET_LOCK) du limiteur de débit : rien à mettre en cache.
		if ( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)',
			$lock ) ) !== '1' ) {
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::$busy = true;
			return false;
		}
		try {
			// Another worker may have updated these options while this request was booting.
			$external = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() &&
				function_exists( 'wp_cache_get' );
			if ( ! $external && function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( '_transient_' . $key, 'options' );
				wp_cache_delete( '_transient_timeout_' . $key, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
			}
			/* 2.3.2 : période fixe de 24 h à partir de la première requête ({n, until}) ; chaque requête
			   n'en prolonge plus la durée. Ancien compteur (entier, versions précédentes) : repris pour une période qui
			   commence maintenant. */
			$now    = self::now();
			$stored = $external ? wp_cache_get( $key, 'transient', true ) : get_transient( $key );
			$n      = max( 0, is_array( $stored ) ? (int) ( $stored['n'] ?? 0 ) : (int) $stored );
			$until  = is_array( $stored ) ? (int) ( $stored['until'] ?? 0 ) : 0;
			if ( $until <= $now ) {
				$n     = is_array( $stored ) ? 0 : $n;
				$until = $now + DAY_IN_SECONDS;
			}
			if ( $n >= max( 0, (int) $limit ) ) {
				return false;
			}
			$saved = (bool) set_transient( $key, array( 'n' => $n + 1, 'until' => $until ), max( 1, $until - $now ) );
			if ( ! $saved ) {
				self::$busy = true;
			}
			return $saved;
		} finally {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- verrou MySQL (RELEASE_LOCK) du limiteur de débit : rien à mettre en cache.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)',
				$lock ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
	}
}
