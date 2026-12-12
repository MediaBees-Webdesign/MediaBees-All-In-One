/**
 * MediaBees All In One – Smooth Scroll (Einstellungen): zeigt nur die Felder der gewählten
 * Bewegungsart. Ohne JavaScript bleiben alle Felder sichtbar.
 */
( function () {
	'use strict';

	var radios = document.querySelectorAll( '#mbaio-ss-mode input[type="radio"]' );
	var rows = document.querySelectorAll( '[data-mbaio-mode]' );
	if ( ! radios.length || ! rows.length ) {
		return;
	}

	function update() {
		var mode = 'lerp';
		Array.prototype.forEach.call( radios, function ( radio ) {
			if ( radio.checked ) {
				mode = radio.value;
			}
		} );
		Array.prototype.forEach.call( rows, function ( row ) {
			row.hidden = row.getAttribute( 'data-mbaio-mode' ) !== mode;
		} );
	}

	Array.prototype.forEach.call( radios, function ( radio ) {
		radio.addEventListener( 'change', update );
	} );
	update();
}() );
