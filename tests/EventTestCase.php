<?php

namespace Sportic\OmniEvent\WordPress\Tests;

use Sportic\OmniEvent\WordPress\Events;
use Sportic\OmniEvent\WordPress\Feed;
use Swaggest\JsonSchema\Context;
use Swaggest\JsonSchema\RemoteRef\Preloaded;
use Swaggest\JsonSchema\Schema;
use WP_UnitTestCase;

abstract class EventTestCase extends WP_UnitTestCase {

	const SCHEMA_BASE = 'https://raw.githubusercontent.com/sportic/omnievent-schemas/main/dist/v2/';

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	/** Every field of the editor that matters, as the editor sends it. */
	protected function marathon(): array {
		return json_decode( file_get_contents( __DIR__ . '/marathon.json' ), true );
	}

	protected function create_event( array $data, string $name = 'City Marathon 2027', string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Events::POST_TYPE,
				'post_title'  => $name,
				'post_status' => $status,
			)
		);
		Events::save( $id, $data );
		return $id;
	}

	/** Refreshes the file, checks it against the format and returns it. */
	protected function feed(): array {
		Feed::refresh();
		$json = get_option( Feed::JSON );
		$refs = new Preloaded();
		foreach ( array( 'common', 'course', 'race', 'registration-option', 'event', 'feed' ) as $name ) {
			$refs->setSchemaFile( self::SCHEMA_BASE . $name . '/schema.json', __DIR__ . "/schemas/$name/schema.json" );
		}
		Schema::import( (object) array( '$ref' => self::SCHEMA_BASE . 'feed/schema.json' ), new Context( $refs ) )->in( json_decode( $json ) );
		return json_decode( $json, true );
	}
}
