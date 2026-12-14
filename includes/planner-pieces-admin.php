<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/planner-input.php';/* 2.3.15 : nettoyage des saisies de l'administration (revue WordPress.org) */
require_once __DIR__ .
	'/planner-engine.php';/* 2.0.0-rc10 : point d'entrée de la 2D = moteur, pièces et composition */
require_once __DIR__ . '/planner-templates.php';
require_once __DIR__ . '/planner-piece-editor.php';/* rc105 : ajouter / modifier / retirer une pièce */
require_once __DIR__ . '/planner-csv.php';/* rc105 : import / export CSV */
require_once __DIR__ . '/planner-presets.php';/* 1.9.0-rc2 : modèles prêts à poser réglables */
require_once __DIR__ . '/planner-admin.php';/* 2.0.0-rc5 : menu, réglages et traductions de la 2D */
require_once __DIR__ . '/planner-front.php';/* 2.0.0-rc6 : bouton, fenêtre et chargement de la 2D */
require_once __DIR__ . '/planner-server.php';/* 2.0.0-rc7 : routes, accès et limiteur de la 2D */
require_once __DIR__ . '/planner-pro.php';/* 2.3.4 : présentation de l'extension Pro dans l'administration du simulateur */
require_once __DIR__ . '/planner-start.php';
require_once __DIR__ . '/planner-docs-admin.php';/* 2.3.13 : liens vers la documentation dans chaque écran *//* 2.3.7 : écran « Commencer » d'une installation neuve */
/**
 * rc102 : écran « Pièces du simulateur » (simulateur 2D). Liste des produits avec statut et source des pièces,
 * fiche d'un produit (pièces, raisons, plan miniature), copie des pièces depuis un produit prêt (aperçu puis
 * confirmation), retour aux données de la fiche produit (autre extension). Écritures par admin-post / AJAX, avec un
 * nonce par action, `manage_woocommerce` et le droit de modifier le produit ; aucune route REST publique. Seul chemin
 * d'écriture : FurniC_Product_Pieces::save() / remove(). Texte source anglais ; français et arabe dans
 * languages/furniconcierge-room-planner-{fr_FR,ar}.l10n.php.
 */
final class FurniC_Planner_Pieces_Admin {
	const SLUG = 'furniconcierge-pieces';
	/** Un nonce par action. */
	const NONCE_PREVIEW = 'furnic_pieces_preview';
	const NONCE_COPY    = 'furnic_pieces_copy';
	const NONCE_REVERT  = 'furnic_pieces_revert';
	const NONCE_COUNT   = 'furnic_pieces_count';
	/** rc103 : modèles (aperçu de l'application, application, gestion des modèles du marchand). */
	const NONCE_APPLY_PREVIEW = 'furnic_pieces_apply_preview';
	const NONCE_APPLY         = 'furnic_pieces_apply';
	const NONCE_TEMPLATE      = 'furnic_pieces_template';
	const MAX_SEATS           = 30;/* décision du propriétaire (2026-11-16) : la composition vendue est lue jusqu'à 30
   lignes */

	static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		/* 1.11.0-rc2 : après WooCommerce (priorité 10, accroché à init) pour trouver ses scripts et
		   styles enregistrés */
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'admin_post_furnic_pieces_copy', array( __CLASS__, 'post_copy' ) );
		add_action( 'admin_post_furnic_pieces_revert', array( __CLASS__, 'post_revert' ) );
		add_action( 'wp_ajax_furnic_pieces_count', array( __CLASS__, 'ajax_count' ) );
		add_action( 'admin_post_furnic_pieces_apply', array( __CLASS__, 'post_apply' ) );
		add_action( 'wp_ajax_furnic_pieces_apply', array( __CLASS__, 'ajax_apply' ) );
		add_action( 'admin_post_furnic_pieces_template', array( __CLASS__, 'post_template' ) );
		add_action( 'admin_post_furnic_pieces_piece', array( 'FurniC_Planner_Piece_Editor', 'post' ) );
		add_action( 'admin_post_furnic_pieces_presets', array( 'FurniC_Planner_Presets',
			'post' ) );/* 1.9.0-rc2 : modèles prêts à poser */
		add_action( 'admin_post_furnic_pieces_editor', array( 'FurniC_Planner_Editor', 'post' ) );
		add_action( 'wp_ajax_furnic_pieces_bulk', array( 'FurniC_Planner_Piece_Editor',
			'ajax_bulk' ) );/* 1.11.0-rc1 *//* 1.9.0-rc3 : éditeur glisser-déposer */
		FurniC_Planner_Standard::init();/* 1.9.0-rc3 : écran « Pièces standards » */
		FurniC_Planner_Admin::init();/* 2.0.0-rc5 (D10, D12) */
		FurniC_Planner_Front::init();/* 2.0.0-rc6 (J1, D11) */
		FurniC_Planner_Server::init();/* 2.0.0-rc7 (D1, D2, D3) */
		FurniC_Planner_Pro::init();/* 2.3.4 */
		FurniC_Planner_Start::init();/* 2.3.7 */
		add_action( 'admin_post_furnic_pieces_csv_export', array( 'FurniC_Planner_CSV', 'post_export' ) );
		add_action( 'wp_ajax_furnic_pieces_csv_import', array( 'FurniC_Planner_CSV', 'ajax_import' ) );
	}
	static function menu() {
		add_submenu_page( FurniC_Planner_Admin::SETTINGS/* 2.0.0-rc5 : menu de la 2D */, __( 'Simulator pieces',
			'furniconcierge-room-planner' ), __( 'Simulator pieces', 'furniconcierge-room-planner' ), 'manage_woocommerce',
			self::SLUG, array( __CLASS__, 'page' ) );
	}
	static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}
	/** Charge styles et scripts des écrans des pièces et des pièces standard ($hook de la page admin), rien ailleurs.
	   Ajoute la recherche de produit de WooCommerce si elle existe, et passe au script l'adresse AJAX, les nonces et les textes. */
	static function assets( $hook ) {
		if ( strpos( (string) $hook, self::SLUG ) === false && strpos( (string) $hook,
			FurniC_Planner_Standard::SLUG ) === false ) {
			return;
		}
		$v = FurniC_Planner_Admin::version();/* 2.0.0-rc5 (D10) */
		/* 1.11.0-rc2 : style de WooCommerce (recherche de produit) imprimé avant les nôtres */
		$wcCss = wp_style_is( 'woocommerce_admin_styles', 'registered' ) ? array( 'woocommerce_admin_styles' ) : array();
		wp_enqueue_style( 'furnic-planner-admin', plugins_url( '../assets/planner-admin.css', __FILE__ ), $wcCss,
			$v );/* 2.0.0-rc5 (D10) : feuille de la 2D */
		wp_enqueue_style( 'furnic-pieces-admin', plugins_url( '../assets/planner-pieces-admin.css', __FILE__ ),
			array( 'furnic-planner-admin' ), $v );
		wp_enqueue_script( 'furnic-geometry', plugins_url( '../assets/planner/geometry.js', __FILE__ ), array(), $v, true );
		/* 1.11.0-rc2 : recherche de produit par nom — scripts déjà enregistrés par WooCommerce, chargés seulement s'ils
		   existent */
		$deps = array( 'furnic-geometry' );
		if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
			$deps[] = 'wc-enhanced-select';
		}
		wp_enqueue_script( 'furnic-pieces-admin', plugins_url( '../assets/planner-pieces-admin.js', __FILE__ ), $deps, $v,
			true );
		wp_enqueue_script( 'furnic-editor-admin', plugins_url( '../assets/planner-editor-admin.js', __FILE__ ),
			array( 'furnic-geometry' ), $v, true );/* 1.9.0-rc3 */
		wp_localize_script(
			'furnic-pieces-admin',
			'furnicPieces',
			array(
				'ajax'       => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE_COUNT ),
				'applyNonce' => wp_create_nonce( self::NONCE_APPLY ),
				'csvNonce'   => wp_create_nonce( FurniC_Planner_CSV::NONCE_IMPORT ),
				'i18n'       => array(
					'editorKept'  => __(
						'The visual editor keeps your unsaved drawing: save it or reload the page to use the new pieces in it.',
						'furniconcierge-room-planner' ), /* 1.11.0-rc1 */
					'sectionKept' => __(
						'This section keeps what you are typing but is out of date: note what you need, then reload the page to save it.',
						'furniconcierge-room-planner' ), /* 1.11.0-rc1 */
					/* translators: 1: products imported, 2: products refused */
					'imported'    => __( '%1$d product(s) imported, %2$d refused.', 'furniconcierge-room-planner' ),
					/* translators: 1: products done, 2: products refused */
					'applied'     => __( '%1$d product(s) updated, %2$d refused.', 'furniconcierge-room-planner' ),
					'applying'    => __( 'Applying…', 'furniconcierge-room-planner' ),
					'counting'    => __( 'Counting…', 'furniconcierge-room-planner' ),
					/* translators: 1: ready products, 2: products */
					'count'       => __( '%1$d / %2$d products ready', 'furniconcierge-room-planner' ),
					'error'       => __(
						'Verification refused: reload the page.',
						'furniconcierge-room-planner'
					),
				),
			)
		);
	}
	/** Accès à une action : capacité + nonce de cette action. */
	static function authorized( $nonce, $action ) {
		return current_user_can( 'manage_woocommerce' ) && is_string( $nonce ) && wp_verify_nonce( wp_unslash( $nonce ),
			$action );
	}
	/** Identifiant de produit strict : entier positif, sinon 0 (« -103 » ne vise pas le produit 103). */
	static function id( $v ) {
		return is_int( $v ) || ( is_string( $v ) && preg_match( '/^[1-9][0-9]{0,18}$/D', $v ) ) ? max( 0, (int) $v ) : 0;
	}
	static function ids( $list ) {
		return array_values( array_unique( array_filter( array_map( array( __CLASS__, 'id' ), is_array( $list ) ? $list :
			array() ) ) ) );
	}

	/* ---------- statut d'un produit ---------- */
	/**
	 * ['status'=>'ready'|'incomplete'|'none'|'template', 'source'=>'sales'|'premium'|'template'|'', 'pieces'=>n,
	 * 'ready'=>n, 'reasons'=>[codes au niveau du produit]]. Les pièces volontairement indisponibles (plan_available = no,
	 * quantité 0) ne comptent pas : le simulateur les ignore aussi.
	 */
	static function status( $p ) {
		$app     = FurniC_Planner_Engine::class;
		$data    = $app::planner_native_product( $p );
		$raw     = FurniC_Product_Pieces::modules( $p );
		$modular = FurniC_Product_Pieces::modular( $p );
		$count   = 0;
		$rowsOk  = 0;
		$seats   = 0;
		foreach ( is_array( $raw ) ? array_slice( $raw, 0, FurniC_Product_Pieces::limit( 'pieces' ) ) : array() as $r ) {
			if ( ! is_array( $r ) || ( ! $modular && ( $r['type'] ?? '' ) !== 'seat' ) ) {
				continue;
			}
			if ( ( $r['plan_available'] ?? 'yes' ) === 'no' && ! absint( $r['qty'] ?? 0 ) ) {
				continue;
			}
			$count++;
			if ( ! self::row_reasons( $r, $modular ) ) {
				$rowsOk++;
			}
			if ( ( $r['type'] ?? '' ) === 'seat' && absint( $r['qty'] ?? 0 ) ) {
				$seats++;
			}
		}
		$ready = 0;
		foreach ( $data['modules'] as $m ) {
			if ( ! empty( $m['ready'] ) ) {
				$ready++;
			}
		}
		$source   = FurniC_Product_Pieces::source( $p );
		$template = ! $data['modules'] && ! $data['composition'] && ! $data['layout'] &&
			FurniC_Planner_Config::template( $app, $p );/* 2.0.0-rc7 (D5) */
		if ( ! $count ) {
			return array(
				'status'  => $template ? 'template' : 'none',
				'source'  => $template ? 'template' : $source,
				'pieces'  => 0,
				'ready'   => 0,
				'reasons' => array(),
				'errors'  => array(),
			);
		}
		/* « Prêt » = le simulateur affiche toutes les pièces ET la configuration passe
		le contrôle d'écriture (références vides ou en double, composition…) : un produit prêt peut toujours servir de
		source de copie. */
		$errors = FurniC_Product_Pieces::prepare( FurniC_Product_Pieces::export( $p ) )['errors'];
		/* pièces du plugin raccordées qui ne s'assemblent pas = pas prêt (les
		   données de la fiche produit ne sont pas jugées ici) */
		if ( $source === 'sales' && ( $own = FurniC_Product_Pieces::own( $p ) ) ) {
			$errors = array_merge( $errors, FurniC_Planner_Templates::assembly( $own ) );
			/* 2.3.2 : « Prêt » seulement si le plan de départ passe aussi les règles d'usage que le client
			   verra à la vérification ; l'écriture n'est pas bloquée (assembly inchangé). */
			if ( ! $errors && in_array( 'plan_usage', FurniC_Planner_Templates::simulate( $own, true ), true ) ) {
				$errors[] = array( 0, 'plan_usage' );
			}
		}
		if ( $ready === $count && count( $data['modules'] ) === $count && ! $errors ) {
			return array(
				'status'  => 'ready',
				'source'  => $source,
				'pieces'  => $count,
				'ready'   => $ready,
				'reasons' => array(),
				'errors'  => array(),
			);
		}
		$reasons = array();
		if ( $rowsOk === $count && count( $data['modules'] ) !== $count ) {
			$reasons[] = $seats > self::MAX_SEATS ? 'too_many_seats' : ( $data['composition'] ? 'composition_mismatch' :
				'pieces_hidden' );
		}
		if ( $template ) {
			$reasons[] = 'template_shown';
		}
		return array(
			'status'  => 'incomplete',
			'source'  => $source,
			'pieces'  => $count,
			'ready'   => $ready,
			'reasons' => $reasons,
			'errors'  => $errors,
		);
	}
	static function status_label( $s ) {
		$l = array(
			'ready'      => __( 'Ready', 'furniconcierge-room-planner' ),
			'incomplete' => __( 'Incomplete', 'furniconcierge-room-planner' ),
			'none'       => __( 'No pieces', 'furniconcierge-room-planner' ),
			'template'   => __( 'Fallback template', 'furniconcierge-room-planner' ),
		);
		return $l[ $s ] ?? $s;
	}
	static function source_label( $s ) {
		$l = array(
			'sales'    => __( 'Simulator', 'furniconcierge-room-planner' ),
			'template' => __( 'Fallback template', 'furniconcierge-room-planner' ),
		);
		if ( isset( $l[ $s ] ) ) {
			return $l[ $s ];
		}
		if ( $s === '' ) {
			return __( 'None', 'furniconcierge-room-planner' );
		}
		/* 2.0.0-rc1 (décision A1) : source fournie par une autre extension, libellé par filtre */
		$t = function_exists( 'apply_filters' ) ? apply_filters( 'furnic_planner_source_label', __( 'Other extension',
			'furniconcierge-room-planner' ), $s ) : '';
		return is_string( $t ) && $t !== '' ? $t : __( 'Other extension', 'furniconcierge-room-planner' );
	}
	/** Mesure en cm pour un message, au format de la langue : sans décimale si entière, sinon une ou deux décimales (les
	   mesures enregistrées en ont au plus deux ; un biseau proposé doit pouvoir être saisi tel qu'affiché). */
	private static function cm( $v ) {
		$v = round( (float) $v, 2 );
		$d = abs( $v - round( $v ) ) < .001 ? 0 : ( abs( $v - round( $v, 1 ) ) < .001 ? 1 : 2 );
		return function_exists( 'number_format_i18n' ) ? number_format_i18n( $v, $d ) : number_format( $v, $d );
	}
	/** Message détaillé d'un code qui porte des mesures ($values, 3e élément d'une erreur) ; '' si elles sont illisibles. */
	private static function detailed( $code, $values ) {
		if ( ! is_array( $values ) ) {
			return '';
		}
		if ( $code === 'assembly_corner' ) {
			$s = $values['sides'] ?? null;
			$j = $values['join'] ?? null;
			if ( ! is_array( $s ) || count( $s ) !== 2 || ! is_numeric( $s[0] ?? null ) || ! is_numeric( $s[1] ?? null ) ||
				! is_numeric( $j ) ) {
				return '';
			}
			$c = $values['cut'] ?? null;
			if ( is_array( $c ) && count( $c ) === 2 && is_numeric( $c[0] ?? null ) && is_numeric( $c[1] ?? null ) ) {
				/* translators: 1: first join side of the corner, 2: second join side, 3: join depth of the pieces, 4: bevel width, 5: bevel depth (cm) */
				return sprintf( __( 'The corner does not match the join depth: its join sides measure %1$s cm and %2$s cm, the pieces join at %3$s cm. A bevel of %4$s × %5$s cm would match.',
					'furniconcierge-room-planner' ), self::cm( $s[0] ), self::cm( $s[1] ), self::cm( $j ), self::cm( $c[0] ),
					self::cm( $c[1] ) );
			}
			/* translators: 1: first join side of the corner, 2: second join side, 3: join depth of the pieces (cm) */
			return sprintf( __( 'The corner does not match the join depth: its join sides measure %1$s cm and %2$s cm, the pieces join at %3$s cm. Adjust the width, depth or bevel of the corner.',
				'furniconcierge-room-planner' ), self::cm( $s[0] ), self::cm( $s[1] ), self::cm( $j ) );
		}
		if ( $code === 'assembly_order' ) {
			$to = $values['to'] ?? null;
			if ( ! is_int( $to ) || $to < 1 ) {
				return '';
			}
			$before = ( $values['where'] ?? '' ) === 'before';
			if ( ! empty( $values['after_fix'] ) ) {
				return $before ?
					/* translators: %d: line number */
					sprintf( __( 'Once the corner is corrected, also move this piece before line %d: the simulator connects the pieces in the order of the list.',
						'furniconcierge-room-planner' ), $to ) :
					/* translators: %d: line number */
					sprintf( __( 'Once the corner is corrected, also move this piece after line %d: the simulator connects the pieces in the order of the list.',
						'furniconcierge-room-planner' ), $to );
			}
			return $before ?
				/* translators: %d: line number */
				sprintf( __( 'Move this piece before line %d: the simulator connects the pieces in the order of the list.',
					'furniconcierge-room-planner' ), $to ) :
				/* translators: %d: line number */
				sprintf( __( 'Move this piece after line %d: the simulator connects the pieces in the order of the list.',
					'furniconcierge-room-planner' ), $to );
		}
		return '';
	}
	/**
	 * Avis de la fiche d'un produit (administration seulement) : produit incomplet dont le plan de départ du simulateur
	 * ($plan = codes de FurniC_Planner_Templates::simulate) laisse une pièce à raccorder sans partenaire (plan_alone) ou des
	 * pièces qui se touchent sans raccord compatible (plan_contact) : le simulateur de la page produit montre alors des pièces
	 * non raccordées. '' sinon (autres refus : pièces raccordées mais
	 * trop longues, places seules qui ne tiennent pas…).
	 */
	static function simulator_notice( $st, $plan ) {
		if ( ! is_array( $st ) || ( $st['status'] ?? '' ) !== 'incomplete' || ! is_array( $plan ) ||
			! array_intersect( array( 'plan_alone', 'plan_contact' ), $plan ) ) {
			return '';
		}
		return __( 'While this product is incomplete, the simulator on the product page shows its pieces without connecting them, and the customer cannot check the plan. Correct the points below.',
			'furniconcierge-room-planner' );
	}
	/** Raisons lisibles (codes de FurniC_Product_Pieces::prepare, de planner_rule_check et de l'écran) ; $values : mesures
	   d'une erreur (3e élément), message détaillé quand elles sont lisibles. */
	static function reason( $code, $values = array() ) {
		$detail = self::detailed( (string) $code, $values );
		if ( $detail !== '' ) {
			return $detail;
		}
		$l = array(
			'too_many'                      => __( 'Too many pieces for one product.', 'furniconcierge-room-planner' ),
			'qty_total'                     => sprintf(
				/* translators: %d: largest number of pieces the simulator shows */
				__( 'More than %1$d pieces in total: the simulator shows %1$d pieces at most. Lower the quantities.',
					'furniconcierge-room-planner' ),
				FurniC_Product_Pieces::MAX_UNITS
			),
			'plan_usage'                    => sprintf(
				/* translators: %d: smallest free passage in cm between parts facing each other */
				__( 'The starting plan breaks a use rule (for example less than %d cm between parts facing each other): the customer could not check it.',
					'furniconcierge-room-planner' ),
				FurniC_Planner_Presets::PASSAGE_MIN
			),
			'not_a_row'                     => __( 'Unreadable line.', 'furniconcierge-room-planner' ),
			'ref_missing'                   => __( 'Reference missing.', 'furniconcierge-room-planner' ),
			'ref_duplicate'                 => __( 'Duplicate reference.', 'furniconcierge-room-planner' ),
			'type'                          => __( 'Unknown type.', 'furniconcierge-room-planner' ),
			'number'                        => __( 'Invalid number.', 'furniconcierge-room-planner' ),
			'size'                          => __( 'Width and depth must be between 1 and 500 cm.',
				'furniconcierge-room-planner' ),
			'qty'                           => __( 'Quantity must be a whole number from 0 to 20.',
				'furniconcierge-room-planner' ),
			'ports_value'                   => __( 'Unknown joins.', 'furniconcierge-room-planner' ),
			'ports_type'                    => __( 'Joins incompatible with the type.', 'furniconcierge-room-planner' ),
			'standalone'                    => __( 'A piece without joins must be standalone.', 'furniconcierge-room-planner' ),
			'bevel_type'                    => __( 'Only a corner can be bevelled.', 'furniconcierge-room-planner' ),
			'bevel_cut'                     => __( 'Invalid bevel cut.', 'furniconcierge-room-planner' ),
			'join_missing'                  => __( 'Join depth missing.', 'furniconcierge-room-planner' ),
			'join_depth'                    => __( 'Join deeper than the piece.', 'furniconcierge-room-planner' ),
			'not_marked_ready'              => __( 'Not marked ready in the product sheet.', 'furniconcierge-room-planner' ),
			'self'                          => __( 'A product cannot be copied onto itself.', 'furniconcierge-room-planner' ),
			'forbidden'                     => __( 'Not allowed to edit this product.', 'furniconcierge-room-planner' ),
			'missing'                       => __( 'Product not found.', 'furniconcierge-room-planner' ),
			'source'                        => __( 'The source product must be ready.', 'furniconcierge-room-planner' ),
			'variation'                     => __( 'A variation cannot receive pieces: choose its parent product.',
				'furniconcierge-room-planner' ),
			'too_many_seats'                => __(
				'More than 30 distinct seat references: the simulator does not show the pieces.', 'furniconcierge-room-planner' ),
			'composition_mismatch'          => __(
				'The sold composition does not match the pieces: the simulator does not show the pieces.',
				'furniconcierge-room-planner' ),
			'pieces_hidden'                 => __( 'The simulator does not show these pieces.', 'furniconcierge-room-planner' ),
			'template_shown'                => __( 'The simulator shows the fallback template instead.',
				'furniconcierge-room-planner' ),
			'template_missing'              => __( 'Template not found.', 'furniconcierge-room-planner' ),
			'template'                      => __( 'The adjusted template is not valid.', 'furniconcierge-room-planner' ),
			'name'                          => __( 'Give the template a name.', 'furniconcierge-room-planner' ),
			'no_piece'                      => __( 'The template must keep at least one piece with a positive quantity.',
				'furniconcierge-room-planner' ),
			'too_many_templates'            => __( 'The maximum number of templates is reached.',
				'furniconcierge-room-planner' ),
			'assembly_join'                 => __( 'The connected pieces must all have the same join depth.',
				'furniconcierge-room-planner' ),
			'assembly_corner'               => __( 'The corner does not match the join depth.', 'furniconcierge-room-planner' ),
			'assembly_qty'                  => __( 'An end piece, chaise longue or corner cannot have a quantity above 1.',
				'furniconcierge-room-planner' ),
			'assembly_ends'                 => __( 'At most two end pieces (ends or chaises longues) can be assembled.',
				'furniconcierge-room-planner' ),
			'assembly_alone'                => __( 'A piece with joins needs at least one other piece to connect to.',
				'furniconcierge-room-planner' ),
			'assembly_sides'                => __( 'A corner is needed between two sides of the sofa.',
				'furniconcierge-room-planner' ),
			'assembly_order'                => __( 'The order of the pieces does not let the simulator connect them.',
				'furniconcierge-room-planner' ),
			/* rc105 : pièce par pièce et import CSV */
			'piece_missing'                 => __( 'Piece not found.', 'furniconcierge-room-planner' ),
			'none_selected'                 => __( 'No piece selected.', 'furniconcierge-room-planner' ),
			/* 1.11.0-rc1 */'no_sold_piece' => __(
				'At least one piece must be sold (positive quantity) and used by the simulator mode.',
				'furniconcierge-room-planner' ),
			'premium_confirm'               => __(
				'Nothing was written: this product uses the product sheet (extension) pieces, which must first be copied into the simulator. Reload the page and confirm.',
				'furniconcierge-room-planner' ),
			'premium_copied'                => __(
				'Pieces provided by a product sheet extension were copied into the simulator. « Return to the product sheet data » (Tools) cancels everything.',
				'furniconcierge-room-planner' ),
			'premium_remove'                => __(
				'The product sheet (extension) pieces cannot all be removed here: change the product sheet.',
				'furniconcierge-room-planner' ),
			'composition_recalculated'      => __(
				'The sold composition will be recalculated from the pieces, and the L / U shape cleared.',
				'furniconcierge-room-planner' ),
			'start_reset'                   => __(
				'The drawn starting plan no longer matches the pieces: it was removed, customers see the automatic layout again (draw it again in the visual editor).',
				'furniconcierge-room-planner' ), /* 1.9.0-rc3 */
			'classic_ignored'               => __( 'Classic mode: this piece is not used by the simulator.',
				'furniconcierge-room-planner' ),
			'plan_hidden'                   => __( 'The simulator would not show these pieces.', 'furniconcierge-room-planner' ),
			'plan_corners'                  => __( 'More than two corners.', 'furniconcierge-room-planner' ),
			'plan_room'                     => __( 'The assembled pieces exceed 12 m.', 'furniconcierge-room-planner' ),
			'plan_room_seats'               => __( 'The stand-alone pieces do not fit in the simulator’s starting room.',
				'furniconcierge-room-planner' ),
			'plan_overlap'                  => __( 'The simulator’s starting plan has overlapping pieces.',
				'furniconcierge-room-planner' ),
			'plan_contact'                  => __( 'Pieces touch without a compatible join in the simulator’s starting plan.',
				'furniconcierge-room-planner' ),
			'plan_not_ready'                => __( 'A piece is not ready for the simulator.', 'furniconcierge-room-planner' ),
			'plan_alone'                    => __(
				'A piece with joins cannot be connected in the simulator’s starting plan (rotation, depth, corner).',
				'furniconcierge-room-planner' ),
			'plan_ports'                    => __( 'A join is used twice in the simulator’s starting plan.',
				'furniconcierge-room-planner' ),
			'columns_duplicate'             => __( 'The same column appears twice.', 'furniconcierge-room-planner' ),
			'encoding_mixed'                => __( 'The file mixes two encodings: save it again in UTF-8.',
				'furniconcierge-room-planner' ),
			'encoding_utf16'                => __( 'The file was in UTF-16: it was converted.', 'furniconcierge-room-planner' ),
			'extra_cells'                   => __(
				'More cells than columns on this line (decimal comma with a comma separator?).', 'furniconcierge-room-planner' ),
			'line_break'                    => __( 'Line break inside a cell (unclosed quote?).',
				'furniconcierge-room-planner' ),
			'yesno'                         => __( 'Yes / no value not understood.', 'furniconcierge-room-planner' ),
			'unchanged'                     => __( 'No change: nothing will be written.', 'furniconcierge-room-planner' ),
			'too_slow'                      => __( 'The file is too heavy to analyse at once: split it into several files.',
				'furniconcierge-room-planner' ),
			'sku'                           => __( 'SKU not found.', 'furniconcierge-room-planner' ),
			'product'                       => __( 'Product ID not found.', 'furniconcierge-room-planner' ),
			'product_mismatch'              => __( 'The SKU and the product ID designate different products.',
				'furniconcierge-room-planner' ),
			'product_missing'               => __( 'No SKU or product ID.', 'furniconcierge-room-planner' ),
			'mode'                          => __( 'Unknown mode (modular or classic).', 'furniconcierge-room-planner' ),
			'mode_mixed'                    => __( 'The lines of this product give different modes.',
				'furniconcierge-room-planner' ),
			'columns'                       => __(
				'Required columns missing: sku or product_id, ref, label, type, width and depth.', 'furniconcierge-room-planner' ),
			'too_many_rows'                 => __( 'Too many lines in the file.', 'furniconcierge-room-planner' ),
			'too_big'                       => __( 'The file is too large.', 'furniconcierge-room-planner' ),
			'empty'                         => __( 'The file is empty.', 'furniconcierge-room-planner' ),
			'not_text'                      => __( 'The file is not a text file.', 'furniconcierge-room-planner' ),
			'file_type'                     => __( 'Choose a CSV file (.csv or .txt).', 'furniconcierge-room-planner' ),
			'upload'                        => __( 'The file could not be received: send it again.',
				'furniconcierge-room-planner' ),
			'encoding'                      => __(
				'The file was not in UTF-8: it was read as Windows-1252 (Excel). Check the accents.',
				'furniconcierge-room-planner' ),
			'unknown_columns'               => __( 'Unknown columns were ignored.', 'furniconcierge-room-planner' ),
			'csv_expired'                   => __( 'The analysis has expired: send the file again.',
				'furniconcierge-room-planner' ),
		);
		if ( $code === 'seat_depth' ) {
			[$min, $max] = FurniC_Planner_Templates::seat_bounds();
			/* translators: 1: minimum depth, 2: maximum depth (cm) */
			return sprintf( __( 'Seat depth: enter a value from %1$d to %2$d cm.', 'furniconcierge-room-planner' ), $min, $max );
		}
		return $l[ $code ] ?? $code;
	}
	/** rc104 (option validée) : libellé traduit d'un type de pièce ; type inconnu rendu tel quel (échappé à
	   l'affichage). */
	static function type_label( $type ) {
		$l    = array(
			'seat'     => __( 'Stand-alone seat', 'furniconcierge-room-planner' ),
			'middle'   => __( 'Module without arm', 'furniconcierge-room-planner' ),
			'end'      => __( 'Element with arm', 'furniconcierge-room-planner' ), /* 2.0.0-rc9 (A4) */
			'corner'   => __( 'Corner', 'furniconcierge-room-planner' ),
			'coffee'   => __( 'Console', 'furniconcierge-room-planner' ),
			'dormeuse' => __( 'Chaise longue', 'furniconcierge-room-planner' ),
			'other'    => __( 'Other', 'furniconcierge-room-planner' ),
		);
		$type = is_scalar( $type ) ? (string) $type : '';
		return $l[ $type ] ?? $type;
	}
	/** Une erreur du contrôle d'écriture en clair : « Ligne 2 : … » ou « Composition vendue, ligne 2 : … ». */
	static function error_text( $e ) {
		$at = is_scalar( $e[0] ?? null ) ? (string) $e[0] : '';/* 2.3.2 : ligne non scalaire ignorée */
		/* translators: %s: line number */
		$where = $at === '0' || $at === '' ? '' : ( strpos( $at, 'c' ) === 0 ? sprintf( __( 'Sold composition, line %s',
			/* translators: %s: line number */
			'furniconcierge-room-planner' ), substr( $at, 1 ) ) : sprintf( __( 'Line %s', 'furniconcierge-room-planner' ),
			$at ) );
		$why = self::reason( is_scalar( $e[1] ?? null ) ? (string) $e[1] : '', $e[2] ?? array() );
		/* translators: 1: where, 2: reason */
		return $where === '' ? $why : sprintf( __( '%1$s: %2$s', 'furniconcierge-room-planner' ), $where, $why );
	}
	/** Raisons de chaque ligne de pièce telle qu'elle est enregistrée : contrôle d'écriture + marquage « prête ». */
	static function row_reasons( $row, $modular = true ) {
		$codes = array_column(
			FurniC_Product_Pieces::prepare(
				array(
					'mode'    => $modular ? 'modular' : 'classic',
					'modules' => array( $row ),
				)
			)['errors'],
			1
		);
		if ( is_array( $row ) && ( $row['plan_ready'] ?? 'no' ) !== 'yes' ) {
			$codes[] = 'not_marked_ready';
		}
		return array_values( array_unique( $codes ) );
	}

	/* ---------- actions (logique testable, sans sortie) ---------- */
	/** Aperçu de la copie : rien n'est écrit. La configuration de la source passe déjà le contrôle d'écriture (même
	   résultat qu'à la confirmation). */
	static function copy_preview( $source_id, $target_ids ) {
		$sid = self::id( $source_id );
		$src = $sid ? wc_get_product( $sid ) : null;
		$out = array(
			'source'        => null,
			'targets'       => array(),
			'error'         => '',
			'source_errors' => array(),
		);
		if ( ! $src ) {
			$out['error'] = 'missing';
			return $out;
		}
		$out['source'] = array(
			'id'     => $src->get_id(),
			'name'   => $src->get_name(),
			'status' => self::status( $src ),
		);
		if ( $out['source']['status']['status'] !== 'ready' ) {
			$out['error']         = 'source';
			$out['source_errors'] = $out['source']['status']['errors'] ?? array();
			return $out;
		}
		$prep = FurniC_Product_Pieces::prepare( FurniC_Product_Pieces::export( $src ) );
		if ( $prep['errors'] ) {
			$out['error']         = 'source';
			$out['source_errors'] = $prep['errors'];
			return $out;
		}
		$new = count( $prep['record']['modules'] );
		foreach ( self::ids( $target_ids ) as $id ) {
			$t = wc_get_product( $id );
			if ( ! $t ) {
				$out['targets'][] = array(
					'id'    => $id,
					'error' => 'missing',
				);
				continue;
			}
			$row = array(
				'id'       => $id,
				'name'     => $t->get_name(),
				'status'   => self::status( $t ),
				'after'    => $new,
				'error'    => '',
				'replaces' => FurniC_Product_Pieces::source( $t ) !== '' || (bool) FurniC_Product_Composition::rows( $t ),
			);
			if ( $id === $src->get_id() ) {
				$row['error'] = 'self';
			} elseif ( is_callable( array( $t, 'is_type' ) ) && $t->is_type( 'variation' ) ) {
				$row['error'] = 'variation';
			} elseif ( ! current_user_can( 'edit_product', $id ) ) {
				$row['error'] = 'forbidden';
			}
			$out['targets'][] = $row;
		}
		return $out;
	}
	/** Copie confirmée : chaque cible est contrôlée séparément ; une cible refusée n'empêche pas les autres. */
	static function copy( $source_id, $target_ids ) {
		$p       = self::copy_preview( $source_id, $target_ids );
		$done    = array();
		$refused = array();
		if ( $p['error'] ) {
			return array(
				'done'    => array(),
				'refused' => array( array( self::id( $source_id ), $p['error'] ) ),
			);
		}
		$record = FurniC_Product_Pieces::export( wc_get_product( $p['source']['id'] ) );
		foreach ( $p['targets'] as $t ) {
			if ( $t['error'] ) {
				$refused[] = array( $t['id'], $t['error'] );
				continue;
			}
			$r = FurniC_Product_Pieces::save( wc_get_product( $t['id'] ), $record );
			if ( is_wp_error( $r ) ) {
				$data      = $r->get_error_data();
				$refused[] = array( $t['id'], (string) ( $data['errors'][0][1] ?? 'number' ) );
				continue;
			}
			$done[] = $t['id'];
		}
		return array(
			'done'    => $done,
			'refused' => $refused,
		);
	}
	/** Retour aux données de la fiche produit : supprime seulement les pièces propres au plugin. '' si fait, sinon le
	   code de refus. */
	static function revert( $id ) {
		$id = self::id( $id );
		$p  = $id ? wc_get_product( $id ) : null;
		if ( ! $p ) {
			return 'missing';
		}
		if ( ! current_user_can( 'edit_product', $p->get_id() ) ) {
			return 'forbidden';
		}
		FurniC_Product_Pieces::remove( $p );
		return '';
	}
	/** Un paquet du compteur « X / Y produits prêts » (produits publiés : le simulateur ne sert qu'eux). */
	static function count_batch( $page ) {
		$size  = FurniC_Product_Pieces::limit( 'batch' );
		$page  = max( 1, self::id( $page ) ?: 1 );
		$ids   = self::product_ids(
			array(
				'paged'    => $page,
				'per_page' => $size,
				'status'   => array( 'publish' ),
			)
		);
		$ready = 0;
		foreach ( $ids['ids'] as $id ) {
			$p = wc_get_product( $id );
			if ( $p && self::status( $p )['status'] === 'ready' ) {
				$ready++;
			}
		}
		return array(
			'ready' => $ready,
			'total' => count( $ids['ids'] ),
			'done'  => $page >= $ids['pages'],
		);
	}
	/** Produits (identifiants) d'une page de liste : recherche, catégorie, pagination. */
	/**
	 * 2.3.0 : périmètre par défaut de la liste des produits : produits des catégories du simulateur (familles d'exemples des
	 * réglages, sous-catégories comprises) et produits qui ont déjà des pièces propres au simulateur. null : aucune
	 * catégorie réglée (tout le catalogue, comme avant).
	 */
	static function list_scope() {
		$cats = FurniC_Planner_Config::all_family_categories();
		if ( ! $cats ) {
			return null;
		}
		$all = $cats;
		foreach ( $cats as $c ) {
			$children = get_term_children( $c, 'product_cat' );
			$all      = array_merge( $all, is_array( $children ) ? array_map( 'intval', $children ) : array() );
		}
		$all    = array_values( array_unique( $all ) );
		$status = array( 'publish', 'private', 'draft', 'pending', 'future' );
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- liste d'administration (identifiants seulement), une fois par affichage.
		$inCats = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => $status,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'tax_query'      => array(
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $all,
					),
				),
			)
		);
		$own    = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => $status,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => FurniC_Product_Pieces::META,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_tax_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return array(
			'cats' => $all,
			'ids'  => array_values( array_unique( array_map( 'intval', array_merge( (array) $inCats, (array) $own ) ) ) ),
		);
	}
	static function product_ids( $a ) {
		/* tri stable (titre puis identifiant) pour les paquets ; produits programmés
		   inclus */
		$per  = max( 1, (int) ( $a['per_page'] ?? 25 ) );
		$args = array(
			'post_type'      => 'product',
			'post_status'    => $a['status'] ?? array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => $per,
			'paged'          => max( 1, (int) ( $a['paged'] ?? 1 ) ),
			'orderby'        => array(
				'title' => 'ASC',
				'ID'    => 'ASC',
			),
			'fields'         => 'ids',
			'no_found_rows'  => false,
		);
		if ( ( $a['s'] ?? '' ) !== '' ) {
			$args['s'] = $a['s'];
		}
		if ( isset( $a['in'] ) && is_array( $a['in'] ) ) {/* 2.3.0 : périmètre de la liste (aucun produit : liste vide) */
			$args['post__in'] = $a['in'] ? array_map( 'absint', $a['in'] ) : array( 0 );
		}
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filtre par catégorie de la liste d'administration, paginée.
		if ( ! empty( $a['cat'] ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => array( absint( $a['cat'] ) ),
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				),
			);
		}
		$q = new WP_Query( $args );
		$ids  = array_map(
			function ( $p ) {
				return is_object( $p ) ? (int) $p->ID : (int) $p;
			},
			(array) $q->posts
		);
		if ( ( $a['s'] ?? '' ) !== '' && function_exists( 'wc_get_product_id_by_sku' ) &&
			( $sku = wc_get_product_id_by_sku( $a['s'] ) ) && ! in_array( $sku, $ids, true ) ) {
			array_unshift( $ids, (int) $sku );
		}
		$total = isset( $q->found_posts ) ? (int) $q->found_posts : count( $ids );
		return array(
			'ids'   => $ids,
			'total' => $total,
			'pages' => max( 1, (int) ceil( $total / $per ) ),
		);
	}

	/* ---------- rc103 : modèles (logique testable, sans sortie) ---------- */
	static function tpl_id( $v ) {
		return is_string( $v ) && preg_match( '/^[a-z0-9_-]{1,43}$/D', $v ) ? $v : '';
	}
	/** Ajustements reçus (adjust[réf][w|d|qty|max]) : seuls des textes simples sont gardés ; le contrôle se fait à
	   l'écriture. */
	static function adjust_input( $raw ) {
		$out = array();foreach ( is_array( $raw ) ? $raw : array() as $ref => $v ) {
			if ( is_string( $ref ) && is_array( $v ) ) {
				/* rc104 : clé réservée de la profondeur d'assise : seulement « depth » */
				$keys = $ref === FurniC_Planner_Templates::SEAT ? array( 'depth' ) : FurniC_Planner_Templates::ADJUSTABLE;
				foreach ( $keys as $k ) {
					if ( isset( $v[ $k ] ) && is_scalar( $v[ $k ] ) && ! is_bool( $v[ $k ] ) ) {
						$out[ $ref ][ $k ] = sanitize_text_field( (string) $v[ $k ] );
					}
				}
			}
		}
		return $out;
	}
	/** Cibles : liste d'identifiants, ou une page d'une catégorie (tous les produits sauf les variantes, brouillons
	   compris). */
	static function template_targets( $a ) {
		if ( ! empty( $a['cat'] ) && self::id( $a['cat'] ) ) {
			$l = self::product_ids(
				array(
					'cat'      => self::id( $a['cat'] ),
					'paged'    => max( 1, self::id( $a['page'] ?? 1 ) ?: 1 ),
					'per_page' => FurniC_Product_Pieces::limit( 'batch' ),
				)
			);
			return array(
				'ids'   => $l['ids'],
				'pages' => $l['pages'],
				'total' => $l['total'],
			);
		}
		$ids = self::ids( $a['ids'] ?? array() );
		return array(
			'ids'   => $ids,
			'pages' => 1,
			'total' => count( $ids ),
		);
	}
	/** Aperçu de l'application d'un modèle : rien n'est écrit ; le modèle ajusté passe déjà le contrôle d'écriture. */
	static function apply_preview( $template_id, $adjust, $targets ) {
		$t   = FurniC_Planner_Templates::get( self::tpl_id( $template_id ) );
		$out = array(
			'template'        => null,
			'targets'         => array(),
			'error'           => '',
			'template_errors' => array(),
			'pages'           => 1,
			'total'           => 0,
			'pieces'          => 0,
			'rows'            => array(),
		);
		if ( ! $t ) {
			$out['error'] = 'template_missing';
			return $out;
		}
		$out['template'] = array(
			'id'   => $t['id'],
			'name' => $t['name'],
		);
		/* rc104 : profondeur d'assise hors bornes refusée avec sa raison (ignorée si le modèle ne la propose pas, comme
		   une clé non permise) */
		$J = FurniC_Planner_Templates::seat_depth( $t['record'] );
		if ( $J !== null && FurniC_Planner_Templates::seat_input( $adjust, $J ) === false ) {
			$out['error'] = 'seat_depth';
			return $out;
		}
		$prep = FurniC_Product_Pieces::prepare( FurniC_Planner_Templates::record( $t, $adjust ) );
		if ( ! $prep['errors'] ) {
			$prep['errors'] = FurniC_Planner_Templates::assembly( $prep['record'] );
		}
		if ( $prep['errors'] ) {
			$out['error']           = 'template';
			$out['template_errors'] = $prep['errors'];
			return $out;
		}
		if ( ! $prep['record']['composition'] ) {
			$out['error'] = 'no_piece';
			return $out;
		}/* au moins une pièce vendue */
		$out['pieces'] = count( $prep['record']['modules'] );
		$out['rows']   = $prep['record']['modules'];
		$tg            = self::template_targets( $targets );
		$out['pages']  = $tg['pages'];
		$out['total']  = $tg['total'];
		foreach ( $tg['ids'] as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				$out['targets'][] = array(
					'id'    => $id,
					'error' => 'missing',
				);
				continue;
			}
			$row = array(
				'id'      => $id,
				'name'    => $p->get_name(),
				'status'  => self::status( $p ),
				'premium' => self::has_premium( $p ),
				'error'   => '',
			);
			if ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) {
				$row['error'] = 'variation';
			} elseif ( ! current_user_can( 'edit_product', $id ) ) {
				$row['error'] = 'forbidden';
			}
			$out['targets'][] = $row;
		}
		return $out;
	}
	/** Application confirmée (une liste, ou une page d'une catégorie) ; chaque cible est contrôlée séparément. */
	static function apply( $template_id, $adjust, $targets ) {
		$pv = self::apply_preview( $template_id, $adjust, $targets );
		if ( $pv['error'] ) {
			return array(
				'done'    => array(),
				'refused' => array( array( 0, $pv['error'] ) ),
				'pages'   => $pv['pages'],
			);
		}
		$tpl     = FurniC_Planner_Templates::get( $pv['template']['id'], true );
		$record  = FurniC_Planner_Templates::record( $tpl, $adjust );
		$done    = array();
		$refused = array();
		foreach ( $pv['targets'] as $t ) {
			if ( $t['error'] ) {
				$refused[] = array( $t['id'], $t['error'] );
				continue;
			}
			$p = wc_get_product( $t['id'] );
			$r = FurniC_Product_Pieces::save( $p, $record );
			if ( is_wp_error( $r ) ) {
				$d         = $r->get_error_data();
				$refused[] = array( $t['id'], (string) ( $d['errors'][0][1] ?? 'number' ) );
				continue;
			}
			/* type de meuble du modèle (angle, U, droit, ensemble…) seulement si le produit
			   n'en a pas : le chat et l'encombrement suivent la forme */
			/* 2.0.0-rc1 (séparation, D6b) : action « modèle appliqué » ; le chat y écrit son type de meuble */
			if ( function_exists( 'do_action' ) ) {
				do_action( 'furnic_planner_template_applied', $p, $tpl );
			}
			$done[] = $t['id'];
		}
		return array(
			'done'    => $done,
			'refused' => $refused,
			'pages'   => $pv['pages'],
		);
	}

	/* ---------- gestionnaires (admin-post / AJAX) ---------- */
	static function post_apply() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_APPLY ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$r = self::apply( $_POST['template'] ?? '', self::adjust_input( FurniC_Planner_Input::adjust( wp_unslash( $_POST['adjust'] ?? array() ) ) ),
			array( 'ids' => $_POST['targets'] ??
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			array() ) );
		if ( $r['refused'] ) {
			set_transient( 'furnic_pieces_refused_' . get_current_user_id(), $r['refused'], 600 );
		}
		/* 2.3.8 : application lancée depuis le parcours « Commencer » (étape 2) → retour à son étape 3 */
		wp_safe_redirect( self::apply_return( count( $r['done'] ), count( $r['refused'] ), ! empty( $_POST['furnic_start'] ) ) );
		exit;
	}
	/** Adresse après la confirmation d'un modèle : liste des pièces, ou étape 3 du parcours « Commencer » si $wizard. */
	static function apply_return( $done, $refused, $wizard ) {
		return $wizard ? FurniC_Planner_Start::after_apply( $done, $refused ) : self::url(
			array(
				'applied' => (int) $done,
				'refused' => (int) $refused,
			)
		);
	}
	/** Application à une catégorie, page par page (paquets) : appelée en boucle par l'écran. */
	static function ajax_apply() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_ajax_nonce'] ) &&
			is_string( $_POST['_ajax_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_ajax_nonce'] ) ) : '',
			self::NONCE_APPLY ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Verification refused: reload the page.',
				'furniconcierge-room-planner' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$raw    = is_string( $_POST['adjust'] ?? null ) ? trim( wp_unslash( $_POST['adjust'] ) ) : '';
		$adjust = $raw === '' ? array() : FurniC_Planner_Input::adjust_json( $raw );/* 2.3.15 : JSON borné et nettoyé */
		$page   = max( 1, self::id( $_POST['page'] ?? 1 ) ?:
			1 );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! is_array( $adjust ) ) {
			wp_send_json_success(
				array(
					'done'     => 0,
					'refused'  => array( self::reason( 'template' ) ),
					'finished' => true,
				)
			);/* ajustements illisibles → rien appliqué, raison donnée */
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$r    = self::apply(
			$_POST['template'] ?? '',
			self::adjust_input( $adjust ),
			array(
				'cat'  => $_POST['cat'] ?? 0,
				'page' => $page,
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			)
		);
		$refused = array();
		foreach ( $r['refused'] as $x ) {
			$t         = $x[0] ? wc_get_product( (int) $x[0] ) : null;
			/* translators: 1: product name, 2: reason the product was refused */
			$refused[] = $t ? sprintf(__( '%1$s: %2$s',
				'furniconcierge-room-planner' ), $t->get_name(), self::reason( $x[1] ) ) : self::reason( $x[1] );
		}
		wp_send_json_success(
			array(
				'done'     => count( $r['done'] ),
				'refused'  => $refused,
				'finished' => $page >= $r['pages'],
			)
		);
	}
	/** Modèles du marchand : enregistrer depuis un produit prêt, renommer, supprimer. */
	static function post_template() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_TEMPLATE ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$op   = is_string( $_POST['op'] ?? null ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$name = is_string( $_POST['name'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$id   = self::tpl_id( $_POST['template'] ??
			'' );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		if ( $op === 'save' ) {
			$pid = self::id( $_POST['product'] ?? 0 );
			$p   = $pid ? wc_get_product( $pid ) : null;
			$err = ! $p ? 'missing' : ( ! current_user_can( 'edit_product', $pid ) ? 'forbidden' : (
				self::status( $p )['status'] !== 'ready' ? 'source' : FurniC_Planner_Templates::save_from_product( $p, $name ) ) );
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}
		elseif ( $op === 'rename' ) {
			$err = FurniC_Planner_Templates::rename( $id, $name );
		} elseif ( $op === 'delete' ) {
			$err = FurniC_Planner_Templates::delete( $id );
		} else {
			$err = 'missing';
		}
		wp_safe_redirect(
			self::url(
				array(
					'templates' => 1,
					'tpl'       => $err === '' ? 'ok' : $err,
				)
			)
		);
		exit;
	}
	static function post_copy() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_COPY ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		$r = self::copy( $_POST['source'] ?? 0, $_POST['targets'] ?? // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
			array() );
		if ( $r['refused'] ) {
			set_transient( 'furnic_pieces_refused_' . get_current_user_id(), $r['refused'], 600 );
		}
		wp_safe_redirect(
			self::url(
				array(
					'copied'  => count( $r['done'] ),
					'refused' => count( $r['refused'] ),
				)
			)
		);
		exit;
	}
	static function post_revert() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_REVERT ) ) ) {
			wp_die( esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ), '',
				array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$id  = self::id( $_POST['product'] ?? 0 );
		$err = self::revert( $id );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		wp_safe_redirect(
			self::url(
				array(
					'product'  => $id,
					'reverted' => $err === '' ? '1' : $err,
				)
			)
		);
		exit;
	}
	static function ajax_count() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_ajax_nonce'] ) &&
			is_string( $_POST['_ajax_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_ajax_nonce'] ) ) : '',
			self::NONCE_COUNT ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Verification refused: reload the page.',
				'furniconcierge-room-planner' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		wp_send_json_success( self::count_batch( $_POST['page'] ??
			1 ) );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}

	/* ---------- affichage ---------- */
	/**
	 * Écran « Pièces du simulateur ». 1.9.0-rc9 (maquette validée, verification/maquettes/pieces-simulateur-v1.html)
	 * : design de l'écran Paramètres (en-tête, cartes) ; fiche d'un produit en rubriques (Pièces, Ajouter une pièce,
	 * Éditeur visuel, Modèles prêts à poser, Outils). Mêmes actions et mêmes gestionnaires qu'avant : seule la
	 * présentation change.
	 */
	static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$U = 'FurniC_Planner_Admin_UI';
		echo '<div class="wrap furnic-settings furnic-pieces"><div class="furnic-sh">';
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- paramètre d'affichage de l'administration (aucune écriture) ; validé par id() ou une liste fermée, sortie échappée.
		$view = isset( $_GET['csv'] ) ? 'csv' : ( isset( $_POST['furnic_pieces_apply_preview'] ) ? 'apply' : ( (
			isset( $_GET['template'] ) || isset( $_POST['furnic_pieces_template_targets'] ) ) ? 'template' : (
			isset( $_GET['templates'] ) ? 'templates' : ( isset( $_POST['furnic_pieces_preview'] ) ? 'preview' :
			( isset( $_GET['product'] ) ? 'product' :
			'list' ) ) ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- paramètre d'affichage de l'administration (aucune écriture) ; validé par id() ou une liste fermée, sortie échappée.
		if ( $view === 'product' ) {
			self::render_product( self::id( $_GET['product'] ) );
			echo '</div></div>';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			return;
		}
		$U::header( __( 'ROOM PLANNER · PIECES', 'furniconcierge-room-planner' ), __( 'Simulator pieces',
			'furniconcierge-room-planner' ), $view === 'list' ? esc_html__(
			'The pieces of each product, used by the 2D simulator, the chat and the quotes.', 'furniconcierge-room-planner' ) :
			'<a href="' . esc_url( self::url() ) . '">← ' . esc_html__( 'Back to the list', 'furniconcierge-room-planner' ) .
			'</a>' );
		self::notices();
		if ( $view === 'list' ) {
			self::render_list();
			echo '</div></div>';
			return;
		}
		$U::card_open();
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- paramètre d'affichage de l'administration (aucune écriture) ; validé par id() ou une liste fermée, sortie échappée.
		if ( $view === 'csv' ) {
			FurniC_Planner_CSV::render_page();
		} elseif ( $view === 'apply' ) {
			self::render_apply_preview();
		} elseif ( $view === 'template' ) {
			self::render_template( self::tpl_id( $_GET['template'] ?? ( $_POST['template'] ?? '' ) ) );
		} elseif ( $view === 'templates' ) {
			self::render_templates();
		} else {
			self::render_preview();
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}
		$U::card_close();
		echo '</div></div>';
	}
	/** Résultats des actions groupées (copie, retour aux données de la fiche, application d'un modèle). */
	static function notices() {
		$notice = function ( $t, $ok = true ) {
			echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-warning' ) . '"><p>' . esc_html( $t ) . ( $ok ? '' :
				wp_kses( FurniC_Docs::what_to_do( FurniC_Docs_Admin::slug() ), FurniC_Docs::allowed_html() ) )/* 2.3.13 */ . '</p></div>';
		};
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- avis après redirection (aucune écriture) ; nombre passé par absint(), sortie échappée.
		if ( isset( $_GET['copied'] ) ) {
			/* translators: %d: products */
			$notice( sprintf( __( 'Pieces copied to %d product(s).',
				'furniconcierge-room-planner' ),
				absint( $_GET['copied'] ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$refused = get_transient( 'furnic_pieces_refused_' . get_current_user_id() );
			if ( is_array( $refused ) && $refused ) {
				delete_transient( 'furnic_pieces_refused_' . get_current_user_id() );
				echo '<div class="notice notice-warning"><p>' .esc_html( sprintf(
					/* translators: %d: products */
					__( '%d product(s) refused.', 'furniconcierge-room-planner' ), count( $refused ) ) ) . '</p><ul>';
				foreach ( $refused as $x ) {
					$t = wc_get_product( (int) ( $x[0] ?? 0 ) );
					/* translators: 1: product name, 2: reason */
					echo '<li>' . esc_html( sprintf( __( '%1$s: %2$s',
						'furniconcierge-room-planner' ), $t ? $t->get_name() : '#' . (int) ( $x[0] ?? 0 ),
						self::reason( (string) ( $x[1] ?? '' ) ) ) ) . '</li>';
				}
				echo '</ul></div>';
			}
		}
		/* seuls des codes connus sont affichés (pas d'avis forgé par l'adresse) */
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- paramètre d'affichage de l'administration (aucune écriture) ; validé par id() ou une liste fermée, sortie échappée.
		if ( isset( $_GET['reverted'] ) && is_string( $_GET['reverted'] ) && in_array( sanitize_key( wp_unslash( $_GET['reverted'] ) ), array( '1',
			'missing', 'forbidden' ), true ) ) {
			$r = sanitize_key( wp_unslash( $_GET['reverted'] ) );
			$notice( $r === '1' ? __( 'The simulator pieces were deleted.', 'furniconcierge-room-planner' ) : self::reason( $r ),
				$r === '1' );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- avis après redirection (aucune écriture) ; nombre passé par absint(), sortie échappée.
		if ( isset( $_GET['applied'] ) ) {
			/* translators: %d: products */
			$notice( sprintf( __( 'Template applied to %d product(s).',
				'furniconcierge-room-planner' ),
				absint( $_GET['applied'] ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$refused = get_transient( 'furnic_pieces_refused_' . get_current_user_id() );
			if ( is_array( $refused ) && $refused ) {
				delete_transient( 'furnic_pieces_refused_' . get_current_user_id() );
				echo '<div class="notice notice-warning"><ul>';
				foreach ( $refused as $x ) {
					$t = $x[0] ? wc_get_product( (int) $x[0] ) : null;
					/* translators: 1: product name, 2: reason */
					echo '<li>' . esc_html( $t ? sprintf( __( '%1$s: %2$s',
								'furniconcierge-room-planner' ), $t->get_name(), self::reason( (string) ( $x[1] ?? '' ) ) ) :
								self::reason( (string) ( $x[1] ?? '' ) ) ) . '</li>';
				}
				echo '</ul></div>';
			}
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- paramètre d'affichage de l'administration (aucune écriture) ; validé par id() ou une liste fermée, sortie échappée.
		if ( isset( $_GET['tpl'] ) && is_string( $_GET['tpl'] ) && in_array( sanitize_key( wp_unslash( $_GET['tpl'] ) ), array( 'ok', 'missing', 'source',
			'name', 'too_many_templates', 'forbidden' ), true ) ) {
			$t = sanitize_key( wp_unslash( $_GET['tpl'] ) );
			$notice( $t === 'ok' ? __( 'Templates updated.', 'furniconcierge-room-planner' ) :
				self::reason( $t ),
				$t === 'ok' );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}
	}
	static function render_list() {
		$U     = 'FurniC_Planner_Admin_UI';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- paramètre d'affichage de l'administration (aucune écriture) ; validé par id() ou une liste fermée, sortie échappée.
		$s     = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$cat   = self::id( $_GET['cat'] ?? 0 );
		$paged = max( 1, self::id( $_GET['paged'] ??
			1 ) );
		$all   = ! empty( $_GET['all'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		/* 2.3.0 : par défaut, produits des catégories du simulateur (réglages, familles d'exemples) et produits déjà réglés ;
		   « tout le catalogue » sur demande, ou si aucune catégorie n'est réglée */
		$scope = $all ? null : self::list_scope();
		$query = array(
			's'        => $s,
			'cat'      => $cat,
			'paged'    => $paged,
			'per_page' => 25,
		);
		if ( $scope !== null ) {
			$query['in'] = $scope['ids'];
		}
		$list = self::product_ids( $query );
		echo '<p class="furnic-pieces-toolbar"><a class="button button-primary" href="' .
			esc_url( self::url( array( 'templates' => 1 ) ) ) . '">' . esc_html__( 'Piece templates',
			'furniconcierge-room-planner' ) . '</a> <a class="button" href="' . esc_url( self::url( array( 'csv' => 1 ) ) ) .
			'">' . esc_html__( 'CSV import and export', 'furniconcierge-room-planner' ) . '</a> <a class="button" href="' .
			esc_url( FurniC_Planner_Standard::url() ) . '">' . esc_html__( 'Standard pieces', 'furniconcierge-room-planner' ) .
			'</a></p>';
		$U::card_open( __( 'Products', 'furniconcierge-room-planner' ), __(
			'At most 30 distinct seat references per product: beyond that, the simulator does not show the pieces.',
			'furniconcierge-room-planner' ) );
		echo '<div class="furnic-pieces-toolbar"><form method="get" class="furnic-pieces-filter"><input type="hidden" name="page" value="' .
			esc_attr( self::SLUG ) . '"><label class="screen-reader-text" for="furnic-pieces-s">' . esc_html__( 'Search',
			'furniconcierge-room-planner' ) . '</label><input type="search" id="furnic-pieces-s" name="s" value="' .
			esc_attr( $s ) . '" placeholder="' . esc_attr__( 'Search', 'furniconcierge-room-planner' ) . '"> ';
		if ( $all ) {
			echo '<input type="hidden" name="all" value="1">';
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			) + ( $scope !== null ? array( 'include' => $scope['cats'] ? $scope['cats'] : array( 0 ) ) : array() )
		);
		echo '<label class="screen-reader-text" for="furnic-pieces-cat">' . esc_html__( 'All categories',
			'furniconcierge-room-planner' ) . '</label><select id="furnic-pieces-cat" name="cat"><option value="0">' .
			esc_html__( 'All categories', 'furniconcierge-room-planner' ) . '</option>';
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			if ( is_object( $t ) ) {
				echo '<option value="' . (int) $t->term_id . '"' . selected( $cat, (int) $t->term_id, false ) . '>' .
					esc_html( $t->name ) . '</option>';
			}
		}
		echo '</select> <button class="button">' . esc_html__( 'Filter', 'furniconcierge-room-planner' ) . '</button></form>';
		/* 2.3.0 : périmètre de la liste */
		echo '<p class="description" style="width:100%">' . ( $scope !== null ? esc_html__(
			'Products of the simulator categories (settings) and products that already have pieces.',
			'furniconcierge-room-planner' ) . ' <a href="' . esc_url( self::url( array( 'all' => 1 ) + ( $s !== '' ? array( 's' => $s ) : array() ) ) ) . '">' . esc_html__(
			'Show the whole catalog', 'furniconcierge-room-planner' ) . '</a>' : esc_html__( 'Whole catalog.',
			'furniconcierge-room-planner' ) . ( $all ? ' <a href="' . esc_url( self::url() ) . '">' . esc_html__(
			'Back to the simulator categories', 'furniconcierge-room-planner' ) . '</a>' : '' ) ) . '</p>';
		echo '<span><button type="button" class="button" id="furnic-pieces-count">' . esc_html__( 'Count ready products',
			'furniconcierge-room-planner' ) .
			'</button> <span id="furnic-pieces-count-result" role="status" aria-live="polite"></span></span></div>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE_PREVIEW );
		echo '<table class="widefat striped furnic-pieces-list"><thead><tr><td class="check-column"></td><th>' .
			esc_html__( 'Product', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'SKU',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Pieces', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'Status', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Source',
			'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
		foreach ( $list['ids'] as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$st = self::status( $p );
			echo '<tr><th class="check-column"><input type="checkbox" name="targets[]" value="' . (int) $id . '" aria-label="' .
				/* translators: %s: product name */
				esc_attr( sprintf( __( 'Select %s', 'furniconcierge-room-planner' ), $p->get_name() ) ) . '"></th><td><a href="' .
				esc_url( self::url( array( 'product' => $id ) ) ) . '">' . esc_html( $p->get_name() ) . '</a></td><td>' .
				esc_html( (string) $p->get_sku() ) . '</td><td>' . (int) $st['pieces'] .
				'</td><td><span class="furnic-pieces-status is-' . esc_attr( $st['status'] ) . '">' .
				esc_html( self::status_label( $st['status'] ) ) . '</span></td><td>' .
				esc_html( self::source_label( $st['source'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $list['pages'] > 1 ) {
			$base = array(
				's'   => $s,
				'cat' => $cat,
			) + ( $all ? array( 'all' => 1 ) : array() );
			echo '<p class="furnic-pieces-pages">';
			if ( $paged > 1 ) {
				echo '<a class="button" href="' . esc_url( self::url( $base + array( 'paged' => $paged - 1 ) ) ) . '">' .
					esc_html__( 'Previous', 'furniconcierge-room-planner' ) . '</a> ';
			}
			/* translators: 1: page, 2: pages */
			echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'furniconcierge-room-planner' ), $paged, $list['pages'] ) );
			if ( $paged < $list['pages'] ) {
				echo ' <a class="button" href="' . esc_url( self::url( $base + array( 'paged' => $paged + 1 ) ) ) . '">' .
					esc_html__( 'Next', 'furniconcierge-room-planner' ) . '</a>';
			}
			echo '</p>';
		}
		echo '<h3 class="furnic-pieces-subtitle">' . esc_html__( 'Actions on the ticked products',
			'furniconcierge-room-planner' ) . '</h3>';
		echo wp_kses( $U::row( __( 'Copy pieces', 'furniconcierge-room-planner' ),
			'<span class="furnic-pieces-inline"><label for="furnic-pieces-source">' . esc_html__( 'Copy pieces from product ID',
			'furniconcierge-room-planner' ) . '</label> <input type="number" min="1" id="furnic-pieces-source" name="source">' .
			$U::product_search( 'furnic-pieces-source' ) . ' <button class="button" name="furnic_pieces_preview" value="1">' .
			esc_html__( 'Copy to the selected products', 'furniconcierge-room-planner' ) . '</button></span>' ),
			FurniC_Planner_Admin_UI::allowed_html() );
		/* rc103 : appliquer un modèle aux produits cochés */
		$opts = '';
		foreach ( self::template_list() as $id => $name ) {
			$opts .= '<option value="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</option>';
		}
		echo wp_kses( $U::row( __( 'Template', 'furniconcierge-room-planner' ),
			'<span class="furnic-pieces-inline"><label class="screen-reader-text" for="furnic-pieces-template-pick">' .
			esc_html__( 'Template', 'furniconcierge-room-planner' ) .
			'</label><select id="furnic-pieces-template-pick" name="template">' . $opts .
			'</select> <button class="button" name="furnic_pieces_template_targets" value="1">' . esc_html__(
			'Apply a template to the selected products', 'furniconcierge-room-planner' ) . '</button></span>' ),
			FurniC_Planner_Admin_UI::allowed_html() );
		echo '</form>';
		$U::card_close();
	}
	/** Affiche l'aperçu de la copie des pièces d'un produit source ($_POST source) vers les produits cochés ($_POST targets).
	   Rien n'est écrit : tableau avant / après par produit, puis formulaire de confirmation signé pour les produits acceptés.
	   Nonce invalide, aucune cible ou source refusée : message et retour à la liste. */
	static function render_preview() {
		$back = '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to the list',
			'furniconcierge-room-planner' ) . '</a></p>';
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_PREVIEW ) ) ) {
			echo '<p>' . esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ) . '</p>';
			return;
		}
		$targets = self::ids( $_POST['targets'] ?? // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
			array() );
		echo '<h2>' . esc_html__( 'Copy preview', 'furniconcierge-room-planner' ) . '</h2>';
		if ( ! $targets ) {
			echo wp_kses( '<p>' . esc_html__( 'No product selected.', 'furniconcierge-room-planner' ) . '</p>' . $back,
				FurniC_Planner_Admin_UI::allowed_html() );
			return;
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$pv = self::copy_preview( $_POST['source'] ?? 0,
			$targets );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( $pv['error'] ) {
			echo '<p>' . esc_html( self::reason( $pv['error'] ) ) . '</p>';
			if ( $pv['source_errors'] ) {
				echo '<ul>';
				foreach ( array_slice( $pv['source_errors'], 0, 10 ) as $e ) {
					echo '<li>' . esc_html( self::error_text( $e ) ) . '</li>';
				}
				echo '</ul>';
			}
			echo wp_kses( $back, FurniC_Planner_Admin_UI::allowed_html() );
			return;
		}
		/* translators: %s: product name */
		echo '<p>' . esc_html( sprintf( __( 'Source: %s', 'furniconcierge-room-planner' ), $pv['source']['name'] ) ) . '</p>';
		echo '<p class="furnic-pieces-limit">' . esc_html__(
			'The pieces and the sold composition of each product below will be replaced by those of the source (simulator, chat and quotes). The product sheet (extension) data is not modified.',
			'furniconcierge-room-planner' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Current pieces', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'After the copy', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'State',
			'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
		$ok = 0;
		foreach ( $pv['targets'] as $t ) {
			if ( ! $t['error'] ) {
				$ok++;
			}
			$state = $t['error'] ? self::reason( $t['error'] ) : ( ! empty( $t['replaces'] ) ? __( 'Will be replaced',
					'furniconcierge-room-planner' ) : __( 'Will be added', 'furniconcierge-room-planner' ) );
			echo '<tr><td>' . esc_html( $t['name'] ?? ( '#' . $t['id'] ) ) . '</td><td>' . ( isset( $t['status'] ) ?
					(int) $t['status']['pieces'] . ' (' . esc_html( self::source_label( $t['status']['source'] ) ) . ')' : '—' ) .
					'</td><td>' . (int) ( $t['after'] ?? 0 ) . '</td><td>' . esc_html( $state ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $ok ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
				'"><input type="hidden" name="action" value="furnic_pieces_copy"><input type="hidden" name="source" value="' .
				(int) $pv['source']['id'] . '">';
			foreach ( $pv['targets'] as $t ) {
				if ( ! $t['error'] ) {
					echo '<input type="hidden" name="targets[]" value="' . (int) $t['id'] . '">';
				}
			}
			wp_nonce_field( self::NONCE_COPY );
			echo '<p><button class="button button-primary">' . esc_html__( 'Confirm the copy', 'furniconcierge-room-planner' ) .
				'</button> <a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Cancel',
				'furniconcierge-room-planner' ) . '</a></p></form>';
		} else {
			echo wp_kses( $back, FurniC_Planner_Admin_UI::allowed_html() );
		}
	}
	/** Affiche la fiche des pièces d'un produit ($id) : état, liste des pièces, avis de la dernière action, édition, outils.
	   Les actions d'écriture n'apparaissent que si le produit est modifiable (pas une variante, droit sur le produit).
	   Produit introuvable : simple message. */
	static function render_product( $id ) {
		$p = $id ? wc_get_product( $id ) : null;
		$U = 'FurniC_Planner_Admin_UI';
		if ( ! $p ) {
			$U::header( __( 'ROOM PLANNER · PIECES', 'furniconcierge-room-planner' ), __( 'Simulator pieces',
				'furniconcierge-room-planner' ), '<a href="' . esc_url( self::url() ) . '">← ' . esc_html__( 'Back to the list',
				'furniconcierge-room-planner' ) . '</a>' );
			echo '<p>' . esc_html__( 'Product not found.', 'furniconcierge-room-planner' ) . '</p>';
			return;
		}
		/* rc105 : résultat de la dernière action sur une pièce ; pièces modifiables (pas une variante, droit sur le
		   produit) */
		$editable = ! ( is_callable( array( $p, 'is_type' ) ) && $p->is_type( 'variation' ) ) &&
			current_user_can( 'edit_product', $p->get_id() );
		$flash    = FurniC_Planner_Piece_Editor::flash( $p->get_id() );
		$st       = self::status( $p );
		$modular  = FurniC_Product_Pieces::modular( $p );
		$raw      = FurniC_Product_Pieces::modules( $p );
		$rows     = array();
		foreach ( is_array( $raw ) ? array_slice( $raw, 0, FurniC_Product_Pieces::limit( 'pieces' ) ) : array() as $r ) {
			if ( is_array( $r ) ) {
				$rows[] = $r;
			}
		}
		$info = '<span class="furnic-pieces-status is-' . esc_attr( $st['status'] ) . '">' .
			/* translators: 1: number of pieces, 2: source */
			esc_html( self::status_label( $st['status'] ) ) . '</span> ' . esc_html( sprintf( __( '%1$d piece(s) · source: %2$s',
			'furniconcierge-room-planner' ), count( $rows ), self::source_label( $st['source'] ) ) ) . ' · <a href="' .
			esc_url( self::url() ) . '">← ' . esc_html__( 'Back to the list', 'furniconcierge-room-planner' ) . '</a>';
		$U::header( __( 'ROOM PLANNER · PIECES', 'furniconcierge-room-planner' ), $p->get_name(), $info );
		self::notices();
		self::render_product_flash( $flash, $info );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- pièce à ouvrir dans le formulaire (aucune écriture) : texte libre comparé aux références du produit, sortie échappée.
		$edit   = is_string( $_GET['piece'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['piece'] ) ) : '';
		$failed = $flash &&
			$flash['errors'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$nav    = array( array( 'furnic-sec-pieces', 'dashicons-screenoptions', __( 'Pieces', 'furniconcierge-room-planner' ),
			__( 'Pieces sold by this product', 'furniconcierge-room-planner' ) ) );
		if ( $editable ) {
			array_push(
				$nav,
				array( 'furnic-sec-add', 'dashicons-plus-alt2', $edit !== '' || ( $failed && (string) $flash['ref'] !== '' ) ?
					__( 'Edit the piece', 'furniconcierge-room-planner' ) : __( 'Add a piece', 'furniconcierge-room-planner' ),
					__( 'Name, type, measures', 'furniconcierge-room-planner' ) ),
				array( 'furnic-sec-editor', 'dashicons-move', __( 'Visual editor', 'furniconcierge-room-planner' ), __(
					'Product page composition and layouts', 'furniconcierge-room-planner' ) ),
				array( 'furnic-sec-layouts', 'dashicons-layout', __( 'Ready-made layouts', 'furniconcierge-room-planner' ),
					__( 'What the customer sees', 'furniconcierge-room-planner' ) )
			);
		}
		$nav[] = array( 'furnic-sec-tools', 'dashicons-admin-tools', __( 'Tools', 'furniconcierge-room-planner' ), __(
			'Test, copy, export, simulator mode', 'furniconcierge-room-planner' ) );
		echo '<div class="furnic-sh-layout furnic-pieces-layout">';
		$U::nav( $nav, __( 'Each section is saved separately.', 'furniconcierge-room-planner' ) );
		echo '<div class="furnic-pieces-sections">';
		/* ----- Pièces ----- */
		$U::section_open( 'furnic-sec-pieces', __( 'Pieces', 'furniconcierge-room-planner' ), __(
			'The pieces sold: the simulator and the editor use these measures.', 'furniconcierge-room-planner' ) );
		foreach ( $st['reasons'] as $code ) {
			echo '<p class="furnic-pieces-limit">' . esc_html( self::reason( $code ) ) . '</p>';
		}
		/* avis et ordre proposé : pièces du simulateur d'un produit incomplet seulement (calculés ici, pas dans la liste) */
		$own    = $st['status'] === 'incomplete' && $st['source'] === 'sales' ? FurniC_Product_Pieces::own( $p ) : null;
		$notice = $own ? self::simulator_notice( $st, FurniC_Planner_Templates::simulate( $own ) ) : '';
		if ( $notice !== '' ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $notice ) . '</p></div>';
		}
		if ( $st['errors'] ) {
			$hint = $own ? FurniC_Planner_Templates::order_hint( $own ) : array();
			echo '<ul class="furnic-pieces-limit">';
			foreach ( array_merge( array_slice( $st['errors'], 0, 10 ), $hint ) as $e ) {
				echo '<li>' . esc_html( self::error_text( $e ) ) . '</li>';
			}
			echo '</ul><p>' . wp_kses( FurniC_Docs::what_to_do( 'room-planner/pieces-produit' ), FurniC_Docs::allowed_html() ) . '</p>';/* 2.3.13 */
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No piece yet: add one, or copy the pieces of another product (Tools).',
				'furniconcierge-room-planner' ) . '</p>';
		} else { /* 1.11.0-rc1 : pièces cochées → Supprimer / Dupliquer sans recharger la page (planner-pieces-admin.js,
   admin-ajax « furnic_pieces_bulk ») */
			if ( $editable ) {
				echo '<div class="furnic-pieces-bulk" data-bulk-product="' . (int) $p->get_id() . '" data-bulk-nonce="' .
					esc_attr( wp_create_nonce( FurniC_Planner_Piece_Editor::NONCE ) ) . '" data-bulk-none="' .
					esc_attr__( 'No piece selected.', 'furniconcierge-room-planner' ) . '" data-bulk-confirm="' . esc_attr__(
					'Delete the selected pieces? The product sheet (extension) data is never modified.',
					'furniconcierge-room-planner' ) . '"' . ( FurniC_Planner_Piece_Editor::premium( $p ) ? ' data-bulk-premium="' .
					esc_attr( FurniC_Planner_Piece_Editor::premium_warning() ) . '"' : '' ) . ' data-bulk-wait="' .
					esc_attr__( 'Saving…', 'furniconcierge-room-planner' ) . '" data-bulk-failed="' . esc_attr__(
					'Saving failed: reload the page and try again.', 'furniconcierge-room-planner' ) . '">'
				. '<button type="button" class="button" data-bulk="duplicate" disabled>' . esc_html__( 'Duplicate the selection',
					'furniconcierge-room-planner' ) .
					'</button> <button type="button" class="button furnic-pieces-danger" data-bulk="remove" disabled>' .
					esc_html__( 'Delete the selection', 'furniconcierge-room-planner' ) .
					'</button> <span class="furnic-pieces-bulk-count" aria-live="polite"></span><div class="furnic-pieces-bulk-result" role="status" aria-live="polite"></div></div>';
			}
			echo '<table class="furnic-pieces-table"><thead><tr>' . ( $editable ?
				'<th class="furnic-pieces-check"><input type="checkbox" data-pieces-all aria-label="' .
				esc_attr__( 'Select all pieces', 'furniconcierge-room-planner' ) . '"></th>' : '' ) .
				'<th><span class="screen-reader-text">' . esc_html__( 'Drawing', 'furniconcierge-room-planner' ) .
				'</span></th><th>' . esc_html__( 'Piece', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Measures',
				'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Sold / max', 'furniconcierge-room-planner' ) .
				'</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'furniconcierge-room-planner' ) .
				'</span></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$txt     = function ( $k ) use ( $r ) {
					return is_scalar( $r[ $k ] ?? null ) ? (string) $r[ $k ] : '';
				};
				$ignored = ( ! $modular && $txt( 'type' ) !== 'seat' ) || ( $txt( 'plan_available' ) === 'no' &&
					! absint( $txt( 'qty' ) ) );
				$why     = $ignored ? array() : self::row_reasons( $r, $modular );
				$note    = $ignored ? '<small class="furnic-pieces-muted">' . esc_html__( 'Not used by the simulator',
					'furniconcierge-room-planner' ) . '</small>' : ( $why ? '<small class="furnic-pieces-limit">' . esc_html(
					implode( ' ', array_map( array( __CLASS__, 'reason' ), $why ) ) ) . '</small>' : '' );
				echo wp_kses(
					'<tr>' . ( $editable ? '<td class="furnic-pieces-check">' . ( $txt( 'ref' ) !== '' ?
						'<input type="checkbox" name="pieces[]" value="' . esc_attr( $txt( 'ref' ) ) . '" aria-label="' . esc_attr(
						/* translators: %s: piece reference */
						sprintf(__( 'Select %s', 'furniconcierge-room-planner' ),
						$txt( 'label' ) ) ) . '">' : '' ) . '</td>' : '' ) . '<td class="furnic-pieces-art">' .
						$U::thumb( $U::row_piece( $r ) ) . '</td><td><strong>' . esc_html( $txt( 'label' ) ) . '</strong> ' . (
						$txt( 'std_id' ) !== '' ? '<span class="furnic-pieces-badge">' . esc_html__( 'standard',
						'furniconcierge-room-planner' ) . '</span>' : '' ) . '<br><small class="furnic-pieces-muted">' .
						esc_html( self::type_label( $txt( 'type' ) ) ) . '</small>' . ( $note !== '' ? '<br>' . $note : '' ) .
						'</td><td>' . esc_html( $txt( 'w' ) . ' × ' . $txt( 'd' ) . ' cm' ) . '</td><td>' . esc_html( $txt( 'qty' ) .
						' / ' . $txt( 'max' ) ) . '</td><td class="furnic-pieces-row-actions">' . ( $editable && $txt( 'ref' ) !== '' ?
						'<a href="' . esc_url(
						self::url(
							array(
								'product' => (int) $p->get_id(),
								'piece'   => rawurlencode( $txt( 'ref' ) ),
							)
						)
					) . '#furnic-piece-form">' . esc_html__(
						'Edit',
						'furniconcierge-room-planner'
					) . '</a> ' . FurniC_Planner_Piece_Editor::remove_button(
						$p,
						$txt( 'ref' )
					) : '' ) . '</td></tr>',
					FurniC_Planner_Admin_UI::allowed_html()
				);
			}
			echo '</tbody></table>';
		}
		$U::section_close();
		self::render_product_edit( $editable, $U, $edit, $failed, $flash, $p );
		/* ----- Outils ----- */
		self::render_product_tools( $U, $p, $st, $editable, $rows );
		echo '</div></div>';
	}
	/** Avis du résultat de la dernière action sur une pièce (2.1.3 : extrait de render_product(), même code) */
	private static function render_product_flash( &$flash, &$info ) {
		if ( $flash && ! $flash['errors'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html( ! empty( $flash['unchanged'] ) ? __(
				'No change: nothing was written.', 'furniconcierge-room-planner' ) :
				FurniC_Planner_Piece_Editor::op_text( (string) $flash['op'] ) ) . '</p></div>';
			$info = array();
			$asm  = array();
			foreach ( $flash['warnings'] as $w ) {
				if ( in_array( $w[1], array( 'composition_recalculated', 'classic_ignored', 'start_reset',
					'premium_copied'/* 1.11.1-rc1 */ ), true ) ) {
					$info[] = $w;
				} else {
					$asm[] = $w;
				}
			}
			foreach ( $info as $w ) {
				echo '<div class="notice notice-info"><p>' . esc_html( self::error_text( $w ) ) . '</p></div>';
			}
			if ( $asm ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'The pieces do not fit together yet:',
					'furniconcierge-room-planner' ) . '</p><ul>';
				foreach ( array_slice( $asm, 0, 10 ) as $w ) {
					echo '<li>' . esc_html( self::error_text( $w ) ) . '</li>';
				}
				echo '</ul></div>';
			}
		}
	}
	/** Section de modification d'une pièce (pièces modifiables) (2.1.3 : extrait de render_product(), même code) */
	private static function render_product_edit( &$editable, $U, &$edit, &$failed, &$flash, &$p ) {
		if ( $editable ) {
			/* ----- Ajouter / modifier une pièce ----- */
			$U::section_open( 'furnic-sec-add', $edit !== '' || ( $failed && (string) $flash['ref'] !== '' ) ?
				__( 'Edit the piece', 'furniconcierge-room-planner' ) : __( 'Add a piece', 'furniconcierge-room-planner' ), __(
				'Only the essentials: the rest is deduced from the type.', 'furniconcierge-room-planner' ) );
			FurniC_Planner_Piece_Editor::render_form( $p, $failed ? (string) $flash['ref'] : $edit, $failed &&
				is_array( $flash['input'] ) ? $flash['input'] : null, $failed ? $flash['errors'] : array() );
			$U::section_close();
			/* ----- Éditeur visuel ----- */
			$U::section_open( 'furnic-sec-editor', __( 'Visual editor', 'furniconcierge-room-planner' ), __(
				'Draw the product page composition or a layout offered to customers.', 'furniconcierge-room-planner' ) );
			FurniC_Planner_Editor::render( $p );
			$U::section_close();
			/* ----- Modèles prêts à poser ----- */
			$U::section_open( 'furnic-sec-layouts', __( 'Ready-made layouts', 'furniconcierge-room-planner' ), __(
				'The thumbnails offered to the customer above the plan. A layout that cannot be built is never shown.',
				'furniconcierge-room-planner' ) );
			FurniC_Planner_Presets::render( $p );
			$U::section_close();
		}
	}
	/** Section « Outils » de l'écran d'un produit (2.1.3 : extrait de render_product(), même code) */
	private static function render_product_tools( &$U, &$p, &$st, &$editable, &$rows ) {
		$U::section_open( 'furnic-sec-tools', __( 'Tools', 'furniconcierge-room-planner' ), __(
			'Less frequent actions, grouped.', 'furniconcierge-room-planner' ) );
		$link = get_permalink( $p->get_id() );
		if ( $link ) {
			echo wp_kses( $U::row( __( 'Test', 'furniconcierge-room-planner' ),
				'<a class="button" target="_blank" rel="noopener" href="' . esc_url( $link ) . '">' .
				esc_html__( 'Test in the simulator', 'furniconcierge-room-planner' ) . '</a>' ),
				FurniC_Planner_Admin_UI::allowed_html() );
		}
		ob_start();
		echo '<form method="post" class="furnic-pieces-inline" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE_PREVIEW );
		echo wp_kses( '<input type="hidden" name="targets[]" value="' . (int) $p->get_id() .
			'"><label for="furnic-pieces-source-one">' . esc_html__( 'Copy pieces from product ID',
			'furniconcierge-room-planner' ) .
			'</label> <input type="number" min="1" id="furnic-pieces-source-one" name="source">' .
			$U::product_search( 'furnic-pieces-source-one' ) .
			' <button class="button" name="furnic_pieces_preview" value="1">' . esc_html__( 'Preview the copy',
			'furniconcierge-room-planner' ) . '</button></form>', FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( $U::row( __( 'Copy pieces', 'furniconcierge-room-planner' ), ob_get_clean() ),
			FurniC_Planner_Admin_UI::allowed_html() );
		if ( $st['status'] === 'ready' ) {/* rc103 : enregistrer comme modèle du marchand */
			ob_start();
			echo '<form method="post" class="furnic-pieces-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
				'"><input type="hidden" name="action" value="furnic_pieces_template"><input type="hidden" name="op" value="save"><input type="hidden" name="product" value="' .
				(int) $p->get_id() . '">';
			wp_nonce_field( self::NONCE_TEMPLATE );
			echo '<label for="furnic-pieces-template-name">' . esc_html__( 'Template name', 'furniconcierge-room-planner' ) .
				'</label> <input type="text" maxlength="80" id="furnic-pieces-template-name" name="name" value="' .
				esc_attr( $p->get_name() ) . '"> <button class="button">' . esc_html__( 'Save as template',
				'furniconcierge-room-planner' ) . '</button></form>';
			echo wp_kses( $U::row( __( 'Piece template', 'furniconcierge-room-planner' ), ob_get_clean() ),
				FurniC_Planner_Admin_UI::allowed_html() );
		}
		if ( $editable ) {
			$mode = FurniC_Planner_Piece_Editor::render_mode( $p );
			if ( $mode !== '' ) {
				echo wp_kses( $U::row( __( 'Simulator mode', 'furniconcierge-room-planner' ), $mode ),
					FurniC_Planner_Admin_UI::allowed_html() );
			}
		}
		/* rc105 : export de ce produit */
		if ( $rows ) {
			echo wp_kses(
				$U::row(
					__( 'Export', 'furniconcierge-room-planner' ),
					'<a class="button" href="' . esc_url(
						add_query_arg(
							array(
								'action'   => 'furnic_pieces_csv_export',
								'product'  => (int) $p->get_id(),
								'_wpnonce' => wp_create_nonce( FurniC_Planner_CSV::NONCE_EXPORT ),
							),
							admin_url( 'admin-post.php' )
						)
					) . '">' . esc_html__(
						'Export this product (CSV)',
						'furniconcierge-room-planner'
					) . '</a> <span class="description">' . esc_html__(
						'To edit in a spreadsheet, then import again:',
						'furniconcierge-room-planner'
					) . ' <a href="' . esc_url( self::url( array( 'csv' => 1 ) ) ) . '">' . esc_html__(
						'Import a CSV file',
						'furniconcierge-room-planner'
					) . '</a></span>'/* 2.3.0 : lien vers l'import (autre page) */
				),
				FurniC_Planner_Admin_UI::allowed_html()
			);
		}
		if ( FurniC_Product_Pieces::own( $p ) && self::has_premium( $p ) ) {
			ob_start();
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-confirm="' . esc_attr__(
				'The pieces saved by the simulator for this product will be deleted. The product sheet data will be used again. Continue?',
				'furniconcierge-room-planner' ) .
				'"><input type="hidden" name="action" value="furnic_pieces_revert"><input type="hidden" name="product" value="' .
				(int) $p->get_id() . '">';
			wp_nonce_field( self::NONCE_REVERT );
			echo '<button class="button furnic-pieces-danger">' . esc_html__( 'Return to the product sheet data',
				'furniconcierge-room-planner' ) . '</button></form>';
			echo wp_kses( $U::row( __( 'Return to the sheet', 'furniconcierge-room-planner' ), ob_get_clean(), __(
				'Cancels the simulator pieces of this product (the product sheet data is never modified).',
				'furniconcierge-room-planner' ) ), FurniC_Planner_Admin_UI::allowed_html() );
		}
		$U::section_close();
	}
	/* ---------- rc103 : affichage des modèles ---------- */
	/** id => nom, modèles fournis puis modèles du marchand. */
	static function template_list() {
		$out = array();
		foreach ( FurniC_Planner_Templates::provided() as $id => $t ) {
			$out[ $id ] = $t['name'];
		}
		foreach ( FurniC_Planner_Templates::merchant() as $id => $t ) {
			$out[ $id ] = $t['name'];
		}
		return $out;
	}
	/** Données du plan miniature d'une liste de pièces. */
	static function mini_data( $rows ) {
		$mini = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$w = (float) str_replace( ',', '.', (string) ( is_scalar( $r['w'] ?? null ) ? $r['w'] : 0 ) );
			$d  = (float) str_replace( ',', '.', (string) ( is_scalar( $r['d'] ?? null ) ? $r['d'] : 0 ) );
			if ( $w > 0 && $d > 0 && $w <= 500 && $d <= 500 ) {
				$mini[] = array(
					'w'     => $w,
					'd'     => $d,
					'shape' => ( $r['plan_shape'] ?? '' ) === 'bevel' ? 'bevel' : 'rect',
					'cut_x' => (float) ( $r['plan_cut_x'] ?? 0 ),
					'cut_y' => (float) ( $r['plan_cut_y'] ?? 0 ),
					'label' => is_scalar( $r['label'] ?? null ) ? (string) $r['label'] : '',
					'ready' => true,
				);
			}
		}
		return $mini;
	}
	/** Affiche la liste des modèles de pièces : modèles fournis, puis modèles de la boutique avec « Renommer » et « Supprimer ».
	   Chaque ligne a un aperçu miniature des pièces ; le nombre maximal de modèles est rappelé. */
	static function render_templates() {
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to the list',
			'furniconcierge-room-planner' ) . '</a></p><h2>' . esc_html__( 'Piece templates', 'furniconcierge-room-planner' ) .
			'</h2>';
		echo '<p>' . esc_html__(
			'Choose a template, adjust its dimensions, then apply it to a product, to the selected products or to a whole category.',
			'furniconcierge-room-planner' ) . '</p>';
		echo '<table class="widefat striped furnic-pieces-templates"><thead><tr><th>' . esc_html__( 'Template',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Pieces', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'Source', 'furniconcierge-room-planner' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( FurniC_Planner_Templates::provided() as $id => $t ) {
			echo '<tr><td><a href="' . esc_url( self::url( array( 'template' => $id ) ) ) . '">' . esc_html( $t['name'] ) .
				'</a><figure class="furnic-pieces-mini" data-pieces="' .
				esc_attr( wp_json_encode( self::mini_data( $t['modules'] ) ) ) . '"></figure></td><td>' . count( $t['modules'] ) .
				'</td><td>' . esc_html__( 'Provided', 'furniconcierge-room-planner' ) . '</td><td></td></tr>';
		}
		foreach ( FurniC_Planner_Templates::merchant() as $id => $t ) {
			echo '<tr><td><a href="' . esc_url( self::url( array( 'template' => $id ) ) ) . '">' . esc_html( $t['name'] ) .
				'</a><figure class="furnic-pieces-mini" data-pieces="' . esc_attr(
				wp_json_encode( self::mini_data( $t['record']['modules'] ) ) ) . '"></figure></td><td>' .
				count( $t['record']['modules'] ) . '</td><td>' . esc_html__( 'Saved by the shop', 'furniconcierge-room-planner' ) .
				'</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
				'"><input type="hidden" name="action" value="furnic_pieces_template"><input type="hidden" name="op" value="rename"><input type="hidden" name="template" value="' .
				esc_attr( $id ) . '">';
			wp_nonce_field( self::NONCE_TEMPLATE );
			echo '<label class="screen-reader-text" for="furnic-tpl-' . esc_attr( $id ) . '">' . esc_html__( 'Template name',
				'furniconcierge-room-planner' ) . '</label><input type="text" maxlength="80" id="furnic-tpl-' . esc_attr( $id ) .
				'" name="name" value="' . esc_attr( $t['name'] ) . '"> <button class="button">' . esc_html__( 'Rename',
				'furniconcierge-room-planner' ) . '</button></form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-confirm="' . esc_attr__(
				'Delete this template? Products that already use its pieces keep them.', 'furniconcierge-room-planner' ) .
				'"><input type="hidden" name="action" value="furnic_pieces_template"><input type="hidden" name="op" value="delete"><input type="hidden" name="template" value="' .
				esc_attr( $id ) . '">';
			wp_nonce_field( self::NONCE_TEMPLATE );
			echo '<button class="button">' . esc_html__( 'Delete', 'furniconcierge-room-planner' ) .
				'</button></form></td></tr>';
		}
		echo '</tbody></table>';
		/* translators: %d: maximum number of templates */
		echo '<p class="description">' . esc_html( sprintf( __(
			'Save a ready product as a template from its page (at most %d templates).', 'furniconcierge-room-planner' ),
			FurniC_Product_Pieces::limit( 'templates' ) ) ) . '</p>';
	}
	/** Affiche la fiche d'un modèle de pièces ($id) : dessin à l'échelle, profondeur d'assise commune si possible,
	   champs des mesures ajustables, puis cibles (produits cochés repris si le nonce est valide, identifiants ou catégorie).
	   Le formulaire mène à l'aperçu de l'application ; rien n'est écrit ici. */
	static function render_template( $id ) {
		$t = FurniC_Planner_Templates::get( $id );
		echo '<p><a href="' . esc_url( self::url( array( 'templates' => 1 ) ) ) . '">' . esc_html__( 'Back to the templates',
			'furniconcierge-room-planner' ) . '</a></p>';
		if ( ! $t ) {
			echo '<p>' . esc_html__( 'Template not found.', 'furniconcierge-room-planner' ) . '</p>';
			return;
		}
		/* 2.1.1-rc1 (Plugin Check) : produits cochés dans la liste (formulaire signé NONCE_PREVIEW) repris seulement si le
		   nonce est valide */
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$targets = ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_PREVIEW ) ) ? self::ids( wp_unslash( $_POST['targets'] ?? array() ) ) :
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			array();
		echo '<h2>' . esc_html( $t['name'] ) . '</h2><figure class="furnic-pieces-mini" data-pieces="' . esc_attr(
			wp_json_encode( self::mini_data( $t['record']['modules'] ) ) ) . '"><figcaption>' . esc_html__(
			'Pieces drawn side by side, to scale (not assembled).', 'furniconcierge-room-planner' ) . '</figcaption></figure>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE_APPLY_PREVIEW );
		echo '<input type="hidden" name="template" value="' . esc_attr( $t['id'] ) . '">';
		/* rc104 : profondeur d'assise commune (un seul champ), ou la raison pour laquelle elle n'est pas proposée */
		$seat   = FurniC_Planner_Templates::seat_depth( $t['record'] );
		$joined = false;
		foreach ( $t['record']['modules'] as $r ) {
			if ( FurniC_Planner_Templates::connected( $r ) ) {
				$joined = true;
			}
		}
		if ( $seat !== null ) {
			[$min, $max] = FurniC_Planner_Templates::seat_bounds();
			echo '<p><label for="furnic-pieces-seat">' . esc_html__( 'Seat depth (cm)', 'furniconcierge-room-planner' ) .
				'</label> <input type="number" id="furnic-pieces-seat" ' . ( $seat >= $min && $seat <= $max ? 'min="' . (int) $min .
				'" max="' . (int) $max . '" ' : '' ) . 'step="any" style="width:6em" name="adjust[' .
				esc_attr( FurniC_Planner_Templates::SEAT ) . '][depth]" value="' . esc_attr( (string) ( 0 + $seat ) ) . '"></p>';
			/* translators: 1: minimum depth, 2: maximum depth (cm) */
			echo '<p class="description">' . esc_html( sprintf( __(
				'From %1$d to %2$d cm. All joined pieces follow it: their join depth, the depth of the ends and modules, and the corner sides (its bevel is kept). The chaise longue keeps its own length.',
				'furniconcierge-room-planner' ), $min, $max ) ) . '</p>';
		} elseif ( $joined && ( $t['record']['mode'] ?? '' ) !== 'classic' ) {
			echo '<p class="description">' . esc_html__(
				'The seat depth cannot be changed here: the joined pieces do not share one join depth, a piece other than the chaise longue is deeper than it, or a corner side differs from it.',
				'furniconcierge-room-planner' ) . '</p>';
		}
		echo '<table class="widefat striped furnic-pieces-table"><thead><tr><th>' . esc_html__( 'Name',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Type', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'Width (cm)', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Depth (cm)',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Quantity', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Maximum', 'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
		$cols = array(
			'w'   => __( 'Width (cm)', 'furniconcierge-room-planner' ),
			'd'   => __( 'Depth (cm)', 'furniconcierge-room-planner' ),
			'qty' => __( 'Quantity', 'furniconcierge-room-planner' ),
			'max' => __( 'Maximum', 'furniconcierge-room-planner' ),
		);
		/* référence littérale « @seat » : aucun champ de pièce sous la clé réservée ;
		   valeurs qui suivront la profondeur d'assise signalées */
		$follow = ' <small class="description">' . esc_html__( 'follows the seat depth', 'furniconcierge-room-planner' ) .
			'</small>';
		$all    = $t['record']['modules'];
		foreach ( $all as $r ) {
			$ref    = (string) ( $r['ref'] ?? '' );
			$can    = $ref === FurniC_Planner_Templates::SEAT ? array() : FurniC_Planner_Templates::adjustable( $r, $all,
				(string) ( $t['record']['mode'] ?? 'modular' ) );
			$fs = $seat !== null && FurniC_Planner_Templates::follows_seat( $r, $seat ) ? ( ( $r['type'] ?? '' ) === 'corner' ?
					array( 'w', 'd' ) : array( 'd' ) ) : array();
			$in = function ( $k, $min, $max ) use ( $r, $ref, $cols, $can, $fs, $follow ) {
				if ( ! in_array( $k, $can, true ) ) {
					return esc_html( is_scalar( $r[ $k ] ?? null ) ? (string) $r[ $k ] : '' ) . ( in_array( $k, $fs, true ) ?
							$follow : '' );
				}
				return '<input type="number" min="' . $min . '" max="' . $max .
						'" step="any" style="width:6em" name="adjust[' . esc_attr( $ref ) . '][' . $k . ']" value="' .
						esc_attr( is_scalar( $r[ $k ] ?? null ) ? (string) $r[ $k ] : '' ) . '" aria-label="' . esc_attr( sprintf(
						/* translators: 1: piece, 2: field */
						__( '%1$s: %2$s', 'furniconcierge-room-planner' ), is_scalar( $r['label'] ?? null ) ? (string) $r['label'] : $ref,
						$cols[ $k ] ) ) . '">';
			};
			echo wp_kses( '<tr><td>' . esc_html( (string) ( $r['label'] ?? $ref ) ) . '</td><td>' .
					esc_html( self::type_label( $r['type'] ?? '' ) ) . '</td><td>' . $in( 'w', 1, 500 ) . '</td><td>' . $in( 'd', 1,
					500 ) . '</td><td>' . $in( 'qty', 0, 20 ) . '</td><td>' . $in( 'max', 1, 99 ) . '</td></tr>',
					FurniC_Planner_Admin_UI::allowed_html() );
		}
		echo '</tbody></table><p class="description">' . esc_html__(
			'Values without a field are fixed so that the pieces still fit together.', 'furniconcierge-room-planner' ) . '</p>';
		if ( $targets ) {
			foreach ( $targets as $tid ) {
				echo '<input type="hidden" name="targets[]" value="' . (int) $tid . '">';
			}
			/* translators: %d: products */
			echo '<p>' . esc_html( sprintf( __( 'Apply to the %d selected product(s).', 'furniconcierge-room-planner' ),
				count( $targets ) ) ) . '</p>';
		} else {
			echo '<p><label for="furnic-pieces-ids">' . esc_html__( 'Product IDs (separated by commas)',
				'furniconcierge-room-planner' ) . '</label> <input type="text" id="furnic-pieces-ids" name="product_ids"></p>';
			$terms = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => false,
						)
					);
			echo '<p><label for="furnic-pieces-apply-cat">' . esc_html__( 'Or a whole category',
				'furniconcierge-room-planner' ) .
				'</label> <select id="furnic-pieces-apply-cat" name="cat"><option value="0">—</option>';
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( is_object( $term ) ) {
					echo '<option value="' . (int) $term->term_id . '">' . esc_html( $term->name ) . '</option>';
				}
			}
			echo '</select></p>';
		}
		echo '<p><button class="button button-primary" name="furnic_pieces_apply_preview" value="1">' .
				esc_html__( 'Preview the application', 'furniconcierge-room-planner' ) . '</button></p></form>';
	}
	/** Affiche l'aperçu de l'application d'un modèle ($_POST template, adjust) : produits cochés, identifiants saisis ou catégorie.
	   Rien n'est écrit : montre les pièces obtenues et l'état de chaque produit, puis le bouton de confirmation.
	   Catégorie : confirmation par paquets en AJAX ; liste de produits : formulaire admin-post signé. Nonce vérifié. */
	static function render_apply_preview() {
		$back = '<p><a class="button" href="' . esc_url( self::url( array( 'templates' => 1 ) ) ) . '">' .
			esc_html__( 'Back to the templates', 'furniconcierge-room-planner' ) . '</a></p>';
		if ( ! ( current_user_can( 'manage_woocommerce' ) && wp_verify_nonce( isset( $_POST['_wpnonce'] ) &&
			is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
			self::NONCE_APPLY_PREVIEW ) ) ) {
			echo '<p>' . esc_html__( 'Verification refused: reload the page.', 'furniconcierge-room-planner' ) . '</p>';
			return;
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; tableau ou JSON validé champ par champ avant tout enregistrement.
		$tpl    = self::tpl_id( $_POST['template'] ?? '' );
		$adjust = self::adjust_input( FurniC_Planner_Input::adjust( wp_unslash( $_POST['adjust'] ?? array() ) ) );
		$cat    = self::id( $_POST['cat'] ??
			0 );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- nonce et capacité vérifiés plus haut (wp_verify_nonce) ; valeurs validées par id() / ids() / tpl_id() ou une liste fermée.
		$ids    = self::ids( $_POST['targets'] ?? array() );
		if ( ! $ids && is_string( $_POST['product_ids'] ?? null ) ) {
			$ids = self::ids( preg_split( '/[\s,;]+/', sanitize_text_field( wp_unslash( $_POST['product_ids'] ) ), -1,
				PREG_SPLIT_NO_EMPTY ) );
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}
		$wizard  = ! empty( $_POST['furnic_start'] );/* 2.3.8 : aperçu ouvert depuis le parcours « Commencer » (nonce vérifié plus haut) */
		if ( $wizard ) {
			$back = '<p><a class="button" href="' . esc_url( FurniC_Planner_Start::url( array( 'step' => 2 ) ) ) . '">' .
				esc_html__( 'Back', 'furniconcierge-room-planner' ) . '</a></p>';
			/* le parcours applique seulement aux produits cochés : une catégorie entière (paquets en AJAX, sans retour au parcours) n'y
			   est pas acceptée → « aucun produit choisi » et retour à l'étape 2 */
			$cat = $ids ? $cat : 0;
		}
		$targets = $ids ? array( 'ids' => $ids ) : array(
			'cat'  => $cat,
			'page' => 1,
		);
		echo '<h2>' . esc_html__( 'Application preview', 'furniconcierge-room-planner' ) . '</h2>';
		if ( ! $ids && ! $cat ) {
			echo wp_kses( '<p>' . esc_html__( 'No product selected.', 'furniconcierge-room-planner' ) . '</p>' . $back,
				FurniC_Planner_Admin_UI::allowed_html() );
			return;
		}
		$pv = self::apply_preview( $tpl, $adjust, $targets );
		if ( $pv['error'] ) {
			echo '<p>' . esc_html( self::reason( $pv['error'] ) ) . '</p>';
			if ( $pv['template_errors'] ) {
				echo '<ul>';
				foreach ( array_slice( $pv['template_errors'], 0, 10 ) as $e ) {
					echo '<li>' . esc_html( self::error_text( $e ) ) . '</li>';
				}
				echo '</ul>';
			}
			echo wp_kses( $back, FurniC_Planner_Admin_UI::allowed_html() );
			return;
		}
		/* translators: 1: template, 2: pieces */
		echo '<p>' . esc_html( sprintf( __( 'Template: %1$s (%2$d piece(s)).', 'furniconcierge-room-planner' ),
			$pv['template']['name'], $pv['pieces'] ) ) . '</p>';
		/* rc104 : mesures obtenues après ajustement (angle redimensionné par la profondeur d'assise, etc.) */
		echo '<h3>' . esc_html__( 'Resulting pieces', 'furniconcierge-room-planner' ) .
			'</h3><table class="widefat striped furnic-pieces-table"><thead><tr><th>' . esc_html__( 'Name',
			'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Type', 'furniconcierge-room-planner' ) . '</th><th>' .
			esc_html__( 'Width × depth (cm)', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'Quantity',
			'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
		foreach ( $pv['rows'] as $r ) {
			$s = function ( $k ) use ( $r ) {
				return is_scalar( $r[ $k ] ?? null ) ? (string) $r[ $k ] : '';
			};
			echo '<tr><td>' . esc_html( $s( 'label' ) ) . '</td><td>' . esc_html( self::type_label( $s( 'type' ) ) ) .
				'</td><td>' . esc_html( $s( 'w' ) . ' × ' . $s( 'd' ) ) . '</td><td>' . esc_html( $s( 'qty' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="furnic-pieces-limit">' . esc_html__(
			'The pieces and the sold composition of each product below will be replaced by those of the template (simulator, chat and quotes). The product sheet (extension) data is not modified, but it is no longer used for these products.',
			'furniconcierge-room-planner' ) . '</p>';
		if ( $cat && $pv['pages'] > 1 ) {
			/* translators: 1: shown products, 2: products */
			echo '<p>' . esc_html( sprintf( __(
				'First %1$d of %2$d products of the category; all are processed in batches after confirmation.',
				'furniconcierge-room-planner' ), count( $pv['targets'] ), $pv['total'] ) ) . '</p>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'furniconcierge-room-planner' ) .
			'</th><th>' . esc_html__( 'Current pieces', 'furniconcierge-room-planner' ) . '</th><th>' . esc_html__( 'State',
			'furniconcierge-room-planner' ) . '</th></tr></thead><tbody>';
		$ok = 0;
		foreach ( $pv['targets'] as $t ) {
			if ( ! $t['error'] ) {
				$ok++;
			}
			$state = $t['error'] ? self::reason( $t['error'] ) : ( ( $t['status']['pieces'] ?? 0 ) || ! empty( $t['premium'] ) ||
					self::has_pieces( wc_get_product( (int) $t['id'] ) ) ?/* 2.3.8 : pièces propres désactivées comprises */
					__( 'Will be replaced', 'furniconcierge-room-planner' ) : __( 'Will be added', 'furniconcierge-room-planner' ) );
			echo '<tr><td>' . esc_html( $t['name'] ?? ( '#' . $t['id'] ) ) . '</td><td>' . ( isset( $t['status'] ) ?
					(int) $t['status']['pieces'] . ' (' . esc_html( self::source_label( $t['status']['source'] ) ) . ')' : '—' ) .
					'</td><td>' . esc_html( $state ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$adjFields = '';
		foreach ( $adjust as $ref => $v ) {
			foreach ( $v as $k => $x ) {
				$adjFields .= '<input type="hidden" name="adjust[' . esc_attr( $ref ) . '][' . esc_attr( $k ) . ']" value="' .
					esc_attr( $x ) . '">';
			}
		}
		if ( $cat && ! $ids ) {
			echo '<p><button type="button" class="button button-primary" data-apply-template="' . esc_attr( $tpl ) .
				'" data-apply-cat="' . (int) $cat . '" data-apply-adjust="' . esc_attr( wp_json_encode( $adjust ) ) . '">' .
				esc_html__( 'Confirm the application', 'furniconcierge-room-planner' ) . '</button> <a class="button" href="' .
				esc_url( self::url( array( 'templates' => 1 ) ) ) . '">' . esc_html__( 'Cancel', 'furniconcierge-room-planner' ) .
				'</a> <span id="furnic-pieces-apply-result" role="status" aria-live="polite"></span></p>';
			return;
		}
		if ( $ok ) {
			echo wp_kses( '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) .
				'"><input type="hidden" name="action" value="furnic_pieces_apply"><input type="hidden" name="template" value="' .
				esc_attr( $tpl ) . '">' . $adjFields . ( $wizard ? '<input type="hidden" name="furnic_start" value="1">' : '' ),
				FurniC_Planner_Admin_UI::allowed_html() );
			foreach ( $pv['targets'] as $t ) {
				if ( ! $t['error'] ) {
					echo '<input type="hidden" name="targets[]" value="' . (int) $t['id'] . '">';
				}
			}
			wp_nonce_field( self::NONCE_APPLY );
			echo '<p><button class="button button-primary">' . esc_html__( 'Confirm the application',
				'furniconcierge-room-planner' ) . '</button> <a class="button" href="' .
				esc_url( $wizard ? FurniC_Planner_Start::url( array( 'step' => 2 ) ) : self::url( array( 'templates' => 1 ) ) ) . '">' .
				esc_html__( 'Cancel', 'furniconcierge-room-planner' ) . '</a></p></form>';
		} else {
			echo wp_kses( $back, FurniC_Planner_Admin_UI::allowed_html() );
		}
	}
	/** Le produit a-t-il des données de la fiche produit (autre extension) ? */
	/** 2.0.0-rc1 (décision A1) : le produit a des données d'une autre extension (pièces, forme ou composition), lues
	   par le filtre de FurniC_Product_Pieces. */
	static function has_premium( $p ) {
		return FurniC_Product_Pieces::has_external( $p );
	}
	/** 2.3.8 : le produit a déjà des pièces qu'une application remplacerait : lignes propres, même toutes désactivées (quantité 0,
	   absentes du plan), ou données d'une autre extension. */
	static function has_pieces( $p ) {
		$own = $p ? FurniC_Product_Pieces::own( $p ) : null;
		return $p && ( ( is_array( $own ) && ! empty( $own['modules'] ) ) || (int) ( self::status( $p )['pieces'] ?? 0 ) || self::has_premium( $p ) );
	}
}
