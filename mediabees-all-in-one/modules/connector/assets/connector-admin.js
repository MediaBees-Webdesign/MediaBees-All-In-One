/**
 * MediaBees All In One – Connector: Rückfragen vor Trennen und Löschen.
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
