<?php
/**
 * Stores the events.
 *
 * @package OmniEvent
 */

namespace Sportic\OmniEvent\WordPress;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * The event post type and its data.
 */
class Events {

	/** Differs from omnievent_event, which the older OmniEvent Schema plugin uses. */
	const POST_TYPE = 'omnievent';

	/** Values of the editor. */
	const DATA = '_omnievent_data';

	/** Permanent public id. */
	const ID = '_omnievent_id';

	/** Hash and time of the last change that was published. */
	const STATE = '_omnievent_state';

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the post type. It has no pages of its own: organizers already have a page for their event.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Events', 'omnievent' ),
					'singular_name'      => __( 'Event', 'omnievent' ),
					'menu_name'          => __( 'OmniEvent', 'omnievent' ),
					'all_items'          => __( 'Events', 'omnievent' ),
					'add_new'            => __( 'Add event', 'omnievent' ),
					'add_new_item'       => __( 'Add event', 'omnievent' ),
					'edit_item'          => __( 'Edit event', 'omnievent' ),
					'new_item'           => __( 'New event', 'omnievent' ),
					'search_items'       => __( 'Search events', 'omnievent' ),
					'not_found'          => __( 'No events yet.', 'omnievent' ),
					'not_found_in_trash' => __( 'No events in the trash.', 'omnievent' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'menu_icon'       => 'dashicons-calendar-alt',
				'capability_type' => 'page',
				'map_meta_cap'    => true,
				'supports'        => array( 'title' ),
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Values of an event.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function data( $post_id ) {
		$data = get_post_meta( $post_id, self::DATA, true );
		return is_array( $data ) ? self::upgrade( $data ) : array();
	}

	/**
	 * Cleans and stores the values of an event. Imports should use this too: tests/marathon.json shows the values.
	 *
	 * @param int   $post_id Post id.
	 * @param array $data    Values, not slashed.
	 */
	public static function save( $post_id, array $data ) {
		update_post_meta( $post_id, self::DATA, wp_slash( Fields::sanitize( self::upgrade( $data ), Fields::all() ) ) );
	}

	/**
	 * Brings values saved by an older version up to date.
	 *
	 * Version 1.0.0 had equipment as a type of requirement. It is a list of its own now.
	 *
	 * @param array $data Values.
	 * @return array
	 */
	private static function upgrade( array $data ) {
		if ( ! isset( $data['races'] ) || ! is_array( $data['races'] ) ) {
			return $data;
		}
		foreach ( $data['races'] as $index => $race ) {
			if ( ! isset( $race['requirements'] ) || ! is_array( $race['requirements'] ) ) {
				continue;
			}
			$requirements = array();
			$equipment    = array();
			foreach ( $race['requirements'] as $row ) {
				if ( ! isset( $row['type'] ) || 'equipment' !== $row['type'] ) {
					$requirements[] = $row;
					continue;
				}
				$equipment[] = array(
					'name'        => empty( $row['description'] ) ? __( 'Equipment', 'omnievent' ) : $row['description'],
					'rule'        => empty( $row['optional'] ) ? 'mandatory' : 'recommended',
					'description' => isset( $row['url'] ) ? $row['url'] : '',
				);
			}
			if ( $equipment ) {
				$existing = isset( $race['equipment'] ) && is_array( $race['equipment'] ) ? $race['equipment'] : array();

				$data['races'][ $index ]['requirements'] = $requirements;
				$data['races'][ $index ]['equipment']    = array_merge( $existing, $equipment );
			}
		}
		return $data;
	}

	/**
	 * Prepares an event for the file.
	 *
	 * @param WP_Post $post Event.
	 * @param string  $id   Public id.
	 * @return Event_Builder
	 */
	public static function builder( WP_Post $post, $id ) {
		return new Event_Builder( $id, plain_text( $post->post_title ), self::data( $post->ID ) );
	}

	/**
	 * Public id of an event, or an empty string when it was never published.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function id( $post_id ) {
		return (string) get_post_meta( $post_id, self::ID, true );
	}

	/**
	 * Gives an event a new public id. The address of the site is part of it, and stays so when the site moves.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function assign_id( $post_id ) {
		$id = home_url( '/omnievent/' . wp_generate_uuid4() );
		update_post_meta( $post_id, self::ID, $id );
		return $id;
	}
}

/**
 * Turns text that WordPress keeps as HTML into plain text.
 *
 * @param string $html Text.
 * @return string
 */
function plain_text( $html ) {
	return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}
