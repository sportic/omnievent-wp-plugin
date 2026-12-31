<?php
/**
 * Publishes the file and points to it.
 *
 * @package OmniEvent
 */

namespace Sportic\OmniEvent\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * The OmniEvent feed of the site.
 *
 * The file is written to the database whenever an event changes, and served from there. That
 * keeps its last update honest: the time only moves when the content really differs.
 */
class Feed {

	const TYPE       = 'application/vnd.omnievent+json';
	const FILE       = 'omnievent.json';
	const QUERY_VAR  = 'omnievent_feed';
	const CRON       = 'omnievent_refresh';
	const JSON       = 'omnievent_json';
	const STATE      = 'omnievent_state';
	const INSTALLED  = 'omnievent_version';
	const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'install' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_link' ), 2 );

		// Everything that can change the file. Other plugins can call do_action( 'omnievent_refresh' ).
		add_action( self::CRON, array( __CLASS__, 'refresh_later' ) );
		add_action( 'save_post_' . Events::POST_TYPE, array( __CLASS__, 'refresh_later' ) );
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted_post' ), 10, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
		foreach ( array( 'blogname', 'home', 'permalink_structure', 'timezone_string', 'gmt_offset' ) as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'refresh_later' ) );
		}
	}

	/**
	 * Address of the file.
	 *
	 * @return string
	 */
	public static function url() {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() ) {
			return add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
		}
		return home_url( '/' . ( $wp_rewrite->using_index_permalinks() ? $wp_rewrite->index . '/' : '' ) . self::FILE );
	}

	/**
	 * Maps the address to the feed.
	 */
	public static function add_rewrite_rule() {
		add_rewrite_rule( '^' . preg_quote( self::FILE, '/' ) . '$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	/**
	 * Lets WordPress read the query variable.
	 *
	 * @param string[] $vars Query variables.
	 * @return string[]
	 */
	public static function add_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Sets the site up after activation or an update. Works on every site of a network.
	 */
	public static function install() {
		if ( get_option( self::INSTALLED ) === VERSION ) {
			return;
		}
		update_option( self::INSTALLED, VERSION );
		flush_rewrite_rules( false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON );
		}
		self::refresh();
	}

	/**
	 * Undoes install(). Events and their ids stay.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		delete_option( self::INSTALLED );
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Refreshes the file once, at the end of this request.
	 */
	public static function refresh_later() {
		if ( ! has_action( 'shutdown', array( __CLASS__, 'refresh' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'refresh' ), 5 );
		}
	}

	/**
	 * Refreshes after an event is deleted for good.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public static function on_deleted_post( $post_id, $post ) {
		if ( Events::POST_TYPE === $post->post_type ) {
			self::refresh_later();
		}
	}

	/**
	 * Refreshes after another plugin or an import changes the data of an event.
	 *
	 * @param int|int[] $meta_id Unused.
	 * @param int       $post_id Unused.
	 * @param string    $key     Meta key.
	 */
	public static function on_meta( $meta_id, $post_id, $key ) {
		if ( Events::DATA === $key ) {
			self::refresh_later();
		}
	}

	/**
	 * Writes the file again.
	 *
	 * @return array State of the file: url, hash, modified (Unix time) and events (how many).
	 */
	public static function refresh() {
		$now    = time();
		$old    = self::state();
		$events = array();
		$ids    = array();
		$latest = 0;
		$posts  = get_posts(
			array(
				'post_type'        => Events::POST_TYPE,
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		foreach ( $posts as $post ) {
			$id = Events::id( $post->ID );
			if ( '' === $id || isset( $ids[ $id ] ) ) {
				// New, or copied by a plugin together with the id of the original.
				$id = Events::assign_id( $post->ID );
			}
			$ids[ $id ] = true;

			/**
			 * Filters an event before it goes into the file. Return null to leave it out.
			 *
			 * @param array|null $event OmniEvent v2 event, without dateModified. Null when it cannot be published.
			 * @param \WP_Post   $post  The event in WordPress.
			 */
			$event = apply_filters( 'omnievent_event', Events::builder( $post, $id )->build(), $post );
			if ( ! is_array( $event ) ) {
				continue;
			}

			$state = get_post_meta( $post->ID, Events::STATE, true );
			$state = self::advance( is_array( $state ) ? $state : array(), $event, $now );
			update_post_meta( $post->ID, Events::STATE, $state );

			$latest   = max( $latest, $state['modified'] );
			$events[] = array_merge(
				array(
					'id'           => $event['id'],
					'dateModified' => self::timestamp( $state['modified'] ),
				),
				$event
			);
		}

		$url  = self::url();
		$feed = array(
			'schemaVersion' => '2.1',
			'url'           => $url,
			'dateModified'  => '',
			'generator'     => 'OmniEvent for WordPress',
			'publisher'     => array_filter(
				array(
					'name' => plain_text( get_option( 'blogname' ) ),
					'url'  => home_url( '/' ),
				)
			),
			'events'        => $events,
		);
		if ( ! isset( $feed['publisher']['name'] ) ) {
			unset( $feed['publisher'] );
		}

		$state                = self::advance( $old, $feed, max( $now, $latest ) );
		$feed['dateModified'] = self::timestamp( $state['modified'] );
		$state               += array(
			'url'    => $url,
			'events' => count( $events ),
		);

		$json = self::encode( $feed );
		if ( '' !== $json && ( $state !== $old || get_option( self::JSON ) !== $json ) ) {
			update_option( self::JSON, $json, false );
			update_option( self::STATE, $state, true );
		}
		return $state;
	}

	/**
	 * State of the published file.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::STATE );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Moves the time of the last change when the content differs from last time.
	 *
	 * @param array $state   Previous hash and time, or an empty array.
	 * @param array $content Content.
	 * @param int   $now     Current Unix time.
	 * @return array New hash and time.
	 */
	private static function advance( array $state, array $content, $now ) {
		$hash = md5( self::encode( $content ) );
		if ( isset( $state['hash'], $state['modified'] ) ) {
			if ( $state['hash'] === $hash ) {
				$now = $state['modified'];
			} else {
				// Two changes in one second still need two different times.
				$now = max( $now, $state['modified'] + 1 );
			}
		}
		return array(
			'hash'     => $hash,
			'modified' => $now,
		);
	}

	/**
	 * Encodes as JSON, with numbers as they were typed whatever the PHP settings are.
	 *
	 * @param array $content Content.
	 * @return string
	 */
	private static function encode( array $content ) {
		$precision = ini_set( 'serialize_precision', '-1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$json      = (string) wp_json_encode( $content, self::JSON_FLAGS );
		if ( false !== $precision ) {
			ini_set( 'serialize_precision', $precision ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		}
		return $json;
	}

	/**
	 * Formats a time for the file.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function timestamp( $time ) {
		return gmdate( 'Y-m-d\TH:i:s\Z', $time );
	}

	/**
	 * Prints the pointer to the file in the head of every page.
	 */
	public static function print_link() {
		$state = self::state();
		if ( ! $state ) {
			return;
		}
		printf(
			'<link rel="alternate" type="%s" href="%s" title="%s">' . "\n",
			esc_attr( self::TYPE ),
			esc_url( self::url() ),
			esc_attr__( 'Event data', 'omnievent' )
		);
		printf( '<meta name="omnievent:modified" content="%s">' . "\n", esc_attr( self::timestamp( $state['modified'] ) ) );
	}

	/**
	 * Answers a request for the file.
	 *
	 * @param \WP $wp Current request.
	 */
	public static function serve( $wp ) {
		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) ) {
			return;
		}
		$state = self::state();
		if ( ! $state || self::url() !== $state['url'] ) {
			$state = self::refresh();
		}
		$json = (string) get_option( self::JSON );
		$etag = '"' . md5( $json ) . '"';

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-cache' );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $state['modified'] ) . ' GMT' );
		header( 'ETag: ' . $etag );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );

		if ( self::is_not_modified( $etag, $state['modified'] ) ) {
			status_header( 304 );
			exit;
		}
		status_header( 200 );
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
			echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file.
		}
		exit;
	}

	/**
	 * Whether the reader already has this version.
	 *
	 * @param string $etag     Tag of the current file.
	 * @param int    $modified Unix time of the last change.
	 * @return bool
	 */
	private static function is_not_modified( $etag, $modified ) {
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) {
			$tags = sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) );
			// Servers that compress the answer turn "x" into W/"x" or "x-gzip".
			return '*' === $tags || false !== strpos( preg_replace( '/-(gzip|br|zstd)"/', '"', $tags ), $etag );
		}
		if ( isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) {
			$since = strtotime( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) );
			return false !== $since && $since >= $modified;
		}
		return false;
	}
}
