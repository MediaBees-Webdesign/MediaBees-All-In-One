/**
 * MediaBees All In One – Spamschutz: Rückfragen vor Zustellen und Leeren.
 */
( function () {
	'use strict';

	Array.prototype.forEach.call( document.querySelectorAll( '.mbaio-wrap form[data-mbaio-confirm]' ), function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-mbaio-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );
