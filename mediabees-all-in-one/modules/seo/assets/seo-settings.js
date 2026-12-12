/**
 * MB All-In-One – SEO-Einstellungen: Archive und Firmenangaben ein-/ausblenden,
 * Öffnungszeiten übertragen und leeren.
 */
( function () {
	'use strict';

	var type = document.getElementById( 'mbaio-seo-schema-type' );
	var org = document.getElementById( 'mbaio-seo-org' );
	var local = document.getElementById( 'mbaio-seo-local' );
	var status = document.getElementById( 'mbaio-seo-hours-status' );

	function announce( text ) {
		if ( ! status ) {
			return;
		}
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = text;
		}, 100 );
	}

	var archEnabled = document.getElementById( 'mbaio-seo-arch-enabled' );
	var archFields = document.getElementById( 'mbaio-seo-arch-fields' );
	if ( archEnabled && archFields ) {
		var syncArch = function () {
			archFields.hidden = ! archEnabled.checked;
		};
		archEnabled.addEventListener( 'change', syncArch );
		syncArch();
	}

	if ( type && org ) {
		var sync = function () {
			var option = type.options[ type.selectedIndex ];
			org.hidden = '' === type.value;
			if ( local ) {
				local.hidden = ! option || '1' !== option.getAttribute( 'data-local' );
			}
		};
		type.addEventListener( 'change', sync );
		sync();
	}

	function row( day ) {
		return document.querySelector( '.mbaio-hours tr[data-day="' + day + '"]' );
	}

	function inputs( tr ) {
		return tr ? Array.prototype.slice.call( tr.querySelectorAll( 'input[type="time"]' ) ) : [];
	}

	var copy = document.getElementById( 'mbaio-seo-hours-copy' );
	if ( copy ) {
		copy.hidden = false;
		copy.addEventListener( 'click', function () {
			var source = inputs( row( 'mo' ) );
			[ 'tu', 'we', 'th', 'fr' ].forEach( function ( day ) {
				inputs( row( day ) ).forEach( function ( input, index ) {
					input.value = source[ index ] ? source[ index ].value : '';
				} );
			} );
			announce( copy.getAttribute( 'data-done' ) );
		} );
	}

	var clear = document.getElementById( 'mbaio-seo-hours-clear' );
	if ( clear ) {
		clear.hidden = false;
		clear.addEventListener( 'click', function () {
			document.querySelectorAll( '.mbaio-hours input[type="time"]' ).forEach( function ( input ) {
				input.value = '';
			} );
			announce( clear.getAttribute( 'data-done' ) );
		} );
	}
} )();

/* Rückfrage vor der Übernahme aus anderen SEO-Plugins */
( function () {
	'use strict';
	Array.prototype.forEach.call( document.querySelectorAll( '#mbaio-seo-import form[data-mbaio-confirm], #mbaio-seo-export form[data-mbaio-confirm]' ), function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-mbaio-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );
