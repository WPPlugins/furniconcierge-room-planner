<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class FurniC_Planner_Config {
	const OPT = 'furnic_planner_settings';
	static function catalogs() {
		$out = array();
		foreach ( glob( __DIR__ . '/../languages/planner/*.json' ) ?: array() as $file ) {
			$code = basename( $file, '.json' );
			if ( ! preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/D', $code ) ) {
				continue;
			}
			$v = json_decode( file_get_contents( $file ), true );
			if ( is_array( $v ) && is_array( $v['messages'] ?? null ) ) {
				$out[ $code ] = array(
					'language_name' => (string) ( $v['language_name'] ?? $code ),
					'direction'     => ( $v['direction'] ?? 'ltr' ) === 'rtl' ? 'rtl' : 'ltr',
					'messages'      => array_filter( $v['messages'], 'is_string' ),
				);
			}
		}
		return $out;
	}
	static function options() {
		return array_merge(
			array(
				'default_language'       => 'fr',
				'enabled_languages'      => array( 'fr', 'ar' ),
				'overrides'              => array(),
				'templates'              => array(),
				'salon_defaults_enabled' => 1,
				'salon_defaults'         => array(),
				'door_clearance_min'     => 80,
				'delete_on_uninstall'    => 0,
				'planner_enabled'        => 1, /* 2.0.0-rc7 (D1) */
			),
			(array) get_option( self::OPT, array() )
		);
	}
	// rc82 : dégagement minimal d'une porte (cm), réglable ; une porte plus étroite garde au moins sa largeur.
	static function door_min() {
		$v = self::options()['door_clearance_min'] ?? 80;
		return is_numeric( $v ) && is_finite( (float) $v ) ? max( 1, min( 300, (int) round( (float) $v ) ) ) : 80;
	}
	/**
	 * 2.0.0-rc8 (D13) : catalogues complétés par les extensions (filtre « furnic_planner_messages » : [langue => [clé
	 * => texte]], langues existantes seulement, textes non vides). Le chat y remet ses propres textes (proposition du
	 * chat, erreurs de son import) ; la 2D seule garde ses textes neutres. Base du navigateur et textes du serveur lus ici
	 * ; personnalisations de l'écran appliquées ensuite. Les textes du serveur (messages()) sont gardés en mémoire au
	 * premier usage : ajouter le filtre au chargement de l'extension (au plus tard sur « plugins_loaded »), pas plus
	 * tard.
	 */
	static function all_catalogs() {
		$all = self::catalogs();
		$m   = array();
		foreach ( $all as $code => $c ) {
			$m[ $code ] = $c['messages'];
		}
		$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_messages', $m ) : $m;
		if ( is_array( $f ) ) {
			foreach ( $f as $code => $rows ) {
				if ( isset( $all[ $code ] ) && is_array( $rows ) ) {
					foreach ( $rows as $key => $value ) {
						if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,60}$/D', $key ) && is_string( $value ) &&
							$value !== '' ) {
							$all[ $code ]['messages'][ $key ] = $value;
						}
					}
				}
			}
		}
		return $all;
	}
	static function client() {
		$o    = self::options();
		$all  = self::all_catalogs();
		$base = $all['fr']['messages'] ?? array();
		/* 2.0.0-rc8 ; 2.3.0 : anciens champs arabes repris (language_overrides) */foreach ( self::language_overrides() as $lang => $rows ) {
			if ( isset( $all[ $lang ] ) && is_array( $rows ) ) {
				foreach ( $rows as $key => $value ) {
					if ( isset( $all['fr']['messages'][ $key ] ) && is_string( $value ) ) {
						$all[ $lang ]['messages'][ $key ] = $value;
					}
				}
			}
		}
		$enabled = array_values( array_intersect( (array) $o['enabled_languages'], array_keys( $all ) ) );
		if ( ! $enabled ) {
			$enabled = array( 'fr' );
		}
		return array(
			'base'     => $base,
			'catalogs' => $all,
			'enabled'  => $enabled,
			'default'  => in_array( $o['default_language'], $enabled, true ) ? $o['default_language'] : $enabled[0],
			'rules'    => array( 'door_clearance_min' => self::door_min() ),
			'brand'    => self::brand( $enabled ),
			'actions'  => self::actions(),
		);
	}
	/**
	 * 2.0.0-rc2 (séparation, lot 2, décision A3) : boutique affichée par la 2D (en-tête, image du plan, partage),
	 * réglages propres à la 2D (option furnic_planner_store), sans lecture des réglages du chat. Nom : texte de la
	 * langue (JSON des textes), sinon nom réglé à l'écran (dans la langue de l'administration, repli pour toutes les langues), sinon filtre « furnic_planner_store_name » (autre extension), sinon nom
	 * du site. Logo : médiathèque, sinon filtre « furnic_planner_default_logo », sinon aucun (le nom est affiché).
	 * Mention « Réalisé avec FurniConcierge » : facultative, décochée par défaut.
	 */
	const STORE = 'furnic_planner_store';
	/**
	 * 2.3.0 : textes personnalisés par langue (JSON des réglages), avec les anciens champs « en arabe » (nom de la boutique,
	 * textes des deux boutons ; versions ≤ 2.2) repris tant que le JSON n'a pas de valeur pour la même clé. L'écran n'affiche
	 * plus que la langue de l'administration ; au premier enregistrement des réglages, ces valeurs passent dans le JSON (textarea
	 * prérempli) et les anciens champs ne sont plus écrits.
	 */
	static function legacy_overrides() {
		/* les anciens champs ne sont jamais effacés par l'enregistrement ; ils cessent d'être lus
		   dès qu'un enregistrement des réglages a repris leurs valeurs dans le JSON (legacy_done) */
		if ( ! empty( self::options()['legacy_done'] ) ) {
			return array();
		}
		$s   = function_exists( 'get_option' ) ? get_option( self::STORE, array() ) : array();
		$p   = function_exists( 'get_option' ) ? get_option( self::PRICE, array() ) : array();
		$s   = is_array( $s ) ? $s : array();
		$p   = is_array( $p ) ? $p : array();
		$out = array();
		foreach ( array(
			'store_name'    => $s['name_ar'] ?? '',
			'check_plan'    => $p['check_ar'] ?? '',
			'request_price' => $p['price_ar'] ?? '',
		) as $key => $value ) {
			if ( is_string( $value ) && trim( $value ) !== '' ) {
				$out[ $key ] = trim( $value );
			}
		}
		return $out ? array( 'ar' => $out ) : array();
	}
	static function language_overrides() {
		$ov = self::options()['overrides'] ?? array();
		$ov = is_array( $ov ) ? $ov : array();
		foreach ( self::legacy_overrides() as $lang => $rows ) {
			foreach ( $rows as $key => $value ) {
				if ( ! is_string( $ov[ $lang ][ $key ] ?? null ) || $ov[ $lang ][ $key ] === '' ) {
					$ov[ $lang ][ $key ] = $value;
				}
			}
		}
		return $ov;
	}
	/** 2.3.0 : langue par défaut du simulateur (parmi les langues activées), montrée aux visiteurs sans langue choisie. */
	static function default_language() {
		$o       = self::options();
		$all     = self::messages();
		$enabled = array_values( array_intersect( (array) $o['enabled_languages'], array_keys( $all ) ) );
		$enabled = $enabled ? $enabled : array( 'fr' );
		return in_array( $o['default_language'], $enabled, true ) ? $o['default_language'] : $enabled[0];
	}
	/**
	 * 2.3.0-rc2 : langue des champs de texte de l'écran des réglages = langue de l'administration WordPress (profil de
	 * l'utilisateur, sinon langue du site), si le simulateur l'a parmi ses langues activées ; sinon langue par défaut du
	 * simulateur. Les autres langues se règlent dans le JSON des textes.
	 */
	static function admin_language() {
		$locale  = function_exists( 'get_user_locale' ) ? get_user_locale() : ( function_exists( 'get_locale' ) ? get_locale() : '' );
		$code    = strtolower( substr( (string) $locale, 0, 2 ) );
		$o       = self::options();
		$enabled = array_values( array_intersect( (array) $o['enabled_languages'], array_keys( self::messages() ) ) );
		return $code !== '' && in_array( $code, $enabled, true ) ? $code : self::default_language();
	}
	/** Exemple de JSON pour l'aide de l'écran : une langue activée autre que celle des champs (sinon l'anglais ou le français). */
	static function other_language_example( $key ) {
		$own     = self::admin_language();
		$o       = self::options();
		$enabled = array_values( array_intersect( (array) $o['enabled_languages'], array_keys( self::messages() ) ) );
		$other   = array_values( array_diff( $enabled, array( $own ) ) );
		$lang    = $other ? $other[0] : ( $own === 'en' ? 'fr' : 'en' );
		return '{"' . $lang . '":{"' . $key . '":"…"}}';
	}
	static function language_name( $code ) {
		$all = self::catalogs();
		return (string) ( $all[ $code ]['language_name'] ?? $code );
	}
	static function store_options() {
		$o    = function_exists( 'get_option' ) ? get_option( self::STORE, array() ) : array();
		$o    = is_array( $o ) ? $o : array();
		$text = function ( $v ) {
			return is_string( $v ) ? trim( $v ) : '';
		};
		return array(
			'name'   => $text( $o['name'] ?? '' ),/* 2.3.0 : ancien « name_ar » lu par legacy_overrides() */
			'logo'   => is_numeric( $o['logo'] ?? null ) ? max( 0, (int) $o['logo'] ) : 0,
			'credit' => empty( $o['credit'] ) ? 0 : 1,
		);
	}
	static function store_name( $lang = 'fr' ) {
		$o    = self::store_options();
		$own  = is_string( $lang ) ? ( self::language_overrides()[ $lang ]['store_name'] ?? '' ) : '';/* 2.3.0 : par langue (JSON) */
		$name = is_string( $own ) && trim( $own ) !== '' ? trim( $own ) : $o['name'];
		if ( $name !== '' ) {
			return $name;
		}
		$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_store_name', '', is_string( $lang ) ? $lang :
			'fr' ) : '';
		$f = is_string( $f ) ? trim( $f ) : '';
		if ( $f !== '' ) {
			return $f;
		}
		return function_exists( 'get_bloginfo' ) ? trim( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES,
			'UTF-8' ) ) : '';
	}
	static function logo_url() {
		$o = self::store_options();
		$u = $o['logo'] && function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( $o['logo'],
			'medium' ) : '';
		if ( ! is_string( $u ) || $u === '' ) {
			$u = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_default_logo', '' ) : '';
		}
		return is_string( $u ) && preg_match( '#^(https?:)?//#i', $u ) ? ( function_exists( 'esc_url_raw' ) ?
			esc_url_raw( $u ) : $u ) : '';
	}
	static function credit() {
		return self::store_options()['credit'] === 1;
	}
	static function brand( $langs = array( 'fr' ) ) {
		$names = array();
		foreach ( array_unique( array_merge( array( 'fr' ), (array) $langs ) ) as $l ) {
			if ( is_string( $l ) ) {
				$names[ $l ] = self::store_name( $l );
			}
		}
		return array(
			'names'  => $names,
			'logo'   => self::logo_url(),
			'credit' => self::credit(),
		);
	}
	static function sanitize_store( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$t   = function ( $v ) {
			return is_string( $v ) ? mb_substr( trim( sanitize_text_field( $v ) ), 0, 80 ) : '';
		};
		$out = array(
			'name'   => $t( $raw['name'] ?? '' ),/* 2.3.0 : plus de champ « name_ar » (autres langues : JSON des textes) */
			'logo'   => is_numeric( $raw['logo'] ?? null ) ? max( 0, (int) $raw['logo'] ) : 0,
			'credit' => empty( $raw['credit'] ) ? 0 : 1,
		);
		/* ancienne valeur arabe gardée telle quelle (lue seulement tant qu'elle n'est pas reprise) */
		$prev = function_exists( 'get_option' ) ? get_option( self::STORE, array() ) : array();
		if ( is_array( $prev ) && is_string( $prev['name_ar'] ?? null ) && $prev['name_ar'] !== '' ) {
			$out['name_ar'] = $prev['name_ar'];
		}
		return $out;
	}
	static function register_store() {
		register_setting( 'furnic_planner_group', self::STORE, array( 'sanitize_callback' => array( __CLASS__,
			'sanitize_store' ) ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- choix de l'écran où charger les fichiers (comparaison stricte, aucune écriture).
	static function store_assets( $hook = '' ) {
		if ( ( is_string( $_GET['page'] ?? null ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) !== 'furniconcierge-settings' || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'furnic-planner-store-admin', plugins_url( '../assets/planner-store-admin.js', __FILE__ ), array(),
			(string) @filemtime( __DIR__ . '/../assets/planner-store-admin.js' ), true );
		wp_localize_script(
			'furnic-planner-store-admin',
			'furnicPlannerStore',
			array(
				'title'  => __( 'Choose the logo', 'furniconcierge-room-planner' ),
				'button' => __( 'Use this logo', 'furniconcierge-room-planner' ),
	// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			)
		);
	}
	static function store_admin() {
		$s    = self::store_options();
		$n    = self::STORE;
		$site = function_exists( 'get_bloginfo' ) ? html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES,
			'UTF-8' ) : '';
		$logo = $s['logo'] && function_exists( 'wp_get_attachment_image_url' ) ?
			(string) wp_get_attachment_image_url( $s['logo'], 'medium' ) : '';
		echo '<h2>' . esc_html__( 'Store on the plan', 'furniconcierge-room-planner' ) . '</h2><p>' . esc_html__(
			'Shown in the simulator header, on the plan image and when the plan is shared. Empty name: name supplied by another extension, otherwise the site name.',
			'furniconcierge-room-planner' ) . '</p><table class="form-table" role="presentation">';
		/* un seul nom, dans la langue de l'administration (repli pour toutes les langues) ; autres langues : JSON des textes
		   (clé store_name) */
		echo '<tr><th><label for="furnic-planner-store-name">' . esc_html( sprintf(
			/* translators: %s: name of the language of the administration screen */
			__( 'Store name (%s)', 'furniconcierge-room-planner' ),
			self::language_name( self::admin_language() )
		) ) . '</label></th><td><input type="text" class="regular-text" id="furnic-planner-store-name" maxlength="80" name="' .
			esc_attr( $n ) . '[name]" value="' . esc_attr( $s['name'] ) . '" placeholder="' . esc_attr( $site ) .
			'"><p class="description">' . esc_html( sprintf(
			/* translators: %s: JSON example for another language */
			__( 'Other languages: key "store_name" in the translation customization below, for example %s. Empty: this name.',
			'furniconcierge-room-planner' ),
			self::other_language_example( 'store_name' )
		) ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Logo', 'furniconcierge-room-planner' ) .
			'</th><td><input type="hidden" id="furnic-planner-logo" name="' . esc_attr( $n ) . '[logo]" value="' .
			esc_attr( $s['logo'] ?: '' ) . '"><img id="furnic-planner-logo-preview" alt="" src="' . esc_url( $logo ) .
			'" style="display:' . ( $logo ? 'block' : 'none' ) .
			';max-width:160px;max-height:48px;margin-bottom:8px"><button type="button" class="button" id="furnic-planner-logo-pick">' .
			esc_html__( 'Choose in the media library', 'furniconcierge-room-planner' ) .
			'</button> <button type="button" class="button-link" id="furnic-planner-logo-clear"' . ( $s['logo'] ? '' :
			' hidden' ) . '>' . esc_html__( 'Remove the logo', 'furniconcierge-room-planner' ) .
			'</button><p class="description">' . esc_html__(
			'Optional. Without a logo, the store name is shown in the simulator header.', 'furniconcierge-room-planner' ) .
			'</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Credit', 'furniconcierge-room-planner' ) .
			'</th><td><label><input type="checkbox" name="' . esc_attr( $n ) . '[credit]" value="1" ' . checked( $s['credit'], 1,
			false ) . '> ' . esc_html__( 'Show “Made with FurniConcierge” in the simulator and on the plan image',
			'furniconcierge-room-planner' ) . '</label></td></tr></table>';
	}
	/**
	 * 2.0.0-rc3 (séparation, lot 3, décision A2) : actions du simulateur. Sans extension de vente (mode « free ») : «
	 * Vérifier mon plan », puis téléchargement PNG / SVG et « Demander un prix » vers l'adresse réglée (e-mail,
	 * lien WhatsApp ou page), avec un résumé du plan ; rien n'est envoyé par l'extension. Une extension de vente
	 * choisit le mode « premium » par le filtre « furnic_planner_actions » (parcours devis / visualisation de cette
	 * extension, inchangé). Le filtre ne décide que du mode ; adresse et textes restent ceux de la 2D.
	 */
	const PRICE = 'furnic_planner_price';
	static function price_options() {
		$o   = function_exists( 'get_option' ) ? get_option( self::PRICE, array() ) : array();
		$o   = is_array( $o ) ? $o : array();
		$out = array();
		foreach ( array( 'url', 'check', 'price' ) as $k ) {/* 2.3.0 : anciens textes arabes lus par legacy_overrides() */
			$out[ $k ] = is_string( $o[ $k ] ?? null ) ? trim( $o[ $k ] ) : '';
		}
		/* langue des deux textes ; réglage d'avant la 2.3.0 = champ « français » (montré dans toutes
		   les langues sauf l'arabe, qui avait son champ) : rattaché au français */
		$out['lang'] = is_string( $o['lang'] ?? null ) && preg_match( '/^[a-z]{2}(-[A-Z]{2})?$/D', $o['lang'] ) ? $o['lang'] : 'fr';
		return $out;
	}
	/** Adresse de « Demander un prix » : e-mail (avec ou sans « mailto: »), lien WhatsApp (wa.me, api.whatsapp.com :
	   message prérempli) ou page http(s). Sinon null. */
	static function price_target( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( $raw === '' || strlen( $raw ) > 500 || preg_match( '/[\s<>"]/', $raw ) ) {
			return null;
		}
		if ( stripos( $raw, 'mailto:' ) === 0 ) {
			$raw = rawurldecode( explode( '?', substr( $raw, 7 ), 2 )[0] );
		}
		if ( strpos( $raw, '@' ) !== false && ! preg_match( '#^https?://#i', $raw ) ) {
			return function_exists( 'is_email' ) && is_email( $raw ) ? array(
				'url'  => 'mailto:' . $raw,
				'kind' => 'mailto',
			) : null;
		}
		if ( ! preg_match( '#^https?://#i', $raw ) ) {
			return null;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.parse_url_parse_url -- repli hors WordPress (bancs d'essai) ; wp_parse_url() sinon.
		$u    = function_exists( 'esc_url_raw' ) ? esc_url_raw( $raw, array( 'http', 'https' ) ) : $raw;
		$host = is_string( $u ) && $u !== '' ? strtolower( (string) ( function_exists( 'wp_parse_url' ) ? wp_parse_url( $u,
			PHP_URL_HOST ) : parse_url( $u, PHP_URL_HOST ) ) ) :
			'';
		// phpcs:enable WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( $host === '' ) {
			return null;
		}
		return array(
			'url'  => $u,
			'kind' => in_array( $host, array( 'wa.me', 'api.whatsapp.com' ), true ) ? 'message' : 'page',
		);
	}
	static function actions() {
		$o = self::price_options();
		$a = array(
			'mode'   => 'free',
			'price'  => self::price_target( $o['url'] ),
			/* 2.3.0 : textes réglés pour leur langue seulement (celle du réglage ; les autres langues : catalogue et JSON) */
			'labels' => array(
				'check' => array( $o['lang'] => $o['check'] ),
				'price' => array( $o['lang'] => $o['price'] ),
			),
		);
		$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_actions', $a ) : $a;
		return is_array( $f ) && ( $f['mode'] ?? '' ) === 'premium' ? array( 'mode' => 'premium' ) : $a;
	}
	static function sanitize_price( $raw ) {
		$raw    = is_array( $raw ) ? $raw : array();
		$t      = function ( $v ) {
			return is_string( $v ) ? mb_substr( trim( sanitize_text_field( $v ) ), 0, 80 ) : '';
		};
		$url    = is_string( $raw['url'] ?? null ) ? trim( wp_unslash( $raw['url'] ) ) : '';
		$target = self::price_target( $url );
		if ( $url !== '' && ! $target && function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::PRICE, 'furnic-planner-price-url', esc_html__(
				'The price request address is not valid (email, WhatsApp link or http(s) page): it was not saved.',
				'furniconcierge-room-planner' ) . FurniC_Docs::what_to_do( 'room-planner/textes-et-boutique' ) );
		}
		$out  = array(
			'url'   => $target ? $target['url'] : '',
			'check' => $t( $raw['check'] ?? '' ),/* textes dans la langue de l'administration ; plus de champs « en arabe » */
			'price' => $t( $raw['price'] ?? '' ),
			'lang'  => self::admin_language(),
		);
		$prev = function_exists( 'get_option' ) ? get_option( self::PRICE, array() ) : array();
		/* langue des deux textes enregistrée avec eux. Textes inchangés : langue
		   précédente gardée (réglage d'avant la 2.3.0 : français) ; textes modifiés : langue affichée par l'écran (champ caché),
		   indépendante de l'ordre d'enregistrement des options. */
		$prevOpts = self::price_options();
		if ( $out['check'] === $prevOpts['check'] && $out['price'] === $prevOpts['price'] ) {
			$out['lang'] = $prevOpts['lang'];
		} elseif ( is_string( $raw['lang_shown'] ?? null ) && preg_match( '/^[a-z]{2}(-[A-Z]{2})?$/D', $raw['lang_shown'] ) ) {
			$out['lang'] = $raw['lang_shown'];
		} elseif ( is_string( $raw['lang'] ?? null ) && preg_match( '/^[a-z]{2}(-[A-Z]{2})?$/D', $raw['lang'] ) ) {
			$out['lang'] = $raw['lang'];/* second nettoyage de WordPress (données déjà nettoyées) */
		}
		foreach ( array( 'check_ar', 'price_ar' ) as $k ) {/* anciennes valeurs gardées telles quelles */
			if ( is_array( $prev ) && is_string( $prev[ $k ] ?? null ) && $prev[ $k ] !== '' ) {
				$out[ $k ] = $prev[ $k ];
			}
		}
		return $out;
	}
	static function register_price() {
		register_setting( 'furnic_planner_group', self::PRICE, array( 'sanitize_callback' => array( __CLASS__,
			'sanitize_price' ) ) );
	}
	/** Affiche la section « Demande de prix » des réglages : adresse (e-mail, WhatsApp ou page) et textes des deux boutons.
	   Signale une extension de vente qui remplace ces actions et des textes enregistrés pour une autre langue. */
	static function price_admin() {
		$s   = self::price_options();
		$n   = self::PRICE;
		$row = function ( $id, $label, $key, $dir = '' ) use ( $s, $n ) {
			echo '<tr><th><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) .
				'</label></th><td><input type="text" class="regular-text" id="' . esc_attr( $id ) . '" maxlength="80"' . ( $dir ?
				' dir="' . esc_attr( $dir ) . '"' : '' ) . ' name="' . esc_attr( $n ) . '[' . esc_attr( $key ) . ']" value="' .
				esc_attr( $s[ $key ] ) . '"></td></tr>';
		};
		echo '<h2>' . esc_html__( 'Price request', 'furniconcierge-room-planner' ) . '</h2><p>' . esc_html__(
			'Without a sales extension, the simulator offers “Check my plan”, then “Download the plan” and “Request a price” for the checked plan. The button opens this address with a summary of the plan; nothing is sent by the extension. Empty address: the button is hidden.',
			'furniconcierge-room-planner' ) . '</p>';
		if ( ( self::actions()['mode'] ?? '' ) === 'premium' ) {
			echo '<p><strong>' . esc_html__(
				'A sales extension currently replaces these actions (quote request with the attached plan).',
				'furniconcierge-room-planner' ) . '</strong></p>';
		}
		echo wp_kses_post( FurniC_Planner_Pro::hint( 'price' ) );/* 2.3.4 : mention de l'extension Pro, masquable */
		echo '<table class="form-table" role="presentation"><tr><th><label for="furnic-planner-price-url">' .
			esc_html__( 'Address', 'furniconcierge-room-planner' ) .
			'</label>' . wp_kses( FurniC_Docs::help_icon( 'room-planner/textes-et-boutique', '', __( 'Price request address', 'furniconcierge-room-planner' ) ), FurniC_Docs::allowed_html() ) . '</th><td><input type="text" class="regular-text" id="furnic-planner-price-url" maxlength="500" name="' .
			esc_attr( $n ) . '[url]" value="' . esc_attr( $s['url'] ) .
			'" placeholder="contact@example.com"><input type="hidden" name="' . esc_attr( $n ) . '[lang_shown]" value="' .
			esc_attr( self::admin_language() ) . '"><p class="description">' . esc_html__(/* langue des textes affichés */
			'Email address, WhatsApp link (https://wa.me/…) or page of the site (https://…). Email and WhatsApp: the summary is pre-filled. Page: the summary is copied so the customer can paste it.',
			'furniconcierge-room-planner' ) . '</p></td></tr>';
		$lang = self::language_name( self::admin_language() );
		if ( $s['lang'] !== self::admin_language() && ( $s['check'] !== '' || $s['price'] !== '' ) ) {
			/* textes enregistrés pour une autre langue (réglage antérieur ou autre langue d'administration) */
			echo '<p class="description">' . esc_html( sprintf(
				/* translators: %s: name of a language of the simulator */
				__( 'The texts below are used for: %s. They stay attached to that language while they are unchanged; changed texts are used for the language of this screen.', 'furniconcierge-room-planner' ),
				self::language_name( $s['lang'] )
			) ) . '</p>';
		}
		$row( 'furnic-planner-check-label', sprintf(
			/* translators: %s: name of the language of the administration screen */
			__( '“Check my plan” button text (%s)', 'furniconcierge-room-planner' ),
			$lang
		), 'check' );
		$row( 'furnic-planner-price-label', sprintf(
			/* translators: %s: name of the language of the administration screen */
			__( '“Request a price” button text (%s)', 'furniconcierge-room-planner' ),
			$lang
		), 'price' );
		echo '</table><p class="description">' . esc_html__(
			'Optional texts, in the language of this administration screen. Empty: standard text. Other languages: keys "check_plan" and "request_price" in the translation customization.',
			'furniconcierge-room-planner' ) . '</p>';
	}
	static function descriptor( $message ) {
		foreach ( self::messages()['fr'] ??
			array()/* catalogues en cache */ as $key => $template ) {
			$parts   = preg_split( '/(\{\w+\})/u', $template, -1, PREG_SPLIT_DELIM_CAPTURE );
			$pattern = '';
			$keys    = array();
			foreach ( $parts as $part ) {
				if ( preg_match( '/^\{(\w+)\}$/D', $part, $m ) ) {
					$keys[]           = $m[1];
					$pattern .= '(.*?)';
				} else {
					$pattern .= preg_quote( $part, '~' );
				}
			}
			if ( preg_match( '~^' . $pattern . '$~usD', $message, $matches ) ) {
				array_shift( $matches );
				return array(
					'key'    => $key,
					'values' => array_combine( $keys, $matches ) ?: array(),
				);
			}
		}
		return null;
	}
	/**
	 * 2.0.0-rc7 (D18, D14) : textes écrits par le serveur de la 2D (erreurs, résumé du plan) pris dans les catalogues
	 * du simulateur (languages/planner/*.json, sans les personnalisations de l'écran) par clé. Langue : celle de la
	 * demande (`$language`, posée par la validation d'un plan), sinon celle du site (réglage « Langue du site », pas
	 * la langue de la page en cours) ; langue sans catalogue : anglais ; hors WordPress : français. Le navigateur traduit
	 * toujours par la clé (`i18n`), plus par le texte français.
	 */
	static $language         = null;
	private static $messages = null;
	static function messages() {
		if ( self::$messages === null ) {
			self::$messages = array();
			foreach ( self::all_catalogs()/* 2.0.0-rc8 */ as $code => $c ) {
				self::$messages[ $code ] = $c['messages'];
			}
		}
		return self::$messages;
	}
	static function language_code( $locale ) {
		$all = self::messages();
		$l   = is_string( $locale ) ? trim( $locale ) : '';
		if ( $l === '' ) {
			return isset( $all['fr'] ) ? 'fr' : (string) key( $all );
		}
		$p    = explode( '_', str_replace( '-', '_', $l ) );
		$full = strtolower( $p[0] ) . ( isset( $p[1] ) ? '-' . strtoupper( $p[1] ) : '' );
		foreach ( array( $full, strtolower( $p[0] ), 'en', 'fr' ) as $code ) {
			if ( isset( $all[ $code ] ) ) {
				return $code;
			}
		}
		return (string) key( $all );
	}
	static function site_language() {
		$raw    = function_exists( 'get_option' ) ? get_option( 'WPLANG', null ) : null;
		$locale = is_string( $raw ) ? ( $raw === '' ? 'en_US' : $raw ) : ( function_exists( 'get_locale' ) ?
			(string) get_locale() : '' );
		$code   = self::language_code( $locale );
		$f      = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_site_language', $code ) : $code;
		return is_string( $f ) && isset( self::messages()[ $f ] ) ? $f : $code;
	}
	static function server_language() {
		return is_string( self::$language ) && isset( self::messages()[ self::$language ] ) ? self::$language :
			self::site_language();
	}
	/** Texte d'une clé dans une langue (défaut : langue du serveur), valeurs {nom} remplacées ; clé absente :
	   français, sinon la clé. */
	static function message( $key, $values = array(), $lang = null ) {
		$all  = self::messages();
		$lang = is_string( $lang ) && isset( $all[ $lang ] ) ? $lang : self::server_language();
		$key  = (string) $key;
		$t    = $all[ $lang ][ $key ] ?? $all['fr'][ $key ] ?? $key;
		$r    = array();
		foreach ( (array) $values as $k => $v ) {
			if ( is_scalar( $v ) || $v === null ) {
				$r[ '{' . $k . '}' ] = (string) $v;
			}
		}
		return strtr( $t, $r );
	}
	/** Clé et valeurs d'un message : clé du catalogue français, sinon texte français reconnu (règles d'usage, formes
	   sur mesure, import). */
	static function describe( $key, $values = array() ) {
		if ( is_string( $key ) && isset( self::messages()['fr'][ $key ] ) ) {
			$v = array();
			foreach ( (array) $values as $k => $x ) {
				if ( is_scalar( $x ) || $x === null ) {
					$v[ $k ] = (string) $x;
				}
			}
			return array(
				'key'    => $key,
				'values' => $v,
			);
		}
		return is_string( $key ) ? self::descriptor( $key ) : null;
	}
	/**
	 * 2.0.0-rc7 (D5) : catégories des exemples d'aménagement propres à la 2D (Salon classique / Canapé d'angle -
	 * séjour). Tant qu'elles n'ont pas été enregistrées dans les réglages de la 2D, valeurs fournies par une autre
	 * extension (filtre « furnic_planner_default_categories » ; le chat : ses catégories actuelles) ; elles sont
	 * reprises à l'enregistrement des réglages.
	 */
	static function categories() {
		$o = function_exists( 'get_option' ) ? get_option( self::OPT, array() ) : array();
		$o = is_array( $o ) ? $o : array();
		$d = array(
			'salon'  => array(),
			'sejour' => array(),
		);
		if ( ! array_key_exists( 'cat_salon', $o ) || ! array_key_exists( 'cat_sejour', $o ) ) {
			$f = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_default_categories', array(
				'salon'  => 0,
				'sejour' => 0,
			) ) : array();
			if ( is_array( $f ) ) {
				foreach ( $d as $k => $v ) {
					$d[ $k ] = self::category_ids( $f[ $k ] ?? array() );
				}
			}
		}
		foreach ( array(
			'salon'  => 'cat_salon',
			'sejour' => 'cat_sejour',
		) as $k => $n ) {
			if ( array_key_exists( $n, $o ) ) {
				$d[ $k ] = self::category_ids( $o[ $n ] );
			}
		}
		return $d;
	}
	/** 2.3.0 : plusieurs catégories par famille ; ancienne forme (un seul identifiant) encore lue. Identifiants > 0, uniques. */
	static function category_ids( $v ) {
		$out = array();
		foreach ( is_array( $v ) ? $v : array( $v ) as $id ) {
			$id = is_scalar( $id ) ? absint( $id ) : 0;
			if ( $id && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}
	static function valid_category( $id ) {
		$id = absint( $id );
		return $id && function_exists( 'term_exists' ) && term_exists( $id, 'product_cat' ) ? $id : 0;
	}
	/** 2.3.0 : toutes les catégories des deux familles (liste des produits de l'écran des pièces). */
	static function all_family_categories() {
		$c = self::categories();
		return array_values( array_unique( array_merge( $c['salon'], $c['sejour'] ) ) );
	}
	/** Retourne la ligne HTML d'un choix de catégories produit : cases à cocher en arbre, orphelines et choix absents gardés.
	   $name : clé du réglage ; $value : identifiant(s) choisi(s) ; $label : intitulé. Rien n'est affiché directement. */
	static function category_field( $name, $value, $label ) {
		$terms = function_exists( 'get_terms' ) ? get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		) : array();
		/* 2.3.0 : plusieurs catégories par famille (cases à cocher, sous-catégories en retrait) ; champ caché « _present » pour
		   distinguer « aucune case cochée » de « champ absent » */
		$chosen = self::category_ids( $value );
		$byPar  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			if ( is_object( $t ) && isset( $t->term_id ) ) {
				$byPar[ (int) ( $t->parent ?? 0 ) ][] = $t;
			}
		}
		$found = array();
		$items = '';
		$walk  = function ( $parent, $depth ) use ( &$walk, $byPar, $chosen, $name, &$found, &$items ) {
			foreach ( $byPar[ $parent ] ?? array() as $t ) {
				$id = (int) $t->term_id;
				if ( in_array( $id, $found, true ) ) {
					continue;
				}
				$found[] = $id;
				$items  .= '<label style="display:block;margin:2px 0 2px ' . ( 18 * min( $depth, 8 ) ) . 'px"><input type="checkbox" name="' .
					esc_attr( self::OPT ) . '[' . esc_attr( $name ) . '][]" value="' . absint( $id ) . '" ' .
					checked( in_array( $id, $chosen, true ), true, false ) . '> ' . esc_html( (string) ( $t->name ?? $id ) ) .
					'</label>';
				$walk( $id, $depth + 1 );/* toute profondeur (retrait limité) */
			}
		};
		$walk( 0, 0 );
		/* catégories dont le parent n'est pas dans la liste (orphelines) */
		foreach ( array_keys( $byPar ) as $parent ) {
			if ( $parent !== 0 && ! in_array( $parent, $found, true ) ) {
				$walk( $parent, 0 );
			}
		}
		/* catégorie choisie absente de la liste (liste filtrée par langue, erreur) : gardée telle
		   quelle */
		foreach ( array_diff( $chosen, $found ) as $id ) {
			$items .= '<label style="display:block"><input type="checkbox" name="' . esc_attr( self::OPT ) . '[' .
				esc_attr( $name ) . '][]" value="' . absint( $id ) . '" checked="checked"> #' . absint( $id ) . '</label>';
		}
		return '<tr><th>' . esc_html( $label ) . '</th><td><input type="hidden" name="' . esc_attr( self::OPT ) . '[' .
			esc_attr( $name ) . '_present]" value="1"><div id="furnic-planner-' . esc_attr( $name ) .
			'" style="max-height:220px;overflow:auto;border:1px solid #dcdcde;border-radius:4px;padding:6px 10px;background:#fff;max-width:420px">' .
			( $items !== '' ? $items : esc_html__( 'No product category.', 'furniconcierge-room-planner' ) ) .
			'</div><p class="description">' . esc_html__( 'Several categories possible; subcategories are included.',
			'furniconcierge-room-planner' ) . '</p></td></tr>';
	}
	static function sanitize( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$all = self::all_catalogs();
		/* 2.0.0-rc8 : clés fournies par une extension personnalisables */$enabled = array_values( array_intersect(
			(array) ( $raw['enabled_languages'] ?? array( 'fr' ) ), array_keys( $all ) ) );
		if ( ! $enabled ) {
			$enabled = array( 'fr' );
		}
		$out = array(
			'enabled_languages' => $enabled,
			'default_language'  => in_array( $raw['default_language'] ?? 'fr', $enabled, true ) ? ( $raw['default_language'] ??
				'fr' ) : $enabled[0],/* 2.3.0 : langue absente des données → « fr » (avant : clé indéfinie) */
			'templates'         => array(),
			'overrides'         => array(),
		);
		foreach ( array( 'salon', 'sejour' ) as $kind ) {
			$r = (array) ( $raw['templates'][ $kind ] ?? array() );
			$q = array();
			foreach ( array_slice( (array) ( $r['quantities'] ?? array() ), 0, 40, true ) as $ref => $qty ) {
				if ( is_scalar( $qty ) ) {
					$q[ mb_substr( sanitize_text_field( (string) $ref ), 0, 100 ) ] = min( 20, absint( $qty ) );
				}
			}
			$out['templates'][ $kind ] = array(
				'enabled'    => empty( $r['enabled'] ) ? 0 : 1,
				'source'     => absint( $r['source'] ?? 0 ),
				'quantities' => $q,
			);
		}
		/* JSON invalide → textes actuels gardés (anciens champs arabes compris) et message ;
		   second nettoyage de WordPress à la création de l'option (données déjà nettoyées : « overrides » sans « overrides_json ») →
		   textes repris au lieu d'être perdus. Tout enregistrement par le formulaire marque la reprise des anciens champs. */
		$json = $raw['overrides_json'] ?? null;
		if ( $json === null && is_array( $raw['overrides'] ?? null ) ) {
			$over = $raw['overrides'];
		} else {
			/* 2.3.15 : décodage borné (taille, profondeur, erreur JSON) ; chaque texte est nettoyé plus bas (clés connues) */
			$over = trim( (string) ( $json ?? '' ) ) === '' ? array() : FurniC_Planner_Input::decode( (string) $json );
			if ( ! is_array( $over ) ) {
				$over = self::language_overrides();
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( self::OPT, 'furnic-planner-overrides-json', esc_html__(
						'The translation customization is not valid JSON: the previous texts were kept.',
						'furniconcierge-room-planner' ) . FurniC_Docs::what_to_do( 'room-planner/langues-et-traductions' ) );
				}
			}
		}
		$out['legacy_done'] = $json !== null || ! empty( $raw['legacy_done'] ) ? 1 : (int) ! empty( self::options()['legacy_done'] );
		if ( is_array( $over ) ) {
			foreach ( $over as $lang => $rows ) {
				if ( ! isset( $all[ $lang ] ) || ! is_array( $rows ) ) {
					continue;
				}
				foreach ( $rows as $key => $value ) {
					/* 2.3.0 : nom de la boutique dans cette langue (texte court, sans paramètre) */
					if ( $key === 'store_name' ) {
						$value = is_string( $value ) ? mb_substr( trim( sanitize_text_field( $value ) ), 0, 80 ) : '';
						if ( $value !== '' ) {
							$out['overrides'][ $lang ]['store_name'] = $value;
						}
						continue;
					}
					if ( ! isset( $all['fr']['messages'][ $key ] ) || ! is_string( $value ) || mb_strlen( $value ) > 1500 ) {
						continue;
					}
					$value = sanitize_textarea_field( $value );
					preg_match_all( '/\{\w+\}/u', $all['fr']['messages'][ $key ], $a );
					preg_match_all( '/\{\w+\}/u', $value, $b );
					sort( $a[0] );
					sort( $b[0] );
					if ( $a[0] === $b[0] && $value !== '' ) {
						$out['overrides'][ $lang ][ $key ] = $value;
					}
				}
			}
		}
		$out['door_clearance_min']  = isset( $raw['door_clearance_min'] ) && is_numeric( $raw['door_clearance_min'] ) &&
			is_finite( (float) $raw['door_clearance_min'] ) ? max( 1, min( 300,
			(int) round( (float) $raw['door_clearance_min'] ) ) ) : self::door_min();
		$out['delete_on_uninstall'] = array_key_exists( 'delete_on_uninstall', $raw ) ?
			( ! empty( $raw['delete_on_uninstall'] ) ? 1 : 0 ) :
			(int) ! empty( self::options()['delete_on_uninstall'] );/* 2.0.0-rc5 (D15) : champ caché 0
   avant la case, nettoyage stable (WordPress nettoie deux fois à la création de l'option) */
		$out['planner_enabled']     = array_key_exists( 'planner_enabled', $raw ) ? ( ! empty( $raw['planner_enabled'] ) ? 1 :
			0 ) :
			(int) ! empty( self::options()['planner_enabled'] );/* 2.0.0-rc7 (D1) : champ caché 0 avant la case, comme
   delete_on_uninstall */
		$cats                       = self::categories();
		foreach ( array(
			'cat_salon'  => 'salon',
			'cat_sejour' => 'sejour',
		) as $n => $k ) {
			/* 2.0.0-rc7 (D5) : catégories reprises au premier enregistrement ; 2.3.0 : liste (cases à cocher ; aucune case
			   cochée = aucune catégorie ; champ absent = catégories actuelles) */
			if ( array_key_exists( $n, $raw ) || ! empty( $raw[ $n . '_present' ] ) ) {
				$out[ $n ] = array_values( array_filter( array_map( array( __CLASS__, 'valid_category' ),
					self::category_ids( $raw[ $n ] ?? array() ) ) ) );
			} else {
				$out[ $n ] = $cats[ $k ];
			}
		}
		$out['salon_defaults_enabled'] = isset( $raw['salon_defaults_present'] ) ?
			( ! empty( $raw['salon_defaults_enabled'] ) ? 1 : 0 ) : self::options()['salon_defaults_enabled'];
		$out['salon_defaults']            = array();
		foreach ( self::defaults() as $ref => $row ) {
			$r = (array) ( $raw['salon_defaults'][ $ref ] ?? array() );
			foreach ( array( 'w', 'd', 'h', 'qty', 'max', 'w_min', 'w_max' ) as $k ) {
				if ( is_scalar( $r[ $k ] ?? null ) && is_numeric( $r[ $k ] ) && is_finite( (float) $r[ $k ] ) &&
					(float) $r[ $k ] >= ( $k === 'qty' ? 0 : 1 ) && (float) $r[ $k ] <= ( in_array( $k, array( 'qty', 'max' ), true ) ?
					20 : 500 ) ) {
					$row[ $k ] = in_array( $k, array( 'qty', 'max' ), true ) ? absint( $r[ $k ] ) : (float) $r[ $k ];
				}
			}
			if ( $row['seats'] !== 4 ) {
				$row['w_min'] = $row['w_max'] = $row['w'];
			} elseif ( $row['w_min'] > $row['w'] || $row['w_max'] < $row['w'] ) {
				$row['w_min'] = $row['w'];
				$row['w_max'] = max( $row['w'], 500 );
			}
			$row['max']                   = max( $row['max'], $row['qty'] );
			unset( $row['label'] );/* 2.3.4 : nom non enregistré, traduit à l'affichage */
			$out['salon_defaults'][ $ref ] = $row;
		}
		return $out;
	}
	/** Famille d'un produit (salon / sejour). $opts null : catégories de la 2D (D5) ; tableau de réglages du chat : ses
	   catégories (cat_droit / cat_angle), pour le chat. */
	static function group( $p, $opts = null ) {
		$matches = array();
		$cats    = $opts === null ? self::categories() : array(
			'salon'  => $opts['cat_droit'] ?? 0,
			'sejour' => $opts['cat_angle'] ?? 0,
		);
		foreach ( $cats as $kind => $list ) {
			$ids = array();
			foreach ( self::category_ids( $list ) as $id ) {/* 2.3.0 : plusieurs catégories par famille */
				$children = get_term_children( $id, 'product_cat' );
				$ids      = array_merge( $ids, array( $id ), is_array( $children ) ? $children : array() );
			}
			foreach ( $ids as $cat ) {
				if ( has_term( (int) $cat, 'product_cat', $p->get_id() ) ) {
					$matches[] = $kind;
					break;
				}
			}
		}
		return count( $matches ) === 1 ? $matches[0] : '';
	}
	static function source( $class, $id ) {
		if ( ! $id ) {
			return null;
		}
		$req = new WP_REST_Request( 'GET' );
		$req->set_param( 'product_id', (int) $id );
		$res = $class::planner_native_data( $req );
		return is_wp_error( $res ) ? null : $res->get_data();
	}
	/** Exemple tiré du produit de référence réglé pour la famille du produit $p (salon / sejour), hors $p lui-même.
	   Garde les pièces prêtes d'au plus 500 cm ; quantité réglée, sinon 1 par assise 1/2/3 places (salon) ou celle de la pièce.
	   Références préfixées « example- » ; null si rien d'utilisable ou total standard nul ou > 100. */
	static function referenced_template( $class, $p, $opts = null ) {
		$kind = self::group( $p, $opts );
		$r    = self::options()['templates'][ $kind ] ?? array();
		if ( ! $kind || empty( $r['enabled'] ) || empty( $r['source'] ) || (int) $r['source'] === $p->get_id() ) {
			return null;
		}
		$source = self::source( $class, (int) $r['source'] );
		if ( ! $source ) {
			return null;
		}
		$modules = $class::planner_catalog( $source );
		$out      = array();
		$standard = 0;
		$explicit = (array) ( $r['quantities'] ?? array() );
		foreach ( $modules as $m ) {
			if ( ! $m['ready'] || $m['w'] > 500 || $m['d'] > 500 ) {
				continue;
			}
			$qty = array_key_exists( $m['ref'], $explicit ) ? min( (int) $m['max'], absint( $explicit[ $m['ref'] ] ) ) : (
				( $kind === 'salon' && isset( $m['seats'] ) ) ? ( in_array( $m['seats'], array( 1, 2, 3 ), true ) ? 1 : 0 ) :
				$m['qty'] );
			if ( ( $m['available'] ?? true ) === false && ! $qty ) {
				continue;
			}
			$m['qty'] = $qty;
			if ( $kind === 'salon' && ( $m['type'] ?? '' ) === 'seat' && ( $m['seats'] ?? 0 ) > 0 ) {
				$m['plan_order'] = $m['seats'] === 3 ? 1 : ( $m['seats'] === 2 ? 2 : ( $m['seats'] === 1 ? 3 : 4 + $m['seats'] ) );
			}
			$m['ref'] = 'example-' . (int) $r['source'] . '-' . $m['ref'];
			$out[]     = $m;
			$standard += $qty;
		}
		if ( ! $out || ! $standard || $standard > 100 ) {
			return null;
		}
		$signature = hash( 'sha256', json_encode( array( $kind, (int) $r['source'], $out ), JSON_UNESCAPED_UNICODE ) );
		return array(
			'modules' => $out,
			'example' => array(
				'kind'           => 'example',
				'source_product' => (int) $r['source'],
				'source_name'    => $source['name'],
				'signature'      => $signature,
				'category'       => $kind,
			),
		);
	}
	/** Bibliothèque Salon par défaut (3 places, 2 places, fauteuil, 4 places) : mesures en cm, quantités standard et maximales.
	   Seul le 4 places a une longueur variable ; les réglages enregistrés s'y ajoutent dans default_rows(). Noms traduits dans la
	   langue du site (2.3.4). */
	static function defaults() {
		return array(
			'three' => array(
				'label' => __( '3-seat sofa', 'furniconcierge-room-planner' ),
				'seats' => 3,
				'w'     => 235,
				'd'     => 95,
				'h'     => 85,
				'qty'   => 2,
				'max'   => 5,
				'w_min' => 235,
				'w_max' => 235,
			),
			'two'   => array(
				'label' => __( '2-seat sofa', 'furniconcierge-room-planner' ),
				'seats' => 2,
				'w'     => 200,
				'd'     => 95,
				'h'     => 85,
				'qty'   => 0,
				'max'   => 5,
				'w_min' => 200,
				'w_max' => 200,
			),
			'one'   => array(
				'label' => __( 'Armchair', 'furniconcierge-room-planner' ),
				'seats' => 1,
				'w'     => 80,
				'd'     => 65,
				'h'     => 75,
				'qty'   => 1,
				'max'   => 6,
				'w_min' => 80,
				'w_max' => 80,
			),
			'four'  => array(
				'label' => __( '4-seat sofa', 'furniconcierge-room-planner' ),
				'seats' => 4,
				'w'     => 250,
				'd'     => 95,
				'h'     => 85,
				'qty'   => 0,
				'max'   => 5,
				'w_min' => 250,
				'w_max' => 500,
			),
		);
	}
	/** Noms d'origine des exemples Salon (versions avant 2.3.4), utilisés seulement pour l'empreinte de l'exemple. */
	const SALON_SOURCE_NAMES = array(
		'three' => 'Canapé 3 places',
		'two'   => 'Canapé 2 places',
		'one'   => 'Fauteuil',
		'four'  => 'Canapé 4 places',
	);
	static function default_rows() {
		$out = self::defaults();
		foreach ( self::options()['salon_defaults'] ?? array() as $ref => $r ) {
			if ( isset( $out[ $ref ] ) && is_array( $r ) ) {
				unset( $r['label'] );/* 2.3.4 : le nom vient toujours de la traduction, jamais d'un ancien réglage enregistré */
				$out[ $ref ] = array_merge( $out[ $ref ], $r );
			}
		}
		return $out;
	}
	/** Composition de repli d'un produit : d'abord l'exemple du produit de référence, sinon la bibliothèque Salon par défaut
	   (famille salon et réglage actif). Retourne array( modules, example ) ou null ; ne donne ni prix ni dimensions réelles. */
	static function template( $class, $p, $opts = null ) {
		$reference = self::referenced_template( $class, $p, $opts );
		if ( $reference ) {
			return $reference;
		}
		if ( self::group( $p, $opts ) !== 'salon' || empty( self::options()['salon_defaults_enabled'] ) ) {
			return null;
		}
		$out = array();
		foreach ( self::default_rows() as $ref => $m ) {
			$out[] = array_merge(
				$m,
				array(
					'ref'                => 'default-salon-' . $ref,
					'type'               => 'seat',
					'shape'              => 'rect',
					'ports'              => '',
					'join'               => 0,
					'cut_x'              => 0,
					'cut_y'              => 0,
					'rotation'           => 0,
					'plan_order'         => count( $out ) + 1,
					'ready'              => true,
					'standalone'         => true,
					'available'          => true,
					'replacement_family' => 'assises',
					'width_edit'         => $m['seats'] === 4,
					'depth_edit'         => false,
					'd_min'              => $m['d'],
					'd_max'              => $m['d'],
				)
			);
		}
		/* 2.3.4 : empreinte calculée avec les noms d'origine (avant traduction), donc la même dans toutes les langues et identique aux
		   versions précédentes : un plan ou un brouillon enregistré reste reconnu après la mise à jour ou un changement de langue. */
		$stable = $out;
		foreach ( $stable as $i => $m ) {
			$stable[ $i ]['label'] = self::SALON_SOURCE_NAMES[ substr( $m['ref'], 14 ) ] ?? $m['label'];
		}
		return array(
			'modules' => $out,
			'example' => array(
				'kind'           => 'example',
				'source_product' => 0,
				'source_name'    => 'Bibliothèque Salon — dimensions de référence',/* identifiant interne, jamais affiché ; gardé tel quel pour les plans enregistrés */
				'signature'      => hash( 'sha256', json_encode( $stable, JSON_UNESCAPED_UNICODE ) ),
				'category'       => 'salon',
			),
		);
	}
	// rc51 : texte source anglais (administration) ; français dans languages/furniconcierge-room-planner-fr_FR.l10n.php. Les noms de pièces restent des données.
	static function defaults_admin() {
		$o = self::options();
		echo wp_kses( '<h2>' . esc_html__( 'Default Living room library — reference 3 + 3 + 1',
			'furniconcierge-room-planner' ) . '</h2><input type="hidden" name="' . self::OPT .
			'[salon_defaults_present]" value="1"><label><input type="checkbox" name="' . self::OPT .
			'[salon_defaults_enabled]" value="1" ' . checked( ! empty( $o['salon_defaults_enabled'] ), true, false ) . '> ' .
			esc_html__( 'Enable if no usable own data or specific reference exists', 'furniconcierge-room-planner' ) .
			'</label><p>' . esc_html__(
			'Default measurements. They remain indicative for products that are not configured. The product’s own data takes priority. Quantity 0: variant available, not in the standard.',
			'furniconcierge-room-planner' ) . '</p><table class="widefat striped"><tr><th>' . esc_html__( 'Variant',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Length', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'Depth', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Height',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Standard qty', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Max qty', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Min length',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Max length', 'furniconcierge-room-planner' ) .
			'</th></tr>', FurniC_Planner_Admin_UI::allowed_html() );
		foreach ( self::default_rows() as $ref => $r ) {
			echo '<tr><td>' . esc_html( $r['label'] ) . '</td>';
			foreach ( array( 'w', 'd', 'h', 'qty', 'max', 'w_min', 'w_max' ) as $k ) {
				$fixed = in_array( $k, array( 'w_min', 'w_max' ), true ) && $r['seats'] !== 4;
				echo wp_kses( '<td><input style="width:80px" type="number" step="0.01" min="' . ( $k === 'qty' ? 0 : 1 ) .
						'" max="' . ( in_array( $k, array( 'qty', 'max' ), true ) ? 20 : 500 ) . '" name="' . self::OPT .
						'[salon_defaults][' . $ref . '][' . $k . ']" value="' . esc_attr( $r[ $k ] ) . '" ' . ( $fixed ? 'readonly' :
						'' ) . '></td>', FurniC_Planner_Admin_UI::allowed_html() );
			}
			echo '</tr>';
		}
		echo '</table>';
	}
	/** Affiche la page de réglages de la 2D (formulaire options.php) ; réservée à « manage_woocommerce ».
	   Sections : activation, boutique, demande de prix, langues, règles, catégories, exemples de repli, désinstallation.
	   $class : classe qui fournit les pièces du produit de référence (planner_native_data, planner_catalog). */
	static function admin( $class ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$o  = self::options();
		$all = self::catalogs();
		echo '<div class="wrap"><h1>' . esc_html__( '2D simulation — languages and fallback compositions',
			'furniconcierge-room-planner' ) . '</h1><form action="options.php" method="post">';
		settings_fields( 'furnic_planner_group' );
		/* 2.0.0-rc7 (D1) : simulateur actif */echo wp_kses( '<h2>' . esc_html__( 'Simulator',
			'furniconcierge-room-planner' ) . '</h2><p><input type="hidden" name="' . self::OPT .
			'[planner_enabled]" value="0"><label><input type="checkbox" name="' . self::OPT . '[planner_enabled]" value="1" ' .
			checked( ! empty( $o['planner_enabled'] ), true, false ) . '> ' . esc_html__( 'Simulator active',
			'furniconcierge-room-planner' ) . '</label></p><p>' . esc_html__(
			'Unchecked: the simulator button is hidden everywhere and the simulator addresses refuse requests. Pieces and settings are kept.',
			'furniconcierge-room-planner' ) . '</p>', FurniC_Planner_Admin_UI::allowed_html() );
		self::store_admin();
		self::price_admin();
		echo wp_kses( '<h2>' . esc_html__( 'Simulator languages', 'furniconcierge-room-planner' ) . ' <span class="furnic-docs-guide">' . FurniC_Docs::link( 'room-planner/langues-et-traductions' ) . '</span></h2><p>' . esc_html__(
			'JSON catalogs in languages/planner. Add a catalog to offer a new language. French remains the fallback translation.',
			'furniconcierge-room-planner' ) . '</p><p>' . esc_html__( 'Default language', 'furniconcierge-room-planner' ) .
			' <select name="' . self::OPT . '[default_language]">', FurniC_Planner_Admin_UI::allowed_html() );
		foreach ( $all as $code => $v ) {
			echo '<option value="' . esc_attr( $code ) . '" ' . selected( $o['default_language'], $code, false ) . '>' .
				esc_html( $v['language_name'] ) . '</option>';
		}
		echo '</select></p>';
		foreach ( $all as $code => $v ) {
			echo wp_kses( '<label style="margin-right:20px"><input type="checkbox" name="' . self::OPT .
				'[enabled_languages][]" value="' . esc_attr( $code ) . '" ' . checked( in_array( $code,
				(array) $o['enabled_languages'], true ), true, false ) . '>' . esc_html( $v['language_name'] ) . '</label>',
				FurniC_Planner_Admin_UI::allowed_html() );
		}
		echo wp_kses( '<h3>' . esc_html__( 'Translation customization (optional)', 'furniconcierge-room-planner' ) . FurniC_Docs::help_icon( 'room-planner/langues-et-traductions', '', __( 'Translation customization', 'furniconcierge-room-planner' ) ) .
			'</h3><p>' . esc_html__(
			'JSON per language and key. Keep the parameters in braces. Example: {"ar":{"close":"إغلاق","store_name":"…","check_plan":"…","request_price":"…"}}. Invalid values are ignored.',
			'furniconcierge-room-planner' ) . '</p><textarea name="' . self::OPT .
			'[overrides_json]" rows="8" class="large-text code">' . esc_textarea( json_encode( self::language_overrides(),/* 2.3.0 : anciens champs arabes inclus */
			JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ) . '</textarea>', FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( '<h2>' . esc_html__( 'Simulator rules', 'furniconcierge-room-planner' ) . '</h2><p><label>' .
			esc_html__( 'Minimum door clearance (cm)', 'furniconcierge-room-planner' ) .
			' <input type="number" min="1" max="300" step="1" name="' . self::OPT . '[door_clearance_min]" value="' .
			esc_attr( self::door_min() ) . '"></label></p><p>' . esc_html__(
			'A door may keep less clearance than its width, for example a double door that opens only one leaf. A door narrower than this minimum needs a clearance at least equal to its width.',
			'furniconcierge-room-planner' ) . '</p>', FurniC_Planner_Admin_UI::allowed_html() );
		echo '<h2>' . esc_html__( 'Fallback 2D compositions', 'furniconcierge-room-planner' ) . '</h2><p>' . esc_html__(
			'Used only without modules, dimensioned composition or verified overall diagram of the product itself. The examples give the viewed product neither real dimensions nor a price.',
			'furniconcierge-room-planner' ) . '</p>';
		/* 2.0.0-rc7 (D5) : catégories propres à la 2D */$c = self::categories();
		echo wp_kses( '<p>' . esc_html__(
			'Categories of the products that receive each example (subcategories included). Until they are saved here, the categories set by another extension are used.',
			'furniconcierge-room-planner' ) . FurniC_Docs::help_icon( 'room-planner/commencer', 'etape-1', __( 'Example categories', 'furniconcierge-room-planner' ) ) . '</p><table class="form-table" role="presentation">' . self::category_field(
			'cat_salon', $c['salon'], __( 'Classic living room categories', 'furniconcierge-room-planner' ) ) .
			self::category_field( 'cat_sejour', $c['sejour'], __( 'Corner sofa / Living room categories',
			'furniconcierge-room-planner' ) ) . '</table>', FurniC_Planner_Admin_UI::allowed_html() );
		foreach ( array(
			'salon'  => __( 'Classic living room — example 3 + 2 + 1', 'furniconcierge-room-planner' ),
			'sejour' => __( 'Corner sofa / Living room — reference example', 'furniconcierge-room-planner' ),
		) as $kind => $label ) {
			$r      = $o['templates'][ $kind ] ?? array();
			$source = self::source( $class, absint( $r['source'] ?? 0 ) );
			echo wp_kses( '<h3>' . esc_html( $label ) . '</h3><label><input type="checkbox" name="' . self::OPT .
				'[templates][' . $kind . '][enabled]" value="1" ' . checked( ! empty( $r['enabled'] ), true, false ) . '> ' .
				esc_html__( 'Enable', 'furniconcierge-room-planner' ) . '</label><p>' . esc_html__( 'Reference product ID',
				'furniconcierge-room-planner' ) . ' <input type="number" min="1" name="' . self::OPT . '[templates][' . $kind .
				'][source]" value="' . esc_attr( absint( $r['source'] ?? 0 ) ? absint( $r['source'] ) : '' ) . '"></p><p>' . esc_html__(
				'Save the ID to show its pieces. Measurements and limits come from the product sheet; the 2-seat variants must exist to create a real 3 + 2 + 1 example.',
				'furniconcierge-room-planner' ) . FurniC_Docs::help_icon( 'room-planner/menu-et-prerequis', '', __( 'Fallback compositions', 'furniconcierge-room-planner' ) ) . '</p>', FurniC_Planner_Admin_UI::allowed_html() );
			if ( $source ) {
				echo '<p><strong>' . esc_html( $source['name'] ) . '</strong></p><table class="widefat striped"><thead><tr><th>' .
					esc_html__( 'Piece', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Dimensions (cm)',
					'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Initial quantity (0 = option)',
					'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
				foreach ( $class::planner_catalog( $source ) as $m ) {
					$q = $r['quantities'][ $m['ref'] ] ?? ( ( $kind === 'salon' && isset( $m['seats'] ) ) ? ( in_array( $m['seats'],
						array( 1, 2, 3 ), true ) ? 1 : 0 ) : $m['qty'] );
					echo wp_kses( '<tr><td>' . esc_html( $m['label'] ) . ( ! $m['ready'] ? ' — ' . esc_html__( 'rules to check',
						'furniconcierge-room-planner' ) : '' ) . '</td><td>' . esc_html( $m['w'] . ' × ' . $m['d'] ) .
						'</td><td><input type="number" min="0" max="' . absint( $m['max'] ) . '" name="' . self::OPT . '[templates][' .
						$kind . '][quantities][' . esc_attr( $m['ref'] ) . ']" value="' . min( absint( $q ), absint( $m['max'] ) ) . '"></td></tr>',/* 2.3.11 : jamais au-dessus du maximum (sinon le navigateur bloque le formulaire) */
						FurniC_Planner_Admin_UI::allowed_html() );
				}
				echo '</tbody></table>';
			}
		}
		/* 2.0.0-rc5 (D15) : désinstallation propre à la 2D */
		echo wp_kses( '<h2>' . esc_html__( 'Uninstall', 'furniconcierge-room-planner' ) .
			'</h2><p><input type="hidden" name="' . self::OPT .
			'[delete_on_uninstall]" value="0"><label><input type="checkbox" name="' . self::OPT .
			'[delete_on_uninstall]" value="1" ' . checked( ! empty( $o['delete_on_uninstall'] ), true, false ) . '> ' .
			esc_html__( 'Delete the 2D simulator data when the plugin is deleted', 'furniconcierge-room-planner' ) .
			'</label>' . FurniC_Docs::help_icon( 'room-planner/menu-et-prerequis', '', __( 'Delete data on uninstall', 'furniconcierge-room-planner' ) ) . '</p><p>' . esc_html__(
			'Pieces of the products, standard pieces, templates, starting plans and simulator settings. Product sheet data from other extensions is never deleted.',
			'furniconcierge-room-planner' ) . '</p>', FurniC_Planner_Admin_UI::allowed_html() );
		self::defaults_admin();
		submit_button( __( 'Save the 2D settings', 'furniconcierge-room-planner' ) );
		echo '</form></div>';
	}
}
/* 2.0.0-rc2 (A3) : réglages de la boutique de la 2D, enregistrés avec les autres réglages du simulateur ; sélecteur
   de la médiathèque. */
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_init', array( 'FurniC_Planner_Config', 'register_store' ) );
	add_action( 'admin_enqueue_scripts', array( 'FurniC_Planner_Config', 'store_assets' ) );
	add_action( 'admin_init', array( 'FurniC_Planner_Config', 'register_price' ) );/* 2.0.0-rc3 (A2) */
}
