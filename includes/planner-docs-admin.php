<?php
/**
 * 2.3.13 : points d'accès à la documentation dans les écrans du simulateur — lien « Guide » dans l'en-tête, onglet « Aide » de
 * WordPress (résumé + liens), page de documentation choisie selon l'écran et sa vue. Aucun avis ajouté, aucune requête réseau.
 * L'écran est reconnu par le paramètre « page= » (l'ID d'écran de WordPress dépend du titre traduit du menu).
 *
 * @package FurniConcierge_Room_Planner
 */

defined( 'ABSPATH' ) || exit;

/** Écrans du simulateur → pages de la documentation. */
final class FurniC_Docs_Admin {
	static function init() {
		add_action( 'current_screen', array( __CLASS__, 'help' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Paramètre GET d'affichage (lecture seule, aucune action). */
	private static function arg( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choix de l'affichage seulement.
		return isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * Écran courant : identifiant de vue et page de la documentation, ou null hors des écrans du simulateur.
	 *
	 * @return array|null [vue, slug]
	 */
	static function context() {
		$page = self::arg( 'page' );
		switch ( $page ) {
			case 'furniconcierge-settings':
				return array( 'settings', 'room-planner/textes-et-boutique' );
			case 'furniconcierge-start':
				return array( 'start', 'room-planner/commencer' );
			case 'furniconcierge-pieces':
				if ( self::arg( 'csv' ) !== '' ) {
					return array( 'csv', 'room-planner/csv' );
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- choix de l'affichage seulement (mêmes vues que FurniC_Planner_Pieces_Admin::page()).
				$apply = isset( $_POST['furnic_pieces_apply_preview'] ) || isset( $_POST['furnic_pieces_template_targets'] ) || isset( $_POST['furnic_pieces_preview'] );
				if ( self::arg( 'templates' ) !== '' || self::arg( 'template' ) !== '' || $apply ) {
					return array( 'templates', 'room-planner/modeles-de-pieces' );
				}
				if ( self::arg( 'product' ) !== '' ) {
					return array( 'product', 'room-planner/pieces-produit' );
				}
				return array( 'list', 'room-planner/liste-des-produits' );
			case 'furniconcierge-standard':
				return self::arg( 'view' ) === 'names' ? array( 'names', 'room-planner/corriger-les-noms' ) :
					array( 'standard', 'room-planner/pieces-standards' );
			case 'furniconcierge-pro-info':
				return array( 'pro', 'pro/activer' );
		}
		return null;
	}

	/** Page de la documentation de l'écran courant ('' hors des écrans du simulateur). */
	static function slug() {
		$c = self::context();
		return $c ? $c[1] : '';
	}

	/** Lien « Guide » de l'écran courant, pour l'en-tête ('' hors des écrans du simulateur). */
	static function guide() {
		$slug = self::slug();
		return $slug !== '' ? '<span class="furnic-docs-guide">' . FurniC_Docs::link( $slug ) . '</span>' : '';
	}

	/** Lien « Guide pas à pas » d'une étape de l'écran « Commencer » (ancre fixe etape-1…3). */
	static function step( $n ) {
		return '<p class="furnic-docs-step">' . FurniC_Docs::link( 'room-planner/commencer', __( 'Step-by-step guide', 'furniconcierge-room-planner' ), 'etape-' . (int) $n ) . '</p>';
	}

	/** Lien « Guide » d'une section (titre h2) : page propre à la section, sinon ''. */
	static function section( $id ) {
		$map = array(
			'furnic-sec-editor'  => 'room-planner/editeur-visuel',
			'furnic-sec-layouts' => 'room-planner/modeles-prets-a-poser',
			'furnic-sec-tools'   => 'room-planner/outils-produit',
		);
		return isset( $map[ $id ] ) ? ' <span class="furnic-docs-guide">' . FurniC_Docs::link( $map[ $id ] ) . '</span>' : '';
	}

	/** Résumé de chaque écran (onglet Aide). */
	private static function summary( $view ) {
		$t = array(
			'settings'  => array(
				__( 'Turns the 2D simulator on or off and sets what customers see: store name, buttons and the price request.', 'furniconcierge-room-planner' ),
				__( 'Also sets the simulator languages, the simulator rules, the fallback compositions and what happens when the plugin is deleted.', 'furniconcierge-room-planner' ),
				__( 'Save your changes before switching sections.', 'furniconcierge-room-planner' ),
			),
			'start'     => array(
				__( 'Three steps to show the simulator on your first products: choose your categories, apply a piece template, then check a product page.', 'furniconcierge-room-planner' ),
				__( 'You can come back to this screen at any time from the Room planner menu.', 'furniconcierge-room-planner' ),
			),
			'list'      => array(
				__( 'Lists the products of your simulator categories and tells whether their pieces are ready.', 'furniconcierge-room-planner' ),
				__( 'Open a product to add its pieces, or use piece templates and CSV import to prepare several products at once.', 'furniconcierge-room-planner' ),
			),
			'product'   => array(
				__( 'Pieces of this product as the simulator draws them: sizes, joins, seats and order.', 'furniconcierge-room-planner' ),
				__( 'The visual editor, the ready-made layouts and the custom shapes use these pieces. A product has at most 100 pieces in total.', 'furniconcierge-room-planner' ),
			),
			'templates' => array(
				__( 'A piece template is a set of pieces you can copy to several products of the same model.', 'furniconcierge-room-planner' ),
				__( 'Preview the result before applying it: existing pieces are listed before they are replaced.', 'furniconcierge-room-planner' ),
			),
			'csv'       => array(
				__( 'Export the pieces of your products to a CSV file, edit it in a spreadsheet, then import it again.', 'furniconcierge-room-planner' ),
				__( 'The file analysis shows the refused lines and the reason before anything is saved.', 'furniconcierge-room-planner' ),
			),
			'standard'  => array(
				__( 'Shared library of standard pieces (armchairs, poufs, tables…) that any product can reuse.', 'furniconcierge-room-planner' ),
				__( 'Changing a standard piece changes it for every product that uses it.', 'furniconcierge-room-planner' ),
			),
			'names'     => array(
				__( 'Correct the names of the pieces shown to customers, in every language of the simulator.', 'furniconcierge-room-planner' ),
			),
			'pro'       => array(
				__( 'Presents the FurniConcierge Pro extension: sales chat, quotes, delivery and custom prices.', 'furniconcierge-room-planner' ),
			),
		);
		return $t[ $view ] ?? array();
	}

	/** Onglet « Aide » de WordPress et encadré latéral (Guide de cet écran, Documentation, Problèmes fréquents). */
	static function help( $screen ) {
		$c = self::context();
		if ( ! $c || ! is_object( $screen ) || ! method_exists( $screen, 'add_help_tab' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$html = '';
		foreach ( self::summary( $c[0] ) as $line ) {
			$html .= '<p>' . esc_html( $line ) . '</p>';
		}
		$screen->add_help_tab(
			array(
				'id'      => 'furnic-docs-help',
				'title'   => __( 'Room planner', 'furniconcierge-room-planner' ),
				'content' => $html . '<p>' . FurniC_Docs::link( $c[1], __( 'Read the guide of this screen', 'furniconcierge-room-planner' ) ) . '</p>',
			)
		);
		$screen->set_help_sidebar( self::sidebar( $c[1] ) );
	}

	/** Encadré latéral de l'onglet Aide (aussi utilisé par une extension qui ajoute ses liens). */
	static function sidebar( $slug, $extra = '' ) {
		return '<p><strong>' . esc_html__( 'Documentation', 'furniconcierge-room-planner' ) . '</strong></p><ul>' .
			'<li>' . FurniC_Docs::link( $slug, __( 'Guide of this screen', 'furniconcierge-room-planner' ) ) . '</li>' .
			'<li>' . FurniC_Docs::link( '', __( 'Documentation', 'furniconcierge-room-planner' ) ) . '</li>' .
			'<li>' . FurniC_Docs::link( $slug, __( 'Common problems', 'furniconcierge-room-planner' ), 'problemes-frequents' ) . '</li>' .
			$extra . '</ul>';
	}

	/** Styles des liens (écrans du simulateur seulement). */
	static function assets() {
		if ( ! self::context() ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'furnic-docs', plugins_url( 'assets/planner-docs.css', dirname( __DIR__ ) . '/x' ), array(),
			FurniC_Planner_Admin::version() );
	}
}
FurniC_Docs_Admin::init();
