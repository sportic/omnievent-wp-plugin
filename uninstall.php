<?php
/**
 * Removes what the plugin generated. Events stay, so installing it again keeps their public ids.
 *
 * @package OmniEvent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$omnievent_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( 0 );

foreach ( $omnievent_sites as $omnievent_site ) {
	if ( $omnievent_site ) {
		switch_to_blog( $omnievent_site );
	}
	delete_option( 'omnievent_json' );
	delete_option( 'omnievent_state' );
	delete_option( 'omnievent_version' );
	wp_clear_scheduled_hook( 'omnievent_refresh' );
	if ( $omnievent_site ) {
		restore_current_blog();
	}
}
