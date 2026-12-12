/**
 * MediaBees All In One – Spamschutz für Elementor-Formulare.
 *
 * Fügt jedem Elementor-Formular ein unsichtbares Honigtopf-Feld und ein Feld für
 * den Nachweis hinzu. Der Nachweis (Zeitpunkt + Signatur) wird beim Laden der Seite
 * vom Server geholt – Bots, die kein JavaScript ausführen oder sofort absenden,
 * fallen dadurch auf. Keine Cookies, keine externen Dienste.
 */
( function () {
	'use strict';

	var cfg = window.mbaioSpam;
	if ( ! cfg || ! window.fetch ) {
		return;
	}

	var token = '';
	var requested = false;

	function forms() {
		return document.querySelectorAll( 'form.elementor-form' );
	}

	function addFields( form ) {
		if ( cfg.needsJs && ! form.querySelector( 'input[name="' + cfg.token + '"]' ) ) {
			var hidden = document.createElement( 'input' );
			hidden.type = 'hidden';
			hidden.name = cfg.token;
			hidden.value = token;
			form.appendChild( hidden );
		}
		if ( cfg.honey && ! form.querySelector( 'input[name="' + cfg.honey + '"]' ) ) {
			// Für Menschen und Screenreader unsichtbar, nicht per Tastatur erreichbar.
			var wrap = document.createElement( 'div' );
			wrap.setAttribute( 'aria-hidden', 'true' );
			wrap.style.cssText = 'position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;';
			var trap = document.createElement( 'input' );
			trap.type = 'text';
			trap.name = cfg.honey;
			trap.value = '';
			trap.tabIndex = -1;
			trap.autocomplete = 'off';
			trap.setAttribute( 'data-lpignore', 'true' );
			trap.setAttribute( 'data-1p-ignore', '' );
			wrap.appendChild( trap );
			form.appendChild( wrap );
		}
	}

	function fill() {
		Array.prototype.forEach.call( forms(), function ( form ) {
			addFields( form );
			var field = form.querySelector( 'input[name="' + cfg.token + '"]' );
			if ( field ) {
				field.value = token;
			}
		} );
	}

	// Wartezeiten vor dem 2. und 3. Versuch (ms). Erst danach gilt der Nachweis als „nicht geladen“.
	var RETRIES = [ 2000, 6000 ];
	// Ein Nachweis gilt 6 Stunden. Ist er älter als 1 Stunde, wird er beim Klick ins Formular erneuert.
	var REFRESH_AFTER = 3600000;
	var fetchedAt = 0;

	function fetchToken( attempt ) {
		attempt = attempt || 0;
		if ( ( requested && 0 === attempt ) || ! cfg.needsJs ) {
			return;
		}
		requested = true;
		var url = cfg.ajaxUrl + ( cfg.ajaxUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'action=' + encodeURIComponent( cfg.action ) + '&_=' + Date.now();
		function failed() {
			if ( attempt < RETRIES.length ) {
				window.setTimeout( function () {
					fetchToken( attempt + 1 );
				}, RETRIES[ attempt ] );
				return;
			}
			// Beim Erneuern gescheitert: Der bisherige Nachweis gilt noch – behalten.
			if ( fetchedAt && Date.now() - fetchedAt < 6 * REFRESH_AFTER ) {
				return;
			}
			token = 'nofetch';
			fill();
		}
		window.fetch( url, { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( json && json.success && json.data && json.data.token ) {
					token = String( json.data.token );
					fetchedAt = Date.now();
					fill();
				} else {
					failed();
				}
			} )
			.catch( failed );
	}

	// Konnte der Nachweis nicht geladen werden, beim nächsten Klick ins Formular noch einmal versuchen.
	document.addEventListener( 'focusin', function ( event ) {
		if ( ! event.target || ! event.target.closest || ! event.target.closest( 'form.elementor-form' ) ) {
			return;
		}
		if ( 'nofetch' === token ) {
			token = '';
			fetchToken( RETRIES.length );
		} else if ( token && fetchedAt && Date.now() - fetchedAt > REFRESH_AFTER ) {
			// Seite lange offen: frischen Nachweis holen (der alte bleibt bis dahin im Formular).
			requested = false;
			fetchToken( 0 );
		}
	} );

	function scan() {
		if ( ! forms().length ) {
			return;
		}
		fill();
		fetchToken();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', scan );
	} else {
		scan();
	}

	// Formulare in Popups oder nachgeladenen Bereichen.
	if ( window.MutationObserver ) {
		var timer = null;
		new MutationObserver( function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( scan, 150 );
		} ).observe( document.documentElement, { childList: true, subtree: true } );
	}
}() );
