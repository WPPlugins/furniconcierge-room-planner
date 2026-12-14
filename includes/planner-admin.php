<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 2.0.0-rc5 (séparation, lot 4a : D10, D12, D15 ; « Réalise la rc5 » du 2026-11-21) : administration propre à la 2D.
 * - Menu de la 2D (réglages, « Pièces du simulateur », « Pièces standards ») ; adresses d'écran inchangées
 * (`furniconcierge-settings`, `furniconcierge-pieces`, `furniconcierge-standard`) : favoris et liens gardés. Préfixes
 * renommés au lot 5 (D17).
 * - Réglages du simulateur enregistrés par la 2D (plus par le chat) ; feuille et script d'administration propres à
 * la 2D (`assets/planner-admin.css`, copie de la feuille des réglages ; `assets/planner-admin.js`).
 * - Domaine de traduction propre à la 2D : `furniconcierge-room-planner` (nom décidé le 2026-11-20), fichiers
 * `languages/furniconcierge-room-planner-{locale}.l10n.php`. Aucune dépendance vers le chat : le chat peut seulement
 * faire un lien vers ces écrans.
 */
final class FurniC_Planner_Admin {
	const DOMAIN   = 'furniconcierge-room-planner';
	const SETTINGS = 'furniconcierge-settings';
	const GROUP    = 'furnic_planner_group';
	/** 2.3.8 : icône du menu = assets/brand/furniconcierge-menu.svg (kit furniconcierge-brand, une couleur) en base64 : WordPress la
	   recolore selon le thème de l'administration. */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9Ii0yIC0yIDIwIDIwIiBzaGFwZS1yZW5kZXJpbmc9ImNyaXNwRWRnZXMiPjxwYXRoIGZpbGw9ImJsYWNrIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiIGQ9Ik00IDFIMTJBMyAzIDAgMCAxIDE1IDRWMTBBMyAzIDAgMCAxIDEyIDEzSDRBMyAzIDAgMCAxIDEgMTBWNEEzIDMgMCAwIDEgNCAxWk00IDNIMTJBMSAxIDAgMCAxIDEzIDRWMTBBMSAxIDAgMCAxIDEyIDExSDRBMSAxIDAgMCAxIDMgMTBWNEExIDEgMCAwIDEgNCAzWiIvPjxyZWN0IGZpbGw9ImJsYWNrIiB4PSIzIiB5PSIxMyIgd2lkdGg9IjMiIGhlaWdodD0iMSIvPjxyZWN0IGZpbGw9ImJsYWNrIiB4PSIzIiB5PSIxNCIgd2lkdGg9IjIiIGhlaWdodD0iMSIvPjxyZWN0IGZpbGw9ImJsYWNrIiB4PSIzIiB5PSIxNSIgd2lkdGg9IjEiIGhlaWdodD0iMSIvPjxyZWN0IGZpbGw9ImJsYWNrIiB4PSI0IiB5PSI0IiB3aWR0aD0iNCIgaGVpZ2h0PSIzIi8+PHJlY3QgZmlsbD0iYmxhY2siIHg9IjkiIHk9IjQiIHdpZHRoPSIzIiBoZWlnaHQ9IjMiLz48cmVjdCBmaWxsPSJibGFjayIgeD0iOSIgeT0iOCIgd2lkdGg9IjMiIGhlaWdodD0iMiIvPjwvc3ZnPg==';
	static function init() {
		add_action( 'init', array( __CLASS__, 'textdomain' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ),
			29 );/* avant « Pièces du simulateur » (30) et « Pièces standards » (31) */
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}
	// phpcs:disable PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- traductions fournies dans languages/ (fr_FR, ar), hors wordpress.org.
	static function textdomain() {
		load_plugin_textdomain( self::DOMAIN, false, dirname( plugin_basename( __DIR__ ) ) . '/languages' );
		// phpcs:enable PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
	}
	/** Version affichée et cache des fichiers : en-tête du plugin qui contient la 2D (lot 5 : en-tête du plugin 2D). */
	static function version() {
		static $v = null;
		if ( $v === null ) {
			$v = '';/* 2.0.0-rc11 : en-tête du fichier principal du plugin qui contient la 2D, trouvé sans connaître son nom */
			if ( function_exists( 'get_file_data' ) ) {
				foreach ( glob( dirname( __DIR__ ) . '/*.php' ) ?: array() as $f ) {
					$d = get_file_data(
								$f,
								array(
									'n' => 'Plugin Name',
									'v' => 'Version',
								)
							);
					if ( ( $d['n'] ?? '' ) !== '' ) {
						$v = is_string( $d['v'] ?? null ) ? $d['v'] : '';
						break;
					}
				}
			}
		}
		return $v;
	}
	static function menu() {
		add_menu_page( __( 'Room planner', 'furniconcierge-room-planner' ), __( 'Room planner',
			'furniconcierge-room-planner' ), 'manage_woocommerce', self::SETTINGS, array( __CLASS__, 'page' ),
			self::MENU_ICON, 58 );
		add_submenu_page( self::SETTINGS, __( 'Room planner settings', 'furniconcierge-room-planner' ), __( 'Settings',
			'furniconcierge-room-planner' ), 'manage_woocommerce', self::SETTINGS, array( __CLASS__, 'page' ) );
	}
	/** Réglages du simulateur (langues, compositions de repli, désinstallation) ; boutique et demande de prix :
	   FurniC_Planner_Config. */
	static function register() {
		register_setting( self::GROUP, FurniC_Planner_Config::OPT, array(
			'sanitize_callback' => array( FurniC_Planner_Config::class, 'sanitize' ) ) );
		add_filter(
			'option_page_capability_' . self::GROUP,
			function () {
				return 'manage_woocommerce';
			}
		);
	}
	static function screens() {
		return array(
			self::SETTINGS                    => array( __( 'Settings', 'furniconcierge-room-planner' ), __(
				'Languages and fallback compositions', 'furniconcierge-room-planner' ), 'screenoptions' ),
			FurniC_Planner_Pieces_Admin::SLUG => array( __( 'Simulator pieces', 'furniconcierge-room-planner' ),
				__( 'Pieces of each product', 'furniconcierge-room-planner' ), 'layout' ),
			FurniC_Planner_Standard::SLUG     => array( __( 'Standard pieces', 'furniconcierge-room-planner' ),
				__( 'Shared library', 'furniconcierge-room-planner' ), 'portfolio' ),
		);
	}
	static function assets() {
		if ( ( is_string( $_GET['page'] ?? null ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) !== self::SETTINGS || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- choix de l'écran où charger les fichiers (comparaison stricte, aucune écriture).
			return;
		}
		wp_enqueue_style( 'furnic-planner-admin', plugins_url( '../assets/planner-admin.css', __FILE__ ), array(),
			self::version() );
		wp_enqueue_script( 'furnic-planner-admin', plugins_url( '../assets/planner-admin.js', __FILE__ ), array(),
			self::version(), true );
		wp_localize_script( 'furnic-planner-admin', 'furnicPlannerAdminL10n', array( 'table' => __( '2D compositions table',
			'furniconcierge-room-planner' ) ) );
	}
	static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$entry = self::screens()[ self::SETTINGS ];
		echo '<div class="wrap furnic-sh"><header class="furnic-sh-header"><div><p class="furnic-sh-eyebrow">' .
			esc_html__( 'ROOM PLANNER · SETTINGS', 'furniconcierge-room-planner' ) . '</p><h1>' . esc_html__( '2D simulation',
			'furniconcierge-room-planner' ) . '</h1><p>' . esc_html__( 'Settings of the 2D room simulator.',
			'furniconcierge-room-planner' ) . '</p></div>' . wp_kses( FurniC_Docs_Admin::guide(), FurniC_Docs::allowed_html() )/* 2.3.13 */ . '<span class="furnic-sh-version">v' . esc_html( self::version() ) .
			'</span></header><div class="furnic-sh-layout"><aside class="furnic-sh-sidebar"><nav aria-label="' .
			esc_attr__( 'Room planner sections', 'furniconcierge-room-planner' ) . '">';
		foreach ( self::screens() as $slug => $item ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '" ' . ( $slug === self::SETTINGS ?
				'aria-current="page"' : '' ) . '><span class="dashicons dashicons-' . esc_attr( $item[2] ) .
				'" aria-hidden="true"></span><span><strong>' . esc_html( $item[0] ) . '</strong><small>' . esc_html( $item[1] ) .
				'</small></span></a>';
		}
		echo '</nav><p>' . esc_html__( 'Save your changes before switching sections.', 'furniconcierge-room-planner' ) .
			'</p></aside><main class="furnic-sh-main"><header class="furnic-sh-section-header"><h2>' . esc_html( $entry[0] ) .
			'</h2><p>' . esc_html( $entry[1] ) . '</p></header><div class="furnic-sh-content">';
		settings_errors();
		FurniC_Planner_Config::admin( FurniC_Planner_Engine::class );/* 2.0.0-rc10 */
		echo '</div></main></div></div>';
	}
}
