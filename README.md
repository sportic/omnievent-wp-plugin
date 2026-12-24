# OmniEvent for WordPress

Publishes the events of a WordPress site, with races, distances, entry options and fees, in one file that calendars and registration platforms can read.

The file follows the [OmniEvent v2 format](https://github.com/sportic/omnievent-schemas).

## For organizers

1. Install the plugin and activate it. WordPress 6.4 and PHP 7.4 or later are needed.
2. Go to **OmniEvent → Add event**, fill in the event and publish it.
3. **OmniEvent → Published file** shows the address of the file, usually `https://your-site/omnievent.json`.

Every page of the site then points to the file, so there is nothing to send to anyone:

```html
<link rel="alternate" type="application/vnd.omnievent+json" href="https://your-site/omnievent.json" title="Event data">
<meta name="omnievent:modified" content="2027-01-12T07:30:00Z">
```

- Only published events are in the file. Drafts, private and password-protected events are not.
- A value that the format does not allow is left out, and the event screen lists it. The rest of the event stays in the file.
- Keep a cancelled event and set its status to Cancelled. If you delete it, readers cannot tell what happened.
- For next year, use **Copy to a new edition** in the event list. The copy gets its own ids.

## For calendars and registration platforms

The [publishing guide](https://github.com/sportic/omnievent-schemas/blob/main/docs/publishing.md) explains how to read the file. In short:

- The file and every event in it have a `dateModified`. It changes only when the published content changes, not on every save.
- The file answers `If-None-Match` and `If-Modified-Since` with `304 Not Modified`.
- Ids stay the same when an event or race is renamed and when the site moves to another domain.

## For developers

Change an event before it is published, or return `null` to leave it out:

```php
add_filter( 'omnievent_event', function ( $event, $post ) {
	$event['links'][] = array( 'rel' => 'results', 'url' => 'https://example.com/results' );
	return $event;
}, 10, 2 );
```

The filter must return a valid event, because its result is not checked. When the data behind your filter changes, call `do_action( 'omnievent_refresh' )`. The file is also refreshed once a day.

To import events, create a post of type `omnievent` and pass the values of the editor to `Sportic\OmniEvent\WordPress\Events::save( $post_id, $values )`. `tests/marathon.json` shows all of them.

### Limits

- All events go into one file. The format allows splitting it, but the plugin does not do that yet.
- A page cache can delay the `omnievent:modified` tag. The file itself asks caches to check for changes on every request.

### Tests

The tests run against a real WordPress and need an empty MySQL or MariaDB database. **They delete everything in it.**

```sh
composer install
WP_TEST_DB_NAME=omnievent_test WP_TEST_DB_USER=root WP_TEST_DB_PASSWORD= vendor/bin/phpunit
```

`tests/schemas` is a copy of `dist/v2` from omnievent-schemas.
