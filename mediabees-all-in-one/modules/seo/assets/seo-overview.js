/**
 * MB All-In-One – SEO-Übersicht: Felder speichern sofort beim Verlassen,
 * Zeichenzähler mit Bewertung, Bestätigung „Gespeichert“ an der Zeile.
 */
( function () {
	'use strict';

	var config = window.mbaioSeoOverview;
	if ( ! config ) {
		return;
	}
	var i18n = config.i18n;
	var pending = 0;

	function length( text ) {
		return Array.from( text ).length;
	}

	function state( field, len ) {
		if ( 0 === len ) {
			return 'missing';
		}
		var limits = 'title' === field ? [ 20, 30, 60, 70 ] : [ 70, 120, 160, 200 ];
		if ( len < limits[ 0 ] ) {
			return 'too_short';
		}
		if ( len < limits[ 1 ] ) {
			return 'short';
		}
		if ( len <= limits[ 2 ] ) {
			return 'good';
		}
		return len <= limits[ 3 ] ? 'long' : 'too_long';
	}

	function tone( value ) {
		if ( 'good' === value ) {
			return 'good';
		}
		return 'short' === value || 'long' === value ? 'ok' : 'bad';
	}

	function updateCounter( field ) {
		var type = field.getAttribute( 'data-mbaio-sov' );
		if ( 'keyword' === type ) {
			return;
		}
		var counter = document.getElementById( field.getAttribute( 'aria-describedby' ) );
		if ( ! counter ) {
			return;
		}
		var own = '' !== field.value.trim();
		var len = own ? length( field.value.trim() ) : parseInt( counter.getAttribute( 'data-auto-length' ), 10 ) || 0;
		var current = state( type, len );
		var color = tone( current );
		if ( ! own && 'description' === type && len > 0 ) {
			color = 'ok';
		}
		var parts = [];
		if ( len > 0 ) {
			parts.push( i18n.chars.replace( '%d', String( len ) ) );
		}
		if ( ! own && len > 0 ) {
			parts.push( i18n.auto );
		}
		parts.push( i18n.states[ current ] );
		counter.className = 'mbaio-sov-count mbaio-sov-count--' + color;
		counter.querySelector( '.mbaio-sov-count__text' ).textContent = parts.join( ' · ' );
	}

	function rowStatus( field, text, type ) {
		var row = field.closest( '[data-mbaio-sov-row]' );
		var box = row ? row.querySelector( '.mbaio-sov-saved' ) : null;
		if ( ! box ) {
			return;
		}
		window.clearTimeout( box._mbaioTimer );
		box.className = 'mbaio-sov-saved' + ( type ? ' mbaio-sov-saved--' + type : '' );
		box.textContent = text;
		if ( 'ok' === type ) {
			box._mbaioTimer = window.setTimeout( function () {
				box.textContent = '';
				box.className = 'mbaio-sov-saved';
			}, 4000 );
		}
	}

	function save( field ) {
		var value = field.value;
		if ( value === field._mbaioSaved || value === field._mbaioInflight ) {
			return;
		}
		field._mbaioInflight = value;
		var body = new FormData();
		body.append( 'action', config.action );
		body.append( 'nonce', config.nonce );
		body.append( 'id', field.getAttribute( 'data-id' ) );
		body.append( 'field', field.getAttribute( 'data-mbaio-sov' ) );
		body.append( 'value', value );

		pending++;
		field.setAttribute( 'aria-busy', 'true' );
		rowStatus( field, i18n.saving, 'busy' );

		fetch( config.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return { success: false };
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					var message = json && json.data && json.data.message ? ': ' + json.data.message : '';
					rowStatus( field, i18n.failed + message, 'error' );
					return;
				}
				field._mbaioSaved = json.data.value;
				// Nur übernehmen, wenn in der Zwischenzeit nichts weiter getippt wurde.
				if ( field.value === value ) {
					field.value = json.data.value;
					field._mbaioSaved = field.value;
				}
				updateCounter( field );
				grow( field );
				var row = field.closest( '[data-mbaio-sov-row]' );
				if ( row ) {
					var score = row.querySelector( '[data-mbaio-sov-score]' );
					if ( score && json.data.score ) {
						score.innerHTML = json.data.score;
					}
					var more = row.querySelector( '.mbaio-sov-more' );
					if ( more && 'string' === typeof json.data.more ) {
						more.textContent = json.data.more;
					}
				}
				rowStatus( field, i18n.saved, 'ok' );
			} )
			.catch( function () {
				rowStatus( field, i18n.failed, 'error' );
			} )
			.finally( function () {
				pending--;
				field._mbaioInflight = null;
				field.removeAttribute( 'aria-busy' );
			} );
	}

	// Beschreibungsfelder wachsen mit dem Text, damit nichts abgeschnitten wird.
	function grow( field ) {
		if ( 'TEXTAREA' !== field.tagName ) {
			return;
		}
		field.style.height = 'auto';
		field.style.height = ( field.scrollHeight + 2 ) + 'px';
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-sov]' ), function ( field ) {
		field._mbaioSaved = field.value;
		grow( field );

		field.addEventListener( 'input', function () {
			updateCounter( field );
			grow( field );
		} );
		field.addEventListener( 'change', function () {
			save( field );
		} );
		field.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key && ( 'INPUT' === field.tagName || ! event.shiftKey ) ) {
				// Eine Beschreibung ist eine Zeile: Enter speichert, statt umzubrechen.
				event.preventDefault();
				save( field );
			} else if ( 'Escape' === event.key && field.value !== field._mbaioSaved ) {
				field.value = field._mbaioSaved;
				updateCounter( field );
				grow( field );
			}
		} );
	} );

	window.addEventListener( 'beforeunload', function ( event ) {
		var dirty = pending > 0 || Array.prototype.some.call( document.querySelectorAll( '[data-mbaio-sov]' ), function ( field ) {
			return field.value !== field._mbaioSaved;
		} );
		if ( dirty ) {
			event.preventDefault();
			event.returnValue = i18n.unsaved;
		}
	} );
}() );
