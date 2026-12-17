<?php
/**
 * Intelligence commune MAM-COM : chargeur.
 *
 * Ce dossier est identique dans chaque extension MAM-COM (My IAssistant, My IA Doctor, MyIASocial, MyIAEcolo).
 * Chaque extension propose sa copie ; au chargement, la version la plus récente est la seule utilisée.
 * Une seule extension installée suffit ; chacune ajoute ce qu'elle sait aux autres.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'mamcom_brain_offer' ) ) {
	/** Propose une copie du cœur (version, fichier). */
	function mamcom_brain_offer( $version, $file ) {
		$GLOBALS['mamcom_brain_offers'][ $file ] = (string) $version;
	}

	add_action(
		'plugins_loaded',
		function () {
			if ( class_exists( 'MAMCOM_Brain' ) || empty( $GLOBALS['mamcom_brain_offers'] ) ) {
				return;
			}
			$best = '';
			$ver  = '0';
			foreach ( (array) $GLOBALS['mamcom_brain_offers'] as $file => $v ) {
				if ( version_compare( $v, $ver, '>' ) && is_readable( $file ) ) {
					$best = $file;
					$ver  = $v;
				}
			}
			if ( $best ) {
				require_once $best;
				MAMCOM_Brain::boot( $ver );
			}
		},
		1
	);
}

mamcom_brain_offer( '1.2.0', __DIR__ . '/brain.php' );
