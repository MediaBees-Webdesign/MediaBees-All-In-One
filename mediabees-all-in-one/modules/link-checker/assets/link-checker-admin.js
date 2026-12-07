/**
 * Link-Prüfung: „Jetzt prüfen“ mit Fortschrittsanzeige.
 * Ohne JavaScript startet das Formular die Prüfung im Hintergrund.
 */
( function () {
	'use strict';

	var form = document.getElementById( 'mbaio-lc-run' );
	var cfg = window.mbaioLc;
	if ( ! form || ! cfg || ! window.fetch || ! window.FormData ) {
		return;
	}
	var button = form.querySelector( 'button[type="submit"]' );
	var wrap = document.getElementById( 'mbaio-lc-progress' );
	var bar = wrap ? wrap.querySelector( '[role="progressbar"]' ) : null;
	var fill = wrap ? wrap.querySelector( '.mbaio-lc-progress__fill' ) : null;
	var text = document.getElementById( 'mbaio-lc-progress-text' );
	var failures = 0;

	function post( action ) {
		var data = new FormData();
		data.append( 'action', action );
		data.append( 'nonce', cfg.nonce );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } ).then( function ( r ) {
			return r.json();
		} );
	}

	function show( state ) {
		if ( ! wrap ) {
			return;
		}
		wrap.hidden = false;
		var pct = Math.max( 0, Math.min( 100, parseInt( state.percent, 10 ) || 0 ) );
		fill.style.width = pct + '%';
		bar.setAttribute( 'aria-valuenow', String( pct ) );
		if ( state.text ) {
			text.textContent = state.text;
		}
	}

	function fail( res ) {
		button.disabled = false;
		if ( wrap ) {
			wrap.hidden = false;
		}
		text.textContent = res && res.data && res.data.message ? res.data.message : cfg.failed;
	}

	function finished() {
		show( { percent: 100, text: cfg.done } );
		window.location.href = window.location.href.split( '#' )[ 0 ];
	}

	function loop() {
		post( cfg.step ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				fail( res );
				return;
			}
			failures = 0;
			show( res.data );
			if ( res.data.running ) {
				window.setTimeout( loop, 200 );
			} else {
				finished();
			}
		} ).catch( function () {
			// Kurze Aussetzer (z. B. Zeitüberschreitung) tolerieren.
			failures++;
			if ( failures < 4 ) {
				window.setTimeout( loop, 2000 );
			} else {
				fail( null );
			}
		} );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		button.disabled = true;
		show( { percent: 2, text: cfg.busy } );
		post( cfg.start ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				fail( res );
				return;
			}
			show( res.data );
			loop();
		} ).catch( function () {
			fail( null );
		} );
	} );

	// Läuft schon eine Prüfung (z. B. die wöchentliche), hier weitermachen.
	if ( '1' === form.getAttribute( 'data-running' ) ) {
		button.disabled = true;
		loop();
	}
}() );
