/**
 * MediaBees All In One – Statistik: Werte im Diagramm (Maus und Tastatur), Text kopieren, Rückfragen.
 */
( function () {
	'use strict';

	var i18n = window.mbaioStats || {};

	/* Rückfragen */
	Array.prototype.forEach.call( document.querySelectorAll( '.mbaio-wrap form[data-mbaio-confirm]' ), function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-mbaio-confirm' ) ) ) { // eslint-disable-line no-alert
				event.preventDefault();
			}
		} );
	} );

	/* Tooltip im Diagramm */
	var tip = document.getElementById( 'mbaio-st-tip' );
	var wrap = tip ? tip.parentNode : null;

	function show( el ) {
		if ( ! tip || ! wrap ) {
			return;
		}
		tip.innerHTML = '';
		var title = document.createElement( 'strong' );
		title.textContent = el.getAttribute( 'data-label' );
		tip.appendChild( title );
		[ [ 'views', i18n.views ], [ 'visitors', i18n.visitors ] ].forEach( function ( pair ) {
			var line = document.createElement( 'span' );
			var key = document.createElement( 'i' );
			key.className = 'mbaio-st-key mbaio-st-key--' + pair[ 0 ];
			key.setAttribute( 'aria-hidden', 'true' );
			line.appendChild( key );
			line.appendChild( document.createTextNode( pair[ 1 ] + ': ' + el.getAttribute( 'data-' + pair[ 0 ] ) ) );
			tip.appendChild( line );
		} );
		tip.hidden = false;

		var box = el.getBoundingClientRect();
		var host = wrap.getBoundingClientRect();
		var left = box.left - host.left + wrap.scrollLeft + box.width / 2 - tip.offsetWidth / 2;
		left = Math.max( 4, Math.min( left, wrap.scrollWidth - tip.offsetWidth - 4 ) );
		tip.style.left = left + 'px';
		tip.style.top = '6px';
	}

	function hide() {
		if ( tip ) {
			tip.hidden = true;
		}
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.mbaio-st-hit' ), function ( el ) {
		el.addEventListener( 'mouseenter', function () {
			show( el );
		} );
		el.addEventListener( 'focus', function () {
			show( el );
		} );
		el.addEventListener( 'mouseleave', hide );
		el.addEventListener( 'blur', hide );
		el.addEventListener( 'keydown', function ( event ) {
			var next = null;
			if ( 'ArrowRight' === event.key ) {
				next = el.nextElementSibling;
			} else if ( 'ArrowLeft' === event.key ) {
				next = el.previousElementSibling;
			} else if ( 'Escape' === event.key ) {
				hide();
				return;
			}
			if ( next && next.classList.contains( 'mbaio-st-hit' ) ) {
				event.preventDefault();
				next.focus();
			}
		} );
	} );

	/* Shortcode und Datenschutz-Text kopieren */
	var status = document.getElementById( 'mbaio-st-copy-status' );
	Array.prototype.forEach.call( document.querySelectorAll( '[data-mbaio-st-copy]' ), function ( copy ) {
		var text = document.getElementById( copy.getAttribute( 'data-mbaio-st-copy' ) );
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
