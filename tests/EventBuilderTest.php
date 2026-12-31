<?php

namespace Sportic\OmniEvent\WordPress\Tests;

use Sportic\OmniEvent\WordPress\Event_Builder;
use Sportic\OmniEvent\WordPress\Events;
use Sportic\OmniEvent\WordPress\Fields;

class EventBuilderTest extends EventTestCase {

	/** @return array{0: ?array, 1: string[]} */
	private function build( array $data ): array {
		$builder = new Event_Builder( 'https://race.example/e', 'City Marathon', Fields::sanitize( $data, Fields::all() ) );
		return array( $builder->build(), $builder->problems() );
	}

	public function test_complete_event() {
		$this->create_event( $this->marathon(), 'Maraton &amp; Ștafetă' );
		$event = $this->feed()['events'][0];

		$this->assertSame( array(), $this->build( $this->marathon() )[1] );
		$this->assertSame( 'Maraton & Ștafetă', $event['name'] );
		$this->assertSame( "Prima zi: copii.\nA doua zi: \"maraton\" \\ ștafetă.", $event['description'] );
		$this->assertSame( 'https://race.example/maratonul-ora%C8%99ului/?a=1&b=%20x', $event['url'] );
		$this->assertSame( 'RO', $event['location']['address']['addressCountry'] );
		$this->assertSame( 26.0875, $event['location']['geo']['longitude'] );
		$this->assertCount( 3, $event['races'] );

		$half = $event['races'][0];
		$this->assertSame( $event['id'] . '/half', $half['id'] );
		$this->assertSame( array( 'value' => 21.0975, 'unitCode' => 'KMT' ), $half['distance'] );
		$this->assertSame( '2027-05-16T08:00:00+03:00', $half['startTime'] );
		$this->assertSame( 'PT3H', $half['timeLimit'] );
		$this->assertSame( array( true, false ), array_column( $half['eligibility']['requirements'], 'required' ) );
		$this->assertSame( 'PT24H', $event['races'][2]['duration'] );

		$option = $event['registrationOptions'][0];
		$this->assertSame( $half['id'], $option['race']['ref'] );
		$this->assertSame( array( 'value' => '35.00', 'currency' => 'EUR' ), $option['offers'][0]['price'] );
		$this->assertSame( '2027-01-31T23:59:00+02:00', $option['offers'][0]['validThrough'], 'winter offset' );
		$this->assertSame( '45.50', $option['offers'][1]['price']['value'] );
		$this->assertSame( array( true, false ), array_column( $option['offers'][1]['priceComponents'], 'included' ) );
		$this->assertSame( '0.00', $event['registrationOptions'][1]['offers'][0]['price']['value'] );
		$this->assertSame( array( array( 'ref' => $half['id'] ) ), $event['products'][0]['appliesTo'] );
	}

	public function test_what_calendars_show_and_filter_on() {
		$this->create_event( $this->marathon() );
		$event = $this->feed()['events'][0];
		$half  = $event['races'][0];
		$ref   = array( array( 'ref' => $half['id'] ) );

		$this->assertFalse( $event['dateConfirmed'] );
		$this->assertSame( 'running', $event['sportType'] );
		$this->assertSame( array( 'min' => 5000, 'max' => 9999, 'year' => 2026 ), $event['participantRange'] );
		$this->assertSame( array( 'finisherMedal', 'toilets', 'finisherShirt', 'bagDrop' ), array_column( $event['services'], 'type' ), 'bag drop only once' );
		$this->assertSame( $ref, $event['services'][2]['appliesTo'] );
		$this->assertSame( array( true, true, false ), array_column( $event['policies'], 'allowed' ) );
		$this->assertSame( '2027-03-01T00:00:00+02:00', $event['policies'][0]['deadline'] );
		$this->assertSame( 50, $event['policies'][0]['refundPercentage'] );
		$this->assertSame( '5.00', $event['policies'][1]['fee']['value'] );
		$this->assertSame( $ref, $event['policies'][1]['appliesTo'] );

		$this->assertTrue( $half['competitive'] );
		$this->assertFalse( $half['dogsAllowed'] );
		$this->assertArrayNotHasKey( 'dogsAllowed', $event['races'][1], 'not answered is not no' );
		$this->assertSame( 'Arcul de Triumf', $half['finishLocation']['name'] );
		$this->assertSame( 'PT1H45M', $half['pacers'][0]['targetTime'] );
		$this->assertSame( array( 'water', 'food' ), $half['aidStations'][0]['provides'] );
		$this->assertSame( 1.5, $half['qualifiesFor'][0]['points'] );
		$this->assertSame( array( 'urban', 'park' ), $half['course']['environments'] );
		$this->assertSame( 'lottery', $event['registrationOptions'][0]['entryMethod'] );
		$this->assertSame( 'onSite', $event['registrationOptions'][0]['offers'][1]['salesChannel'] );
	}

	public function test_rows_with_only_the_first_choice_are_kept() {
		list( $event ) = $this->build(
			array(
				'startDate' => '2027-05-16',
				'policies'  => array( array( 'type' => 'refund' ) ),
				'races'     => array( array( 'key' => 'a', 'name' => 'A', 'requirements' => array( array( 'type' => 'medicalCertificate' ) ) ) ),
			)
		);
		$this->assertSame( array( array( 'type' => 'refund', 'allowed' => true ) ), $event['policies'] );
		$this->assertCount( 1, $event['races'][0]['eligibility']['requirements'] );
	}

	public function test_event_saved_by_an_older_version_stays_valid() {
		$id = $this->create_event( array() );
		update_post_meta( $id, Events::DATA, array( 'startDate' => '2027-05-16', 'races' => array( array( 'key' => 'a', 'name' => 'A' ) ) ) );
		$event = $this->feed()['events'][0];
		$this->assertSame( array( 'id', 'name' ), array_keys( $event['races'][0] ) );
		$this->assertArrayNotHasKey( 'dateConfirmed', $event );
	}

	public function test_equipment_saved_as_a_requirement_moves_to_the_equipment_list() {
		$old = array(
			'startDate' => '2027-05-16',
			'races'     => array(
				array(
					'key'          => 'a',
					'name'         => 'A',
					'requirements' => array(
						array( 'type' => 'equipment', 'description' => 'Headlamp', 'url' => 'https://race.example/gear', 'optional' => false ),
						array( 'type' => 'insurance', 'description' => '', 'url' => '', 'optional' => false ),
						array( 'type' => 'equipment', 'description' => '', 'url' => '', 'optional' => true ),
					),
				),
			),
		);
		$expected = array(
			array( 'name' => 'Headlamp', 'rule' => 'mandatory', 'description' => 'https://race.example/gear' ),
			array( 'name' => 'Equipment', 'rule' => 'recommended' ),
		);
		$id = $this->create_event( array() );
		update_post_meta( $id, Events::DATA, $old );
		$before = $this->feed()['events'][0];
		$this->assertSame( $expected, $before['races'][0]['equipment'] );
		$this->assertSame( array( 'insurance' ), array_column( $before['races'][0]['eligibility']['requirements'], 'type' ) );

		Events::save( $id, Events::data( $id ) );
		$this->assertSame( $before, $this->feed()['events'][0], 'saving changes nothing' );

		Events::save( $id, $old );
		$this->assertSame( $before, $this->feed()['events'][0], 'an import of old values gives the same' );
	}

	/** Keeps marathon.json complete, so that every field is checked against the schemas. */
	public function test_example_fills_in_every_field() {
		$this->assertSame( array(), $this->missing( Fields::all(), array( $this->marathon() ), '' ) );
	}

	private function missing( array $fields, array $rows, string $path ): array {
		$missing = array();
		foreach ( $fields as $field ) {
			$values = array_filter( array_column( $rows, $field['key'] ) );
			if ( ! $values ) {
				$missing[] = $path . $field['key'];
			} elseif ( 'group' === $field['type'] ) {
				$missing = array_merge( $missing, $this->missing( $field['fields'], array_merge( ...array_values( $values ) ), $path . $field['key'] . '.' ) );
			}
		}
		return $missing;
	}

	public function test_no_field_of_the_editor_is_forgotten() {
		$data = $this->marathon();
		$this->assertEmpty( array_diff_key( $data, array_flip( array_column( Fields::all(), 'key' ) ) ) );
		$clean = Fields::sanitize( $data, Fields::all() );
		$this->assertSame( $clean, Fields::sanitize( $clean, Fields::all() ), 'saving twice changes nothing' );
	}

	public function test_event_without_a_day_is_not_published() {
		$this->create_event( array( 'startDate' => '2027-02-30' ) );
		$this->assertSame( array(), $this->feed()['events'] );
	}

	/** @dataProvider wrong_values */
	public function test_wrong_values_are_left_out_and_reported( array $changes, string $problem ) {
		$data = array_replace_recursive( $this->marathon(), $changes );
		$this->assertStringContainsString( $problem, implode( "\n", $this->build( $data )[1] ) );
		$this->create_event( $data );
		$this->assertCount( 1, $this->feed()['events'], 'the rest is still valid' );
	}

	public function wrong_values(): array {
		$offer = static function ( array $values ) {
			return array( 'races' => array( array( 'options' => array( array( 'offers' => array( $values ) ) ) ) ) );
		};
		return array(
			'price with thousands' => array( $offer( array( 'price' => '1.000' ) ), 'Half marathon › Individual › Price was not understood' ),
			'price ends first'     => array( $offer( array( 'validThrough' => '2026-01-01T00:00' ) ), 'ends before it starts' ),
			'no currency'          => array( array( 'currency' => '' ), 'Prices need a currency' ),
			'currency'             => array( array( 'currency' => 'Euro' ), 'Currency' ),
			'last day'             => array( array( 'endDate' => '2027-05-01' ), 'before the first day' ),
			'time zone'            => array( array( 'timeZone' => 'Europe/Nowhere' ), 'Time zone' ),
			'address'              => array( array( 'url' => 'javascript:alert(1)' ), 'Event page' ),
			'relative address'     => array( array( 'registrationUrl' => '/register' ), 'Registration page' ),
			'country'              => array( array( 'addressCountry' => 'Romania' ), 'Country' ),
			'latitude'             => array( array( 'latitude' => '144' ), 'Latitude' ),
			'email'                => array( array( 'organizerEmail' => 'nobody' ), 'Public email' ),
			'distance'             => array( array( 'races' => array( array( 'distance' => '21 km' ) ) ), 'Total distance' ),
			'duration'             => array( array( 'races' => array( array( 'timeLimit' => '3h' ) ) ), 'Time limit' ),
			'race without name'    => array( array( 'races' => array( array( 'name' => '' ) ) ), 'only for races that are no longer in the file' ),
			'question'             => array( array( 'questions' => array( array( 'choices' => array( array( 'label' => '' ) ) ) ) ), 'no choices' ),
			'refund above 100'     => array( array( 'policies' => array( array( 'refundPercentage' => '150' ) ) ), 'Part paid back' ),
			'other service'        => array( array( 'serviceDetails' => array( array( 'type' => 'other', 'name' => '' ) ) ), 'has no name' ),
			'participants'         => array( array( 'participantsMax' => '10' ), 'highest number of participants' ),
			'travel'               => array( array( 'travel' => array( array( 'description' => '', 'url' => '' ) ) ), 'no address and no text' ),
			'pacer'                => array( array( 'races' => array( array( 'pacers' => array( array( 'targetTime' => 'fast' ) ) ) ) ), 'Finish time' ),
			'aid station'          => array( array( 'races' => array( array( 'aidStations' => array( array( 'name' => '', 'distance' => '' ) ) ) ) ), 'no name and no distance' ),
			'waiver'               => array( array( 'waivers' => array( array( 'text' => '', 'url' => '' ) ) ), 'no address and no text' ),
		);
	}

	public function test_sanitize_drops_unknown_values_and_fills_keys() {
		$clean = Fields::sanitize(
			array(
				'participants' => array( 'private' ),
				'description'  => 'Hi <script>x</script>there',
				'eventStatus'  => 'Whatever',
				'races'        => array(
					array( 'name' => 'A', 'key' => 'same' ),
					array( 'name' => 'B', 'key' => 'same' ),
					array( 'name' => 'C' ),
					array( 'key' => 'empty', 'unit' => 'KMT' ),
					'nonsense',
				),
			),
			Fields::all()
		);
		$this->assertArrayNotHasKey( 'participants', $clean );
		$this->assertSame( 'Hi there', $clean['description'] );
		$this->assertSame( '', $clean['eventStatus'] );
		$this->assertSame( array( 'A', 'B', 'C' ), array_column( $clean['races'], 'name' ) );
		$this->assertCount( 3, array_unique( array_column( $clean['races'], 'key' ) ) );
	}
}
