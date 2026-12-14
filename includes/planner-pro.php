<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 2.3.4 : présentation de l'extension séparée FurniConcierge Pro, seulement dans l'administration du simulateur.
 * - Page « FurniConcierge Pro » du menu du simulateur : comparaison, 3 captures livrées avec le plugin, bouton vers une adresse
 *   réglable (constante FURNIC_PLANNER_PRO_URL). Aucune requête réseau, aucun script, aucune ressource distante.
 * - Lien « Passer à Pro » et liens Documentation / Support / Pro dans la liste des extensions, pour ce plugin seulement.
 * - Deux mentions, chacune sous une fonction gratuite qui marche (formes sur mesure, demande de prix), masquables par
 *   chaque utilisateur pour toujours (méta utilisateur).
 * Rien n'est grisé ni bloqué, rien n'apparaît sur le tableau de bord, dans les écrans d'autres extensions ou sur la boutique.
 * Quand l'extension Pro est active (filtre furnic_planner_pro_active), la page, le lien « Passer à Pro », le lien « Pro » et
 * les mentions disparaissent.
 */
final class FurniC_Planner_Pro {
	const SLUG        = 'furniconcierge-pro-info';
	const DEFAULT_URL = 'https://www.furniconcierge.com/#testeurs';
	const DOCS_URL    = 'https://www.furniconcierge.com/';
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/furniconcierge-room-planner/';
	const META        = 'furnic_planner_pro_hints';
	const NONCE       = 'furnic_planner_pro_hint';
	/** Mentions possibles (au plus trois) : formes sur mesure, demande de prix. */
	const HINTS = array( 'shapes', 'price' );

	static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 32 );/* après « Pièces standards » (31) */
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_furnic_planner_pro_hint', array( __CLASS__, 'post_dismiss' ) );
		add_filter( 'plugin_action_links_' . self::basename(), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}
	/** Chemin du plugin tel que WordPress le connaît (dossier/fichier principal). */
	static function basename() {
		return plugin_basename( self::main_file() );
	}
	/** Fichier principal du plugin. */
	private static function main_file() {
		return dirname( __DIR__ ) . '/furniconcierge-room-planner.php';
	}
	/** Vrai quand l'extension Pro est chargée : plus aucune présentation n'est affichée. */
	static function active() {
		return (bool) apply_filters( 'furnic_planner_pro_active', class_exists( 'FurniC_Pro_Price_Planner' ) );
	}
	/** Adresse de la page Pro avec ses paramètres de suivi ; une adresse réglée qui n'est pas en http(s) est remplacée par celle
	   par défaut. */
	static function url( $medium, $base = null ) {
		if ( $base === null ) {
			$base = defined( 'FURNIC_PLANNER_PRO_URL' ) ? (string) FURNIC_PLANNER_PRO_URL : self::DEFAULT_URL;
		}
		if ( esc_url_raw( (string) $base, array( 'http', 'https' ) ) === '' ) {
			$base = self::DEFAULT_URL;
		}
		return add_query_arg(
			array(
				'utm_source' => 'plugin',
				'utm_medium' => sanitize_key( $medium ),
			),
			$base
		);
	}
	static function menu() {
		if ( self::active() ) {
			return;
		}
		add_submenu_page( FurniC_Planner_Admin::SETTINGS, __( 'FurniConcierge Pro', 'furniconcierge-room-planner' ),
			__( 'FurniConcierge Pro', 'furniconcierge-room-planner' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
	}
	/** Feuille de style de la page et des mentions, seulement dans les écrans du simulateur. */
	static function assets( $hook ) {
		if ( self::active() || ! preg_match( '/furniconcierge-(?:settings|pieces|pro-info)$/', (string) $hook ) ) {
			return;
		}
		wp_enqueue_style( 'furnic-planner-pro', plugins_url( 'assets/planner-pro.css', self::main_file() ), array(),
			FurniC_Planner_Admin::version() );
		if ( preg_match( '/pro-info$/', (string) $hook ) ) {
			return;/* page Pro : aucun script */
		}
		/* « Masquer » sans quitter la page (saisies en cours gardées) ; sans script, le lien recharge la page */
		wp_enqueue_script( 'furnic-planner-pro', plugins_url( 'assets/planner-pro.js', self::main_file() ), array(),
			FurniC_Planner_Admin::version(), true );
	}
	/** Lignes de la comparaison : fonction, présente dans le gratuit. */
	private static function rows() {
		return array(
			array( __( '2D room planner on your product pages', 'furniconcierge-room-planner' ), true ),
			array( __( 'Custom shapes (L, U, sofa with chaise longue)', 'furniconcierge-room-planner' ), true ),
			array( __( 'Plan checked by your site, downloaded as an image', 'furniconcierge-room-planner' ), true ),
			array( __( '“Request a price” by email, WhatsApp or web page', 'furniconcierge-room-planner' ), true ),
			array( __( 'Price calculated from the measurements and options', 'furniconcierge-room-planner' ), false ),
			array( __( 'Quote request with the plan attached', 'furniconcierge-room-planner' ), false ),
			array( __( 'Sales chat: guided search, comparison, advice', 'furniconcierge-room-planner' ), false ),
			array( __( 'Quick WooCommerce order from the chat', 'furniconcierge-room-planner' ), false ),
			array( __( 'Email to you for each request', 'furniconcierge-room-planner' ), false ),
		);
	}
	/**
	 * Captures livrées avec le plugin : fichier, texte de remplacement et légende, largeur d'affichage en pixels (la plus large en dernier,
	 * sur sa propre ligne). Les fichiers sont en haute densité (au moins deux fois cette largeur) pour rester nets sur tous les écrans.
	 */
	private static function shots() {
		return array(
			array( 'pro-chat.png', __( 'The sales chat on a product page.', 'furniconcierge-room-planner' ), 340 ),
			array( 'pro-quote.png', __( 'A quote request with the plan attached.', 'furniconcierge-room-planner' ), 470 ),
			array( 'pro-price.png', __( 'The price calculated in the planner from the measurements.', 'furniconcierge-room-planner' ), 740 ),
		);
	}
	/** Page « FurniConcierge Pro » : comparaison, captures et bouton vers le site de l'extension. */
	static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$yes = '<span aria-hidden="true">✓</span><span class="screen-reader-text">' . esc_html__( 'Yes', 'furniconcierge-room-planner' ) . '</span>';
		$no  = '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No', 'furniconcierge-room-planner' ) . '</span>';
		echo '<div class="wrap furnic-pro-page"><h1>' . esc_html__( 'FurniConcierge Pro', 'furniconcierge-room-planner' ) . '</h1>' . wp_kses( FurniC_Docs_Admin::guide(), FurniC_Docs::allowed_html() )/* 2.3.13 */ . '<p class="furnic-pro-lede">' .
			esc_html__( 'Room Planner stays complete and free. FurniConcierge Pro is a separate extension, built on this planner, that adds a sales chat and price calculation to your store.',
			'furniconcierge-room-planner' ) . '</p>';
		echo '<table class="widefat striped furnic-pro-table"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'furniconcierge-room-planner' ) .
			'</th><th scope="col">' . esc_html__( 'Room Planner (free)', 'furniconcierge-room-planner' ) . '</th><th scope="col">' .
			esc_html__( 'FurniConcierge Pro', 'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
		foreach ( self::rows() as $r ) {
			echo '<tr><th scope="row">' . esc_html( $r[0] ) . '</th><td>' . wp_kses_post( $r[1] ? $yes : $no ) . '</td><td>' . wp_kses_post( $yes ) .
				'</td></tr>';
		}
		echo '</tbody></table><div class="furnic-pro-shots">';
		foreach ( self::shots() as $s ) {
			$size = wp_getimagesize( dirname( __DIR__ ) . '/assets/pro/' . $s[0] );/* fichier du paquet, lu sur le disque */
			$w    = $size ? min( (int) $s[2], (int) $size[0] ) : 0;/* largeur d'affichage, jamais au-delà du fichier */
			echo '<figure><img src="' . esc_url( plugins_url( 'assets/pro/' . $s[0], self::main_file() ) ) . '" alt="' . esc_attr( $s[1] ) .
				'"' . ( $w ? ' width="' . (int) $w . '" height="' . (int) round( $w * $size[1] / max( 1, $size[0] ) ) . '"' : '' ) . ' loading="lazy"><figcaption>' .
				esc_html( $s[1] ) . '</figcaption></figure>';
		}
		echo '</div><p><a class="button button-primary button-hero" href="' . esc_url( self::url( 'pro-page' ) ) .
			'" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Discover FurniConcierge Pro', 'furniconcierge-room-planner' ) .
			'</a></p><p class="description">' . esc_html__( 'Opens the FurniConcierge website in a new tab. This page makes no request to an outside service.',
			'furniconcierge-room-planner' ) . '</p></div>';
	}
	/** Liste des extensions : lien « Passer à Pro » après les liens de WordPress, pour ce plugin seulement. */
	static function action_links( $links ) {
		if ( self::active() || ! current_user_can( 'manage_woocommerce' ) ) {
			return $links;
		}
		$links['furnic_pro'] = '<a href="' . esc_url( self::url( 'plugins-list' ) ) . '" target="_blank" rel="noopener noreferrer">' .
			esc_html__( 'Upgrade to Pro', 'furniconcierge-room-planner' ) . '</a>';
		return $links;
	}
	/** Ligne de ce plugin dans la liste des extensions : Documentation, Support et, sans l'extension Pro, Pro. */
	static function row_meta( $links, $file ) {
		if ( $file !== self::basename() ) {
			return $links;
		}
		$a       = function ( $url, $text ) {
			return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
		};
		$links[] = $a( FurniC_Docs::url( '' )/* 2.3.13 : documentation dans la langue de l'utilisateur */, __( 'Documentation', 'furniconcierge-room-planner' ) );
		$links[] = $a( self::SUPPORT_URL, __( 'Support', 'furniconcierge-room-planner' ) );
		if ( ! self::active() ) {
			$links[] = $a( self::url( 'plugins-list' ), __( 'Pro', 'furniconcierge-room-planner' ) );
		}
		return $links;
	}
	/** Texte de chaque mention. */
	private static function hint_text( $id ) {
		$t = array(
			'shapes' => __( 'The plan and its measurements are checked here. FurniConcierge Pro also calculates the price from the measurements and options.',
				'furniconcierge-room-planner' ),
			'price'  => __( 'FurniConcierge Pro also sends you a quote request with the checked plan attached.', 'furniconcierge-room-planner' ),
		);
		return $t[ $id ] ?? '';
	}
	/** Mentions masquées par cet utilisateur. */
	private static function dismissed( $user ) {
		$d = get_user_meta( (int) $user, self::META, true );
		return is_array( $d ) ? $d : array();
	}
	/** HTML d'une mention ; vide sans le droit, avec l'extension Pro, ou une fois masquée par l'utilisateur. */
	static function hint( $id ) {
		if ( ! in_array( $id, self::HINTS, true ) || self::active() || ! current_user_can( 'manage_woocommerce' ) ||
			in_array( $id, self::dismissed( get_current_user_id() ), true ) ) {
			return '';
		}
		$close = wp_nonce_url( add_query_arg( array(
			'action' => 'furnic_planner_pro_hint',
			'hint'   => $id,
		), admin_url( 'admin-post.php' ) ), self::NONCE );
		return '<div class="furnic-pro-hint" data-hint="' . esc_attr( $id ) . '"><p>' . esc_html( self::hint_text( $id ) ) . ' <a href="' .
			esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Learn more', 'furniconcierge-room-planner' ) .
			'</a></p><a class="furnic-pro-hint-close" href="' . esc_url( $close ) . '" aria-label="' . esc_attr__( 'Dismiss this tip',
			'furniconcierge-room-planner' ) . '">' . esc_html__( 'Dismiss', 'furniconcierge-room-planner' ) . '</a></div>';
	}
	/** Masque une mention pour un utilisateur ; faux pour une mention inconnue. */
	static function dismiss( $id, $user ) {
		if ( ! in_array( $id, self::HINTS, true ) || (int) $user <= 0 ) {
			return false;
		}
		$d = self::dismissed( $user );
		if ( ! in_array( $id, $d, true ) ) {
			$d[] = $id;
			update_user_meta( (int) $user, self::META, $d );
		}
		return true;
	}
	/** Lien « Masquer » d'une mention (admin-post) : nonce et droit vérifiés, retour à l'écran d'origine. */
	static function post_dismiss() {
		check_admin_referer( 'furnic_planner_pro_hint' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'furniconcierge-room-planner' ), '', array( 'response' => 403 ) );
		}
		self::dismiss( sanitize_key( wp_unslash( $_GET['hint'] ?? '' ) ), get_current_user_id() );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . FurniC_Planner_Admin::SETTINGS ) );
		exit;
	}
}
