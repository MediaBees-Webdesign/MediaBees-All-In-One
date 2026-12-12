/**
 * MediaBees All In One – Barrierefreiheit (Einstellungen): Live-Vorschau des Buttons,
 * Kontrast-Warnung und Kopieren des Datenschutz-Textes.
 */
( function () {
	'use strict';

	var i18n = window.mbaioA11yAdmin || {};
	var demo = document.getElementById( 'mbaio-a11y-demo' );
	var warning = document.getElementById( 'mbaio-a11y-contrast-warning' );
	var whiteWarning = document.getElementById( 'mbaio-a11y-white-warning' );

	var limits = { size: [ 40, 80 ], offset_x: [ 0, 200 ], offset_y: [ 0, 200 ] };
	var vars = { size: '--mbaio-a11y-size', offset_x: '--mbaio-a11y-x', offset_y: '--mbaio-a11y-y', bg_color: '--mbaio-a11y-bg', icon_color: '--mbaio-a11y-fg' };

	function field( key ) {
		return document.querySelector( '[data-mbaio-a11y="' + key + '"]:checked' ) || document.querySelector( '[data-mbaio-a11y="' + key + '"]' );
	}

	function luminance( hex ) {
		var m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec( hex || '' );
		if ( ! m ) {
			return 0;
		}
		var c = [ m[ 1 ], m[ 2 ], m[ 3 ] ].map( function ( h ) {
			var v = parseInt( h, 16 ) / 255;
			return v <= 0.04045 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
	}

	function contrast( a, b ) {
		var l1 = luminance( a );
		var l2 = luminance( b );
		return ( Math.max( l1, l2 ) + 0.05 ) / ( Math.min( l1, l2 ) + 0.05 );
	}

	// Automatische Symbolfarbe: Weiß oder fast Schwarz, je nach Hintergrund.
	function autoIcon() {
		var bg = field( 'bg_color' );
		var box = document.getElementById( 'mbaio-a11y-icon-color-auto' );
		if ( ! bg || ! box || ! /^#[0-9a-f]{6}$/i.test( bg.value ) ) {
			return;
		}
		var readable = contrast( bg.value, '#ffffff' ) >= contrast( bg.value, '#111111' ) ? '#ffffff' : '#111111';
		box.setAttribute( 'data-auto-color', readable );
		var fg = field( 'icon_color' );
		if ( box.checked && fg && fg.value.toLowerCase() !== readable ) {
			fg.value = readable;
			var hex = document.getElementById( fg.id + '-hex' );
			if ( hex ) {
				hex.value = readable.toUpperCase();
			}
		}
	}

	function update() {
		if ( ! demo ) {
			return;
		}
		autoIcon();
		Object.keys( vars ).forEach( function ( key ) {
			var el = field( key );
			if ( ! el ) {
				return;
			}
			var value = el.value;
			if ( limits[ key ] ) {
				var n = parseInt( value, 10 );
				if ( isNaN( n ) ) {
					return;
				}
				value = Math.min( limits[ key ][ 1 ], Math.max( limits[ key ][ 0 ], n ) ) + 'px';
			}
			demo.style.setProperty( vars[ key ], value );
		} );
		var pos = field( 'position' );
		if ( pos ) {
			demo.className = 'mbaio-a11y-demo pos-' + pos.value;
		}
		var bg = field( 'bg_color' );
		var fg = field( 'icon_color' );
		if ( warning ) {
			warning.hidden = ! bg || ! fg || contrast( bg.value, fg.value ) >= 4.5;
		}
		if ( whiteWarning ) {
			whiteWarning.hidden = ! bg || contrast( bg.value, '#ffffff' ) >= 3;
		}
	}

	document.addEventListener( 'input', function ( event ) {
		if ( event.target.closest && event.target.closest( '[data-mbaio-a11y], .mbaio-color' ) ) {
			window.requestAnimationFrame( update );
		}
	} );
	document.addEventListener( 'change', function ( event ) {
		if ( event.target.closest && event.target.closest( '[data-mbaio-a11y], .mbaio-color' ) ) {
			update();
		}
	} );

	/* Shortcode und Datenschutz-Text kopieren */
	var status = document.getElementById( 'mbaio-a11y-copy-status' );
	Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-a11y-copy]' ), function ( copy ) {
		var text = document.getElementById( copy.getAttribute( 'data-mbaio-a11y-copy' ) );
		if ( ! text ) {
			return;
		}
		var label = copy.textContent;
		copy.addEventListener( 'click', function () {
			var done = function () {
				if ( status ) {
					status.textContent = i18n.copied || '';
				}
				copy.textContent = i18n.copied || label;
				window.setTimeout( function () {
					copy.textContent = label;
				}, 2000 );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( text.value ).then( done, function () {
					text.select();
				} );
			} else {
				text.select();
				try {
					document.execCommand( 'copy' );
					done();
				} catch ( e ) {}
			}
		} );
	} );
}() );
