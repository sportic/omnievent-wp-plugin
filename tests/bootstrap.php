<?php
/**
 * Loads WordPress with the plugin.
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-config.php' );

$tests = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
require_once $tests . '/includes/functions.php';
tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/omnievent.php';
	}
);
require $tests . '/includes/bootstrap.php';
require __DIR__ . '/EventTestCase.php';
