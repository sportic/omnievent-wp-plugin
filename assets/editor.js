/**
 * Draws the event editor from the field definitions in includes/class-fields.php.
 *
 * Inputs write straight into `data`, and every change is copied to the hidden input that is
 * submitted with the form.
 */
( function () {
	'use strict';

	const root = document.getElementById( 'omnievent-editor' );
	const store = document.getElementById( 'omnievent-data' );
	const { sections, labels } = window.omnieventEditor;
	if ( ! root || ! store ) {
		return;
	}

	const data = JSON.parse( store.value );
	let unsaved = false;
	let lastId = 0;

	function changed() {
		store.value = JSON.stringify( data );
		unsaved = true;
	}

	function el( tag, props, ...children ) {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children );
		return node;
	}

	function button( label, className, onClick ) {
		const node = el( 'button', { type: 'button', className }, label );
		node.addEventListener( 'click', onClick );
		return node;
	}

	function newKey() {
		const bytes = crypto.getRandomValues( new Uint8Array( 10 ) );
		return Array.from( bytes, ( byte ) => ( byte % 36 ).toString( 36 ) ).join( '' );
	}

	function newRow( group ) {
		const row = group.keyed ? { key: newKey() } : {};
		group.fields.forEach( ( field ) => {
			if ( field.default !== undefined ) {
				row[ field.key ] = field.default;
			}
		} );
		return row;
	}

	function drawInput( field, values, id ) {
		let input;
		if ( field.type === 'select' ) {
			input = el( 'select' );
			Object.entries( field.options ).forEach( ( [ value, label ] ) => input.append( el( 'option', { value }, label ) ) );
		} else if ( [ 'textarea', 'lines', 'images' ].includes( field.type ) ) {
			input = el( 'textarea', { rows: 3 } );
		} else {
			input = el( 'input', { type: field.type === 'datetime' ? 'datetime-local' : field.type } );
		}
		input.id = id;
		if ( field.size ) {
			input.maxLength = field.size;
		}
		if ( field.suggestions ) {
			const list = el( 'datalist', { id: id + '-list' } );
			field.suggestions.forEach( ( value ) => list.append( el( 'option', { value } ) ) );
			input.setAttribute( 'list', list.id );
			root.append( list );
		}
		if ( field.type === 'checkbox' ) {
			input.checked = !! values[ field.key ];
		} else {
			input.value = values[ field.key ] || '';
			if ( field.type === 'select' && input.selectedIndex < 0 ) {
				input.selectedIndex = 0;
			}
		}
		input.addEventListener( 'input', () => {
			values[ field.key ] = field.type === 'checkbox' ? input.checked : input.value;
			changed();
		} );
		return input;
	}

	function drawChecks( field, values, options ) {
		const box = el( 'div', { className: 'omnievent-checks' } );
		options.forEach( ( [ value, label ] ) => {
			const input = el( 'input', { type: 'checkbox', checked: ( values[ field.key ] || [] ).includes( value ) } );
			input.addEventListener( 'change', () => {
				const others = ( values[ field.key ] || [] ).filter( ( item ) => item !== value );
				values[ field.key ] = input.checked ? [ ...others, value ] : others;
				changed();
			} );
			box.append( el( 'label', {}, input, ' ' + label ) );
		} );
		return box;
	}

	// The list of races follows what is typed in the races above.
	function drawRaces( field, values ) {
		const box = el( 'div' );
		const draw = () => {
			const races = ( data.races || [] ).map( ( race ) => [ race.key, race.name || labels.noName ] );
			box.replaceChildren( races.length ? drawChecks( field, values, races ) : labels.noRaces );
		};
		draw();
		root.addEventListener( 'input', ( event ) => event.target.closest( '[data-group="races"]' ) && draw() );
		root.addEventListener( 'omnievent-rows', draw );
		return box;
	}

	function drawImageButton( field, values, input ) {
		return button( labels.chooseImages, 'button', () => {
			const frame = window.wp.media( { multiple: true, library: { type: 'image' } } );
			frame.on( 'select', () => {
				const urls = frame.state().get( 'selection' ).map( ( image ) => image.get( 'url' ) );
				input.value = [ input.value.trim(), ...urls ].filter( Boolean ).join( '\n' );
				values[ field.key ] = input.value;
				changed();
			} );
			frame.open();
		} );
	}

	function drawField( field, values ) {
		if ( field.type === 'group' ) {
			return drawGroup( field, values );
		}
		const id = 'omnievent-' + ++lastId;
		const label = field.label + ( field.required ? ' (' + labels.required + ')' : '' );
		const help = field.help ? [ el( 'span', { className: 'description', id: id + '-help' }, field.help ) ] : [];
		const wide = [ 'textarea', 'lines', 'images', 'checks', 'races' ].includes( field.type );
		const box = el( 'div', { className: 'omnievent-field' + ( wide ? ' is-wide' : '' ) } );

		if ( field.type === 'checks' || field.type === 'races' ) {
			const checks = field.type === 'races' ? drawRaces( field, values ) : drawChecks( field, values, Object.entries( field.options ) );
			box.setAttribute( 'role', 'group' );
			box.setAttribute( 'aria-labelledby', id );
			box.append( el( 'span', { className: 'omnievent-label', id }, label ), checks, ...help );
			return box;
		}

		const input = drawInput( field, values, id );
		if ( help.length ) {
			input.setAttribute( 'aria-describedby', id + '-help' );
		}
		if ( field.type === 'checkbox' ) {
			box.append( el( 'label', {}, input, ' ' + label ), ...help );
			return box;
		}
		box.append( el( 'label', { className: 'omnievent-label', htmlFor: id }, label ), input, ...help );
		if ( field.type === 'images' ) {
			box.append( drawImageButton( field, values, input ) );
		}
		return box;
	}

	function drawFields( fields, values ) {
		const draw = ( some ) => some.map( ( field ) => drawField( field, values ) );
		const more = fields.filter( ( field ) => field.more );
		const box = el( 'div', { className: 'omnievent-fields' }, ...draw( fields.filter( ( field ) => ! field.more ) ) );
		if ( more.length ) {
			box.append(
				el(
					'details',
					{ className: 'omnievent-more' },
					el( 'summary', {}, labels.more ),
					el( 'div', { className: 'omnievent-fields' }, ...draw( more ) )
				)
			);
		}
		return box;
	}

	function rowTitle( group, row ) {
		const [ first ] = group.fields;
		let name = row.name || row.title;
		if ( ! name && first.key !== 'price' ) {
			name = first.type === 'select' ? first.options[ row[ first.key ] ] : row[ first.key ] || row.distance;
		}
		const parts = [ name, row.price && row.price + ' ' + ( data.currency || '' ), row.amount ];
		return parts.filter( ( part, index ) => part && parts.indexOf( part ) === index ).join( ', ' ) || labels.noName;
	}

	function drawGroup( group, values ) {
		const list = el( 'div', { className: 'omnievent-rows' } );
		list.dataset.group = group.key;

		const rowsChanged = () => {
			changed();
			root.dispatchEvent( new Event( 'omnievent-rows' ) );
		};

		const addRow = ( row, open ) => {
			const title = el( 'span', {}, rowTitle( group, row ) );
			const details = el( 'details', { open }, el( 'summary', {}, title ), drawFields( group.fields, row ) );
			details.addEventListener( 'input', () => {
				title.textContent = rowTitle( group, row );
			} );
			details.append(
				el(
					'p',
					{ className: 'omnievent-row-actions' },
					button( labels.moveUp, 'button-link', () => {
						const rows = values[ group.key ];
						const index = rows.indexOf( row );
						if ( index > 0 ) {
							rows.splice( index - 1, 2, row, rows[ index - 1 ] );
							details.previousElementSibling.before( details );
							rowsChanged();
						}
					} ),
					button( labels.remove, 'button-link button-link-delete', () => {
						values[ group.key ].splice( values[ group.key ].indexOf( row ), 1 );
						details.remove();
						rowsChanged();
					} )
				)
			);
			list.append( details );
			return details;
		};

		( values[ group.key ] || [] ).forEach( ( row ) => addRow( row, false ) );

		const add = button( group.add, 'button', () => {
			const row = newRow( group );
			values[ group.key ] = [ ...( values[ group.key ] || [] ), row ];
			const details = addRow( row, true );
			rowsChanged();
			details.querySelector( 'input, select, textarea' ).focus();
		} );
		return el( 'fieldset', { className: 'omnievent-group' }, el( 'legend', {}, group.label ), list, add );
	}

	sections.forEach( ( section ) => {
		root.append(
			el(
				'div',
				{ className: 'postbox' },
				el( 'div', { className: 'postbox-header' }, el( 'h2', {}, section.title ) ),
				el( 'div', { className: 'inside' }, drawFields( section.fields, data ) )
			)
		);
	} );

	// Enter in a field of a new event would otherwise submit the form.
	root.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Enter' && event.target.tagName === 'INPUT' ) {
			event.preventDefault();
		}
	} );

	document.getElementById( 'post' ).addEventListener( 'submit', () => {
		unsaved = false;
	} );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( unsaved ) {
			event.preventDefault();
		}
	} );
} )();
