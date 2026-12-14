<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 2.0.0-rc6 (séparation, lot 4b : J1, J2, D11 ; « Réalise la rc6 » du 2026-11-21) : affichage du simulateur par la
 * 2D elle-même.
 * - Configuration du navigateur propre à la 2D : `window.furnicPlanner` (adresse, produit, langues, fichiers), plus
 * lue dans le chat.
 * - Chargement : la 2D charge son chargeur (`assets/planner-loader.js`) quand elle affiche son bouton (fiche produit
 * publique qui a des pièces, ou shortcode `[furnic_planner]`) ; une extension (le chat) peut aussi le demander
 * (`FurniC_Planner_Front::enqueue()`).
 * - Bouton et conteneur écrits par la 2D (`markup()`) : bouton visible sous « Ajouter au panier » quand la 2D est
 * seule ; une extension peut le masquer (filtre `furnic_planner_own_button`) et placer le même conteneur ailleurs (le
 * chat : dans son panneau, bouton caché).
 * - Fenêtre du simulateur : styles dans `assets/planner/planner.css` (plus seulement dans la feuille du chat).
 * Noms provisoires `furnic_planner_*` / `furnicPlanner` : renommés au lot 5 (D17).
 */
final class FurniC_Planner_Front {
	const HANDLE             = 'furnic-plan-loader';
	const SHORTCODE          = 'furnic_planner';
	private static $enqueued = false, $printed = false, $product = 0;
	static function init() {
		add_action( 'init', array( __CLASS__, 'register_export' ) );/* 2.0.0-rc12 */
		/* emplacement appelé même sans formulaire d'achat (rupture de stock, sans prix) ;
		chargeur chargé seulement quand le bouton est affiché */
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'auto_button' ), 35 );
		/* constructeurs de fiche qui n'appellent pas le résumé ; un seul bouton par page
		   ($printed) */
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'auto_button' ) );
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		}
	}
	/** Configuration du navigateur (mêmes valeurs que celles que le chat transmettait). */
	static function config() {
		$v     = FurniC_Planner_Admin::version();
		$asset = static function ( $path ) use ( $v ) {
			return add_query_arg( 'ver', $v, plugins_url( $path, dirname( __DIR__ ) . '/x' ) );
		};
		$id    = self::$product ?: ( function_exists( 'is_product' ) && is_product() ? (int) get_queried_object_id() : 0 );
		return array(
			'endpoint'        => esc_url_raw( rest_url( FurniC_Planner_Server::NS . '/' ) ),
				/* 2.0.0-rc7 (D3) : routes de la 2D */
			'product'         => $id,
			'productName'     => $id ? get_the_title( $id ) : '',
			'plannerLanguage' => FurniC_Planner_Config::client(),
			'plannerAssets'   => array(
				'style'        => $asset( 'assets/planner/planner.css' ),
				'dependencies' => array( $asset( 'assets/planner/geometry.js' ), $asset( 'assets/planner/export.js' ),
					$asset( 'assets/planner/i18n.js' ), $asset( 'assets/planner/interface.js' ) ),
				'controller'   => $asset( 'assets/planner.js' ),
			),
		);
	}
	/** Charge le chargeur du simulateur et sa configuration (une seule fois par page). */
	static function enqueue() {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/planner-loader.js', dirname( __DIR__ ) . '/x' ), array(),
			FurniC_Planner_Admin::version(), true );
		/* 2.0.0-rc7 : simulateur désactivé, chargeur seul (dépendance du chat ; il s'arrête sans
		   bouton), sans configuration */
		if ( FurniC_Planner_Server::enabled() ) {
			wp_localize_script( self::HANDLE, 'furnicPlanner', self::config() );
		}
	}
	/** Le produit a-t-il des pièces pour le simulateur ? (pièces propres ou fournies par une autre extension) ; filtre
	   « furnic_planner_available ». */
	static function available( $p ) {
		/* produit public seulement (même règle que la route du simulateur : publié, visible,
		   sans mot de passe) */
		$ok = FurniC_Planner_Server::enabled()/* 2.0.0-rc7 (D1) */ && $p && is_object( $p ) && method_exists( $p,
			'get_id' ) && $p->get_status() === 'publish' && $p->is_visible() && (
			! function_exists( 'post_password_required' ) || ! post_password_required( $p->get_id() ) ) &&
			( ( is_array( $m = FurniC_Product_Pieces::modules( $p ) ) && $m ) || self::example( $p ) );
		return (bool) ( function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_available', $ok, $p ) : $ok );
	}
	/** 2.3.2 : produit sans pièces propres pour lequel la route du simulateur propose un exemple de la
	   bibliothèque de repli (même règle que planner_product : ni modules, ni composition, ni implantation, puis modèle). */
	static function example( $p ) {
		if ( ! class_exists( 'FurniC_Planner_Config' ) || ! class_exists( 'FurniC_Planner_Engine' ) ) {
			return false;
		}
		$data = FurniC_Planner_Engine::planner_native_product( $p );
		if ( ! empty( $data['modules'] ) || ! empty( $data['composition'] ) || ! empty( $data['layout'] ) ) {
			return false;
		}
		$template = FurniC_Planner_Config::template( FurniC_Planner_Engine::class, $p );
		return is_array( $template ) && ! empty( $template['modules'] );
	}
	/** Bouton propre de la 2D affiché ? Une extension qui ouvre la 2D autrement peut le masquer (filtre «
	   furnic_planner_own_button »). */
	static function own_button( $p ) {
		$on = self::available( $p );
		return (bool) ( function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_own_button', $on, $p ) : $on );
	}
	static function current_product() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return null;
		}
		$p = function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
		return $p ?: null;
	}
	static function auto_button() {
		$p = self::current_product();
		if ( ! $p || ! self::own_button( $p ) ) {
			return;
		}
		self::enqueue();
		echo wp_kses(
			self::markup( true ),
			array(
				'div'    => array(
					'class'  => true,
					'id'     => true,
					'hidden' => true,
				),
				'button' => array(
					'type'   => true,
					'id'     => true,
					'class'  => true,
					'hidden' => true,
				),
			)
		);
	}
	/** 2.0.0-rc12 : script d'export du plan (image) enregistré ici, à son adresse dans ce plugin ;
	 * une autre extension (écran d'une demande de devis du chat) l'utilise par son nom « furnic-plan-export ». */
	static function register_export() {
		if ( function_exists( 'wp_register_script' ) ) {
			wp_register_script( 'furnic-plan-export', plugins_url( 'assets/planner/export.js', dirname( __DIR__ ) . '/x' ),
				array(), FurniC_Planner_Admin::version(), true );
		}
	}
	/** [furnic_planner product="123"] : bouton du simulateur dans une page ou un article. */
	static function shortcode( $atts = array() ) {
		$atts = is_array( $atts ) ? $atts : array();
		$id   = absint( $atts['product'] ?? 0 );
		$p    = $id && function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : self::current_product();
		if ( ! $p || ! self::own_button( $p ) || self::$printed ) {
			return '';/* masqué aussi quand une extension ouvre la 2D autrement (identifiants uniques) */
		}
		if ( ! self::$enqueued && $id ) {
			self::$product = (int) $p->get_id();
		}
		self::enqueue();
		return self::markup( true );
	}
	/**
	 * Bouton et conteneur du simulateur. $own = bouton propre de la 2D (visible) ; sinon bouton caché, déclenché par
	 * une extension (le chat), HTML identique à celui que le chat écrivait (noms renommés en 2.0.0-rc11). Une seule
	 * fois par page (identifiants uniques).
	 */
	static function markup( $own = false ) {
		if ( self::$printed ||
			! FurniC_Planner_Server::enabled()/* 2.0.0-rc7 (D1) : simulateur désactivé, aucun bouton (le chat n'affiche plus
   ses entrées 2D) */ ) {
			return '';
		}
		self::$printed = true;
		if ( ! $own ) {
			return '<button type="button" id="furnic-planner-toggle" class="furnic-planner-toggle" hidden>▦ Simuler ce modèle en 2D</button><div id="furnic-planner" hidden></div>';
		}
		return '<div class="furnic-planner-own"><button type="button" id="furnic-planner-toggle" class="button furnic-planner-own-button">▦ ' .
			esc_html__( 'Simulate this model in 2D', 'furniconcierge-room-planner' ) .
			'</button><div id="furnic-planner" hidden></div></div>';
	}
}
