/**
 * MediaBees All In One – Weiterleitungen.
 * Ohne JavaScript funktioniert alles weiterhin, nur ohne Komfort (Alle auswählen, Rückfrage).
 */
( function () {
	'use strict';

	/* Rückfrage vor dem Löschen ------------------------------------------ */
	Array.prototype.forEach.call( document.querySelectorAll( '.mbaio-wrap form[data-mbaio-confirm]' ), function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-mbaio-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	/* Alle auswählen ------------------------------------------------------ */
	Array.prototype.forEach.call( document.querySelectorAll( '.mbaio-select-all' ), function ( all ) {
		var form = all.closest( 'form' );
		var cls = all.getAttribute( 'data-mbaio-select' );
		if ( ! form || ! cls ) {
			return;
		}
		var boxes = Array.prototype.slice.call( form.querySelectorAll( 'input.' + cls ) );
		if ( ! boxes.length ) {
			return;
		}
		all.hidden = false;

		function sync() {
			var checked = boxes.filter( function ( box ) {
				return box.checked;
			} ).length;
			all.checked = checked === boxes.length;
			all.indeterminate = checked > 0 && checked < boxes.length;
		}

		all.addEventListener( 'change', function () {
			boxes.forEach( function ( box ) {
				box.checked = all.checked;
			} );
		} );
		boxes.forEach( function ( box ) {
			box.addEventListener( 'change', sync );
		} );
		sync();
	} );

	/* Bei 410 wird kein Ziel gebraucht ----------------------------------- */
	var type = document.getElementById( 'mbaio-type' );
	var field = document.getElementById( 'mbaio-target-field' );
	var target = document.getElementById( 'mbaio-target' );
	if ( type && field && target ) {
		var update = function () {
			var gone = '410' === type.value;
			field.hidden = gone;
			target.disabled = gone;
			target.required = ! gone;
		};
		type.addEventListener( 'change', update );
		update();
	}

	/* Nach einem Fehler direkt ins betroffene Feld springen ------------- */
	var invalid = document.querySelector( '.mbaio-redirect-form [aria-invalid="true"]' );
	if ( invalid && ! invalid.disabled ) {
		// Erst nach dem Laden: der Sprung zur Sprungmarke (#…) würde den Fokus sonst wieder entfernen.
		window.addEventListener( 'load', function () {
			window.setTimeout( function () {
				invalid.focus();
			}, 0 );
		} );
	}
}() );
