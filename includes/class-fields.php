<?php
/**
 * Describes what the event editor asks for.
 *
 * The same list draws the editor (assets/editor.js) and cleans what it sends back.
 *
 * @package OmniEvent
 */

namespace Sportic\OmniEvent\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Field definitions.
 *
 * Types: text, textarea, date, datetime, select, checkbox, checks (several of options),
 * lines (one value per line), images, races (some races of this event) and group (repeated rows).
 * Rows of a group marked "keyed" get a permanent key, which becomes part of their public id.
 */
class Fields {

	/**
	 * Sections of the editor, each with its fields.
	 *
	 * @return array[]
	 */
	public static function sections() {
		return array(
			array(
				'title'  => __( 'Event', 'omnievent' ),
				'fields' => self::fold_after( 'translations', self::event() ),
			),
			array(
				'title'  => __( 'Place and organizer', 'omnievent' ),
				'fields' => self::place(),
			),
			array(
				'title'  => __( 'Races, entries and fees', 'omnievent' ),
				'fields' => array(
					self::field(
						'currency',
						__( 'Currency of all prices', 'omnievent' ),
						'text',
						array(
							'help' => __( 'Three letters, such as RON or EUR.', 'omnievent' ),
							'size' => 3,
						)
					),
					self::group( 'races', __( 'Races', 'omnievent' ), __( 'Add race', 'omnievent' ), self::fold_after( 'options', self::race() ), true ),
				),
			),
			array(
				'title'  => __( 'What is included, and changes to an entry', 'omnievent' ),
				'fields' => self::services(),
			),
			array(
				'title'  => __( 'Program, extras and registration form', 'omnievent' ),
				'fields' => self::extras(),
			),
		);
	}

	/**
	 * All top-level fields.
	 *
	 * @return array[]
	 */
	public static function all() {
		return array_merge( ...array_column( self::sections(), 'fields' ) );
	}

	/**
	 * Values a new event starts with.
	 *
	 * @return array
	 */
	public static function defaults() {
		$zone = wp_timezone_string();
		return array(
			'eventStatus' => 'EventScheduled',
			'url'         => home_url( '/' ),
			'language'    => str_replace( '_', '-', strtok( get_locale(), '@' ) ),
			'timeZone'    => in_array( $zone, timezone_identifiers_list(), true ) ? $zone : '',
		);
	}

	/**
	 * Cleans submitted values and drops everything that is not a known field.
	 *
	 * Values that make no sense, such as a price of "abc", are kept so the editor can show
	 * them again. Event_Builder leaves them out of the file and reports them.
	 *
	 * @param mixed   $input  Submitted values.
	 * @param array[] $fields Field definitions.
	 * @return array
	 */
	public static function sanitize( $input, array $fields ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();
		foreach ( $fields as $field ) {
			$value = isset( $input[ $field['key'] ] ) ? $input[ $field['key'] ] : null;
			switch ( $field['type'] ) {
				case 'group':
					$value = self::sanitize_rows( $value, $field );
					break;
				case 'checkbox':
					$value = (bool) $value;
					break;
				case 'checks':
					$value = array_values( array_intersect( array_keys( $field['options'] ), self::strings( $value ) ) );
					break;
				case 'races':
					$value = array_values( array_filter( array_map( 'sanitize_key', self::strings( $value ) ) ) );
					break;
				case 'select':
					if ( ! is_string( $value ) || ! isset( $field['options'][ $value ] ) ) {
						$value = isset( $field['default'] ) ? $field['default'] : '';
					}
					break;
				case 'textarea':
				case 'lines':
				case 'images':
					$value = is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
					break;
				default:
					$value = is_scalar( $value ) ? self::line( (string) $value ) : '';
			}
			$clean[ $field['key'] ] = $value;
		}
		return $clean;
	}

	/**
	 * Cleans one line of text. Unlike sanitize_text_field() it keeps percent-encoded characters, which addresses use.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function line( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( wp_check_invalid_utf8( $value ) ) ) );
	}

	/**
	 * Cleans the rows of a group.
	 *
	 * @param mixed $rows  Submitted rows.
	 * @param array $group Group definition.
	 * @return array[]
	 */
	private static function sanitize_rows( $rows, array $group ) {
		$clean        = array();
		$keys         = array();
		$blank        = self::sanitize( array(), $group['fields'] );
		// Without a required field, the choices alone can say enough, such as "medical certificate".
		$can_be_blank = (bool) array_filter( array_column( $group['fields'], 'required' ) );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$values = self::sanitize( $row, $group['fields'] );
			if ( $can_be_blank && $values === $blank ) {
				continue;
			}
			if ( $group['keyed'] ) {
				$key = isset( $row['key'] ) && is_string( $row['key'] ) ? sanitize_key( $row['key'] ) : '';
				while ( '' === $key || isset( $keys[ $key ] ) ) {
					$key = strtolower( wp_generate_password( 10, false ) );
				}
				$keys[ $key ]  = true;
				$values['key'] = $key;
			}
			$clean[] = $values;
		}
		return $clean;
	}

	/**
	 * Keeps the strings of a list.
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	private static function strings( $value ) {
		return is_array( $value ) ? array_filter( $value, 'is_string' ) : array();
	}

	/**
	 * Fields about the event itself.
	 *
	 * @return array[]
	 */
	private static function event() {
		return array(
			self::field( 'startDate', __( 'First day', 'omnievent' ), 'date', array( 'required' => true ) ),
			self::field( 'endDate', __( 'Last day', 'omnievent' ), 'date', array( 'help' => __( 'Only for events of several days.', 'omnievent' ) ) ),
			self::field( 'dateExpected', __( 'The date is only expected, not confirmed', 'omnievent' ), 'checkbox' ),
			self::field(
				'timeZone',
				__( 'Time zone', 'omnievent' ),
				'text',
				array(
					'help'        => __( 'All times below are in this time zone.', 'omnievent' ),
					'suggestions' => timezone_identifiers_list(),
				)
			),
			self::field( 'eventStatus', __( 'Status', 'omnievent' ), 'select', array( 'options' => self::statuses() ) ),
			self::field( 'previousStartDate', __( 'Original first day', 'omnievent' ), 'date', array( 'help' => __( 'Only when the event was postponed or got a new date.', 'omnievent' ) ) ),
			self::field(
				'eventAttendanceMode',
				__( 'Takes place', 'omnievent' ),
				'select',
				array(
					'options' => array(
						''                           => __( 'Not specified', 'omnievent' ),
						'OfflineEventAttendanceMode' => __( 'On site', 'omnievent' ),
						'OnlineEventAttendanceMode'  => __( 'Online or virtual', 'omnievent' ),
						'MixedEventAttendanceMode'   => __( 'Both', 'omnievent' ),
					),
				)
			),
			self::field( 'sportType', __( 'Main sport', 'omnievent' ), 'select', array( 'options' => self::sport_types() ) ),
			self::field( 'sport', __( 'Main sport in your words', 'omnievent' ), 'text', array( 'help' => __( 'Only when the list has no good match, or to say more.', 'omnievent' ) ) ),
			self::field( 'series', __( 'Series', 'omnievent' ), 'text', array( 'help' => __( 'Name shared by all yearly editions, without the year.', 'omnievent' ) ) ),
			self::field( 'url', __( 'Event page', 'omnievent' ), 'text' ),
			self::field( 'registrationUrl', __( 'Registration page', 'omnievent' ), 'text' ),
			self::field( 'opensAt', __( 'Registration opens', 'omnievent' ), 'datetime' ),
			self::field( 'closesAt', __( 'Registration closes', 'omnievent' ), 'datetime' ),
			self::field(
				'language',
				__( 'Language of these texts', 'omnievent' ),
				'text',
				array(
					'help' => __( 'Such as ro or en-GB.', 'omnievent' ),
				)
			),
			self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
			self::field( 'images', __( 'Images', 'omnievent' ), 'images', array( 'help' => __( 'One address per line, most important first.', 'omnievent' ) ) ),
			self::translations(),
			self::field( 'tags', __( 'Tags', 'omnievent' ), 'lines', array( 'help' => __( 'One per line, such as charity, festive or night.', 'omnievent' ) ) ),
			self::field( 'editionNumber', __( 'Edition number', 'omnievent' ), 'text', array( 'help' => __( 'Such as 34 for the 34th edition.', 'omnievent' ) ) ),
			...self::participants(),
			self::group(
				'circuits',
				__( 'Circuits, cups and leagues', 'omnievent' ),
				__( 'Add circuit', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', array( 'required' => true ) ),
					self::field( 'season', __( 'Season', 'omnievent' ), 'text', array( 'help' => __( 'Such as 2027 or 2026-2027.', 'omnievent' ) ) ),
					self::field( 'url', __( 'Address', 'omnievent' ), 'text' ),
				)
			),
			self::group(
				'charities',
				__( 'Charities', 'omnievent' ),
				__( 'Add charity', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', array( 'required' => true ) ),
					self::field( 'url', __( 'Address', 'omnievent' ), 'text' ),
				)
			),
			self::group(
				'travel',
				__( 'How to get there', 'omnievent' ),
				__( 'Add way to get there', 'omnievent' ),
				array(
					self::field(
						'mode',
						__( 'By', 'omnievent' ),
						'select',
						array(
							'default' => 'train',
							'options' => array(
								'train'   => __( 'Train or metro', 'omnievent' ),
								'bus'     => __( 'Bus', 'omnievent' ),
								'plane'   => __( 'Plane', 'omnievent' ),
								'car'     => __( 'Car', 'omnievent' ),
								'bicycle' => __( 'Bicycle', 'omnievent' ),
								'boat'    => __( 'Boat', 'omnievent' ),
								'shuttle' => __( 'Shuttle', 'omnievent' ),
								'parking' => __( 'Parking', 'omnievent' ),
							),
						)
					),
					self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
					self::field( 'url', __( 'More information (address)', 'omnievent' ), 'text' ),
				)
			),
		);
	}

	/**
	 * Fields about the place and the organizer.
	 *
	 * @return array[]
	 */
	private static function place() {
		return array(
			self::field( 'placeName', __( 'Place', 'omnievent' ), 'text' ),
			self::field( 'streetAddress', __( 'Street and number', 'omnievent' ), 'text' ),
			self::field( 'addressLocality', __( 'City or town', 'omnievent' ), 'text' ),
			self::field( 'addressRegion', __( 'County or region', 'omnievent' ), 'text' ),
			self::field( 'postalCode', __( 'Postal code', 'omnievent' ), 'text' ),
			self::field(
				'addressCountry',
				__( 'Country', 'omnievent' ),
				'text',
				array(
					'help' => __( 'Two letters, such as RO.', 'omnievent' ),
					'size' => 2,
				)
			),
			self::field( 'latitude', __( 'Latitude', 'omnievent' ), 'text' ),
			self::field( 'longitude', __( 'Longitude', 'omnievent' ), 'text' ),
			self::field( 'organizerName', __( 'Organizer', 'omnievent' ), 'text' ),
			self::field( 'organizerUrl', __( 'Organizer website', 'omnievent' ), 'text' ),
			self::field( 'organizerEmail', __( 'Public email', 'omnievent' ), 'text' ),
			self::field( 'organizerTelephone', __( 'Public phone', 'omnievent' ), 'text' ),
		);
	}

	/**
	 * Marks the fields after a given one as less common, so the editor folds them away.
	 *
	 * @param string  $key    Key of the last common field.
	 * @param array[] $fields Fields.
	 * @return array[]
	 */
	private static function fold_after( $key, array $fields ) {
		$fold = false;
		foreach ( $fields as $index => $field ) {
			if ( $fold ) {
				$fields[ $index ]['more'] = true;
			}
			$fold = $fold || $key === $field['key'];
		}
		return $fields;
	}

	/**
	 * Fields of a race.
	 *
	 * @return array[]
	 */
	private static function race() {
		$surfaces = array(
			'road'   => __( 'Road', 'omnievent' ),
			'trail'  => __( 'Trail', 'omnievent' ),
			'gravel' => __( 'Gravel', 'omnievent' ),
			'track'  => __( 'Track', 'omnievent' ),
			'sand'   => __( 'Sand', 'omnievent' ),
			'snow'   => __( 'Snow', 'omnievent' ),
			'water'  => __( 'Water', 'omnievent' ),
			'mixed'  => __( 'Mixed', 'omnievent' ),
		);
		$topology = array(
			''               => __( 'Not specified', 'omnievent' ),
			'loop'           => __( 'Loop', 'omnievent' ),
			'multi-lap'      => __( 'Several laps', 'omnievent' ),
			'out-and-back'   => __( 'Out and back', 'omnievent' ),
			'point-to-point' => __( 'Point to point', 'omnievent' ),
		);
		$profile = array(
			''            => __( 'Not specified', 'omnievent' ),
			'flat'        => __( 'Flat', 'omnievent' ),
			'rolling'     => __( 'Rolling', 'omnievent' ),
			'hilly'       => __( 'Hilly', 'omnievent' ),
			'mountainous' => __( 'Mountainous', 'omnievent' ),
		);
		$landscape = array(
			'urban'       => __( 'City', 'omnievent' ),
			'countryside' => __( 'Countryside', 'omnievent' ),
			'forest'      => __( 'Forest', 'omnievent' ),
			'mountain'    => __( 'Mountain', 'omnievent' ),
			'lake'        => __( 'Lake', 'omnievent' ),
			'river'       => __( 'River', 'omnievent' ),
			'seaside'     => __( 'Seaside', 'omnievent' ),
			'desert'      => __( 'Desert', 'omnievent' ),
			'park'        => __( 'Park', 'omnievent' ),
			'historic'    => __( 'Historic sites', 'omnievent' ),
		);
		$water = array(
			''      => __( 'Not specified', 'omnievent' ),
			'sea'   => __( 'Sea', 'omnievent' ),
			'lake'  => __( 'Lake', 'omnievent' ),
			'river' => __( 'River', 'omnievent' ),
			'canal' => __( 'Canal', 'omnievent' ),
			'pool'  => __( 'Pool', 'omnievent' ),
		);
		$aid = array(
			'water'       => __( 'Water', 'omnievent' ),
			'sportsDrink' => __( 'Sports drink', 'omnievent' ),
			'food'        => __( 'Food', 'omnievent' ),
			'hotFood'     => __( 'Hot food', 'omnievent' ),
			'medical'     => __( 'Medical help', 'omnievent' ),
			'toilets'     => __( 'Toilets', 'omnievent' ),
			'dropBag'     => __( 'Drop bag', 'omnievent' ),
		);
		$accessibility = array(
			'wheelchair'        => __( 'Wheelchairs', 'omnievent' ),
			'handcycle'         => __( 'Handcycles', 'omnievent' ),
			'offRoadWheelchair' => __( 'Off-road wheelchairs', 'omnievent' ),
			'visuallyImpaired'  => __( 'Visually impaired runners', 'omnievent' ),
			'stroller'          => __( 'Strollers', 'omnievent' ),
		);
		$required = array( 'required' => true );
		$statuses = array( '' => __( 'Same as the event', 'omnievent' ) ) + self::statuses();

		return array(
			self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required ),
			self::field( 'distance', __( 'Total distance', 'omnievent' ), 'text' ),
			self::unit( 'KMT' ),
			self::field( 'duration', __( 'Fixed duration', 'omnievent' ), 'text', array( 'help' => __( 'Hours:minutes. Only for races defined by time, such as 24:00.', 'omnievent' ) ) ),
			self::field( 'startTime', __( 'Start', 'omnievent' ), 'datetime' ),
			self::field( 'endTime', __( 'End', 'omnievent' ), 'datetime' ),
			self::field( 'timeLimit', __( 'Time limit', 'omnievent' ), 'text', array( 'help' => __( 'Hours:minutes, such as 6:30.', 'omnievent' ) ) ),
			self::field( 'sportType', __( 'Sport', 'omnievent' ), 'select', array( 'options' => self::sport_types() ) ),
			self::field( 'sport', __( 'Sport in your words', 'omnievent' ), 'text' ),
			self::field( 'discipline', __( 'Discipline', 'omnievent' ), 'text', array( 'help' => __( 'Such as Trail running or Road cycling.', 'omnievent' ) ) ),
			self::field( 'participation', __( 'Entered', 'omnievent' ), 'select', array( 'options' => self::participation() ) ),
			self::field( 'capacity', __( 'Places', 'omnievent' ), 'text' ),
			self::field( 'eventStatus', __( 'Status', 'omnievent' ), 'select', array( 'options' => $statuses ) ),
			self::field( 'url', __( 'Race page', 'omnievent' ), 'text' ),
			self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
			self::group( 'options', __( 'Entry options and fees', 'omnievent' ), __( 'Add entry option', 'omnievent' ), self::fold_after( 'offers', self::option() ), true ),
			self::field( 'competitive', __( 'Results are ranked', 'omnievent' ), 'select', array( 'options' => self::yes_no() ) ),
			self::field( 'startPlace', __( 'Start area', 'omnievent' ), 'text', array( 'help' => __( 'Only when it is not the place of the event.', 'omnievent' ) ) ),
			self::field( 'finishPlace', __( 'Finish area', 'omnievent' ), 'text', array( 'help' => __( 'Only when it is not where the race starts.', 'omnievent' ) ) ),
			...self::participants(),
			self::field( 'minAge', __( 'Youngest age', 'omnievent' ), 'text' ),
			self::field( 'maxAge', __( 'Oldest age', 'omnievent' ), 'text' ),
			self::field( 'ageDate', __( 'Age measured on', 'omnievent' ), 'date', array( 'help' => __( 'Leave empty for the first day of the event.', 'omnievent' ) ) ),
			self::field( 'divisions', __( 'Open to', 'omnievent' ), 'checks', array( 'options' => self::divisions() ) ),
			self::field( 'prerequisites', __( 'Conditions', 'omnievent' ), 'lines', array( 'help' => __( 'One per line, such as a finished ultra in the last two years.', 'omnievent' ) ) ),
			self::group(
				'requirements',
				__( 'Documents and requirements', 'omnievent' ),
				__( 'Add requirement', 'omnievent' ),
				array(
					self::field(
						'type',
						__( 'Type', 'omnievent' ),
						'select',
						array(
							'default' => 'medicalCertificate',
							'options' => array(
								'medicalCertificate'   => __( 'Medical certificate', 'omnievent' ),
								'healthAttestation'    => __( 'Health declaration', 'omnievent' ),
								'federationLicence'    => __( 'Federation licence', 'omnievent' ),
								'federationMembership' => __( 'Federation membership', 'omnievent' ),
								'parentalConsent'      => __( 'Consent of a parent', 'omnievent' ),
								'qualifyingTime'       => __( 'Qualifying time', 'omnievent' ),
								'priorResult'          => __( 'Earlier result', 'omnievent' ),
								'identityDocument'     => __( 'Identity document', 'omnievent' ),
								'insurance'            => __( 'Insurance', 'omnievent' ),
							),
						)
					),
					self::field( 'description', __( 'Description', 'omnievent' ), 'text' ),
					self::field( 'url', __( 'More information (address)', 'omnievent' ), 'text' ),
					self::field( 'optional', __( 'Recommended only', 'omnievent' ), 'checkbox' ),
				)
			),
			self::group(
				'equipment',
				__( 'Equipment', 'omnievent' ),
				__( 'Add equipment', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required + array( 'help' => __( 'Such as survival blanket or poles.', 'omnievent' ) ) ),
					self::field(
						'rule',
						__( 'Rule', 'omnievent' ),
						'select',
						array(
							'default' => 'mandatory',
							'options' => array(
								'mandatory'   => __( 'Mandatory', 'omnievent' ),
								'recommended' => __( 'Recommended', 'omnievent' ),
								'allowed'     => __( 'Allowed', 'omnievent' ),
								'prohibited'  => __( 'Prohibited', 'omnievent' ),
							),
						)
					),
					self::field( 'description', __( 'Description', 'omnievent' ), 'text' ),
				)
			),
			self::field( 'accessibility', __( 'Also set up for', 'omnievent' ), 'checks', array( 'options' => $accessibility ) ),
			self::field( 'dogsAllowed', __( 'Dogs allowed', 'omnievent' ), 'select', array( 'options' => self::yes_no() ) ),
			self::group(
				'categories',
				__( 'Ranking categories', 'omnievent' ),
				__( 'Add category', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required ),
					self::field( 'division', __( 'Division', 'omnievent' ), 'select', array( 'options' => array( '' => __( 'Not specified', 'omnievent' ) ) + self::divisions() ) ),
					self::field( 'minAge', __( 'From age', 'omnievent' ), 'text' ),
					self::field( 'maxAge', __( 'To age', 'omnievent' ), 'text' ),
				)
			),
			self::group(
				'waves',
				__( 'Start waves', 'omnievent' ),
				__( 'Add wave', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required ),
					self::field( 'startTime', __( 'Start', 'omnievent' ), 'datetime' ),
					self::field( 'capacity', __( 'Places', 'omnievent' ), 'text' ),
				)
			),
			self::group(
				'segments',
				__( 'Multisport or relay legs', 'omnievent' ),
				__( 'Add leg', 'omnievent' ),
				array(
					self::field( 'discipline', __( 'Discipline', 'omnievent' ), 'text', $required + array( 'help' => __( 'Such as swimming, cycling or running.', 'omnievent' ) ) ),
					self::field( 'name', __( 'Name', 'omnievent' ), 'text' ),
					self::field( 'distance', __( 'Distance', 'omnievent' ), 'text' ),
					self::unit( 'KMT' ),
					self::field( 'waterType', __( 'Water, for swimming', 'omnievent' ), 'select', array( 'options' => $water ) ),
				)
			),
			self::group(
				'aidStations',
				__( 'Aid stations', 'omnievent' ),
				__( 'Add aid station', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', array( 'help' => __( 'Fill in the name, the distance or both.', 'omnievent' ) ) ),
					self::field( 'distance', __( 'Distance from the start', 'omnievent' ), 'text' ),
					self::unit( 'KMT' ),
					self::field( 'provides', __( 'Offers', 'omnievent' ), 'checks', array( 'options' => $aid ) ),
				)
			),
			self::field( 'aidStationCount', __( 'Number of aid stations', 'omnievent' ), 'text', array( 'help' => __( 'Only when they are not listed above.', 'omnievent' ) ) ),
			self::group(
				'pacers',
				__( 'Pacers', 'omnievent' ),
				__( 'Add pacer', 'omnievent' ),
				array(
					self::field( 'targetTime', __( 'Finish time', 'omnievent' ), 'text', $required + array( 'help' => __( 'Hours:minutes.', 'omnievent' ) ) ),
					self::field( 'description', __( 'Description', 'omnievent' ), 'text' ),
				)
			),
			self::field( 'topology', __( 'Course shape', 'omnievent' ), 'select', array( 'options' => $topology ) ),
			self::field( 'laps', __( 'Laps', 'omnievent' ), 'text' ),
			self::field( 'surfaces', __( 'Surface', 'omnievent' ), 'checks', array( 'options' => $surfaces ) ),
			self::field( 'profile', __( 'Terrain', 'omnievent' ), 'select', array( 'options' => $profile ) ),
			self::field( 'environments', __( 'Landscape', 'omnievent' ), 'checks', array( 'options' => $landscape ) ),
			self::field( 'elevationGain', __( 'Total climb', 'omnievent' ), 'text' ),
			self::field( 'elevationLoss', __( 'Total descent', 'omnievent' ), 'text' ),
			self::unit( 'MTR', 'elevationUnit', __( 'Climb and descent in', 'omnievent' ) ),
			self::field( 'routeUrl', __( 'GPX file (address)', 'omnievent' ), 'text' ),
			self::field( 'mapUrl', __( 'Map (address)', 'omnievent' ), 'text' ),
			self::group(
				'certifications',
				__( 'Course certifications', 'omnievent' ),
				__( 'Add certification', 'omnievent' ),
				array(
					self::field( 'body', __( 'Issued by', 'omnievent' ), 'text', $required + array( 'help' => __( 'Such as World Athletics or AIMS.', 'omnievent' ) ) ),
					self::field( 'value', __( 'Number or label', 'omnievent' ), 'text' ),
				)
			),
			self::group(
				'qualifiesFor',
				__( 'A result counts for', 'omnievent' ),
				__( 'Add race or ranking', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required + array( 'help' => __( 'Such as Boston Marathon, UTMB Index or ITRA.', 'omnievent' ) ) ),
					self::field( 'category', __( 'Category', 'omnievent' ), 'text', array( 'help' => __( 'Such as 100K.', 'omnievent' ) ) ),
					self::field( 'points', __( 'Points', 'omnievent' ), 'text' ),
					self::field( 'url', __( 'Address', 'omnievent' ), 'text' ),
				)
			),
			self::group(
				'cutoffs',
				__( 'Checkpoint cutoffs', 'omnievent' ),
				__( 'Add cutoff', 'omnievent' ),
				array(
					self::field( 'checkpoint', __( 'Checkpoint', 'omnievent' ), 'text', $required ),
					self::field( 'timeLimit', __( 'Time since the start', 'omnievent' ), 'text', $required + array( 'help' => __( 'Hours:minutes.', 'omnievent' ) ) ),
					self::field( 'distance', __( 'Distance from the start', 'omnievent' ), 'text' ),
					self::unit( 'KMT' ),
				)
			),
			self::field( 'windowStart', __( 'Virtual race: first day', 'omnievent' ), 'date' ),
			self::field( 'windowEnd', __( 'Virtual race: last day', 'omnievent' ), 'date' ),
			self::translations(),
		);
	}

	/**
	 * Fields of an entry option.
	 *
	 * @return array[]
	 */
	private static function option() {
		return array(
			self::field( 'name', __( 'Name', 'omnievent' ), 'text', array( 'required' => true, 'help' => __( 'Such as Individual or Corporate team.', 'omnievent' ) ) ),
			self::field( 'participation', __( 'Entered', 'omnievent' ), 'select', array( 'options' => self::participation() ) ),
			self::field( 'availability', __( 'Availability', 'omnievent' ), 'select', array( 'options' => self::availability() ) ),
			self::field(
				'entryMethod',
				__( 'How places are given', 'omnievent' ),
				'select',
				array(
					'options' => array(
						''              => __( 'Open to all', 'omnievent' ),
						'lottery'       => __( 'Lottery', 'omnievent' ),
						'qualification' => __( 'Qualification', 'omnievent' ),
						'charity'       => __( 'Through a charity', 'omnievent' ),
						'invitation'    => __( 'By invitation', 'omnievent' ),
					),
				)
			),
			self::field( 'capacity', __( 'Places', 'omnievent' ), 'text' ),
			self::field( 'url', __( 'Where to register', 'omnievent' ), 'text' ),
			self::field( 'opensAt', __( 'Registration opens', 'omnievent' ), 'datetime' ),
			self::field( 'closesAt', __( 'Registration closes', 'omnievent' ), 'datetime' ),
			self::group( 'offers', __( 'Prices', 'omnievent' ), __( 'Add price', 'omnievent' ), self::fold_after( 'validThrough', self::offer() ), true ),
			self::field( 'includes', __( 'Included only in this option', 'omnievent' ), 'lines', array( 'help' => __( 'One per line. What everybody gets has its own section below.', 'omnievent' ) ) ),
			self::field( 'competitive', __( 'Results are ranked', 'omnievent' ), 'select', array( 'options' => self::yes_no(), 'help' => __( 'Only when the same race can be entered with or without ranking.', 'omnievent' ) ) ),
			self::field( 'teamType', __( 'Kind of team', 'omnievent' ), 'text', array( 'help' => __( 'Such as corporate, charity or club.', 'omnievent' ) ) ),
			self::field( 'teamMin', __( 'Smallest team', 'omnievent' ), 'text' ),
			self::field( 'teamMax', __( 'Largest team', 'omnievent' ), 'text' ),
			self::translations(),
		);
	}

	/**
	 * Fields of a price.
	 *
	 * @return array[]
	 */
	private static function offer() {
		return array(
			self::field( 'price', __( 'Price', 'omnievent' ), 'text', array( 'required' => true, 'help' => __( 'All that the buyer pays. 0 means free.', 'omnievent' ) ) ),
			self::field( 'name', __( 'Name', 'omnievent' ), 'text', array( 'help' => __( 'Such as Early bird.', 'omnievent' ) ) ),
			self::field( 'validFrom', __( 'From', 'omnievent' ), 'datetime' ),
			self::field( 'validThrough', __( 'Until', 'omnievent' ), 'datetime' ),
			self::field(
				'priceBasis',
				__( 'Paid', 'omnievent' ),
				'select',
				array(
					'default' => 'participant',
					'options' => array(
						'participant' => __( 'Per participant', 'omnievent' ),
						'team'        => __( 'Per team', 'omnievent' ),
					),
				)
			),
			self::field(
				'salesChannel',
				__( 'Sold', 'omnievent' ),
				'select',
				array(
					'options' => array(
						''       => __( 'Online', 'omnievent' ),
						'onSite' => __( 'At the venue', 'omnievent' ),
					),
				)
			),
			self::field( 'quantity', __( 'Places at this price', 'omnievent' ), 'text' ),
			self::field( 'availability', __( 'Availability', 'omnievent' ), 'select', array( 'options' => self::availability() ) ),
			self::group(
				'components',
				__( 'Fees and taxes', 'omnievent' ),
				__( 'Add fee', 'omnievent' ),
				array(
					self::field(
						'type',
						__( 'Type', 'omnievent' ),
						'select',
						array(
							'default' => 'processingFee',
							'options' => array(
								'base'          => __( 'Base price', 'omnievent' ),
								'tax'           => __( 'Tax', 'omnievent' ),
								'processingFee' => __( 'Processing fee', 'omnievent' ),
								'donation'      => __( 'Donation', 'omnievent' ),
								'deposit'       => __( 'Deposit', 'omnievent' ),
								'other'         => __( 'Other', 'omnievent' ),
							),
						)
					),
					self::field( 'amount', __( 'Amount', 'omnievent' ), 'text', array( 'required' => true ) ),
					self::field( 'name', __( 'Name', 'omnievent' ), 'text' ),
					self::field( 'extra', __( 'Added at checkout, not part of the price above', 'omnievent' ), 'checkbox' ),
				)
			),
		);
	}

	/**
	 * What participants get, and what happens with an entry that cannot be used.
	 *
	 * @return array[]
	 */
	private static function services() {
		$services = array(
			'finisherMedal'     => __( 'Finisher medal', 'omnievent' ),
			'finisherShirt'     => __( 'Finisher shirt', 'omnievent' ),
			'eventShirt'        => __( 'Event shirt', 'omnievent' ),
			'goodieBag'         => __( 'Goodie bag', 'omnievent' ),
			'certificate'       => __( 'Certificate', 'omnievent' ),
			'chipTiming'        => __( 'Chip timing', 'omnievent' ),
			'photos'            => __( 'Photos', 'omnievent' ),
			'massage'           => __( 'Massage', 'omnievent' ),
			'drinkStations'     => __( 'Drinks on the course', 'omnievent' ),
			'foodStations'      => __( 'Food on the course', 'omnievent' ),
			'medicalAssistance' => __( 'Medical assistance', 'omnievent' ),
			'toilets'           => __( 'Toilets', 'omnievent' ),
			'showers'           => __( 'Showers', 'omnievent' ),
			'changingRooms'     => __( 'Changing rooms', 'omnievent' ),
			'bagDrop'           => __( 'Bag drop', 'omnievent' ),
			'shuttle'           => __( 'Shuttle', 'omnievent' ),
			'parking'           => __( 'Parking', 'omnievent' ),
			'expo'              => __( 'Expo', 'omnievent' ),
			'meal'              => __( 'Meal', 'omnievent' ),
			'accidentInsurance' => __( 'Accident insurance', 'omnievent' ),
			'childcare'         => __( 'Childcare', 'omnievent' ),
		);

		return array(
			self::field( 'services', __( 'Everybody gets, at no extra cost', 'omnievent' ), 'checks', array( 'options' => $services ) ),
			self::group(
				'serviceDetails',
				__( 'Only for some races, or with details', 'omnievent' ),
				__( 'Add included item', 'omnievent' ),
				array(
					self::field(
						'type',
						__( 'Type', 'omnievent' ),
						'select',
						array(
							'default' => 'finisherMedal',
							'options' => $services + array( 'other' => __( 'Other', 'omnievent' ) ),
						)
					),
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', array( 'help' => __( 'Shown in place of the type. Needed for Other.', 'omnievent' ) ) ),
					self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
					self::applies_to(),
				)
			),
			self::group(
				'policies',
				__( 'Refunds, transfers and other changes', 'omnievent' ),
				__( 'Add rule', 'omnievent' ),
				array(
					self::field(
						'type',
						__( 'A participant asks for', 'omnievent' ),
						'select',
						array(
							'default' => 'refund',
							'options' => array(
								'refund'     => __( 'A refund', 'omnievent' ),
								'transfer'   => __( 'Transfer to another person', 'omnievent' ),
								'deferral'   => __( 'Moving the entry to the next edition', 'omnievent' ),
								'raceChange' => __( 'Changing to another race', 'omnievent' ),
							),
						)
					),
					self::field(
						'allowed',
						__( 'Answer', 'omnievent' ),
						'select',
						array(
							'default' => 'yes',
							'options' => array(
								'yes' => __( 'Possible', 'omnievent' ),
								'no'  => __( 'Not possible', 'omnievent' ),
							),
						)
					),
					self::field( 'deadline', __( 'Last moment to ask', 'omnievent' ), 'datetime' ),
					self::field( 'refundPercentage', __( 'Part paid back, in %', 'omnievent' ), 'text', array( 'help' => __( 'Only for refunds. Add one rule for each period.', 'omnievent' ) ) ),
					self::field( 'fee', __( 'Cost of the change', 'omnievent' ), 'text' ),
					self::field( 'url', __( 'More information (address)', 'omnievent' ), 'text' ),
					self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
					self::applies_to(),
				)
			),
		);
	}

	/**
	 * Schedule, products, questions, waivers and links.
	 *
	 * @return array[]
	 */
	private static function extras() {
		$required   = array( 'required' => true );
		$applies_to = self::applies_to();

		return array(
			self::group(
				'schedule',
				__( 'Program besides race starts', 'omnievent' ),
				__( 'Add program item', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required + array( 'help' => __( 'Such as bib pickup.', 'omnievent' ) ) ),
					self::field(
						'type',
						__( 'Type', 'omnievent' ),
						'select',
						array(
							'options' => array(
								''              => __( 'Other', 'omnievent' ),
								'bibPickup'     => __( 'Bib pickup', 'omnievent' ),
								'expo'          => __( 'Expo', 'omnievent' ),
								'briefing'      => __( 'Briefing', 'omnievent' ),
								'awards'        => __( 'Awards', 'omnievent' ),
								'meal'          => __( 'Meal', 'omnievent' ),
								'transfer'      => __( 'Transfer', 'omnievent' ),
								'entertainment' => __( 'Entertainment', 'omnievent' ),
							),
						)
					),
					self::field( 'startTime', __( 'From', 'omnievent' ), 'datetime', $required ),
					self::field( 'endTime', __( 'Until', 'omnievent' ), 'datetime' ),
					self::field( 'place', __( 'Place', 'omnievent' ), 'text' ),
					self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
					$applies_to,
				)
			),
			self::group(
				'products',
				__( 'Extras for sale', 'omnievent' ),
				__( 'Add product', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required ),
					self::field(
						'type',
						__( 'Type', 'omnievent' ),
						'select',
						array(
							'options' => array(
								''              => __( 'Other', 'omnievent' ),
								'merchandise'   => __( 'Merchandise', 'omnievent' ),
								'insurance'     => __( 'Cancellation insurance', 'omnievent' ),
								'deferral'      => __( 'Right to move the entry to next year', 'omnievent' ),
								'meal'          => __( 'Meal', 'omnievent' ),
								'transport'     => __( 'Transport', 'omnievent' ),
								'accommodation' => __( 'Accommodation', 'omnievent' ),
								'photos'        => __( 'Photos', 'omnievent' ),
								'donation'      => __( 'Donation', 'omnievent' ),
							),
						)
					),
					self::field( 'price', __( 'Price', 'omnievent' ), 'text' ),
					self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
					self::group(
						'variants',
						__( 'Sizes or variants', 'omnievent' ),
						__( 'Add variant', 'omnievent' ),
						array(
							self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required ),
							self::field( 'availability', __( 'Availability', 'omnievent' ), 'select', array( 'options' => self::availability() ) ),
						),
						true
					),
					$applies_to,
				),
				true
			),
			self::group(
				'questions',
				__( 'Questions for the registration form', 'omnievent' ),
				__( 'Add question', 'omnievent' ),
				array(
					self::field( 'text', __( 'Question', 'omnievent' ), 'text', $required ),
					self::field(
						'type',
						__( 'Answer', 'omnievent' ),
						'select',
						array(
							'default' => 'text',
							'options' => array(
								'text'           => __( 'Text', 'omnievent' ),
								'number'         => __( 'Number', 'omnievent' ),
								'date'           => __( 'Date', 'omnievent' ),
								'boolean'        => __( 'Yes or no', 'omnievent' ),
								'singleChoice'   => __( 'One choice', 'omnievent' ),
								'multipleChoice' => __( 'Several choices', 'omnievent' ),
							),
						)
					),
					self::field( 'required', __( 'Must be answered', 'omnievent' ), 'checkbox' ),
					self::group(
						'choices',
						__( 'Choices', 'omnievent' ),
						__( 'Add choice', 'omnievent' ),
						array( self::field( 'label', __( 'Choice', 'omnievent' ), 'text', $required ) ),
						true
					),
					$applies_to,
				),
				true
			),
			self::group(
				'waivers',
				__( 'Declarations to accept', 'omnievent' ),
				__( 'Add declaration', 'omnievent' ),
				array(
					self::field( 'name', __( 'Name', 'omnievent' ), 'text', $required ),
					self::field( 'version', __( 'Version', 'omnievent' ), 'text' ),
					self::field( 'url', __( 'Page or file (address)', 'omnievent' ), 'text' ),
					self::field( 'text', __( 'Text', 'omnievent' ), 'textarea', array( 'help' => __( 'Fill in the address, the text or both.', 'omnievent' ) ) ),
					self::field( 'optional', __( 'Can be refused', 'omnievent' ), 'checkbox' ),
					$applies_to,
				),
				true
			),
			self::group(
				'links',
				__( 'Links', 'omnievent' ),
				__( 'Add link', 'omnievent' ),
				array(
					self::field(
						'rel',
						__( 'Type', 'omnievent' ),
						'select',
						array(
							'default' => 'rules',
							'options' => array(
								'rules'      => __( 'Rules', 'omnievent' ),
								'results'    => __( 'Results', 'omnievent' ),
								'gallery'    => __( 'Gallery', 'omnievent' ),
								'livestream' => __( 'Livestream', 'omnievent' ),
								'startlist'  => __( 'Start list', 'omnievent' ),
								'related'    => __( 'Other', 'omnievent' ),
							),
						)
					),
					self::field( 'url', __( 'Address', 'omnievent' ), 'text', $required ),
					self::field( 'title', __( 'Title', 'omnievent' ), 'text' ),
				)
			),
		);
	}

	/**
	 * Races that a row is limited to.
	 *
	 * @return array
	 */
	private static function applies_to() {
		return self::field( 'races', __( 'Only for these races', 'omnievent' ), 'races', array( 'help' => __( 'None ticked means the whole event.', 'omnievent' ) ) );
	}

	/**
	 * Number of participants.
	 *
	 * @return array[]
	 */
	private static function participants() {
		return array(
			self::field( 'participantsMin', __( 'Participants, at least', 'omnievent' ), 'text' ),
			self::field( 'participantsMax', __( 'Participants, at most', 'omnievent' ), 'text' ),
			self::field( 'participantsYear', __( 'Counted in the edition of', 'omnievent' ), 'text', array( 'help' => __( 'A year. Leave empty when you expect this many now.', 'omnievent' ) ) ),
		);
	}

	/**
	 * Sports with a fixed value, which readers filter on.
	 *
	 * @return string[]
	 */
	private static function sport_types() {
		return array(
			''                   => __( 'Not specified', 'omnievent' ),
			'running'            => __( 'Running', 'omnievent' ),
			'trailRunning'       => __( 'Trail running', 'omnievent' ),
			'walking'            => __( 'Walking', 'omnievent' ),
			'nordicWalking'      => __( 'Nordic walking', 'omnievent' ),
			'hiking'             => __( 'Hiking', 'omnievent' ),
			'dogRun'             => __( 'Run with a dog', 'omnievent' ),
			'obstacleCourse'     => __( 'Obstacle course', 'omnievent' ),
			'fitnessRacing'      => __( 'Fitness racing', 'omnievent' ),
			'orienteering'       => __( 'Orienteering', 'omnievent' ),
			'cycling'            => __( 'Cycling', 'omnievent' ),
			'mountainBiking'     => __( 'Mountain biking', 'omnievent' ),
			'gravelBiking'       => __( 'Gravel biking', 'omnievent' ),
			'cycloCross'         => __( 'Cyclo-cross', 'omnievent' ),
			'triathlon'          => __( 'Triathlon', 'omnievent' ),
			'duathlon'           => __( 'Duathlon', 'omnievent' ),
			'aquathlon'          => __( 'Aquathlon', 'omnievent' ),
			'aquabike'           => __( 'Aquabike', 'omnievent' ),
			'swimrun'            => __( 'Swimrun', 'omnievent' ),
			'bikeAndRun'         => __( 'Bike and run', 'omnievent' ),
			'adventureRace'      => __( 'Adventure race', 'omnievent' ),
			'swimming'           => __( 'Swimming', 'omnievent' ),
			'kayaking'           => __( 'Kayaking', 'omnievent' ),
			'canoeing'           => __( 'Canoeing', 'omnievent' ),
			'standUpPaddling'    => __( 'Stand-up paddling', 'omnievent' ),
			'crossCountrySkiing' => __( 'Cross-country skiing', 'omnievent' ),
			'skiMountaineering'  => __( 'Ski mountaineering', 'omnievent' ),
			'iceSkating'         => __( 'Ice skating', 'omnievent' ),
			'inlineSkating'      => __( 'Inline skating', 'omnievent' ),
		);
	}

	/**
	 * Answers to a yes or no question that can stay open.
	 *
	 * @return string[]
	 */
	private static function yes_no() {
		return array(
			''    => __( 'Not specified', 'omnievent' ),
			'yes' => __( 'Yes', 'omnievent' ),
			'no'  => __( 'No', 'omnievent' ),
		);
	}

	/**
	 * Name and description in other languages.
	 *
	 * @return array
	 */
	private static function translations() {
		return self::group(
			'translations',
			__( 'Translations', 'omnievent' ),
			__( 'Add translation', 'omnievent' ),
			array(
				self::field( 'language', __( 'Language', 'omnievent' ), 'text', array( 'required' => true, 'help' => __( 'Such as en or de.', 'omnievent' ) ) ),
				self::field( 'name', __( 'Name', 'omnievent' ), 'text' ),
				self::field( 'description', __( 'Description', 'omnievent' ), 'textarea' ),
			)
		);
	}

	/**
	 * Unit of a length.
	 *
	 * @param string $default_unit Unit chosen for new rows.
	 * @param string $key          Field key.
	 * @param string $label        Label.
	 * @return array
	 */
	private static function unit( $default_unit, $key = 'unit', $label = '' ) {
		return self::field(
			$key,
			$label ? $label : __( 'Unit', 'omnievent' ),
			'select',
			array(
				'default' => $default_unit,
				'options' => array(
					'KMT' => __( 'km', 'omnievent' ),
					'MTR' => __( 'm', 'omnievent' ),
					'SMI' => __( 'miles', 'omnievent' ),
					'YRD' => __( 'yards', 'omnievent' ),
					'FOT' => __( 'feet', 'omnievent' ),
				),
			)
		);
	}

	/**
	 * Event statuses.
	 *
	 * @return string[]
	 */
	private static function statuses() {
		return array(
			'EventScheduled'   => __( 'Scheduled', 'omnievent' ),
			'EventCancelled'   => __( 'Cancelled', 'omnievent' ),
			'EventPostponed'   => __( 'Postponed, new date not known', 'omnievent' ),
			'EventRescheduled' => __( 'Moved to a new date', 'omnievent' ),
			'EventMovedOnline' => __( 'Moved online', 'omnievent' ),
		);
	}

	/**
	 * Ways to take part.
	 *
	 * @return string[]
	 */
	private static function participation() {
		return array(
			''      => __( 'Not specified', 'omnievent' ),
			'solo'  => __( 'Alone', 'omnievent' ),
			'team'  => __( 'As a team that runs together', 'omnievent' ),
			'relay' => __( 'As a relay', 'omnievent' ),
		);
	}

	/**
	 * Divisions.
	 *
	 * @return string[]
	 */
	private static function divisions() {
		return array(
			'open'      => __( 'Open', 'omnievent' ),
			'women'     => __( 'Women', 'omnievent' ),
			'men'       => __( 'Men', 'omnievent' ),
			'mixed'     => __( 'Mixed', 'omnievent' ),
			'nonBinary' => __( 'Non-binary', 'omnievent' ),
		);
	}

	/**
	 * Availability.
	 *
	 * @return string[]
	 */
	private static function availability() {
		return array(
			''                    => __( 'Not specified', 'omnievent' ),
			'InStock'             => __( 'Available', 'omnievent' ),
			'LimitedAvailability' => __( 'Almost sold out', 'omnievent' ),
			'PreOrder'            => __( 'Not on sale yet', 'omnievent' ),
			'SoldOut'             => __( 'Sold out', 'omnievent' ),
			'Discontinued'        => __( 'No longer offered', 'omnievent' ),
		);
	}

	/**
	 * Defines a field.
	 *
	 * @param string $key   Key of the value.
	 * @param string $label Label.
	 * @param string $type  Type, see the class description.
	 * @param array  $more  Other properties: required, help, options, default, size, suggestions.
	 * @return array
	 */
	private static function field( $key, $label, $type, array $more = array() ) {
		return array(
			'key'   => $key,
			'label' => $label,
			'type'  => $type,
		) + $more;
	}

	/**
	 * Defines a list of rows.
	 *
	 * @param string  $key    Key of the value.
	 * @param string  $label  Label.
	 * @param string  $add    Label of the button that adds a row.
	 * @param array[] $fields Fields of a row.
	 * @param bool    $keyed  Whether rows need a permanent public id.
	 * @return array
	 */
	private static function group( $key, $label, $add, array $fields, $keyed = false ) {
		return self::field(
			$key,
			$label,
			'group',
			array(
				'add'    => $add,
				'fields' => $fields,
				'keyed'  => $keyed,
			)
		);
	}
}
