<?php
/**
 * WordPress test configuration. The tests delete everything in the database they use.
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/vendor/johnpbloch/wordpress-core/' );
define( 'DB_NAME', getenv( 'WP_TEST_DB_NAME' ) ?: 'omnievent_test' );
define( 'DB_USER', getenv( 'WP_TEST_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'WP_TEST_DB_PASSWORD' ) ?: '' );
define( 'DB_HOST', getenv( 'WP_TEST_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'race.example' );
define( 'WP_TESTS_EMAIL', 'admin@race.example' );
define( 'WP_TESTS_TITLE', 'Asociația Maraton' );
define( 'WP_PHP_BINARY', PHP_BINARY );
define( 'WP_DEBUG', true );
$table_prefix = 'wptests_';
