<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 1.9.0-rc9 (« Réalise » du 2026-11-18, maquette verification/maquettes/pieces-simulateur-v1.html) : présentation
 * commune des écrans « Pièces du simulateur » et « Pièces standards » au design de l'écran Paramètres (classes
 * .furnic-sh ; 2.0.0-rc5 : feuille de la 2D planner-admin.css), vignettes dessinées des pièces (même dessin que
 * l'image du devis : FurniC_Plan_Symbols), champs communs du formulaire de pièce (type en vignettes, côté de
 * l'accoudoir) et règle générale qui déduit les raccords et le biseau du type. Aucune donnée n'est écrite ici.
 */
final class FurniC_Planner_Admin_UI {
	/** Types proposés dans le formulaire (ordre d'affichage) ; « other » seulement si la pièce l'a déjà. */
	const TYPES = array( 'seat', 'end', 'middle', 'corner', 'dormeuse', 'coffee' );

	/* ---------- règle générale : raccords et biseau déduits du type ---------- */
	/** Raccords d'une pièce selon son type ; $arm = côté de l'accoudoir (L / R) pour une extrémité ou une méridienne
	   (raccord de l'autre côté). */
	/**
	 * Raccords d'une pièce saisie dans le formulaire allégé. Pièce « sans raccord
	 * » cochée → none ; même type qu'avant → raccords enregistrés gardés (seul le côté de l'accoudoir d'une
	 * extrémité ou d'une méridienne peut changer) ; nouvelle pièce ou type changé → déduits du type.
	 */
	static function ports_from_form( $type, $arm, $free, $prevType, $prevPorts ) {
		if ( $free ) {
			return 'none';
		}
		if ( $prevType !== '' && $prevType === $type && $prevPorts !== '' ) {
			if ( in_array( $type, array( 'end', 'dormeuse' ), true ) && in_array( $prevPorts, array( 'L', 'R' ), true ) ) {
				return self::ports_for( $type, $arm, $prevPorts );
			}
			if ( $prevPorts !== 'none' ) {
				return $prevPorts;
			}
		}
		return self::ports_for( $type, $arm, $prevPorts === 'none' ? '' : $prevPorts );
	}
	static function ports_for( $type, $arm, $prev = '' ) {
		switch ( $type ) {
			case 'seat':
			return 'none';
			case 'middle':
			case 'coffee':
			return 'LR';
			case 'corner':
			return 'BR';
			case 'end':
			case 'dormeuse':
			if ( $arm === 'L' ) {
				return 'R';
			}
			if ( $arm === 'R' ) {
				return 'L';
			}
			return in_array( $prev, array( 'L', 'R' ), true ) ? $prev : 'R';
		}
		return $prev !== '' ? $prev : 'none';
	}
	/** Côté de l'accoudoir lu sur les raccords (L / R) ; '' si sans objet. */
	static function arm_of( $ports ) {
		return $ports === 'R' ? 'L' : ( $ports === 'L' ? 'R' : '' );
	}
	/** Biseau d'un angle : largeur − raccord et profondeur − raccord (comme les pièces standards) ; sinon forme droite. */
	static function bevel_for( $type, $w, $d, $join ) {
		$w    = (float) $w;
		$d    = (float) $d;
		$join = (float) $join;
		if ( $type === 'corner' && $join > 0 && $w - $join > 0 && $d - $join > 0 ) {
			return array(
				'shape' => 'bevel',
				'cut_x' => $w - $join,
				'cut_y' => $d - $join,
			);
		}
		return array(
			'shape' => 'rect',
			'cut_x' => 0,
			'cut_y' => 0,
		);
	}
	static function num( $v ) {
		$v = str_replace( ',', '.', trim( (string) $v ) );
		return is_numeric( $v ) ? 0 + $v : null;
	}

	/* ---------- cadre « Paramètres » ---------- */
	/** En-tête : surtitre, titre, ligne d'information (HTML déjà échappé), badge de version. */
	static function header( $eyebrow, $title, $info = '' ) {
		echo wp_kses( '<div class="furnic-sh-header"><div><p class="furnic-sh-eyebrow">' . esc_html( $eyebrow ) . '</p><h1>' .
			esc_html( $title ) . '</h1>' . ( $info !== '' ? '<p>' . $info . '</p>' : '' ) .
			'</div>' . FurniC_Docs_Admin::guide()/* 2.3.13 */ . '<span class="furnic-sh-version">v' . esc_html( FurniC_Planner_Admin::version() )/* 2.0.0-rc5 (D10) */ .
			'</span></div>', FurniC_Planner_Admin_UI::allowed_html() );
		echo wp_kses( '<svg class="furnic-sh-defs" width="0" height="0" aria-hidden="true" focusable="false"><defs>' .
			FurniC_Plan_Symbols::defs() . '</defs></svg>', FurniC_Planner_Admin_UI::allowed_html() );
	}
	/** Menu des rubriques : [[id, dashicon, titre, sous-titre]…] ; chaque rubrique = section#id. */
	static function nav( $items, $note = '' ) {
		echo '<aside class="furnic-sh-sidebar"><nav class="furnic-pieces-nav" aria-label="' . esc_attr__( 'Sections',
			'furniconcierge-room-planner' ) . '">';
		foreach ( $items as $i => [$id, $icon, $title, $sub] ) {
			echo '<a href="#' . esc_attr( $id ) . '"' . ( $i === 0 ? ' aria-current="page"' : '' ) . ' data-section="' .
				esc_attr( $id ) . '"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span><span><strong>' .
				esc_html( $title ) . '</strong><small>' . esc_html( $sub ) . '</small></span></a>';
		}
		echo '</nav>' . ( $note !== '' ? '<p>' . esc_html( $note ) . '</p>' : '' ) . '</aside>';
	}
	static function section_open( $id, $title, $desc = '' ) {
		echo '<section class="furnic-sh-main furnic-pieces-section" id="' . esc_attr( $id ) .
			'"><div class="furnic-sh-section-header"><h2>' . esc_html( $title ) . wp_kses( FurniC_Docs_Admin::section( $id ), FurniC_Docs::allowed_html() )/* 2.3.13 */ . '</h2>' . ( $desc !== '' ? '<p>' .
			esc_html( $desc ) . '</p>' : '' ) . '</div><div class="furnic-sh-content">';
	}
	static function section_close() {
		echo '</div></section>';
	}
	/** Carte simple (écrans sans rubriques). */
	static function card_open( $title = '', $desc = '' ) {
		echo '<div class="furnic-sh-main furnic-pieces-card">' . ( $title !== '' ?
			'<div class="furnic-sh-section-header"><h2>' . esc_html( $title ) . '</h2>' . ( $desc !== '' ? '<p>' .
			esc_html( $desc ) . '</p>' : '' ) . '</div>' : '' ) . '<div class="furnic-sh-content">';
	}
	static function card_close() {
		echo '</div></div>';
	}

	/* ---------- vignettes dessinées ---------- */
	/** SVG d'une pièce vue de dessus (même dessin que l'image du devis). $p : type, w, d, ports ('' = aucun), join,
	   shape, cut_x, cut_y, seats. */
	static function thumb( $p, $size = 46 ) {
		$w = (float) ( $p['w'] ?? 0 );
		$d = (float) ( $p['d'] ?? 0 );
		if ( $w <= 0 || $d <= 0 || $w > 500 || $d > 500 ) {
			return '';
		}
		$p = array_merge(
			array(
				'type'  => 'other',
				'ports' => '',
				'join'  => 0,
				'shape' => 'rect',
				'cut_x' => 0,
				'cut_y' => 0,
			),
			$p,
			array(
				'w' => $w,
				'd' => $d,
			)
		);
		if ( $p['ports'] === 'none' ) {
			$p['ports'] = '';
		}
		$pts = array( array( 0, 0 ), array( $w, 0 ) );
		if ( $p['shape'] === 'bevel' && (float) $p['cut_x'] > 0 && (float) $p['cut_y'] > 0 ) {
			$pts[] = array( $w, $d - (float) $p['cut_y'] );
			$pts[] = array( $w - (float) $p['cut_x'], $d );
		} else {
			$pts[] = array( $w, $d );
		}
		$pts[]   = array( 0, $d );
		$k        = $size / max( $w, $d );
		$poly     = implode(
			' ',
			array_map(
				function ( $v ) {
					return $v[0] . ',' . $v[1];
				},
				$pts
			)
		);
		static $n = 0;
		$clip     = 'furnic-thumb-clip-' . ( ++$n );/* dessin découpé à la forme (biseau), comme le simulateur */
		return '<svg class="furnic-pieces-thumb" width="' . (int) round( $w * $k + 4 ) . '" height="' .
			(int) round( $d * $k + 4 ) . '" viewBox="-2 -2 ' . ( $w + 4 ) . ' ' . ( $d + 4 ) .
			'" aria-hidden="true" focusable="false"><defs><clipPath id="' . $clip . '"><polygon points="' . esc_attr( $poly ) .
			'"/></clipPath></defs><polygon points="' . esc_attr( $poly ) .
			'" fill="url(#furnic-upholstery)" stroke="#887767" stroke-width="1.5"/><g clip-path="url(#' . $clip . ')">' .
			FurniC_Plan_Symbols::svg( FurniC_Plan_Symbols::furniture( $p ) ) . '</g></svg>';
	}
	/** Pièce d'une ligne de la configuration des pièces (clés plan_*). */
	static function row_piece( $r ) {
		$t = function ( $k ) use ( $r ) {
			return is_scalar( $r[ $k ] ?? null ) ? (string) $r[ $k ] : '';
		};
		return array(
			'type'  => $t( 'type' ),
			'w'     => self::num( $t( 'w' ) ) ?? 0,
			'd'     => self::num( $t( 'd' ) ) ?? 0,
			'ports' => $t( 'plan_ports' ),
			'join'  => self::num( $t( 'plan_join' ) ) ?? 0,
			'shape' => $t( 'plan_shape' ) === 'bevel' ? 'bevel' : 'rect',
			'cut_x' => self::num( $t( 'plan_cut_x' ) ) ?? 0,
			'cut_y' => self::num( $t( 'plan_cut_y' ) ) ?? 0,
			'seats' => (int) ( self::num( $t( 'seats' ) ) ?? 0 ),
		);
	}
	/** Vignette d'exemple d'un type (sélecteur de type). */
	static function type_thumb( $type ) {
		$x = array(
			'seat'     => array( 160, 95, 'none' ),
			'end'      => array( 110, 95, 'R' ),
			'middle'   => array( 85, 95, 'LR' ),
			'corner'   => array( 110, 110, 'BR' ),
			'dormeuse' => array( 100, 170, 'L' ),
			'coffee'   => array( 30, 95, 'LR' ),
			'other'    => array( 90, 90, 'none' ),
		)[ $type ] ?? array( 90, 90, 'none' );
		$b = self::bevel_for( $type, $x[0], $x[1], 95 );
		return self::thumb(
			array(
				'type'  => $type,
				'w'     => $x[0],
				'd'     => $x[1],
				'ports' => $x[2],
				'join'  => $type === 'dormeuse' ? 95 : ( $x[2] === 'none' ? 0 : 95 ),
			) + $b,
			54
		);
	}
	static function type_help( $type ) {
		$l = array(
			'seat'     => __( 'Without joins: placed on its own.', 'furniconcierge-room-planner' ),
			'end'      => __( 'One join: choose the side of the arm.', 'furniconcierge-room-planner' ),
			'middle'   => __( 'Joins on both sides.', 'furniconcierge-room-planner' ),
			'corner'   => __( 'Joins at the bottom and on the right; bevel calculated.', 'furniconcierge-room-planner' ),
			'dormeuse' => __( 'One join: choose the side of the arm.', 'furniconcierge-room-planner' ),
			'coffee'   => __( 'Console between two elements.', 'furniconcierge-room-planner' ),
			'other'    => __( 'Other piece.', 'furniconcierge-room-planner' ),
		);
		return $l[ $type ] ?? '';
	}
	static function type_name( $type ) {
		$l = array(
			'seat'     => __( 'Stand-alone sofa / armchair', 'furniconcierge-room-planner' ),
			'end'      => __( 'Element with arm', 'furniconcierge-room-planner' ),
			'middle'   => __( 'Module without arm', 'furniconcierge-room-planner' ), /* 2.0.0-rc9 (A4) */
			'corner'   => __( 'Corner', 'furniconcierge-room-planner' ),
			'dormeuse' => __( 'Chaise longue', 'furniconcierge-room-planner' ),
			'coffee'   => __( 'Console', 'furniconcierge-room-planner' ),
			'other'    => __( 'Other', 'furniconcierge-room-planner' ),
		);
		return $l[ $type ] ?? $type;
	}

	/* ---------- champs communs du formulaire ---------- */
	/** Ligne « étiquette | champ » du design Paramètres. */
	/** 1.11.0-rc2 : recherche de produit par nom, liée au champ numéro $target (id). Cachée tant que le script ne
		l'active pas ; sans nom : seul le champ numéro est envoyé. */
	static function product_search( $target ) {
		return ' <span class="furnic-product-find" hidden>' . esc_html__( 'or', 'furniconcierge-room-planner' ) .
			' <select class="wc-product-search furnic-product-search" data-furnic-target="' . esc_attr( $target ) .
			'" data-action="woocommerce_json_search_products" data-placeholder="' . esc_attr__( 'Search a product by name…',
			'furniconcierge-room-planner' ) . '" aria-label="' . esc_attr__( 'Search a product by name…',
			'furniconcierge-room-planner' ) . '" data-allow_clear="true" style="width:16em" hidden></select></span>';
	}
	/**
	 * 2.1.1-rc1 (Plugin Check) : balises et attributs de l'administration du simulateur, pour wp_kses() au point
	 * d'affichage du HTML construit par les fonctions d'aide (déjà échappé à l'intérieur ; wp_kses ne ré-encode pas
	 * les entités). Liste fermée : toute nouvelle balise ou tout nouvel attribut d'un écran doit y être ajouté (la
	 * comparaison des écrans resultats/v211rc1 le détecte).
	 */
	static function allowed_html() {
		static $a = null;
		if ( $a !== null ) {
			return $a;
		}
		$g = array(
			'class'            => true,
			'id'               => true,
			'role'             => true,
			'hidden'           => true,
			'title'            => true,
			'style'            => true,
			'dir'              => true,
			'lang'             => true,
			'data-*'           => true,
			'aria-label'       => true,
			'aria-hidden'      => true,
			'aria-live'        => true,
			'aria-current'     => true,
			'aria-describedby' => true,
			'aria-labelledby'  => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-pressed'     => true,
			'aria-invalid'     => true,
			'aria-required'    => true,
			'tabindex'         => true,
		);
		$f = array(
			'name'         => true,
			'value'        => true,
			'type'         => true,
			'checked'      => true,
			'disabled'     => true,
			'readonly'     => true,
			'required'     => true,
			'placeholder'  => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'maxlength'    => true,
			'minlength'    => true,
			'pattern'      => true,
			'accept'       => true,
			'multiple'     => true,
			'size'         => true,
			'autocomplete' => true,
			'inputmode'    => true,
			'form'         => true,
			'list'         => true,
			'rows'         => true,
			'cols'         => true,
			'selected'     => true,
			'label'        => true,
			'for'          => true,
			'wrap'         => true,
		);
		$s = array(
			'xmlns'               => true,
			'viewbox'             => true,
			'width'               => true,
			'height'              => true,
			'focusable'           => true,
			'preserveaspectratio' => true,
			'd'                   => true,
			'fill'                => true,
			'fill-opacity'        => true,
			'fill-rule'           => true,
			'opacity'             => true,
			'stroke'              => true,
			'stroke-width'        => true,
			'stroke-linecap'      => true,
			'stroke-linejoin'     => true,
			'stroke-dasharray'    => true,
			'stroke-opacity'      => true,
			'transform'           => true,
			'x'                   => true,
			'y'                   => true,
			'x1'                  => true,
			'x2'                  => true,
			'y1'                  => true,
			'y2'                  => true,
			'cx'                  => true,
			'cy'                  => true,
			'r'                   => true,
			'rx'                  => true,
			'ry'                  => true,
			'points'              => true,
			'offset'              => true,
			'stop-color'          => true,
			'stop-opacity'        => true,
			'clip-path'           => true,
			'clippathunits'       => true,
			'patternunits'        => true,
			'gradientunits'       => true,
			'text-anchor'         => true,
			'dominant-baseline'   => true,
			'font-size'           => true,
			'font-family'         => true,
			'font-weight'         => true,
			'direction'           => true,
			'href'                => true,
			'vector-effect'       => true,
		);
		$a = array();
		foreach ( array(
			'div',
			'span',
			'p',
			'br',
			'strong',
			'em',
			'b',
			'i',
			'small',
			'code',
			'h1',
			'h2',
			'h3',
			'h4',
			'header',
			'main',
			'aside',
			'nav',
			'section',
			'figure',
			'figcaption',
			'details',
			'summary',
			'ul',
			'ol',
			'li',
			'table',
			'thead',
			'tbody',
			'tfoot',
			'tr',
			'th',
			'td',
			'fieldset',
			'legend',
			'noscript',
		) as $t ) {
			$a[ $t ] = $g;
		}
		$a['details'] += array( 'open' => true );
		$a['th']      += array(
			'scope'   => true,
			'colspan' => true,
			'rowspan' => true,
		);
		$a['td']      += array(
			'colspan' => true,
			'rowspan' => true,
		);
		$a['a']        = $g + array(
			'href'     => true,
			'rel'      => true,
			'target'   => true,
			'download' => true,
		);
		$a['img']      = $g + array(
			'src'     => true,
			'alt'     => true,
			'width'   => true,
			'height'  => true,
			'loading' => true,
		);
		$a['form']     = $g + array(
			'action'     => true,
			'method'     => true,
			'enctype'    => true,
			'novalidate' => true,
			'target'     => true,
			'name'       => true,
		);
		foreach ( array( 'input', 'select', 'option', 'optgroup', 'textarea', 'button', 'label' ) as $t ) {
			$a[ $t ] = $g + $f;
		}
		foreach ( array(
			'svg',
			'g',
			'defs',
			'path',
			'rect',
			'line',
			'polyline',
			'polygon',
			'circle',
			'ellipse',
			'text',
			'tspan',
			'clippath',
			'lineargradient',
			'stop',
			'pattern',
			'use',
			'symbol',
			'title',
			'desc',
		) as $t ) {
			$a[ $t ] = $g + $s;
		}
		return $a;
	}
	static function row( $label, $html, $help = '', $attrs = '' ) {
		return '<div class="furnic-pieces-row"' . $attrs . '><div class="furnic-pieces-label">' . esc_html( $label ) .
			'</div><div>' . $html . ( $help !== '' ? '<p class="furnic-pieces-help">' . esc_html( $help ) . '</p>' : '' ) .
			'</div></div>';
	}
	/** Type en vignettes (boutons radio) + côté de l'accoudoir. $name : préfixe des champs (piece). */
	static function type_and_arm( $name, $type, $arm ) {
		$types = self::TYPES;
		if ( $type !== '' && ! in_array( $type, $types, true ) ) {
			$types[] = $type;
		}
		$type = $type !== '' ? $type : 'middle';
		$o     = '<div class="furnic-pieces-types" role="radiogroup" aria-label="' . esc_attr__( 'Type',
			'furniconcierge-room-planner' ) . '">';
		foreach ( $types as $t ) {
			$o .= '<label class="furnic-pieces-type"><input type="radio" name="' . esc_attr( $name ) . '[type]" value="' .
				esc_attr( $t ) . '"' . ( $t === $type ? ' checked' : '' ) . ' data-help="' . esc_attr( self::type_help( $t ) ) .
				'">' . self::type_thumb( $t ) . '<span>' . esc_html( self::type_name( $t ) ) . '</span></label>';
		}
		$o  .= '</div>';
		$out = self::row( __( 'Type', 'furniconcierge-room-planner' ), $o, self::type_help( $type ) );
		$arm = in_array( $arm, array( 'L', 'R' ), true ) ? $arm : 'L';
		$seg = '<div class="furnic-pieces-seg"><label><input type="radio" name="' . esc_attr( $name ) . '[arm]" value="L"' .
			( $arm === 'L' ? ' checked' : '' ) . '><span>' . esc_html__( 'On the left', 'furniconcierge-room-planner' ) .
			'</span></label><label><input type="radio" name="' . esc_attr( $name ) . '[arm]" value="R"' . ( $arm === 'R' ?
			' checked' : '' ) . '><span>' . esc_html__( 'On the right', 'furniconcierge-room-planner' ) .
			'</span></label></div>';
		/* sans JavaScript la ligne reste visible ; le script la cache pour les types sans accoudoir */
		return $out . self::row( __( 'Arm', 'furniconcierge-room-planner' ), $seg, __( 'The join is on the other side.',
			'furniconcierge-room-planner' ), ' data-arm-row' );
	}
	/** Case « pièce sans raccord » (réglages avancés) : pièce posée seule même si son type a d'habitude des raccords. */
	static function free_box( $name, $checked ) {
		return self::row( __( 'Without joins', 'furniconcierge-room-planner' ), '<label><input type="checkbox" name="' .
			esc_attr( $name ) . '[free]" value="yes"' . ( $checked ? ' checked' : '' ) . '> ' . esc_html__(
			'Stand-alone piece (placed on its own, without joins)', 'furniconcierge-room-planner' ) . '</label>' . FurniC_Docs::help_icon( 'room-planner/pieces-produit', '', __( 'Without joins', 'furniconcierge-room-planner' ) ) );
	}
	static function number( $name, $key, $value, $min = 0, $max = 500, $placeholder = '', $attrs = '' ) {
		return '<input type="number" step="any" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) .
			'" name="' . esc_attr( $name ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $value ) . '"' . (
			$placeholder !== '' ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) .
			$attrs/* 1.10.1-rc1 : attributs déjà échappés par l'appelant (ex. required) */ . '>';
	}
}
