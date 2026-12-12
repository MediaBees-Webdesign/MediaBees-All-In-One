/**
 * MediaBees All In One – Sicherheit: Login-Adresse vorschlagen und kopieren.
 */
( function () {
	'use strict';

	function announce( el, text ) {
		if ( ! el ) {
			return;
		}
		el.textContent = '';
		window.setTimeout( function () {
			el.textContent = text;
		}, 100 );
	}

	var input = document.getElementById( 'mbaio-sec-login-slug' );
	var suggest = document.getElementById( 'mbaio-sec-suggest' );
	var toolsStatus = document.getElementById( 'mbaio-sec-copy-status' );

	if ( input && suggest && window.crypto && window.crypto.getRandomValues ) {
		suggest.hidden = false;
		suggest.addEventListener( 'click', function () {
			var chars = 'abcdefghjkmnpqrstuvwxyz23456789';
			var bytes = new Uint8Array( 6 );
			window.crypto.getRandomValues( bytes );
			var out = '';
			for ( var i = 0; i < bytes.length; i++ ) {
				out += chars.charAt( bytes[ i ] % chars.length );
			}
			input.value = 'zugang-' + out;
			input.focus();
			input.select();
		} );
	}

	var copy = document.getElementById( 'mbaio-sec-copy' );
	if ( copy && navigator.clipboard && window.isSecureContext ) {
		copy.hidden = false;
		var label = copy.textContent;
		var timer = null;
		copy.addEventListener( 'click', function () {
			navigator.clipboard.writeText( copy.getAttribute( 'data-copy' ) ).then(
				function () {
					announce( toolsStatus, copy.getAttribute( 'data-done' ) );
					copy.textContent = copy.getAttribute( 'data-done' );
					window.clearTimeout( timer );
					timer = window.setTimeout( function () {
						copy.textContent = label;
					}, 2500 );
				},
				function () {
					announce( toolsStatus, copy.getAttribute( 'data-failed' ) );
				}
			);
		} );
	}

	/* Login-Schutz: eigene IP-Adresse in die Freigabeliste eintragen. */
	var addIp = document.getElementById( 'mbaio-sec-add-ip' );
	var allowlist = document.getElementById( 'mbaio-sec-allowlist' );
	if ( addIp && allowlist ) {
		addIp.hidden = false;
		addIp.addEventListener( 'click', function () {
			var ip = addIp.getAttribute( 'data-ip' );
			var lines = allowlist.value.split( /\r?\n/ ).map( function ( l ) {
				return l.trim();
			} ).filter( Boolean );
			if ( lines.indexOf( ip ) === -1 ) {
				lines.push( ip );
			}
			allowlist.value = lines.join( '\n' );
			var status = document.getElementById( 'mbaio-sec-add-ip-status' );
			if ( status ) {
				status.textContent = addIp.getAttribute( 'data-done' );
			}
			addIp.textContent = addIp.getAttribute( 'data-done' );
		} );
	}

	/* Security-Header: empfohlene (risikoarme) Header einschalten – HSTS bewusst nicht. */
	var recommended = document.getElementById( 'mbaio-sec-headers-recommended' );
	if ( recommended ) {
		recommended.hidden = false;
		recommended.addEventListener( 'click', function () {
			[ 'mbaio-sec-hdr-nosniff', 'mbaio-sec-hdr-referrer', 'mbaio-sec-hdr-frame', 'mbaio-sec-hdr-permissions', 'mbaio-sec-hdr-csp', 'mbaio-sec-hdr-powered-by' ].forEach( function ( id ) {
				var box = document.getElementById( id );
				if ( box && ! box.checked ) {
					box.checked = true;
					box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
			} );
			var status = document.getElementById( 'mbaio-sec-headers-status' );
			if ( status ) {
				status.textContent = recommended.getAttribute( 'data-done' );
			}
			recommended.textContent = recommended.getAttribute( 'data-done' );
		} );
	}

	/* nginx-Block kopieren */
	var nginxCopy = document.getElementById( 'mbaio-sec-nginx-copy' );
	var nginxText = document.getElementById( 'mbaio-sec-nginx' );
	if ( nginxCopy && nginxText ) {
		nginxCopy.hidden = false;
		nginxCopy.addEventListener( 'click', function () {
			var done = function () {
				var status = document.getElementById( 'mbaio-sec-nginx-status' );
				if ( status ) {
					status.textContent = nginxCopy.getAttribute( 'data-done' );
				}
				nginxCopy.textContent = nginxCopy.getAttribute( 'data-done' );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( nginxText.value ).then( done, function () {
					nginxText.select();
				} );
			} else {
				nginxText.select();
				try {
					document.execCommand( 'copy' );
					done();
				} catch ( e ) {}
			}
		} );
	}
} )();
