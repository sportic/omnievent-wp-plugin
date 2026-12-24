<?php

namespace Sportic\OmniEvent\WordPress\Tests;

use Sportic\OmniEvent\WordPress\Event_Builder;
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
			'waiver'               => array( array( 'waivers' => array( array( 'text' => '' ) ) ), 'no address and no text' ),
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
