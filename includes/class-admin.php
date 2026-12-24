<?php
/**
 * Screens for organizers.
 *
 * @package OmniEvent
 */

namespace Sportic\OmniEvent\WordPress;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Event editor, event list and the page about the published file.
 */
class Admin {

	const NONCE       = 'omnievent_nonce';
	const INPUT       = 'omnievent_data';
	const COPY_ACTION = 'omnievent_copy';
	const STATUS_PAGE = 'omnievent-file';

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		$type = Events::POST_TYPE;
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'edit_form_after_title', array( __CLASS__, 'render_editor' ) );
		add_action( 'save_post_' . $type, array( __CLASS__, 'save' ), 5 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_' . self::COPY_ACTION, array( __CLASS__, 'copy' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_status_page' ) );
	}

	/**
	 * Loads the editor on the event screen.
	 */
	public static function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || Events::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'omnievent-editor', plugins_url( 'assets/editor.css', PLUGIN_FILE ), array(), VERSION );
		wp_enqueue_script( 'omnievent-editor', plugins_url( 'assets/editor.js', PLUGIN_FILE ), array( 'media-editor' ), VERSION, true );
		wp_add_inline_script(
			'omnievent-editor',
			'window.omnieventEditor = ' . wp_json_encode(
				array(
					'sections' => Fields::sections(),
					'labels'   => array(
						'remove'       => __( 'Remove', 'omnievent' ),
						'more'         => __( 'More details', 'omnievent' ),
						'moveUp'       => __( 'Move up', 'omnievent' ),
						'chooseImages' => __( 'Choose images', 'omnievent' ),
						'noName'       => __( 'No name yet', 'omnievent' ),
						'noRaces'      => __( 'Add races first.', 'omnievent' ),
						'required'     => __( 'required', 'omnievent' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * Prints the editor. assets/editor.js draws the fields and keeps the hidden input up to date.
	 *
	 * All values travel in one input, because PHP silently drops inputs above max_input_vars,
	 * which an event with many races would reach.
	 *
	 * @param WP_Post $post Event.
	 */
	public static function render_editor( $post ) {
		if ( Events::POST_TYPE !== $post->post_type ) {
			return;
		}
		$data = Events::data( $post->ID );
		if ( 'auto-draft' === $post->post_status ) {
			$data = Fields::defaults();
		} else {
			self::render_problems( $post );
		}
		wp_nonce_field( self::NONCE, self::NONCE );
		printf(
			'<input type="hidden" name="%1$s" id="omnievent-data" value="%2$s"><div id="omnievent-editor"></div><noscript><p>%3$s</p></noscript>',
			esc_attr( self::INPUT ),
			// esc_attr() would leave entities that the organizer typed as they are, and so change them.
			htmlspecialchars( (string) wp_json_encode( (object) $data ), ENT_QUOTES, 'UTF-8' ), // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html__( 'Turn on JavaScript to edit the event.', 'omnievent' )
		);
	}

	/**
	 * Lists what is left out of the file.
	 *
	 * @param WP_Post $post Event.
	 */
	private static function render_problems( WP_Post $post ) {
		$builder = Events::builder( $post, 'urn:omnievent:preview' );
		$builder->build();
		if ( ! $builder->problems() ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Some of this event is not in the published file:', 'omnievent' ) . '</p><ul class="ul-disc">';
		foreach ( $builder->problems() as $problem ) {
			echo '<li>' . esc_html( $problem ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Saves the editor.
	 *
	 * @param int $post_id Event.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE ], $_POST[ self::INPUT ], $_POST['post_ID'] )
			|| (int) $_POST['post_ID'] !== $post_id
			|| ! wp_verify_nonce( sanitize_key( $_POST[ self::NONCE ] ), self::NONCE )
			|| ! current_user_can( 'edit_post', $post_id )
			|| wp_is_post_autosave( $post_id )
		) {
			return;
		}
		// Fields::sanitize() cleans each value after decoding.
		$data = json_decode( wp_unslash( $_POST[ self::INPUT ] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_array( $data ) ) {
			Events::save( $post_id, $data );
		}
	}

	/**
	 * Hints at a good name.
	 *
	 * @param string  $text Placeholder.
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		return Events::POST_TYPE === $post->post_type ? __( 'Name with the year, such as City Marathon 2027', 'omnievent' ) : $text;
	}

	/**
	 * Columns of the event list.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function columns( $columns ) {
		return array(
			'cb'              => $columns['cb'],
			'title'           => $columns['title'],
			'omnievent_date'  => __( 'First day', 'omnievent' ),
			'omnievent_races' => __( 'Races', 'omnievent' ),
			'omnievent_file'  => __( 'Last change in the file', 'omnievent' ),
		);
	}

	/**
	 * Prints a cell of the event list.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Event.
	 */
	public static function render_column( $column, $post_id ) {
		$data = Events::data( $post_id );
		if ( 'omnievent_date' === $column ) {
			echo esc_html( isset( $data['startDate'] ) ? $data['startDate'] : '' );
		} elseif ( 'omnievent_races' === $column ) {
			echo esc_html( implode( ', ', array_column( isset( $data['races'] ) ? $data['races'] : array(), 'name' ) ) );
		} elseif ( 'omnievent_file' === $column ) {
			$state = get_post_meta( $post_id, Events::STATE, true );
			if ( 'publish' !== get_post_status( $post_id ) || empty( $data['startDate'] ) || ! is_array( $state ) ) {
				esc_html_e( 'Not in the file', 'omnievent' );
			} else {
				echo esc_html( self::local_time( $state['modified'] ) );
			}
		}
	}

	/**
	 * Adds "Copy to a new edition" to the event list.
	 *
	 * @param string[] $actions Links.
	 * @param WP_Post  $post    Event.
	 * @return string[]
	 */
	public static function row_actions( $actions, $post ) {
		if ( Events::POST_TYPE === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$url = wp_nonce_url( admin_url( 'admin.php?action=' . self::COPY_ACTION . '&post=' . $post->ID ), self::COPY_ACTION . $post->ID );

			$actions['omnievent_copy'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Copy to a new edition', 'omnievent' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Copies an event to a draft, which gets ids of its own when it is published.
	 */
	public static function copy() {
		$post = get_post( isset( $_GET['post'] ) ? (int) $_GET['post'] : 0 );
		check_admin_referer( self::COPY_ACTION . ( $post ? $post->ID : 0 ) );
		if ( ! $post || Events::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			wp_die( esc_html__( 'You cannot copy this event.', 'omnievent' ) );
		}
		$copy = wp_insert_post(
			array(
				'post_type'   => Events::POST_TYPE,
				'post_status' => 'draft',
				/* translators: %s: name of the event. */
				'post_title'  => wp_slash( sprintf( __( '%s (new edition)', 'omnievent' ), $post->post_title ) ),
			)
		);
		if ( ! $copy ) {
			wp_die( esc_html__( 'The event could not be copied.', 'omnievent' ) );
		}
		Events::save( $copy, Events::data( $post->ID ) );
		wp_safe_redirect( get_edit_post_link( $copy, 'raw' ) );
		exit;
	}

	/**
	 * Adds the page about the file.
	 */
	public static function add_status_page() {
		add_submenu_page(
			'edit.php?post_type=' . Events::POST_TYPE,
			__( 'Published file', 'omnievent' ),
			__( 'Published file', 'omnievent' ),
			'edit_pages',
			self::STATUS_PAGE,
			array( __CLASS__, 'render_status_page' )
		);
	}

	/**
	 * Prints the page about the file.
	 */
	public static function render_status_page() {
		$state = Feed::refresh();
		echo '<div class="wrap"><h1>' . esc_html__( 'Published file', 'omnievent' ) . '</h1>';
		echo '<p>' . esc_html__( 'Calendars and registration platforms read your events from this file. Every page of your site points to it, so there is nothing to send them.', 'omnievent' ) . '</p>';
		echo '<table class="form-table"><tbody>';
		printf( '<tr><th>%1$s</th><td><a href="%2$s">%2$s</a></td></tr>', esc_html__( 'Address', 'omnievent' ), esc_url( Feed::url() ) );
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Events in the file', 'omnievent' ), esc_html( number_format_i18n( $state['events'] ) ) );
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Last change', 'omnievent' ), esc_html( self::local_time( $state['modified'] ) ) );
		echo '</tbody></table></div>';
	}

	/**
	 * Formats a time the way the site does.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function local_time( $time ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
