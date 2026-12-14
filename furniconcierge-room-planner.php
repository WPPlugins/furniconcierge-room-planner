<?php
/**
 * Plugin Name: FurniConcierge – Room Planner for WooCommerce
 * Description: 2D room planner for WooCommerce furniture stores: customers place your sofas and modules in a plan of their own room before buying.
 * Version: 2.3.15
 * Author: FurniConcierge
 * Author URI: https://www.furniconcierge.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: furniconcierge-room-planner
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.3
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/* 2.0.0-rc12 (lot 5, étape 3) : simulateur 2D seul. Garde-fou : un autre plugin actif qui contient déjà ce
	simulateur (ancienne version tout-en-un) serait chargé après celui-ci et déclarerait une seconde fois les mêmes
	classes (erreur fatale) : rien n'est chargé tant qu'il est actif, avec un avis dans l'administration. */
$furnic_other = '';
if ( function_exists( 'get_option' ) && defined( 'WP_PLUGIN_DIR' ) ) {
	$furnic_net = function_exists( 'get_site_option' ) ? array_keys( (array) get_site_option( 'active_sitewide_plugins',
		array() ) ) : array();
	foreach ( array_merge( (array) get_option( 'active_plugins', array() ), $furnic_net ) as $furnic_p ) {
		$furnic_d = dirname( (string) $furnic_p );
		if ( $furnic_d !== '.' && $furnic_d !== basename( __DIR__ ) && is_file( WP_PLUGIN_DIR . '/' . $furnic_d .
			'/includes/planner-engine.php' ) ) {
			$furnic_other = $furnic_d;
			break;
		}
	}
}
if ( $furnic_other !== '' || class_exists( 'FurniC_Planner_Engine', false ) ) {
	if ( function_exists( 'add_action' ) ) {
		add_action(
			'admin_notices',
			function () use ( $furnic_other ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				// phpcs:disable PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- traductions fournies dans languages/ (fr_FR, ar), hors wordpress.org.
				if ( function_exists( 'load_plugin_textdomain' ) ) {
					load_plugin_textdomain( 'furniconcierge-room-planner', false, basename( __DIR__ ) .
						'/languages' );
				// phpcs:enable PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
				}
				/* translators: %s: folder of the other plugin */
				echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __(
					'FurniConcierge – Room Planner is not loaded: another active plugin (%s) already contains the room planner. Deactivate it (do not delete it), then reload this page.',
					'furniconcierge-room-planner' ), $furnic_other !== '' ? $furnic_other : '?' ) ) . '</p></div>';
			}
		);
	}
	return;
}
/* Version du simulateur, lue par une extension qui en dépend (elle peut exiger une version minimale). Même valeur que l'en-tête. */
if ( ! defined( 'FURNIC_PLANNER_VERSION' ) ) {
	define( 'FURNIC_PLANNER_VERSION', '2.3.15' );
}
require_once __DIR__ . '/includes/class-furnic-docs.php';/* 2.3.13 : liens vers la documentation en ligne */
require_once __DIR__ . '/includes/planner-pieces-admin.php';
/* 2.3.7 : une seule redirection vers l'écran « Commencer » après l'activation (voir includes/planner-start.php). */
register_activation_hook( __FILE__, array( 'FurniC_Planner_Start', 'activate' ) );
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);
/* Priorité 9 : la 2D démarre avant une extension qui l'utilise (le chat, priorité 10), comme dans l'ancienne version
   tout-en-un. */
add_action(
	'plugins_loaded',
	function () {
		if ( class_exists( 'WooCommerce' ) ) {
			FurniC_Planner_Pieces_Admin::init();
		}
	},
	9
);
