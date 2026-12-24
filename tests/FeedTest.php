<?php

namespace Sportic\OmniEvent\WordPress\Tests;

use Sportic\OmniEvent\WordPress\Events;
use Sportic\OmniEvent\WordPress\Feed;

class FeedTest extends EventTestCase {

	/** Pretends that the file and its events last changed an hour ago. */
	private function age( int ...$posts ): string {
		$then = time() - HOUR_IN_SECONDS;
		foreach ( $posts as $post ) {
			$state             = get_post_meta( $post, Events::STATE, true );
			$state['modified'] = $then;
			update_post_meta( $post, Events::STATE, $state );
		}
		$state             = Feed::refresh();
		$state['modified'] = $then;
		update_option( Feed::STATE, $state );
		return Feed::timestamp( $then );
	}

	public function test_last_update_moves_only_with_the_content() {
		$first  = $this->create_event( $this->marathon(), 'First' );
		$second = $this->create_event( $this->marathon(), 'Second' );
		$this->feed();
		$then = $this->age( $first, $second );

		wp_update_post( array( 'ID' => $first ) );
		$feed = $this->feed();
		$this->assertSame( $then, $feed['dateModified'] );
		$this->assertSame( $then, $feed['events'][0]['dateModified'] );

		$data = $this->marathon();
		$data['races'][0]['options'][0]['availability'] = 'SoldOut';
		Events::save( $first, $data );
		$feed = $this->feed();
		$this->assertGreaterThan( $then, $feed['dateModified'] );
		$this->assertGreaterThan( $then, $feed['events'][0]['dateModified'] );
		$this->assertSame( $then, $feed['events'][1]['dateModified'] );
	}

	public function test_two_changes_in_one_second_have_different_times() {
		$id     = $this->create_event( $this->marathon() );
		$before = $this->feed();
		Events::save( $id, array( 'currency' => 'RON' ) + $this->marathon() );
		$after = $this->feed();
		$this->assertGreaterThan( $before['events'][0]['dateModified'], $after['events'][0]['dateModified'] );
		$this->assertGreaterThanOrEqual( $after['events'][0]['dateModified'], $after['dateModified'] );
	}

	public function test_removed_event_changes_the_file_and_comes_back_unchanged() {
		$id     = $this->create_event( $this->marathon() );
		$before = $this->feed();
		$then   = $this->age( $id );

		wp_trash_post( $id );
		$feed = $this->feed();
		$this->assertSame( array(), $feed['events'] );
		$this->assertGreaterThan( $then, $feed['dateModified'] );

		wp_untrash_post( $id );
		wp_publish_post( $id );
		$after = $this->feed();
		$this->assertSame( $before['events'][0]['id'], $after['events'][0]['id'] );
		$this->assertSame( $then, $after['events'][0]['dateModified'] );
	}

	public function test_only_public_events_are_published() {
		$this->create_event( $this->marathon(), 'Draft', 'draft' );
		$this->create_event( $this->marathon(), 'Private', 'private' );
		$protected = $this->create_event( $this->marathon() );
		wp_update_post( array( 'ID' => $protected, 'post_password' => 'secret' ) );
		$this->assertSame( array(), $this->feed()['events'] );
	}

	public function test_ids_survive_renaming_and_moving_the_site_and_are_not_shared_by_copies() {
		$id    = $this->create_event( $this->marathon() );
		$first = $this->feed()['events'][0];

		$copy = $this->create_event( $this->marathon(), 'Copy' );
		update_post_meta( $copy, Events::ID, $first['id'] );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'Renamed' ) );
		update_option( 'home', 'https://moved.example' );

		$feed = $this->feed();
		$this->assertSame( 'https://moved.example/omnievent.json', $feed['url'] );
		$this->assertSame( $first['id'], $feed['events'][0]['id'] );
		$this->assertSame( $first['races'][0]['id'], $feed['events'][0]['races'][0]['id'] );
		$this->assertNotSame( $first['id'], $feed['events'][1]['id'] );
	}

	public function test_changes_schedule_a_refresh() {
		$id = $this->create_event( $this->marathon() );
		foreach (
			array(
				static function () use ( $id ) {
					update_post_meta( $id, Events::DATA, array() );
				},
				static function () {
					update_option( 'blogname', 'New name' );
				},
				static function () use ( $id ) {
					wp_delete_post( $id, true );
				},
			) as $change
		) {
			remove_action( 'shutdown', array( Feed::class, 'refresh' ), 5 );
			$change();
			$this->assertNotFalse( has_action( 'shutdown', array( Feed::class, 'refresh' ) ) );
		}
	}

	public function test_filter_can_change_or_drop_an_event() {
		$this->create_event( $this->marathon(), 'Keep' );
		$this->create_event( $this->marathon(), 'Drop' );
		add_filter(
			'omnievent_event',
			static function ( $event, $post ) {
				$event['sport'] = 'Cycling';
				return 'Drop' === $post->post_title ? null : $event;
			},
			10,
			2
		);
		$events = $this->feed()['events'];
		$this->assertCount( 1, $events );
		$this->assertSame( 'Cycling', $events[0]['sport'] );
	}

	public function test_pages_point_to_the_file() {
		Feed::refresh();
		$head = get_echo( array( Feed::class, 'print_link' ) );
		$this->assertStringContainsString( '<link rel="alternate" type="application/vnd.omnievent+json" href="http://race.example/omnievent.json"', $head );
		$this->assertStringContainsString( '<meta name="omnievent:modified" content="' . Feed::timestamp( Feed::state()['modified'] ) . '">', $head );

		$this->set_permalink_structure( '' );
		$this->assertSame( 'http://race.example/?omnievent_feed=1', Feed::url() );
		$this->set_permalink_structure( '/index.php/%postname%/' );
		$this->assertSame( 'http://race.example/index.php/omnievent.json', Feed::url() );
	}

	public function test_address_of_the_file_is_understood() {
		Feed::add_rewrite_rule();
		flush_rewrite_rules( false );
		remove_action( 'parse_request', array( Feed::class, 'serve' ) );
		$this->go_to( '/omnievent.json' );
		$this->assertSame( '1', $GLOBALS['wp']->query_vars[ Feed::QUERY_VAR ] );
	}
}
