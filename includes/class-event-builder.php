<?php
/**
 * Turns the values of the editor into an OmniEvent v2 event.
 *
 * @package OmniEvent
 */

namespace Sportic\OmniEvent\WordPress;

use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Builds one event.
 *
 * Anything that the format would reject is left out and reported in problems(), so one
 * wrong value never makes the whole file unreadable.
 */
class Event_Builder {

	/**
	 * Public id of the event.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Values of the editor.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Time zone of the times without an offset.
	 *
	 * @var DateTimeZone
	 */
	private $zone;

	/**
	 * Currency of all prices, or an empty string.
	 *
	 * @var string
	 */
	private $currency = '';

	/**
	 * Ids of the races in the file, by row key.
	 *
	 * @var string[]
	 */
	private $race_ids = array();

	/**
	 * What the reader is told about first in a problem, such as the name of the race.
	 *
	 * @var string[]
	 */
	private $context = array();

	/**
	 * Problems found.
	 *
	 * @var string[]
	 */
	private $problems = array();

	/**
	 * Prepares the builder.
	 *
	 * @param string $id   Public id of the event.
	 * @param string $name Name of the event, plain text.
	 * @param array  $data Values cleaned by Fields::sanitize().
	 */
	public function __construct( $id, $name, array $data ) {
		$this->id   = $id;
		$this->data = array( 'name' => $name ) + $data;
		$this->zone = wp_timezone();
	}

	/**
	 * What was left out of the event and why.
	 *
	 * @return string[]
	 */
	public function problems() {
		return $this->problems;
	}

	/**
	 * Builds the event.
	 *
	 * @return array|null Null when the event cannot be published at all.
	 */
	public function build() {
		$data      = $this->data;
		$zone_name = $this->pattern( $data, 'timeZone', '/^[A-Za-z][\w+\-]*(\/[\w+\-]+)*$/', __( 'Time zone', 'omnievent' ) );
		if ( null !== $zone_name ) {
			try {
				$this->zone = new DateTimeZone( $zone_name );
			} catch ( \Exception $e ) {
				$this->invalid( __( 'Time zone', 'omnievent' ), $zone_name );
				$zone_name = null;
			}
		}

		$name  = $this->text( $data, 'name' );
		$start = $this->date( $data, 'startDate', __( 'First day', 'omnievent' ) );
		if ( null === $name ) {
			$this->problem( __( 'The event has no name, so it cannot be in the file.', 'omnievent' ) );
		}
		if ( null === $start ) {
			$this->problem( __( 'The event has no first day, so it cannot be in the file.', 'omnievent' ) );
		}
		if ( null === $name || null === $start ) {
			return null;
		}

		$end = $this->date( $data, 'endDate', __( 'Last day', 'omnievent' ) );
		if ( null !== $end && $end < $start ) {
			$this->problem( __( 'The last day is before the first day, so it was left out.', 'omnievent' ) );
			$end = null;
		}

		$this->currency = $this->currency( $data );
		$races          = array();
		$options        = array();
		foreach ( $this->rows( $data, 'races' ) as $row ) {
			$race = $this->race( $row );
			if ( null === $race ) {
				continue;
			}
			$races[]                        = $race;
			$this->race_ids[ $row['key'] ] = $race['id'];
			$options                        = array_merge( $options, $this->options( $row, $race ) );
		}

		$series = $this->text( $data, 'series' );
		$status = $this->text( $data, 'eventStatus' );

		return $this->clean(
			array(
				'id'                  => $this->id,
				'name'                => $name,
				'description'         => $this->text( $data, 'description' ),
				'url'                 => $this->url( $data, 'url', __( 'Event page', 'omnievent' ) ),
				'language'            => $this->language( $data ),
				'translations'        => $this->translations( $data ),
				'startDate'           => $start,
				'endDate'             => $end,
				'dateConfirmed'       => $this->value( $data, 'dateExpected', false ) ? false : null,
				'previousStartDate'   => $this->date( $data, 'previousStartDate', __( 'Original first day', 'omnievent' ) ),
				'timeZone'            => $zone_name,
				'eventStatus'         => null === $status ? 'EventScheduled' : $status,
				'eventAttendanceMode' => $this->text( $data, 'eventAttendanceMode' ),
				'sportType'           => $this->text( $data, 'sportType' ),
				'sport'               => $this->text( $data, 'sport' ),
				'tags'                => $this->lines( $data, 'tags' ),
				'editionNumber'       => $this->integer( $data, 'editionNumber', __( 'Edition number', 'omnievent' ), 1 ),
				'participantRange'    => $this->participants( $data ),
				'series'              => null === $series ? null : array( 'name' => $series ),
				'circuits'            => $this->each( $data, 'circuits', 'circuit', __( 'Circuit', 'omnievent' ) ),
				'location'            => $this->location( $data ),
				'organizer'           => $this->organizer( $data ),
				'charities'           => $this->each( $data, 'charities', 'charity', __( 'Charity', 'omnievent' ) ),
				'images'              => $this->images( $data ),
				'registrationUrl'     => $this->url( $data, 'registrationUrl', __( 'Registration page', 'omnievent' ) ),
				'registrationWindow'  => $this->window( $data ),
				'races'               => $races,
				'registrationOptions' => $options,
				'services'            => $this->services( $data ),
				'policies'            => $this->each( $data, 'policies', 'policy', __( 'Refunds, transfers and other changes', 'omnievent' ), 'type' ),
				'travel'              => $this->each( $data, 'travel', 'travel_mode', __( 'How to get there', 'omnievent' ), 'mode' ),
				'schedule'            => $this->each( $data, 'schedule', 'schedule_item', __( 'Program', 'omnievent' ) ),
				'products'            => $this->each( $data, 'products', 'product', __( 'Product', 'omnievent' ) ),
				'questions'           => $this->each( $data, 'questions', 'question', __( 'Question', 'omnievent' ), 'text' ),
				'waivers'             => $this->each( $data, 'waivers', 'waiver', __( 'Declaration', 'omnievent' ) ),
				'links'               => $this->each( $data, 'links', 'link', __( 'Link', 'omnievent' ), 'title' ),
			)
		);
	}

	/**
	 * Builds a race.
	 *
	 * @param array $row Values of the race.
	 * @return array|null
	 */
	private function race( array $row ) {
		$name = $this->text( $row, 'name' );
		if ( null === $name ) {
			$this->problem( __( 'A race without a name was left out, together with its entry options.', 'omnievent' ) );
			return null;
		}
		$this->context[] = $name;

		$first = $this->date( $row, 'windowStart', __( 'Virtual race: first day', 'omnievent' ) );
		$last  = $this->date( $row, 'windowEnd', __( 'Virtual race: last day', 'omnievent' ) );
		$days  = array(
			'startDate' => $first,
			'endDate'   => $last,
		);
		if ( null === $first || null === $last || $last < $first ) {
			if ( null !== $first || null !== $last ) {
				$this->problem( __( 'The days of a virtual race need a first day and a later last day.', 'omnievent' ) );
			}
			$days = null;
		}

		$age_rule = $this->age_rule( $row );
		$race     = $this->clean(
			array(
				'id'                  => $this->id . '/' . $row['key'],
				'name'                => $name,
				'description'         => $this->text( $row, 'description' ),
				'translations'        => $this->translations( $row ),
				'url'                 => $this->url( $row, 'url', __( 'Race page', 'omnievent' ) ),
				'eventStatus'         => $this->text( $row, 'eventStatus' ),
				'sportType'           => $this->text( $row, 'sportType' ),
				'sport'               => $this->text( $row, 'sport' ),
				'discipline'          => $this->text( $row, 'discipline' ),
				'distance'            => $this->length( $row, 'distance', 'unit', __( 'Total distance', 'omnievent' ) ),
				'duration'            => $this->duration( $row, 'duration', __( 'Fixed duration', 'omnievent' ) ),
				'startTime'           => $this->instant( $row, 'startTime', __( 'Start', 'omnievent' ) ),
				'endTime'             => $this->instant( $row, 'endTime', __( 'End', 'omnievent' ) ),
				'participationWindow' => $days,
				'competitive'         => $this->yes_no( $row, 'competitive' ),
				'location'            => array( 'name' => $this->text( $row, 'startPlace' ) ),
				'finishLocation'      => array( 'name' => $this->text( $row, 'finishPlace' ) ),
				'participation'       => $this->text( $row, 'participation' ),
				'participantRange'    => $this->participants( $row ),
				'capacity'            => $this->integer( $row, 'capacity', __( 'Places', 'omnievent' ) ),
				'timeLimit'           => $this->duration( $row, 'timeLimit', __( 'Time limit', 'omnievent' ) ),
				'waves'               => $this->each( $row, 'waves', 'wave', __( 'Wave', 'omnievent' ) ),
				'segments'            => $this->each( $row, 'segments', 'segment', __( 'Leg', 'omnievent' ), 'discipline' ),
				'course'              => $this->course( $row ),
				'cutoffs'             => $this->each( $row, 'cutoffs', 'cutoff', __( 'Cutoff', 'omnievent' ), 'checkpoint' ),
				'aidStations'         => $this->each( $row, 'aidStations', 'aid_station', __( 'Aid station', 'omnievent' ) ),
				'aidStationCount'     => $this->integer( $row, 'aidStationCount', __( 'Number of aid stations', 'omnievent' ) ),
				'pacers'              => $this->each( $row, 'pacers', 'pacer', __( 'Pacer', 'omnievent' ), 'targetTime' ),
				'equipment'           => $this->each( $row, 'equipment', 'equipment', __( 'Equipment', 'omnievent' ) ),
				'accessibility'       => $this->value( $row, 'accessibility', array() ),
				'dogsAllowed'         => $this->yes_no( $row, 'dogsAllowed' ),
				'qualifiesFor'        => $this->each( $row, 'qualifiesFor', 'qualification', __( 'A result counts for', 'omnievent' ) ),
				'eligibility'         => array(
					'ageRules'      => $age_rule ? array( $age_rule ) : array(),
					'divisions'     => $this->value( $row, 'divisions', array() ),
					'prerequisites' => $this->lines( $row, 'prerequisites' ),
					'requirements'  => $this->each( $row, 'requirements', 'requirement', __( 'Requirement', 'omnievent' ), 'description' ),
				),
				'categories'          => $this->each( $row, 'categories', 'category', __( 'Category', 'omnievent' ) ),
			)
		);
		array_pop( $this->context );
		return $race;
	}

	/**
	 * Builds the course of a race.
	 *
	 * @param array $row Values of the race.
	 * @return array
	 */
	private function course( array $row ) {
		$route = $this->url( $row, 'routeUrl', __( 'GPX file (address)', 'omnievent' ) );
		return array(
			'topology'       => $this->text( $row, 'topology' ),
			'laps'           => $this->integer( $row, 'laps', __( 'Laps', 'omnievent' ), 1 ),
			'surfaces'       => $this->value( $row, 'surfaces', array() ),
			'profile'        => $this->text( $row, 'profile' ),
			'environments'   => $this->value( $row, 'environments', array() ),
			'elevationGain'  => $this->length( $row, 'elevationGain', 'elevationUnit', __( 'Total climb', 'omnievent' ) ),
			'elevationLoss'  => $this->length( $row, 'elevationLoss', 'elevationUnit', __( 'Total descent', 'omnievent' ) ),
			'route'          => null === $route ? null : array(
				'url'       => $route,
				'mediaType' => 'application/gpx+xml',
			),
			'mapUrl'         => $this->url( $row, 'mapUrl', __( 'Map (address)', 'omnievent' ) ),
			'certifications' => $this->each( $row, 'certifications', 'certification', __( 'Certification', 'omnievent' ), 'body' ),
		);
	}

	/**
	 * Builds the entry options of a race.
	 *
	 * @param array $row  Values of the race.
	 * @param array $race The race.
	 * @return array[]
	 */
	private function options( array $row, array $race ) {
		$this->context[] = $race['name'];
		$options         = array();
		foreach ( $this->rows( $row, 'options' ) as $option ) {
			$name = $this->required( $option, 'name', __( 'Entry option', 'omnievent' ) );
			if ( null === $name ) {
				continue;
			}
			$this->context[] = $name;

			$id  = $race['id'] . '/' . $option['key'];
			$min = $this->integer( $option, 'teamMin', __( 'Smallest team', 'omnievent' ), 1 );
			$max = $this->integer( $option, 'teamMax', __( 'Largest team', 'omnievent' ), 1 );
			if ( null !== $min && null !== $max && $max < $min ) {
				$this->problem( __( 'The largest team is smaller than the smallest team, so the team size was left out.', 'omnievent' ) );
				$min = null;
				$max = null;
			}

			$options[] = $this->clean(
				array(
					'id'                 => $id,
					'race'               => array( 'ref' => $race['id'] ),
					'name'               => $name,
					'translations'       => $this->translations( $option ),
					'url'                => $this->url( $option, 'url', __( 'Where to register', 'omnievent' ) ),
					'participation'      => $this->text( $option, 'participation' ),
					'teamType'           => $this->text( $option, 'teamType' ),
					'teamSize'           => array(
						'min' => $min,
						'max' => $max,
					),
					'registrationWindow' => $this->window( $option ),
					'capacity'           => $this->integer( $option, 'capacity', __( 'Places', 'omnievent' ) ),
					'availability'       => $this->text( $option, 'availability' ),
					'entryMethod'        => $this->text( $option, 'entryMethod' ),
					'competitive'        => $this->yes_no( $option, 'competitive' ),
					'includes'           => $this->lines( $option, 'includes' ),
					'offers'             => $this->offers( $option, $id ),
				)
			);
			array_pop( $this->context );
		}
		array_pop( $this->context );
		return $options;
	}

	/**
	 * Builds the prices of an entry option.
	 *
	 * @param array  $row Values of the option.
	 * @param string $id  Id of the option.
	 * @return array[]
	 */
	private function offers( array $row, $id ) {
		$offers = array();
		foreach ( $this->rows( $row, 'offers' ) as $offer ) {
			$name  = $this->text( $offer, 'name' );
			$price = $this->money( $offer, 'price', __( 'Price', 'omnievent' ) );
			if ( null === $price ) {
				if ( null === $this->text( $offer, 'price' ) ) {
					$this->problem( __( 'A price without an amount was left out.', 'omnievent' ) );
				}
				continue;
			}
			$from    = $this->instant( $offer, 'validFrom', __( 'From', 'omnievent' ) );
			$through = $this->instant( $offer, 'validThrough', __( 'Until', 'omnievent' ) );
			if ( $this->reversed( $from, $through ) ) {
				$this->problem(
					/* translators: %s: amount and currency. */
					sprintf( __( 'The price %s ends before it starts, so it was left out.', 'omnievent' ), $price['value'] . ' ' . $price['currency'] )
				);
				continue;
			}
			$offers[] = $this->clean(
				array(
					'id'              => $id . '/' . $offer['key'],
					'name'            => $name,
					'price'           => $price,
					'priceBasis'      => $this->text( $offer, 'priceBasis' ),
					'priceComponents' => $this->each( $offer, 'components', 'price_component', __( 'Fee', 'omnievent' ) ),
					'validFrom'       => $from,
					'validThrough'    => $through,
					'availability'    => $this->text( $offer, 'availability' ),
					'salesChannel'    => $this->text( $offer, 'salesChannel' ),
					'quantity'        => $this->integer( $offer, 'quantity', __( 'Places at this price', 'omnievent' ) ),
				)
			);
		}
		return $offers;
	}

	/**
	 * Builds a fee or tax of a price.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function price_component( array $row ) {
		$amount = $this->money( $row, 'amount', __( 'Amount', 'omnievent' ) );
		if ( null === $amount ) {
			if ( null === $this->text( $row, 'amount' ) ) {
				$this->problem( __( 'It has no amount, so it was left out.', 'omnievent' ) );
			}
			return null;
		}
		return array(
			'type'     => $this->text( $row, 'type' ),
			'name'     => $this->text( $row, 'name' ),
			'amount'   => $amount,
			'included' => ! $this->value( $row, 'extra', false ),
		);
	}

	/**
	 * Builds a requirement for entry.
	 *
	 * @param array $row Values.
	 * @return array
	 */
	private function requirement( array $row ) {
		return array(
			'type'        => $this->text( $row, 'type' ),
			'required'    => ! $this->value( $row, 'optional', false ),
			'description' => $this->text( $row, 'description' ),
			'url'         => $this->url( $row, 'url', __( 'More information (address)', 'omnievent' ) ),
		);
	}

	/**
	 * Builds a ranking category.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function category( array $row ) {
		$age_rule = $this->age_rule( $row );
		$name     = $this->required( $row, 'name', __( 'Category', 'omnievent' ) );
		return null === $name ? null : array(
			'name'     => $name,
			'division' => $this->text( $row, 'division' ),
			'ageRules' => $age_rule ? array( $age_rule ) : array(),
		);
	}

	/**
	 * Builds a start wave.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function wave( array $row ) {
		$name = $this->required( $row, 'name', __( 'Wave', 'omnievent' ) );
		return null === $name ? null : array(
			'name'      => $name,
			'startTime' => $this->instant( $row, 'startTime', __( 'Start', 'omnievent' ) ),
			'capacity'  => $this->integer( $row, 'capacity', __( 'Places', 'omnievent' ) ),
		);
	}

	/**
	 * Builds a multisport or relay leg.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function segment( array $row ) {
		$discipline = $this->required( $row, 'discipline', __( 'Leg', 'omnievent' ) );
		return null === $discipline ? null : array(
			'name'       => $this->text( $row, 'name' ),
			'discipline' => $discipline,
			'distance'   => $this->length( $row, 'distance', 'unit', __( 'Distance', 'omnievent' ) ),
			'waterType'  => $this->text( $row, 'waterType' ),
		);
	}

	/**
	 * Builds a course certification.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function certification( array $row ) {
		$body = $this->required( $row, 'body', __( 'Certification', 'omnievent' ) );
		return null === $body ? null : array(
			'body'  => $body,
			'value' => $this->text( $row, 'value' ),
		);
	}

	/**
	 * Builds a cutoff.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function cutoff( array $row ) {
		$checkpoint = $this->required( $row, 'checkpoint', __( 'Cutoff', 'omnievent' ) );
		$limit      = $this->duration( $row, 'timeLimit', __( 'Time since the start', 'omnievent' ) );
		if ( null === $checkpoint ) {
			return null;
		}
		if ( null === $limit ) {
			$this->problem( __( 'It has no time, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'checkpoint' => $checkpoint,
			'distance'   => $this->length( $row, 'distance', 'unit', __( 'Distance from the start', 'omnievent' ) ),
			'timeLimit'  => $limit,
		);
	}

	/**
	 * Builds what participants get at no extra cost.
	 *
	 * @param array $data Values of the event.
	 * @return array[]
	 */
	private function services( array $data ) {
		$detailed = $this->each( $data, 'serviceDetails', 'service', __( 'Included', 'omnievent' ) );
		$for_all  = array();
		foreach ( $detailed as $service ) {
			if ( ! isset( $service['appliesTo'] ) ) {
				$for_all[] = $service['type'];
			}
		}
		// A ticked service that is also described for the whole event would be there twice.
		$services = array();
		foreach ( array_diff( $this->value( $data, 'services', array() ), $for_all ) as $type ) {
			$services[] = array( 'type' => $type );
		}
		return array_merge( $services, $detailed );
	}

	/**
	 * Builds an included item with details.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function service( array $row ) {
		$applies_to = $this->applies_to( $row );
		$type       = $this->text( $row, 'type' );
		$name       = $this->text( $row, 'name' );
		if ( false === $applies_to ) {
			return null;
		}
		if ( 'other' === $type && null === $name ) {
			$this->problem( __( 'It has no name, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'type'        => $type,
			'name'        => $name,
			'description' => $this->text( $row, 'description' ),
			'appliesTo'   => $applies_to,
		);
	}

	/**
	 * Builds a rule about refunds or changes.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function policy( array $row ) {
		$applies_to = $this->applies_to( $row );
		if ( false === $applies_to ) {
			return null;
		}
		$label      = __( 'Part paid back, in %', 'omnievent' );
		$percentage = $this->number( $row, 'refundPercentage', $label );
		if ( null !== $percentage && ( $percentage < 0 || $percentage > 100 ) ) {
			$percentage = $this->invalid( $label, (string) $percentage );
		}
		return array(
			'type'             => $this->text( $row, 'type' ),
			'allowed'          => 'no' !== $this->text( $row, 'allowed' ),
			'deadline'         => $this->instant( $row, 'deadline', __( 'Last moment to ask', 'omnievent' ) ),
			'refundPercentage' => $percentage,
			'fee'              => $this->money( $row, 'fee', __( 'Cost of the change', 'omnievent' ) ),
			'description'      => $this->text( $row, 'description' ),
			'url'              => $this->url( $row, 'url', __( 'More information (address)', 'omnievent' ) ),
			'appliesTo'        => $applies_to,
		);
	}

	/**
	 * Builds a way to get to the event.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function travel_mode( array $row ) {
		$description = $this->text( $row, 'description' );
		$url         = $this->url( $row, 'url', __( 'More information (address)', 'omnievent' ) );
		if ( null === $description && null === $url ) {
			$this->problem( __( 'It has no address and no text, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'mode'        => $this->text( $row, 'mode' ),
			'description' => $description,
			'url'         => $url,
		);
	}

	/**
	 * Builds a circuit.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function circuit( array $row ) {
		$name = $this->required( $row, 'name', __( 'Circuit', 'omnievent' ) );
		return null === $name ? null : array(
			'name'   => $name,
			'url'    => $this->url( $row, 'url', __( 'Address', 'omnievent' ) ),
			'season' => $this->text( $row, 'season' ),
		);
	}

	/**
	 * Builds a charity.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function charity( array $row ) {
		$name = $this->required( $row, 'name', __( 'Charity', 'omnievent' ) );
		return null === $name ? null : array(
			'name' => $name,
			'url'  => $this->url( $row, 'url', __( 'Address', 'omnievent' ) ),
		);
	}

	/**
	 * Builds an aid station.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function aid_station( array $row ) {
		$name     = $this->text( $row, 'name' );
		$distance = $this->length( $row, 'distance', 'unit', __( 'Distance from the start', 'omnievent' ) );
		if ( null === $name && null === $distance ) {
			$this->problem( __( 'It has no name and no distance, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'name'     => $name,
			'distance' => $distance,
			'provides' => $this->value( $row, 'provides', array() ),
		);
	}

	/**
	 * Builds a pacer.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function pacer( array $row ) {
		$time = $this->duration( $row, 'targetTime', __( 'Finish time', 'omnievent' ) );
		if ( null === $time ) {
			$this->problem( __( 'It has no time, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'targetTime'  => $time,
			'description' => $this->text( $row, 'description' ),
		);
	}

	/**
	 * Builds a piece of equipment.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function equipment( array $row ) {
		$name = $this->required( $row, 'name', __( 'Equipment', 'omnievent' ) );
		return null === $name ? null : array(
			'name'        => $name,
			'rule'        => $this->text( $row, 'rule' ),
			'description' => $this->text( $row, 'description' ),
		);
	}

	/**
	 * Builds a race or ranking that a result counts for.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function qualification( array $row ) {
		$name   = $this->required( $row, 'name', __( 'A result counts for', 'omnievent' ) );
		$label  = __( 'Points', 'omnievent' );
		$points = $this->number( $row, 'points', $label );
		if ( null !== $points && $points < 0 ) {
			$points = $this->invalid( $label, (string) $points );
		}
		return null === $name ? null : array(
			'name'     => $name,
			'category' => $this->text( $row, 'category' ),
			'points'   => $points,
			'url'      => $this->url( $row, 'url', __( 'Address', 'omnievent' ) ),
		);
	}

	/**
	 * Reads the number of participants.
	 *
	 * @param array $data Values.
	 * @return array|null
	 */
	private function participants( array $data ) {
		$min  = $this->integer( $data, 'participantsMin', __( 'Participants, at least', 'omnievent' ) );
		$max  = $this->integer( $data, 'participantsMax', __( 'Participants, at most', 'omnievent' ) );
		$year = $this->integer( $data, 'participantsYear', __( 'Counted in the edition of', 'omnievent' ), 1 );
		if ( null === $min && null === $max ) {
			return null;
		}
		if ( null !== $min && null !== $max && $max < $min ) {
			$this->problem( __( 'The highest number of participants is below the lowest, so both were left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'min'  => $min,
			'max'  => $max,
			'year' => $year,
		);
	}

	/**
	 * Reads the answer to a yes or no question.
	 *
	 * @param array  $data Values.
	 * @param string $key  Key.
	 * @return bool|null Null when it was not answered.
	 */
	private function yes_no( array $data, $key ) {
		$answer = $this->text( $data, $key );
		return null === $answer ? null : 'yes' === $answer;
	}

	/**
	 * Builds a program item.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function schedule_item( array $row ) {
		$name       = $this->required( $row, 'name', __( 'Program', 'omnievent' ) );
		$start      = $this->instant( $row, 'startTime', __( 'From', 'omnievent' ) );
		$end        = $this->instant( $row, 'endTime', __( 'Until', 'omnievent' ) );
		$applies_to = $this->applies_to( $row );
		if ( null === $name || false === $applies_to ) {
			return null;
		}
		if ( null === $start ) {
			$this->problem( __( 'It has no start time, so it was left out.', 'omnievent' ) );
			return null;
		}
		if ( $this->reversed( $start, $end ) ) {
			$this->problem( __( 'It ends before it starts, so the end was left out.', 'omnievent' ) );
			$end = null;
		}
		return array(
			'name'        => $name,
			'type'        => $this->text( $row, 'type' ),
			'startTime'   => $start,
			'endTime'     => $end,
			'location'    => array( 'name' => $this->text( $row, 'place' ) ),
			'description' => $this->text( $row, 'description' ),
			'appliesTo'   => $applies_to,
		);
	}

	/**
	 * Builds a product.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function product( array $row ) {
		$name       = $this->required( $row, 'name', __( 'Product', 'omnievent' ) );
		$applies_to = $this->applies_to( $row );
		if ( null === $name || false === $applies_to ) {
			return null;
		}
		$id       = $this->id . '/' . $row['key'];
		$price    = $this->money( $row, 'price', __( 'Price', 'omnievent' ) );
		$variants = array();
		foreach ( $this->rows( $row, 'variants' ) as $variant ) {
			$label = $this->required( $variant, 'name', __( 'Variant', 'omnievent' ) );
			if ( null !== $label ) {
				$variants[] = array(
					'id'           => $id . '/' . $variant['key'],
					'name'         => $label,
					'availability' => $this->text( $variant, 'availability' ),
				);
			}
		}
		return array(
			'id'          => $id,
			'name'        => $name,
			'type'        => $this->text( $row, 'type' ),
			'description' => $this->text( $row, 'description' ),
			'variants'    => $variants,
			'offers'      => null === $price ? array() : array(
				array(
					'price'      => $price,
					'priceBasis' => 'item',
				),
			),
			'appliesTo'   => $applies_to,
		);
	}

	/**
	 * Builds a question of the registration form.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function question( array $row ) {
		$text       = $this->required( $row, 'text', __( 'Question', 'omnievent' ) );
		$applies_to = $this->applies_to( $row );
		if ( null === $text || false === $applies_to ) {
			return null;
		}
		$id      = $this->id . '/' . $row['key'];
		$type    = $this->text( $row, 'type' );
		$options = array();
		if ( 'singleChoice' === $type || 'multipleChoice' === $type ) {
			foreach ( $this->rows( $row, 'choices' ) as $choice ) {
				$label = $this->required( $choice, 'label', __( 'Choice', 'omnievent' ) );
				if ( null !== $label ) {
					$options[] = array(
						'id'    => $id . '/' . $choice['key'],
						'label' => $label,
					);
				}
			}
			if ( ! $options ) {
				$this->problem( __( 'It has no choices, so it was left out.', 'omnievent' ) );
				return null;
			}
		}
		return array(
			'id'        => $id,
			'text'      => $text,
			'type'      => $type,
			'required'  => $this->value( $row, 'required', false ),
			'options'   => $options,
			'appliesTo' => $applies_to,
		);
	}

	/**
	 * Builds a declaration to accept.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function waiver( array $row ) {
		$name       = $this->required( $row, 'name', __( 'Declaration', 'omnievent' ) );
		$applies_to = $this->applies_to( $row );
		$url        = $this->url( $row, 'url', __( 'Page or file (address)', 'omnievent' ) );
		$text       = $this->text( $row, 'text' );
		if ( null === $name || false === $applies_to ) {
			return null;
		}
		if ( null === $url && null === $text ) {
			$this->problem( __( 'It has no address and no text, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'id'        => $this->id . '/' . $row['key'],
			'name'      => $name,
			'version'   => $this->text( $row, 'version' ),
			'url'       => $url,
			'text'      => $text,
			'required'  => ! $this->value( $row, 'optional', false ),
			'appliesTo' => $applies_to,
		);
	}

	/**
	 * Builds a link.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function link( array $row ) {
		$url = $this->url( $row, 'url', __( 'Address', 'omnievent' ) );
		if ( null === $url ) {
			$this->problem( __( 'It has no address, so it was left out.', 'omnievent' ) );
			return null;
		}
		return array(
			'rel'   => $this->text( $row, 'rel' ),
			'url'   => $url,
			'title' => $this->text( $row, 'title' ),
		);
	}

	/**
	 * Builds the place of the event.
	 *
	 * @param array $data Values.
	 * @return array
	 */
	private function location( array $data ) {
		$latitude  = $this->coordinate( $data, 'latitude', 90, __( 'Latitude', 'omnievent' ) );
		$longitude = $this->coordinate( $data, 'longitude', 180, __( 'Longitude', 'omnievent' ) );
		$has_both  = null !== $latitude && null !== $longitude;
		if ( ! $has_both && ( null !== $latitude || null !== $longitude ) ) {
			$this->problem( __( 'The position needs both a latitude and a longitude.', 'omnievent' ) );
		}
		return array(
			'name'    => $this->text( $data, 'placeName' ),
			'address' => array(
				'streetAddress'   => $this->text( $data, 'streetAddress' ),
				'addressLocality' => $this->text( $data, 'addressLocality' ),
				'addressRegion'   => $this->text( $data, 'addressRegion' ),
				'postalCode'      => $this->text( $data, 'postalCode' ),
				'addressCountry'  => $this->pattern( $data, 'addressCountry', '/^[A-Z]{2}$/', __( 'Country', 'omnievent' ), 'strtoupper' ),
			),
			'geo'     => $has_both ? array(
				'latitude'  => $latitude,
				'longitude' => $longitude,
			) : null,
		);
	}

	/**
	 * Builds the organizer.
	 *
	 * @param array $data Values.
	 * @return array|null
	 */
	private function organizer( array $data ) {
		$email = $this->text( $data, 'organizerEmail' );
		if ( null !== $email && ! is_email( $email ) ) {
			$this->invalid( __( 'Public email', 'omnievent' ), $email );
			$email = null;
		}
		$organizer = $this->clean(
			array(
				'name'      => $this->text( $data, 'organizerName' ),
				'url'       => $this->url( $data, 'organizerUrl', __( 'Organizer website', 'omnievent' ) ),
				'email'     => $email,
				'telephone' => $this->text( $data, 'organizerTelephone' ),
			)
		);
		if ( $organizer && ! isset( $organizer['name'] ) ) {
			$this->problem( __( 'The organizer has no name, so it was left out.', 'omnievent' ) );
			return null;
		}
		return $organizer;
	}

	/**
	 * Reads the translations of a row, by language.
	 *
	 * @param array $row Values.
	 * @return array[]
	 */
	private function translations( array $row ) {
		$translations = array();
		foreach ( $this->rows( $row, 'translations' ) as $translation ) {
			$language = $this->language( $translation );
			$texts    = $this->clean(
				array(
					'name'        => $this->text( $translation, 'name' ),
					'description' => $this->text( $translation, 'description' ),
				)
			);
			if ( null === $language ) {
				$this->problem( __( 'A translation without a language was left out.', 'omnievent' ) );
			} elseif ( $texts ) {
				$translations[ $language ] = $texts;
			}
		}
		return $translations;
	}

	/**
	 * Turns ticked races into references.
	 *
	 * @param array $row Values.
	 * @return array[]|false False when none of the ticked races is in the file: without them the row would
	 *                       wrongly apply to the whole event.
	 */
	private function applies_to( array $row ) {
		$keys       = $this->value( $row, 'races', array() );
		$references = array();
		foreach ( $keys as $key ) {
			if ( isset( $this->race_ids[ $key ] ) ) {
				$references[] = array( 'ref' => $this->race_ids[ $key ] );
			}
		}
		if ( $keys && ! $references ) {
			$this->problem( __( 'It is only for races that are no longer in the file, so it was left out.', 'omnievent' ) );
			return false;
		}
		return $references;
	}

	/**
	 * Builds each row of a group.
	 *
	 * @param array  $data     Values that hold the group.
	 * @param string $key      Key of the group.
	 * @param string $method   Method that builds a row, or returns null to leave it out.
	 * @param string $label    What a row is called.
	 * @param string $name_key Field that names a row in problems.
	 * @return array[]
	 */
	private function each( array $data, $key, $method, $label, $name_key = 'name' ) {
		$items = array();
		foreach ( $this->rows( $data, $key ) as $row ) {
			$name            = $this->text( $row, $name_key );
			$this->context[] = null === $name ? $label : $label . ' ' . $name;
			$item            = $this->{$method}( $row );
			array_pop( $this->context );
			if ( null !== $item ) {
				$items[] = $this->clean( $item );
			}
		}
		return $items;
	}

	/**
	 * Reads the rows of a group.
	 *
	 * @param array  $data Values.
	 * @param string $key  Key of the group.
	 * @return array[]
	 */
	private function rows( array $data, $key ) {
		return $this->value( $data, $key, array() );
	}

	/**
	 * Reads a raw value.
	 *
	 * @param array  $data     Values.
	 * @param string $key      Key.
	 * @param mixed  $fallback Used when the key is missing.
	 * @return mixed
	 */
	private function value( array $data, $key, $fallback ) {
		return isset( $data[ $key ] ) ? $data[ $key ] : $fallback;
	}

	/**
	 * Reads a text.
	 *
	 * @param array  $data Values.
	 * @param string $key  Key.
	 * @return string|null
	 */
	private function text( array $data, $key ) {
		$text = trim( $this->value( $data, $key, '' ) );
		return '' === $text ? null : $text;
	}

	/**
	 * Reads a text that a row cannot do without.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label What the row is called.
	 * @return string|null
	 */
	private function required( array $data, $key, $label ) {
		$text = $this->text( $data, $key );
		if ( null === $text ) {
			/* translators: %s: what was left out, such as Category. */
			$this->problem( sprintf( __( '%s without a name was left out.', 'omnievent' ), $label ) );
		}
		return $text;
	}

	/**
	 * Reads one value per line.
	 *
	 * @param array  $data Values.
	 * @param string $key  Key.
	 * @return string[]
	 */
	private function lines( array $data, $key ) {
		return array_values( array_filter( array_map( 'trim', explode( "\n", $this->value( $data, $key, '' ) ) ), 'strlen' ) );
	}

	/**
	 * Reads a text of a fixed form.
	 *
	 * @param array         $data    Values.
	 * @param string        $key     Key.
	 * @param string        $pattern Regular expression.
	 * @param string        $label   Label of the field.
	 * @param callable|null $prepare Applied first.
	 * @return string|null
	 */
	private function pattern( array $data, $key, $pattern, $label, $prepare = null ) {
		$text = $this->text( $data, $key );
		if ( null === $text ) {
			return null;
		}
		$value = $prepare ? $prepare( $text ) : $text;
		return preg_match( $pattern, $value ) ? $value : $this->invalid( $label, $text );
	}

	/**
	 * Reads a language tag.
	 *
	 * @param array $data Values.
	 * @return string|null
	 */
	private function language( array $data ) {
		return $this->pattern( $data, 'language', '/^[A-Za-z]{2,8}(-[A-Za-z0-9]{1,8})*$/', __( 'Language', 'omnievent' ) );
	}

	/**
	 * Reads the currency of the event.
	 *
	 * @param array $data Values.
	 * @return string Empty when there is none.
	 */
	private function currency( array $data ) {
		return (string) $this->pattern( $data, 'currency', '/^[A-Z]{3}$/', __( 'Currency of all prices', 'omnievent' ), 'strtoupper' );
	}

	/**
	 * Reads a web address.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @return string|null
	 */
	private function url( array $data, $key, $label ) {
		$text = $this->text( $data, $key );
		return null === $text ? null : $this->clean_url( $text, $label );
	}

	/**
	 * Checks a web address and encodes the characters that a URI cannot have.
	 *
	 * @param string $text  Address.
	 * @param string $label Label of the field.
	 * @return string|null
	 */
	private function clean_url( $text, $label ) {
		$url = preg_replace_callback(
			'/[^\x21-\x7E]|["<>\\\\^`{|}]|%(?![0-9A-Fa-f]{2})/',
			static function ( $found ) {
				return rawurlencode( $found[0] );
			},
			$text
		);
		return preg_match( '#^https?://#i', $url ) && filter_var( $url, FILTER_VALIDATE_URL ) ? $url : $this->invalid( $label, $text );
	}

	/**
	 * Reads the addresses of the images.
	 *
	 * @param array $data Values.
	 * @return string[]
	 */
	private function images( array $data ) {
		$images = array();
		foreach ( $this->lines( $data, 'images' ) as $line ) {
			$images[] = $this->clean_url( $line, __( 'Images', 'omnievent' ) );
		}
		return array_values( array_unique( array_filter( $images ) ) );
	}

	/**
	 * Reads a date.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @return string|null
	 */
	private function date( array $data, $key, $label ) {
		$text = $this->text( $data, $key );
		if ( null === $text ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $text );
		return $date && $date->format( 'Y-m-d' ) === $text ? $text : $this->invalid( $label, $text );
	}

	/**
	 * Reads a local time and adds the offset it has in the time zone of the event.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @return string|null
	 */
	private function instant( array $data, $key, $label ) {
		$text = $this->text( $data, $key );
		if ( null === $text ) {
			return null;
		}
		$short = substr( $text, 0, 16 );
		$check = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $short, new DateTimeZone( 'UTC' ) );
		if ( ! $check || $check->format( 'Y-m-d\TH:i' ) !== $short ) {
			return $this->invalid( $label, $text );
		}
		return ( new DateTimeImmutable( $short, $this->zone ) )->format( 'Y-m-d\TH:i:sP' );
	}

	/**
	 * Whether two times are in the wrong order.
	 *
	 * @param string|null $from    Start.
	 * @param string|null $through End.
	 * @return bool
	 */
	private function reversed( $from, $through ) {
		return null !== $from && null !== $through && strtotime( $through ) < strtotime( $from );
	}

	/**
	 * Reads when registration opens and closes.
	 *
	 * @param array $data Values.
	 * @return array
	 */
	private function window( array $data ) {
		$opens  = $this->instant( $data, 'opensAt', __( 'Registration opens', 'omnievent' ) );
		$closes = $this->instant( $data, 'closesAt', __( 'Registration closes', 'omnievent' ) );
		if ( $this->reversed( $opens, $closes ) ) {
			$this->problem( __( 'Registration closes before it opens, so both times were left out.', 'omnievent' ) );
			return array();
		}
		return array(
			'opensAt'  => $opens,
			'closesAt' => $closes,
		);
	}

	/**
	 * Reads hours and minutes.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @return string|null ISO 8601 duration.
	 */
	private function duration( array $data, $key, $label ) {
		$text = $this->text( $data, $key );
		if ( null === $text ) {
			return null;
		}
		if ( ! preg_match( '/^(\d{1,4})(?::([0-5]\d))?$/', $text, $parts ) ) {
			return $this->invalid( $label, $text );
		}
		$hours   = (int) $parts[1];
		$minutes = isset( $parts[2] ) ? (int) $parts[2] : 0;
		if ( 0 === $hours && 0 === $minutes ) {
			return $this->invalid( $label, $text );
		}
		return 'PT' . ( $hours ? $hours . 'H' : '' ) . ( $minutes ? $minutes . 'M' : '' );
	}

	/**
	 * Reads a number. A comma is a decimal comma.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @return float|null
	 */
	private function number( array $data, $key, $label ) {
		$text = $this->pattern( $data, $key, '/^-?\d+([.,]\d+)?$/', $label );
		return null === $text ? null : (float) str_replace( ',', '.', $text );
	}

	/**
	 * Reads a whole number.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @param int    $min   Smallest value.
	 * @return int|null
	 */
	private function integer( array $data, $key, $label, $min = 0 ) {
		$text = $this->pattern( $data, $key, '/^\d{1,9}$/', $label );
		if ( null === $text ) {
			return null;
		}
		return (int) $text >= $min ? (int) $text : $this->invalid( $label, $text );
	}

	/**
	 * Reads a coordinate.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param int    $limit Largest value, in both directions.
	 * @param string $label Label of the field.
	 * @return float|null
	 */
	private function coordinate( array $data, $key, $limit, $label ) {
		$number = $this->number( $data, $key, $label );
		return null === $number || abs( $number ) <= $limit ? $number : $this->invalid( $label, (string) $number );
	}

	/**
	 * Reads a length and its unit.
	 *
	 * @param array  $data     Values.
	 * @param string $key      Key of the number.
	 * @param string $unit_key Key of the unit.
	 * @param string $label    Label of the field.
	 * @return array|null
	 */
	private function length( array $data, $key, $unit_key, $label ) {
		$number = $this->number( $data, $key, $label );
		if ( null === $number ) {
			return null;
		}
		if ( $number < 0 ) {
			return $this->invalid( $label, (string) $number );
		}
		return array(
			'value'    => $number,
			'unitCode' => $this->text( $data, $unit_key ),
		);
	}

	/**
	 * Reads an amount of money.
	 *
	 * @param array  $data  Values.
	 * @param string $key   Key.
	 * @param string $label Label of the field.
	 * @return array|null
	 */
	private function money( array $data, $key, $label ) {
		// More than two decimals is refused, because "1.000" can mean one or a thousand.
		$text = $this->pattern( $data, $key, '/^\d+([.,]\d{1,2})?$/', $label );
		if ( null === $text ) {
			return null;
		}
		if ( '' === $this->currency ) {
			$this->problem( __( 'Prices need a currency.', 'omnievent' ) );
			return null;
		}
		$parts = explode( '.', str_replace( ',', '.', $text ) . '.' );
		return array(
			'value'    => $parts[0] . '.' . str_pad( $parts[1], 2, '0' ),
			'currency' => $this->currency,
		);
	}

	/**
	 * Reads an age range.
	 *
	 * @param array $row Values.
	 * @return array|null
	 */
	private function age_rule( array $row ) {
		$min = $this->integer( $row, 'minAge', __( 'Youngest age', 'omnievent' ) );
		$max = $this->integer( $row, 'maxAge', __( 'Oldest age', 'omnievent' ) );
		if ( null === $min && null === $max ) {
			return null;
		}
		if ( null !== $min && null !== $max && $max < $min ) {
			$this->problem( __( 'The oldest age is below the youngest age, so both were left out.', 'omnievent' ) );
			return null;
		}
		return $this->clean(
			array(
				'minAge'             => $min,
				'maxAge'             => $max,
				'ageCalculationDate' => $this->date( $row, 'ageDate', __( 'Age measured on', 'omnievent' ) ),
			)
		);
	}

	/**
	 * Removes values that are not filled in.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	private function clean( array $values ) {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$value          = $this->clean( $value );
				$values[ $key ] = $value;
			}
			if ( null === $value || array() === $value ) {
				unset( $values[ $key ] );
			}
		}
		return $values;
	}

	/**
	 * Reports a value that was not understood.
	 *
	 * @param string $label Label of the field.
	 * @param string $value The value.
	 * @return null
	 */
	private function invalid( $label, $value ) {
		/* translators: 1: label of the field, 2: what was typed. */
		$this->problem( sprintf( __( '%1$s was not understood and was left out: %2$s', 'omnievent' ), $label, $value ) );
		return null;
	}

	/**
	 * Reports a problem.
	 *
	 * @param string $message Message.
	 */
	private function problem( $message ) {
		$this->problems[] = implode( ' › ', array_merge( $this->context, array( $message ) ) );
	}
}
