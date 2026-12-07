/**
 * MediaBees All-In-One – Sicherheitsabfrage für Formulare mit data-mbaio-confirm
 * (allgemeine Einstellungen, z. B. Import; Medien: Übernahme von Ordnern).
 */
( function () {
	'use strict';

	Array.prototype.forEach.call( document.querySelectorAll( 'form[data-mbaio-confirm]' ), function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-mbaio-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );
