<?php
/**
 * 2.3.13 : liens vers la documentation en ligne (aucun contenu distant chargé : seulement des liens que le marchand clique).
 * Langue de l'utilisateur (get_user_locale) : fr_* → racine, ar* → /ar/, toute autre langue → /en/.
 * Utilisable par une extension : furnic_docs_url( $slug, $anchor ).
 *
 * @package FurniConcierge_Room_Planner
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'FURNIC_DOCS_BASE_URL' ) ) {
	define( 'FURNIC_DOCS_BASE_URL', 'https://docs.furniconcierge.com' );
}

/** Adresses et liens de la documentation. */
final class FurniC_Docs {
	const DOMAIN = 'furniconcierge-room-planner';

	/** Adresse de base (filtre furnic_docs_base_url) : http(s), hôte, chemin facultatif ; sinon (dont « ? » ou « # ») valeur par défaut. */
	static function base() {
		$base = (string) apply_filters( 'furnic_docs_base_url', FURNIC_DOCS_BASE_URL );
		$scheme = wp_parse_url( $base, PHP_URL_SCHEME );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ! wp_parse_url( $base, PHP_URL_HOST ) || strpbrk( $base, '?#' ) !== false ) {
			$base = FURNIC_DOCS_BASE_URL;
		}
		return untrailingslashit( $base );
	}

	/** Préfixe de langue : '' (français), '/ar', '/en'. */
	static function prefix( $locale ) {
		$l = strtok( strtolower( (string) $locale ), '_-' );
		if ( $l === 'fr' ) {
			return '';
		}
		return in_array( $l, array( 'ar', 'ary' ), true ) ? '/ar' : '/en';
	}

	/** Slug : minuscules, chiffres, « - » et « / » seulement ; segments vides retirés. */
	static function clean_slug( $slug ) {
		$s = preg_replace( '~[^a-z0-9/\-]~', '', strtolower( (string) $slug ) );
		return implode( '/', array_filter( explode( '/', (string) $s ), 'strlen' ) );
	}

	/** Ancre : minuscules, chiffres et « - » seulement. */
	static function clean_anchor( $anchor ) {
		return (string) preg_replace( '~[^a-z0-9\-]~', '', strtolower( (string) $anchor ) );
	}

	/**
	 * Adresse d'une page de la documentation dans la langue de l'utilisateur (slug vide : accueil de la langue).
	 *
	 * @param string      $slug   Chemin de la page (ex. « room-planner/csv »).
	 * @param string      $anchor Ancre facultative (ex. « problemes-frequents »).
	 * @param string|null $locale Langue (par défaut : get_user_locale()).
	 * @return string
	 */
	static function url( $slug, $anchor = '', $locale = null ) {
		$locale = $locale === null ? ( function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale() ) : (string) $locale;
		$slug   = self::clean_slug( $slug );
		$anchor = self::clean_anchor( $anchor );
		$url    = self::base() . self::prefix( $locale ) . '/' . ( $slug !== '' ? $slug . '/' : '' ) . ( $anchor !== '' ? '#' . $anchor : '' );
		return (string) apply_filters( 'furnic_docs_url', $url, $slug, $locale );
	}

	/** Attributs communs d'un lien externe. */
	private static function attrs( $slug, $anchor ) {
		return ' href="' . esc_url( self::url( $slug, $anchor ) ) . '" target="_blank" rel="noopener noreferrer"';
	}

	/** Texte accessible « s'ouvre dans un nouvel onglet ». */
	static function new_tab() {
		return __( '(opens in a new tab)', 'furniconcierge-room-planner' );
	}

	/**
	 * Lien « Guide » (HTML échappé) avec l'icône de lien externe.
	 *
	 * @param string      $slug   Page.
	 * @param string|null $label  Libellé (par défaut « Guide »).
	 * @param string      $anchor Ancre.
	 * @return string
	 */
	static function link( $slug, $label = null, $anchor = '' ) {
		$label = $label === null ? __( 'Guide', 'furniconcierge-room-planner' ) : (string) $label;
		return '<a class="furnic-docs-link"' . self::attrs( $slug, $anchor ) . '>' . esc_html( $label ) .
			'<span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> ' .
			esc_html( self::new_tab() ) . '</span></a>';
	}

	/**
	 * Petit « ? » vers la documentation, à côté d'un réglage délicat.
	 *
	 * @param string $slug          Page.
	 * @param string $anchor        Ancre.
	 * @param string $context_label Nom du réglage (texte accessible « Aide : … »).
	 * @return string
	 */
	static function help_icon( $slug, $anchor = '', $context_label = '' ) {
		/* translators: %s: name of the setting */
		$label = $context_label !== '' ? sprintf( __( 'Help: %s', 'furniconcierge-room-planner' ), $context_label ) :
			__( 'Help', 'furniconcierge-room-planner' );
		return '<a class="furnic-docs-help"' . self::attrs( $slug, $anchor ) . ' aria-label="' . esc_attr( $label . ' ' .
			self::new_tab() ) . '"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span></a>';
	}

	/** Lien « Que faire ? » ajouté à un message d'erreur existant (section « Problèmes fréquents » de la page). */
	static function what_to_do( $slug ) {
		return ' ' . self::link( $slug, __( 'What to do?', 'furniconcierge-room-planner' ), 'problemes-frequents' );
	}

	/** Balises autorisées pour ces liens (wp_kses). */
	static function allowed_html() {
		return array(
			'a'    => array(
				'class'      => true,
				'href'       => true,
				'target'     => true,
				'rel'        => true,
				'aria-label' => true,
			),
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}
}

if ( ! function_exists( 'furnic_docs_url' ) ) {
	/**
	 * Adresse d'une page de la documentation FurniConcierge dans la langue de l'utilisateur.
	 *
	 * @param string $slug   Page.
	 * @param string $anchor Ancre.
	 * @return string
	 */
	function furnic_docs_url( $slug, $anchor = '' ) {
		return FurniC_Docs::url( $slug, $anchor );
	}
}
