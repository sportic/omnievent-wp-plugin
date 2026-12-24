<?php
/**
 * Plugin Name:       OmniEvent
 * Plugin URI:        https://github.com/sportic/omnievent-wp-plugin
 * Description:       Publishes your sports events, with races, distances and fees, in one file that calendars and registration platforms can read and check for updates.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Sportic
 * License:           MIT
 * License URI:       https://opensource.org/license/mit
 * Text Domain:       omnievent
 *
 * @package OmniEvent
 */

namespace Sportic\OmniEvent\WordPress;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.1.0';
const PLUGIN_FILE = __FILE__;

require_once __DIR__ . '/includes/class-fields.php';
require_once __DIR__ . '/includes/class-event-builder.php';
require_once __DIR__ . '/includes/class-events.php';
require_once __DIR__ . '/includes/class-feed.php';
require_once __DIR__ . '/includes/class-admin.php';

Events::init();
Feed::init();
if ( is_admin() ) {
	Admin::init();
}

register_deactivation_hook( __FILE__, array( Feed::class, 'deactivate' ) );
