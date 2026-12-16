<?php
/**
 * Uninstall: delete the stored order and the settings on every site.
 * Deactivation keeps them. The term_order column added by other plugins is left alone.
 *
 * @package TermPilot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean one site. Plugin constants are not loaded here, so keys are spelled out.
 *
 * @return void
 */
function termpilot_uninstall_site() {
	delete_metadata( 'term', 0, '_termpilot_order', '', true );
	delete_option( 'termpilot_settings' );
	delete_option( 'termpilot_imported' );
	delete_option( 'termpilot_version' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $termpilot_site_id ) {
		switch_to_blog( $termpilot_site_id );
		termpilot_uninstall_site();
		restore_current_blog();
	}
} else {
	termpilot_uninstall_site();
}
