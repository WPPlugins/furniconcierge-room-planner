<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 2.3.7 : démarrage d'une installation neuve. Sans catégorie de repli ni pièces, aucun produit n'affiche le simulateur ;
 * le marchand est guidé jusqu'au premier produit prêt.
 * - Écran « Commencer » du menu du simulateur : 3 étapes (catégories, modèle de pièces, voir le simulateur sur un produit),
 *   chacune marquée faite seulement si elle rend réellement un produit prêt, sinon avec la raison, et un lien vers l'écran
 *   existant qui la réalise.
 * - Une seule redirection vers cet écran après la première activation : seulement sur la page GET suivante de la liste des
 *   extensions ou du tableau de bord, sans action, dans les 2 minutes, pour l'utilisateur qui a activé, si aucun produit n'est
 *   prêt. Jamais en activation groupée, sur tout le réseau, en WP-CLI sans utilisateur, en AJAX, pendant un envoi de formulaire ou
 *   une action de la liste des extensions.
 * - Quand l'absence de produit prêt est certaine (tout le catalogue examiné, ou simulateur coupé) : un message dans les écrans du
 *   simulateur et un lien « Commencer » dans la liste des extensions. Rien sur le tableau de bord, dans les écrans d'autres
 *   extensions ni sur la boutique.
 * « Prêt » = même règle que le bouton du simulateur (FurniC_Planner_Front::available), filtre furnic_planner_ready_product.
 */
final class FurniC_Planner_Start {
	const SLUG         = 'furniconcierge-start';
	const OPT_REDIRECT = 'furnic_planner_start_redirect';
	const OPT_SHOWN    = 'furnic_planner_start_shown';
	/** 2.3.8 : étape du parcours où le marchand s'est arrêté (1 à 3), reprise à la prochaine ouverture. */
	const OPT_STEP = 'furnic_planner_start_step';
	/** 2.3.8 : nonces des deux actions du parcours (catégories de l'étape 1, « Passer » de l'étape 2). */
	const NONCE_CATEGORIES = 'furnic_planner_start_categories';
	const NONCE_SKIP       = 'furnic_planner_start_skip';
	/** 2.3.15 : rappel « Commencer » masqué définitivement par cet utilisateur (meta utilisateur, nonce de l'action « Masquer »). */
	const META_HIDDEN  = 'furnic_planner_start_hidden';
	const NONCE_HIDE   = 'furnic_planner_start_hide';
	/** 2.3.8 : produits proposés au plus à l'étape 2 (produits des catégories choisies, déjà cochés). */
	const STEP2_PRODUCTS = 25;
	/** Produits examinés par lot (pièces propres, catégories de repli, puis derniers produits publiés par pages). */
	const CANDIDATES = 20;
	/** Pages de derniers produits publiés examinées au plus (pièces fournies par une autre extension) : 5 × 20 = 100 produits. */
	const LATEST_PAGES = 5;
	/** Résultat de l'examen rapide gardé entre deux pages (transitoire, 5 minutes), oublié dès qu'un réglage ou un produit change. */
	const CACHE     = 'furnic_planner_start_scan';
	const CACHE_TTL = 300;
	/** Durée de validité de la demande de redirection, en secondes. */
	const REDIRECT_TTL = 120;
	/** Pages d'où part la redirection (celles que WordPress affiche après une activation). */
	const REDIRECT_PAGES = array( 'plugins.php', 'index.php' );
	/** Écrans du simulateur où le message s'affiche (identifiant d'écran WordPress). */
	const SCREENS = '/(?:^|_page_)furniconcierge-(?:settings|pieces|standard|pro-info)$/';
	/** Résultat de l'examen des candidats pendant cette requête (null : pas encore examiné). */
	private static $scan = null;
	/** Produit prêt après le filtre (null : pas encore cherché). */
	private static $ready = null;

	static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 29 );/* après « Réglages », avant les pièces (30) */
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . FurniC_Planner_Pro::basename(), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_post_furnic_planner_start_categories', array( __CLASS__, 'post_categories' ) );/* 2.3.8 : étape 1 */
		add_action( 'admin_post_furnic_planner_start_skip', array( __CLASS__, 'post_skip' ) );/* 2.3.8 : « Passer » de l'étape 2 */
		add_action( 'admin_post_furnic_planner_start_hide', array( __CLASS__, 'post_hide' ) );/* 2.3.15 : « Masquer » du rappel */
		/* premier enregistrement des réglages (add_option) ou suivants ; produit enregistré par WooCommerce, même pour ses seules
		   métadonnées (pièces) ; produit supprimé ou mis à la corbeille */
		foreach ( array( 'add_option_' . FurniC_Planner_Config::OPT, 'update_option_' . FurniC_Planner_Config::OPT, 'save_post_product',
			'woocommerce_after_product_object_save', 'deleted_post', 'trashed_post' ) as $h ) {
			add_action( $h, array( __CLASS__, 'forget' ) );
		}
	}
	/** Oublie les résultats (gardé entre deux pages et de cette requête) : réglages du simulateur ou produit modifiés. */
	static function forget() {
		self::$scan  = null;
		self::$ready = null;
		delete_transient( self::CACHE );
	}
	/** Adresse de l'écran « Commencer », avec ses paramètres (étape, nombre de produits du modèle appliqué…). */
	static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), (array) $args ), admin_url( 'admin.php' ) );
	}
	static function menu() {
		add_submenu_page( FurniC_Planner_Admin::SETTINGS, __( 'Get started with Room Planner', 'furniconcierge-room-planner' ),
			__( 'Get started', 'furniconcierge-room-planner' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ), 1 );
	}
	/** Oublie les résultats de cette requête (après un changement de réglages ou de pièces). */
	static function reset() {
		self::forget();
	}
	/** Identifiants des candidats d'une source : 'own' (pièces propres), 'cats' (catégories de repli), 'latest' (toutes sources,
	   page $page). */
	private static function candidates( $kind, $page = 1 ) {
		$q = array(
			'paged'            => $page,
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'numberposts'      => self::CANDIDATES,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
		);
		if ( $kind === 'own' ) {
			$q['meta_key'] = FurniC_Product_Pieces::META;// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- au plus 20 identifiants, seulement dans l'administration du simulateur.
		} elseif ( $kind === 'cats' ) {
			$cats = FurniC_Planner_Config::all_family_categories();
			if ( ! $cats ) {
				return array();
			}
			$q['tax_query'] = array( array(// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- au plus 20 identifiants, seulement dans l'administration du simulateur.
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => $cats,
			) );
		}
		return array_map( 'intval', get_posts( $q ) );
	}
	/**
	 * Examine les candidats avec la règle du bouton (FurniC_Planner_Front::available). Retourne ['ready' => premier produit prêt ou 0,
	 * 'own' => un produit prêt par ses pièces propres, 'example' => un produit des catégories prêt par l'exemple de repli,
	 * 'meta' => un produit publié porte des pièces propres, 'complete' => vrai si l'absence de produit prêt est certaine (simulateur
	 * coupé, ou tout le catalogue examiné)]. $full faux : arrêt au premier produit prêt, résultat gardé CACHE_TTL secondes.
	 */
	static function scan( $full = true ) {
		if ( self::$scan !== null && ( self::$scan['full'] || ! $full ) ) {
			return self::$scan;
		}
		$kept = $full ? false : get_transient( self::CACHE );
		if ( is_array( $kept ) && isset( $kept['ready'], $kept['complete'] ) ) {
			self::$scan = array( 'ready' => absint( $kept['ready'] ), 'own' => false, 'example' => false, 'meta' => false,
				'complete' => (bool) $kept['complete'], 'full' => false );
			return self::$scan;
		}
		$s = array( 'ready' => 0, 'own' => false, 'example' => false, 'meta' => false, 'complete' => true, 'full' => $full );
		if ( FurniC_Planner_Server::enabled() ) {
			$s['complete'] = false;
			$seen          = array();
			$lots          = array( array( 'own', 1 ), array( 'cats', 1 ) );
			for ( $page = 1; $page <= self::LATEST_PAGES; $page++ ) {
				$lots[] = array( 'latest', $page );
			}
			foreach ( $lots as $lot ) {
				$ids       = self::candidates( $lot[0], $lot[1] );
				$s['meta'] = $s['meta'] || ( $lot[0] === 'own' && $ids );
				foreach ( $ids as $id ) {
					if ( ! isset( $seen[ $id ] ) ) {
						$p           = wc_get_product( $id );
						$seen[ $id ] = FurniC_Planner_Front::available( $p ) ? $p : false;
					}
					if ( $seen[ $id ] ) {
						self::mark( $s, $lot[0], $id, $seen[ $id ] );
						if ( ! $full ) {
							break 2;
						}
					}
				}
				if ( $lot[0] === 'latest' && count( $ids ) < self::CANDIDATES ) {
					$s['complete'] = true;/* fin du catalogue atteinte */
					break;
				}
			}
			$s['complete'] = $s['complete'] || $s['ready'] > 0;
		}
		/* l'examen complet (écran « Commencer ») remplace aussi le résultat gardé : message et étapes restent d'accord */
		set_transient( self::CACHE, array( 'ready' => $s['ready'], 'complete' => $s['complete'] ), self::CACHE_TTL );
		self::$ready = null;
		self::$scan  = $s;
		return $s;
	}
	/** Note un produit prêt $p trouvé dans la source $kind : premier prêt, prêt par ses pièces propres (au moins une pièce, sans
	   l'exemple de repli), prêt par l'exemple des catégories. */
	private static function mark( &$s, $kind, $id, $p ) {
		$own          = $kind === 'own' ? FurniC_Product_Pieces::own( $p ) : null;
		$s['ready']   = $s['ready'] ? $s['ready'] : $id;
		$s['own']     = $s['own'] || ( is_array( $own ) && ! empty( $own['modules'] ) && ! FurniC_Planner_Front::example( $p ) );
		$s['example'] = $s['example'] || ( $kind === 'cats' && FurniC_Planner_Front::example( $p ) );
	}
	/** Vrai seulement si l'absence de produit prêt est certaine (jamais d'avis sur un examen incomplet). */
	static function none_ready() {
		return ! self::ready_product() && self::scan( false )['complete'];
	}
	/** Identifiant d'un produit qui affiche le simulateur, 0 si aucun ; une extension peut répondre par furnic_planner_ready_product. */
	static function ready_product() {
		if ( self::$ready === null ) {
			self::$ready = absint( apply_filters( 'furnic_planner_ready_product', self::scan( false )['ready'] ) );
		}
		return self::$ready;
	}
	/** Activation : demande une redirection (utilisateur, heure) pour qui active, sauf sur tout le réseau ou sans utilisateur (WP-CLI). */
	static function activate( $network_wide = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- lecture seule : action d'activation groupée, nonce vérifié par WordPress.
		$bulk = in_array( 'activate-selected', array( sanitize_key( wp_unslash( $_POST['action'] ?? '' ) ), sanitize_key( wp_unslash( $_POST['action2'] ?? '' ) ) ), true );
		if ( ( $network_wide && is_multisite() ) || ! get_current_user_id() || $bulk ) {
			return;
		}
		update_option( self::OPT_REDIRECT, array(
			'user' => get_current_user_id(),
			'time' => time(),
		), false );
	}
	/**
	 * Adresse où rediriger cette requête, ou ''. Seule une page GET de la liste des extensions ou du tableau de bord lit la demande
	 * (jamais un envoi de formulaire, AJAX ou cron) ; elle est alors consommée, et abandonnée après REDIRECT_TTL secondes.
	 * Une seule redirection par site (OPT_SHOWN).
	 */
	static function redirect_target() {
		global $pagenow;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule : une page qui exécute une action n'est jamais interrompue.
		$action = isset( $_GET['action'] ) || isset( $_GET['action2'] );
		/* 2.3.15 : jamais en REST (ni AJAX, cron, envoi de formulaire) ; WP-CLI : aucune demande n'est posée (activate() sans utilisateur) */
		$rest = ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( $rest || wp_doing_ajax() || wp_doing_cron() || $method !== 'GET' || $action || ! in_array( $pagenow, self::REDIRECT_PAGES, true ) ) {
			return '';
		}
		$req = get_option( self::OPT_REDIRECT, null );
		if ( $req === null ) {
			return '';
		}
		delete_option( self::OPT_REDIRECT );
		$user = is_array( $req ) ? (int) ( $req['user'] ?? 0 ) : 0;
		$late = ! is_array( $req ) || time() - (int) ( $req['time'] ?? 0 ) > self::REDIRECT_TTL;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule : activation groupée signalée par WordPress dans l'adresse.
		if ( $late || isset( $_GET['activate-multi'] ) || is_network_admin() || ! $user || $user !== get_current_user_id() ||
			! current_user_can( 'manage_woocommerce' ) || get_option( self::OPT_SHOWN ) || ! self::none_ready() ) {
			return '';
		}
		update_option( self::OPT_SHOWN, 1, false );
		return self::url();
	}
	static function maybe_redirect() {
		$url = self::redirect_target();
		if ( $url !== '' ) {
			wp_safe_redirect( $url );
			exit;
		}
	}
	/** Feuille de style de l'écran « Commencer », rien ailleurs. */
	static function assets( $hook ) {
		if ( substr( (string) $hook, -strlen( '_page_' . self::SLUG ) ) !== '_page_' . self::SLUG ) {
			return;
		}
		wp_enqueue_style( 'furnic-planner-start', plugins_url( 'assets/planner-start.css', dirname( __DIR__ ) . '/x' ), array(),
			FurniC_Planner_Admin::version() );
	}
	/** HTML du message « aucun produit prêt » pour l'écran $screen_id ; vide ailleurs, sans le droit ou dès qu'un produit est prêt. */
	static function notice_html( $screen_id ) {
		if ( ! preg_match( self::SCREENS, (string) $screen_id ) || ! current_user_can( 'manage_woocommerce' ) || self::hidden( get_current_user_id() ) ||
			! self::none_ready() ) {
			return '';
		}
		$hide = wp_nonce_url( add_query_arg( 'action', 'furnic_planner_start_hide', admin_url( 'admin-post.php' ) ), self::NONCE_HIDE );
		$text = FurniC_Planner_Server::enabled() ? __( 'No product shows the planner yet.', 'furniconcierge-room-planner' ) :
			self::off_text();
		return '<div class="notice notice-info furnic-start-notice"><p>' . esc_html( $text ) . ' — <a href="' . esc_url( self::url() ) . '">' .
			esc_html__( 'Get started', 'furniconcierge-room-planner' ) . '</a> · <a class="furnic-start-hide" href="' . esc_url( $hide ) . '">' .
			esc_html__( 'Dismiss', 'furniconcierge-room-planner' ) . '</a></p></div>';
	}
	/** 2.3.15 : vrai si cet utilisateur a masqué le rappel « Commencer » (l'écran « Commencer » et son lien restent disponibles). */
	static function hidden( $user ) {
		return (int) $user > 0 && (bool) get_user_meta( (int) $user, self::META_HIDDEN, true );
	}
	/** Lien « Ne plus afficher » du rappel (admin-post) : nonce et droit vérifiés, retour à l'écran d'origine. */
	static function post_hide() {
		check_admin_referer( self::NONCE_HIDE );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'furniconcierge-room-planner' ), '', array( 'response' => 403 ) );
		}
		update_user_meta( get_current_user_id(), self::META_HIDDEN, 1 );
		self::go( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . FurniC_Planner_Admin::SETTINGS ) );
	}
	private static function off_text() {
		return __( 'The planner is turned off in the settings: tick “Simulator active”.', 'furniconcierge-room-planner' );
	}
	static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		echo wp_kses_post( self::notice_html( $screen ? $screen->id : '' ) );
	}
	/** Liste des extensions : « Commencer » en tête des liens de ce plugin, tant qu'aucun produit n'est prêt. */
	static function action_links( $links ) {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::none_ready() ) {
			return $links;
		}
		return array( 'furnic_start' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Get started',
			'furniconcierge-room-planner' ) . '</a>' ) + (array) $links;
	}
	/** Raison affichée sous l'étape 1 ou 2 quand elle est commencée mais ne rend encore aucun produit prêt. */
	private static function reasons( $s ) {
		$c = FurniC_Planner_Config::categories();
		return array(
			( $c['salon'] || $c['sejour'] ) && ! $s['example'] ? __( 'No product of the chosen categories shows the example yet. The example living room set is for the “Classic living room” categories, with the examples turned on in the settings; the other categories need a reference product.',
				'furniconcierge-room-planner' ) : '',
			$s['meta'] && ! $s['own'] ? __( 'Some products have pieces, but none of them shows the planner yet: open them in “Simulator pieces” to see why.',
				'furniconcierge-room-planner' ) : '',
		);
	}
	/** Étapes de la barre : [fait, titre, raison si l'étape ne rend pas encore de produit prêt]. */
	private static function steps() {
		$s     = self::scan( true );
		$ready = self::ready_product();
		$why   = self::reasons( $s );
		$off   = ! FurniC_Planner_Server::enabled();
		return array(
			array( $s['example'], __( 'Choose your categories', 'furniconcierge-room-planner' ), $off ? '' : $why[0] ),
			array( $s['own'], __( 'Apply a piece template', 'furniconcierge-room-planner' ), $off ? '' : $why[1] ),
			array( (bool) $ready, __( 'See the planner on a product', 'furniconcierge-room-planner' ), $ready ? '' : ( $off ? self::off_text() :
				( $s['complete'] ? __( 'No product shows the planner yet: complete step 1 or step 2.', 'furniconcierge-room-planner' ) :
				__( 'None of your latest products shows the planner. Open a product page of your store to check the others.',
				'furniconcierge-room-planner' ) ) ) ),
		);
	}
	/** Étape affichée : paramètre « step » (1 à 3, retour en arrière) sinon l'étape enregistrée, sinon 1. Afficher n'enregistre rien. */
	static function current_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule : choix de l'étape affichée.
		$step = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 0;
		if ( $step < 1 || $step > 3 ) {
			$step = (int) get_option( self::OPT_STEP, 1 );
		}
		return $step >= 1 && $step <= 3 ? $step : 1;
	}
	/** Écran « Commencer » : logo, barre des 3 étapes (état, raison), puis l'étape en cours et ses actions. */
	static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$current = self::current_step();
		echo '<div class="wrap furnic-start"><header class="furnic-start-head"><img class="furnic-start-logo" src="' .
			esc_url( plugins_url( 'assets/brand/furniconcierge-logo.svg', dirname( __DIR__ ) . '/x' ) ) .
			'" alt="FurniConcierge" width="220" height="60"><h1>' . esc_html__( 'Get started with Room Planner', 'furniconcierge-room-planner' ) .
			'</h1>' . wp_kses( FurniC_Docs_Admin::guide(), FurniC_Docs::allowed_html() )/* 2.3.13 */ . '<p class="furnic-start-lede">' . esc_html__( 'Three steps to show the planner on your product pages.',
			'furniconcierge-room-planner' ) . '</p></header><ol class="furnic-start-steps">';
		foreach ( self::steps() as $i => $s ) {
			$state = $s[0] ? __( 'Done', 'furniconcierge-room-planner' ) : __( 'To do', 'furniconcierge-room-planner' );
			echo wp_kses( '<li class="furnic-start-step is-' . ( $s[0] ? 'done' : 'todo' ) . '"' . ( $i + 1 === $current ? ' aria-current="step"' : '' ) .
				' data-step="' . ( $i + 1 ) . '"><a href="' . esc_url( self::url( array( 'step' => $i + 1 ) ) ) . '">' . esc_html( $s[1] ) .
				'</a><span class="furnic-start-state">' . esc_html( $state ) . '</span>' . ( $s[2] !== '' ? '<span class="furnic-start-reason">' .
				esc_html( $s[2] ) . '</span>' : '' ) . '</li>', FurniC_Planner_Admin_UI::allowed_html() );
		}
		echo '</ol><section class="furnic-start-panel" data-step="' . (int) $current . '">';
		$html = $current === 1 ? self::panel_categories() : ( $current === 2 ? self::panel_template() : self::panel_view() );
		echo wp_kses( $html, FurniC_Planner_Admin_UI::allowed_html() );
		echo '</section></div>';
	}
	/** Champs cachés d'un formulaire admin-post du parcours (action, nonce sans identifiant HTML : deux formulaires par page). */
	private static function post_fields( $action, $nonce ) {
		return '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_wpnonce" value="' .
			esc_attr( wp_create_nonce( $nonce ) ) . '">';
	}
	/** Étape 1 : cases des catégories « Salon classique » ; « Enregistrer et continuer » passe à l'étape 2. */
	private static function panel_categories() {
		$c = FurniC_Planner_Config::categories();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule : message après redirection (valeur comparée).
		$err = isset( $_GET['error'] ) && is_string( $_GET['error'] ) && sanitize_key( wp_unslash( $_GET['error'] ) ) === 'categories';
		return '<h2>' . esc_html__( 'Choose your categories', 'furniconcierge-room-planner' ) . '</h2>' . FurniC_Docs_Admin::step( 1 ) . '<p>' . esc_html__(
			'Tick your “Classic living room” categories. Their products then show an example living room set with reference measurements.',
			'furniconcierge-room-planner' ) . '</p>' . ( $err ? '<div class="notice notice-error inline"><p>' . esc_html__(
			'Tick at least one category.', 'furniconcierge-room-planner' ) . FurniC_Docs::what_to_do( 'room-planner/commencer' ) . '</p></div>' : '' ) . '<form method="post" action="' .
			esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::post_fields( 'furnic_planner_start_categories', self::NONCE_CATEGORIES ) .
			'<table class="form-table" role="presentation">' . FurniC_Planner_Config::category_field( 'cat_salon', $c['salon'],
			__( 'Classic living room categories', 'furniconcierge-room-planner' ) ) . '</table><p><button class="button button-primary">' .
			esc_html__( 'Save and continue', 'furniconcierge-room-planner' ) . '</button></p></form>' . ( self::scan( true )['example'] ?
			'<p><a href="' . esc_url( self::url( array( 'step' => 2 ) ) ) . '">' . esc_html__( 'Continue without changes',
			'furniconcierge-room-planner' ) . '</a></p>' : '' );
	}
	/** Produits publiés des catégories « Salon classique » (sous-catégories comprises), au plus STEP2_PRODUCTS + 1 (le dernier signale
	   seulement que la liste est coupée). */
	private static function category_products() {
		$cats = FurniC_Planner_Config::categories()['salon'];
		if ( ! $cats ) {
			return array();
		}
		return array_map( 'intval', get_posts( array(
			'post_type'     => 'product',
			'post_status'   => 'publish',
			'numberposts'   => self::STEP2_PRODUCTS + 1,
			'fields'        => 'ids',
			'no_found_rows' => true,
			'tax_query'     => array( array(// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- au plus 25 identifiants, écran « Commencer » seulement.
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => $cats,
			) ),
		) ) );
	}
	/**
	 * Étape 2 (facultative) : produits des catégories déjà cochés et choix du modèle ; « Voir l'aperçu » ouvre l'aperçu existant de
	 * « Pièces du simulateur » (rien n'est écrit avant la confirmation), qui revient ensuite à l'étape 3. « Passer cette étape » aussi.
	 */
	private static function panel_template() {
		$opts = '';
		foreach ( FurniC_Planner_Pieces_Admin::template_list() as $id => $name ) {
			$opts .= '<option value="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</option>';
		}
		$items = '';
		$all   = self::category_products();
		foreach ( array_slice( $all, 0, self::STEP2_PRODUCTS ) as $id ) {
			/* un produit qui a déjà des pièces (propres ou d'une autre extension) n'est pas pré-coché : la confirmation les remplacerait */
			$p    = wc_get_product( $id );
			$has  = FurniC_Planner_Pieces_Admin::has_pieces( $p );
			$items .= '<li><label><input type="checkbox" name="targets[]" value="' . (int) $id . '"' . ( $has ? '' : ' checked' ) . '> ' .
				esc_html( get_the_title( $id ) ) . ( $has ? ' <span class="furnic-start-has-pieces">— ' . esc_html__( 'already has pieces: they would be replaced',
				'furniconcierge-room-planner' ) . '</span>' : '' ) . '</label></li>';
		}
		if ( count( $all ) > self::STEP2_PRODUCTS ) {
			/* translators: %d: number of products listed */
			$items .= '<li class="description">' . esc_html( sprintf( __( 'Only the first %d products are listed; set the others in “Simulator pieces”.',
				'furniconcierge-room-planner' ), self::STEP2_PRODUCTS ) ) . '</li>';
		}
		return '<h2>' . esc_html__( 'Apply a piece template', 'furniconcierge-room-planner' ) . ' <small>' . esc_html__( '(optional)',
			'furniconcierge-room-planner' ) . '</small></h2>' . FurniC_Docs_Admin::step( 2 ) . '<p>' . esc_html__(
			'Tick the products and choose a template: the planner then uses these pieces instead of the example. You see a preview before anything is changed.',
			'furniconcierge-room-planner' ) . '</p><form method="post" action="' . esc_url( FurniC_Planner_Pieces_Admin::url() ) .
			'"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( FurniC_Planner_Pieces_Admin::NONCE_APPLY_PREVIEW ) ) .
			'"><input type="hidden" name="furnic_start" value="1"><p><label for="furnic-start-template">' . esc_html__( 'Template',
			'furniconcierge-room-planner' ) . '</label> <select id="furnic-start-template" name="template">' . $opts . '</select></p>' .
			( $items !== '' ? '<ul class="furnic-start-products">' . $items . '</ul><p><button class="button button-primary" name="furnic_pieces_apply_preview" value="1">' .
			esc_html__( 'Preview the template', 'furniconcierge-room-planner' ) . '</button></p>' : '<p>' . esc_html__(
			'No published product in the chosen categories.', 'furniconcierge-room-planner' ) . '</p>' ) . '</form><form method="post" action="' .
			esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::post_fields( 'furnic_planner_start_skip', self::NONCE_SKIP ) .
			'<p><button class="button">' . esc_html__( 'Skip this step', 'furniconcierge-room-planner' ) . '</button> <a href="' .
			esc_url( self::url( array( 'step' => 1 ) ) ) . '">' . esc_html__( 'Back', 'furniconcierge-room-planner' ) . '</a></p></form>';
	}
	/** Étape 3 : rappel du modèle appliqué, fiche d'un produit prêt (nouvel onglet) et « Terminer » ; sinon raison et retour à l'étape 1. */
	private static function panel_view() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- lecture seule : nombres passés après redirection (absint).
		$applied = isset( $_GET['applied'] ) ? absint( $_GET['applied'] ) : -1;
		$refused = isset( $_GET['refused'] ) ? absint( $_GET['refused'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$ready = self::ready_product();
		$why   = self::steps()[2][2];
		/* produits refusés par l'application : nommés avec leur raison, puis la liste est oubliée (elle ne revient pas plus tard) */
		$list = '';
		$kept = $refused ? get_transient( 'furnic_pieces_refused_' . get_current_user_id() ) : false;
		if ( is_array( $kept ) ) {
			delete_transient( 'furnic_pieces_refused_' . get_current_user_id() );
			foreach ( $kept as $x ) {
				$t     = wc_get_product( (int) ( $x[0] ?? 0 ) );
				/* translators: 1: product name, 2: reason */
				$list .= '<li>' . esc_html( sprintf( __( '%1$s: %2$s', 'furniconcierge-room-planner' ), $t ? $t->get_name() : '#' . (int) ( $x[0] ?? 0 ),
					FurniC_Planner_Pieces_Admin::reason( (string) ( $x[1] ?? '' ) ) ) ) . '</li>';
			}
		}
		/* translators: %d: products */
		$out = ( $applied >= 0 ? '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'Template applied to %d product(s).',
			'furniconcierge-room-planner' ), $applied ) ) . '</p></div>' : '' ) . ( $refused ? '<div class="notice notice-warning inline"><p>' .
			/* translators: %d: products */
			esc_html( sprintf( __( '%d product(s) refused.', 'furniconcierge-room-planner' ), $refused ) ) . '</p>' . ( $list !== '' ? '<ul>' . $list . '</ul>' : '' ) .
			'</div>' : '' ) .
			'<h2>' . esc_html__( 'See the planner on a product', 'furniconcierge-room-planner' ) . '</h2>' . FurniC_Docs_Admin::step( 3 );
		if ( ! $ready ) {
			return $out . '<p class="furnic-start-reason">' . esc_html( $why ) . '</p><p><a class="button button-primary" href="' .
				esc_url( self::url( array( 'step' => 1 ) ) ) . '">' . esc_html__( 'Back to step 1', 'furniconcierge-room-planner' ) . '</a></p>';
		}
		/* translators: %s: product name */
		return $out . '<p>' . esc_html( sprintf( __( '“%s” can open the planner from its product page.', 'furniconcierge-room-planner' ),
			get_the_title( $ready ) ) ) . '</p><p><a class="button button-primary" href="' . esc_url( (string) get_permalink( $ready ) ) .
			'" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View the product', 'furniconcierge-room-planner' ) .
			'</a> <a class="button" data-start-finish href="' . esc_url( FurniC_Planner_Pieces_Admin::url() ) . '">' . esc_html__( 'Finish',
			'furniconcierge-room-planner' ) . '</a> <a href="' . esc_url( self::url( array( 'step' => 2 ) ) ) . '">' . esc_html__( 'Back',
			'furniconcierge-room-planner' ) . '</a></p>';
	}
	/** Vrai si la requête porte le nonce $nonce valide et que l'utilisateur a le droit. */
	private static function allowed( $nonce ) {
		$n = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		return current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( $n, $nonce );
	}
	/**
	 * Étape 1 : enregistre seulement les catégories « Salon classique » cochées (existantes) et active les exemples de salon, en gardant
	 * tous les autres réglages (même nettoyage que l'écran des réglages) ; étape suivante 2. Retourne l'adresse de retour, '' si refusé.
	 */
	static function save_categories() {
		if ( ! self::allowed( self::NONCE_CATEGORIES ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés juste au-dessus par allowed() (wp_verify_nonce, current_user_can) ; identifiants passés par category_ids() et valid_category().
		$raw  = isset( $_POST[ FurniC_Planner_Config::OPT ]['cat_salon'] ) ? FurniC_Planner_Config::category_ids( wp_unslash( $_POST[ FurniC_Planner_Config::OPT ]['cat_salon'] ) ) : array();/* 2.3.15 : entiers dès la lecture */
		$cats = array_values( array_filter( array_map( array( 'FurniC_Planner_Config', 'valid_category' ),
			$raw ) ) );
		if ( ! $cats ) {
			return self::url( array( 'step' => 1, 'error' => 'categories' ) );
		}
		$o                           = FurniC_Planner_Config::options();
		$o['cat_salon']              = $cats;
		$o['cat_sejour']             = FurniC_Planner_Config::categories()['sejour'];
		$o['salon_defaults_enabled'] = 1;
		$o['salon_defaults_present'] = 1;
		update_option( FurniC_Planner_Config::OPT, $o );
		update_option( self::OPT_STEP, 2, false );
		self::forget();
		return self::url( array( 'step' => 2 ) );
	}
	/** Étape 2 passée : étape suivante 3. Retourne l'adresse de retour, '' si refusé. */
	static function skip_step() {
		if ( ! self::allowed( self::NONCE_SKIP ) ) {
			return '';
		}
		update_option( self::OPT_STEP, 3, false );
		return self::url( array( 'step' => 3 ) );
	}
	/** Fin de l'étape 2 par la confirmation de l'aperçu (Pièces du simulateur) : étape suivante 3 et nombres appliqués / refusés. */
	static function after_apply( $done, $refused ) {
		update_option( self::OPT_STEP, 3, false );
		return self::url( array( 'step' => 3, 'applied' => (int) $done, 'refused' => (int) $refused ) );
	}
	static function post_categories() {
		self::go( self::save_categories() );
	}
	static function post_skip() {
		self::go( self::skip_step() );
	}
	/** Redirige vers $url ; adresse vide = requête refusée (nonce ou droit). */
	private static function go( $url ) {
		if ( $url === '' ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
