/**
 * MediaBees All In One – SMTP (Einstellungen): Port-Vorschlag und Rückfragen.
 */
( function () {
	'use strict';

	/* Bei Wechsel der Verschlüsselung den üblichen Port vorschlagen – aber nur, wenn
	   noch ein Standard-Port (oder nichts) eingetragen ist. */
	var port = document.getElementById( 'mbaio-smtp-port' );
	var standard = [ '', '25', '465', '587' ];
	Array.prototype.forEach.call( document.querySelectorAll( '#mbaio-smtp-security input[type="radio"]' ), function ( radio ) {
		radio.addEventListener( 'change', function () {
			if ( port && ! port.disabled && radio.checked && -1 !== standard.indexOf( String( port.value ).trim() ) ) {
				port.value = radio.getAttribute( 'data-port' );
			}
		} );
	} );

	/* Rückfrage (z. B. Protokoll leeren) */
	Array.prototype.forEach.call( document.querySelectorAll( '.mbaio-wrap form[data-mbaio-confirm]' ), function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-mbaio-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
}() );
