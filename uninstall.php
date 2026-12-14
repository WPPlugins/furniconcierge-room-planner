<?php
/**
 * FurniConcierge – Room Planner : suppression des données du simulateur à la désinstallation (2.0.0-rc12, lot 5,
 * étape 3). Rien n’est supprimé sans la case « Delete the 2D simulator data when the plugin is deleted » des
 * réglages du simulateur. Supprimé : réglages, nom et logo, adresse de prix, pièces des produits, modèles, plans
 * de départ, bibliothèque des pièces standards, quotas de requêtes. Jamais : les données d'une autre extension
 * (chat, fiche produit, commandes).
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( ! class_exists( 'FurniC_Product_Pieces', false ) ) {
	require_once __DIR__ . '/includes/product-pieces.php';
}
/**
 * Données du simulateur du site courant, seulement si CE site a coché la case de suppression (2.3.2 : en
 * multisite, chaque site est traité selon son propre choix). Retourne vrai si les données de ce site ont été supprimées.
 */
function furnic_planner_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'furnic_planner_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return false;
	}
	foreach ( array( 'furnic_planner_settings', 'furnic_planner_store', 'furnic_planner_price', 'furnic_planner_start_redirect',
		'furnic_planner_start_shown', 'furnic_planner_start_step' ) as $option ) {/* 2.3.7 / 2.3.8 : options de l'écran « Commencer » */
		delete_option( $option );
	}
	delete_post_meta_by_key( FurniC_Product_Pieces::META );
	delete_option( FurniC_Product_Pieces::TEMPLATES_OPTION );
	delete_post_meta_by_key( '_' . FurniC_Product_Pieces::PREFIX . '_presets' );
	delete_post_meta_by_key( '_' . FurniC_Product_Pieces::PREFIX . '_start' );
	delete_option( FurniC_Product_Pieces::PREFIX . '_standard' );
	foreach ( array( '_transient_', '_transient_timeout_' ) as $kind ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- désinstallation : suppression des options du limiteur de débit (requête préparée).
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $kind .
			'furnic_rate_' ) .
			'%' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
	return true;
}
/* 2.3.4 : les mentions masquées (méta utilisateur) sont communes à tout le réseau : supprimées seulement si chaque site l'a demandé. */
$furnic_all_sites = true;
if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	/* sites parcourus par lots de 100, contexte rétabli après chaque site */
	for ( $furnic_offset = 0; ; $furnic_offset += 100 ) {
		$furnic_sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $furnic_offset ) );
		foreach ( (array) $furnic_sites as $furnic_site ) {
			switch_to_blog( (int) $furnic_site );
			$furnic_all_sites = furnic_planner_uninstall_site() && $furnic_all_sites;
			restore_current_blog();
		}
		if ( count( (array) $furnic_sites ) < 100 ) {
			break;
		}
	}
} else {
	$furnic_all_sites = furnic_planner_uninstall_site();
}
if ( $furnic_all_sites ) {
	delete_metadata( 'user', 0, 'furnic_planner_pro_hints', '', true );
	delete_metadata( 'user', 0, 'furnic_planner_start_hidden', '', true );/* 2.3.15 : rappel « Commencer » masqué */
}
