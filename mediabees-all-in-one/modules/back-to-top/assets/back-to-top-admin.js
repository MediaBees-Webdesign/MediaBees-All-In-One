/**
 * MediaBees All In One – Back to Top (Einstellungen): Live-Vorschau.
 * Ändert nur die Vorschau; gespeichert wird über das Formular.
 */
( function () {
	'use strict';

	var demo = document.getElementById( 'mbaio-btt-demo' );
	var preview = document.getElementById( 'mbaio-btt-preview' );
	if ( ! demo || ! preview ) {
		return;
	}

	var icons = {};
	try {
		icons = JSON.parse( document.getElementById( 'mbaio-btt-icons' ).textContent );
	} catch ( e ) {}

	var limits = { size: [ 30, 120 ], ring_width: [ 1, 10 ], offset_x: [ 0, 200 ], offset_y: [ 0, 200 ] };
	var vars = {
		size: '--mbaio-btt-size',
		offset_x: '--mbaio-btt-x',
		offset_y: '--mbaio-btt-y',
		icon_color: '--mbaio-btt-icon',
		bg_color: '--mbaio-btt-bg',
		border_color: '--mbaio-btt-track',
		progress_color: '--mbaio-btt-progress'
	};

	function field( key ) {
		var checked = document.querySelector( '[data-mbaio-btt="' + key + '"]:checked' );
		return checked || document.querySelector( '[data-mbaio-btt="' + key + '"]' );
	}

	function num( key ) {
		var el = field( key );
		var value = el ? parseInt( el.value, 10 ) : NaN;
		var lim = limits[ key ];
		if ( isNaN( value ) ) {
			value = lim[ 0 ];
		}
		return Math.min( lim[ 1 ], Math.max( lim[ 0 ], value ) );
	}

	function ring() {
		var size = num( 'size' );
		var w = Math.min( 40, ( num( 'ring_width' ) * 100 ) / size );
		var r = 50 - w / 2;
		Array.prototype.forEach.call( demo.querySelectorAll( 'circle' ), function ( c ) {
			c.setAttribute( 'r', String( r ) );
			if ( ! c.classList.contains( 'mbaio-btt__bg' ) ) {
				c.setAttribute( 'stroke-width', String( w ) );
			}
		} );
	}

	var customUrl = '';
	try {
		customUrl = JSON.parse( document.getElementById( 'mbaio-btt-custom-url' ).textContent ) || '';
	} catch ( e ) {}
	var keep = document.getElementById( 'mbaio-btt-custom-keep' );

	// Icon in der Vorschau tauschen: feste Pfeile aus dem Plugin oder das eigene Bild.
	function setIcon( value ) {
		var old = demo.querySelector( '.mbaio-btt__icon' );
		if ( ! old ) {
			return;
		}
		var next;
		if ( 'custom' === value && customUrl ) {
			if ( keep && keep.checked ) {
				next = document.createElement( 'img' );
				next.className = 'mbaio-btt__icon mbaio-btt__icon--img';
				next.src = customUrl;
				next.alt = '';
			} else {
				next = document.createElement( 'span' );
				next.className = 'mbaio-btt__icon mbaio-btt__icon--mask';
				next.style.setProperty( '--mbaio-btt-img', 'url("' + customUrl.replace( /"/g, '%22' ) + '")' );
			}
			next.setAttribute( 'aria-hidden', 'true' );
		} else {
			var tmp = document.createElement( 'span' );
			tmp.innerHTML = icons[ 'custom' === value ? 'arrow' : value ] || icons.arrow; // Feste Icons aus dem Plugin (JSON im Seitenquelltext).
			next = tmp.firstChild;
		}
		if ( next ) {
			old.parentNode.replaceChild( next, old );
		}
	}

	function currentIcon() {
		var checked = document.querySelector( '[data-mbaio-btt="icon"]:checked' );
		return checked ? checked.value : 'arrow';
	}

	document.addEventListener( 'mbaio-media-change', function ( event ) {
		if ( ! event.target || ! event.target.querySelector || ! event.target.querySelector( '#mbaio-btt-custom-icon' ) ) {
			return;
		}
		customUrl = event.detail && event.detail.url ? String( event.detail.url ) : '';
		setIcon( currentIcon() );
	} );
	if ( keep ) {
		keep.addEventListener( 'change', function () {
			setIcon( currentIcon() );
		} );
	}

	function update( key ) {
		var el = field( key );
		if ( ! el ) {
			return;
		}
		if ( 'icon' === key ) {
			var panel = document.getElementById( 'mbaio-btt-custom' );
			if ( panel ) {
				panel.hidden = 'custom' !== el.value;
			}
			setIcon( el.value );
			return;
		}
		if ( 'position' === key ) {
			demo.classList.toggle( 'mbaio-btt--left', 'left' === el.value );
			demo.classList.toggle( 'mbaio-btt--right', 'left' !== el.value );
			return;
		}
		if ( 'ring_width' === key || 'size' === key ) {
			ring();
		}
		if ( vars[ key ] ) {
			var value = el.value;
			if ( limits[ key ] ) {
				value = num( key ) + 'px';
			} else if ( ! /^#[0-9a-fA-F]{6}$/.test( value ) ) {
				return;
			}
			demo.style.setProperty( vars[ key ], value );
			var out = document.getElementById( el.id + '-value' );
			if ( out ) {
				out.textContent = el.value;
			}
		}
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-btt]' ), function ( el ) {
		el.addEventListener( 'input', function () {
			update( el.getAttribute( 'data-mbaio-btt' ) );
		} );
		el.addEventListener( 'change', function () {
			update( el.getAttribute( 'data-mbaio-btt' ) );
		} );
	} );

	var range = document.getElementById( 'mbaio-btt-demo-progress' );
	function progress() {
		demo.style.setProperty( '--mbaio-btt-offset', String( 100 - ( parseInt( range.value, 10 ) || 0 ) ) );
	}
	if ( range ) {
		range.addEventListener( 'input', progress );
		progress();
	}

	var dark = document.getElementById( 'mbaio-btt-demo-dark' );
	if ( dark ) {
		dark.addEventListener( 'change', function () {
			preview.classList.toggle( 'is-dark', dark.checked );
		} );
	}

	// Vorschau-Button ist nur Anschauung.
	demo.setAttribute( 'tabindex', '-1' );
	demo.addEventListener( 'click', function ( event ) {
		event.preventDefault();
	} );
}() );
