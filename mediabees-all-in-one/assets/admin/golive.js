/**
 * Go-Live-Checkliste: Häkchen und Punkte ohne Neuladen speichern.
 * Ohne JavaScript funktioniert alles über das normale Formular.
 */
( function () {
	'use strict';

	var cfg = window.mbaioGoLive;
	var form = document.getElementById( 'mbaio-golive-form' );
	var list = document.getElementById( 'mbaio-golive-list' );
	if ( ! cfg || ! form || ! list ) {
		return;
	}

	var busy = false;

	function send( data ) {
		var body = new FormData();
		body.append( 'action', cfg.action );
		body.append( '_ajax_nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( res ) {
				return res.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( 'mbaio' );
				}
				return json.data;
			} );
	}

	function progress( p ) {
		var pct = document.getElementById( 'mbaio-golive-pct' );
		var count = document.getElementById( 'mbaio-golive-count' );
		var bar = document.getElementById( 'mbaio-golive-bar' );
		var box = document.getElementById( 'mbaio-golive-progress' );
		if ( pct ) {
			pct.textContent = p.percent + ' %';
		}
		if ( count ) {
			count.textContent = count.textContent.replace( /\d+(\D+)\d+/, p.done + '$1' + p.total );
		}
		if ( bar ) {
			bar.style.width = p.percent + '%';
		}
		if ( box ) {
			box.classList.toggle( 'is-complete', !! p.complete );
		}
		var nav = document.getElementById( 'mbaio-nav-golive' );
		var link = document.getElementById( 'mbaio-nav-golive-link' );
		var sr = document.getElementById( 'mbaio-nav-golive-sr' );
		if ( nav ) {
			nav.textContent = p.done + '/' + p.total;
			nav.hidden = !! p.complete || ! p.total;
		}
		if ( link ) {
			link.classList.toggle( 'is-golive-complete', !! p.complete );
		}
		if ( sr && cfg.navSr ) {
			sr.textContent = p.complete ? cfg.navDone : cfg.navSr.replace( '%1$d', p.done ).replace( '%2$d', p.total );
		}
		groups();
	}

	// Zähler der Kategorien („2/6“) nachziehen.
	function groups() {
		Array.prototype.forEach.call( list.querySelectorAll( '.mbaio-golive-group' ), function ( group ) {
			var boxes = group.querySelectorAll( '.mbaio-golive-item__cb' );
			var done = group.querySelectorAll( '.mbaio-golive-item__cb:checked' ).length;
			var count = group.querySelector( '.mbaio-golive-group__count' );
			if ( count ) {
				count.textContent = done + '/' + boxes.length;
			}
			group.classList.toggle( 'is-complete', boxes.length > 0 && done === boxes.length );
		} );
	}

	function fail() {
		window.alert( cfg.error ); // eslint-disable-line no-alert
	}

	// Häkchen
	list.addEventListener( 'change', function ( event ) {
		var cb = event.target;
		if ( ! cb.classList || ! cb.classList.contains( 'mbaio-golive-item__cb' ) ) {
			return;
		}
		var item = cb.closest( '.mbaio-golive-item' );
		if ( item ) {
			item.classList.toggle( 'is-done', cb.checked );
		}
		send( { op: 'toggle', id: cb.value, done: cb.checked ? '1' : '' } )
			.then( function ( data ) {
				progress( data.progress );
			} )
			.catch( function () {
				cb.checked = ! cb.checked;
				if ( item ) {
					item.classList.toggle( 'is-done', cb.checked );
				}
				fail();
			} );
	} );

	// Knöpfe: hinzufügen, löschen, ausblenden, einblenden, zurücksetzen
	form.addEventListener( 'submit', function ( event ) {
		var button = event.submitter;
		if ( ! button || ! button.name || 'op' !== button.name ) {
			return;
		}
		event.preventDefault();
		if ( busy ) {
			return;
		}
		var op = button.value;
		var question = button.getAttribute( 'data-mbaio-golive-confirm' );
		if ( question && ! window.confirm( question ) ) { // eslint-disable-line no-alert
			return;
		}
		var data = { op: op };
		var input = document.getElementById( 'mbaio-golive-new' );
		if ( 'add' === op ) {
			if ( ! input || '' === input.value.trim() ) {
				if ( input ) {
					input.focus();
				}
				return;
			}
			data.text = input.value;
		}

		// Wohin der Fokus danach soll (nächster Punkt nach dem gelöschten/ausgeblendeten).
		var next = '';
		var row = button.closest( '.mbaio-golive-item' );
		if ( row ) {
			var sibling = row.nextElementSibling || row.previousElementSibling;
			next = sibling ? sibling.getAttribute( 'data-id' ) : '';
		}

		busy = true;
		send( data )
			.then( function ( result ) {
				list.innerHTML = result.html;
				progress( result.progress );
				var target = null;
				if ( 'add' === op ) {
					target = document.getElementById( 'mbaio-golive-new' );
				} else if ( result.focus ) {
					target = document.getElementById( 'mbaio-golive-' + result.focus );
				} else if ( next ) {
					target = document.getElementById( 'mbaio-golive-' + next );
				}
				if ( ! target ) {
					target = list.querySelector( '.mbaio-golive-item__cb' ) || document.getElementById( 'mbaio-golive-new' );
				}
				if ( target ) {
					target.focus();
				}
			} )
			.catch( fail )
			.then( function () {
				busy = false;
			} );
	} );
}() );
