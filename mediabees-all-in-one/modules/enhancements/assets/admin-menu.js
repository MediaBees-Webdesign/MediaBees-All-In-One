/**
 * MediaBees All In One – Admin-Menü: Farbe der Trennlinien und Button „Alles anzeigen“.
 * Zeigt ausgeblendete Menüpunkte vorübergehend (bis zum nächsten Seitenaufruf) an.
 */
( function () {
	'use strict';

	var cfg = window.mbaioAdminMenu;
	var menu = document.getElementById( 'adminmenu' );
	if ( ! cfg || ! menu ) {
		return;
	}

	// Schriftfarbe der Menüpunkte (passt sich jedem Admin-Farbschema an) – für Trennlinien und Button.
	var sample = menu.querySelector( 'li.menu-top:not(.wp-has-current-submenu):not(.current) > a .wp-menu-name' ) || menu.querySelector( 'li.menu-top > a' );
	var ink = sample ? window.getComputedStyle( sample ).color : '';
	if ( ink ) {
		menu.style.setProperty( '--mbaio-menu-ink', ink );
	}

	if ( ! menu.querySelector( 'li.' + cfg.hiddenClass ) ) {
		return;
	}

	var li = document.createElement( 'li' );
	li.id = 'mbaio-menu-show-all';
	li.className = 'hide-if-no-js';

	var button = document.createElement( 'button' );
	button.type = 'button';
	button.setAttribute( 'aria-pressed', 'false' );
	button.title = cfg.hint;

	var icon = document.createElement( 'span' );
	icon.className = 'dashicons dashicons-visibility';
	icon.setAttribute( 'aria-hidden', 'true' );

	var label = document.createElement( 'span' );
	label.className = 'mbaio-menu-show-all__label';
	label.textContent = cfg.show;

	button.appendChild( icon );
	button.appendChild( label );
	li.appendChild( button );

	if ( ink ) {
		button.style.color = ink;
	}

	var collapse = document.getElementById( 'collapse-menu' );
	if ( collapse && collapse.parentNode === menu ) {
		menu.insertBefore( li, collapse );
	} else {
		menu.appendChild( li );
	}

	button.addEventListener( 'click', function () {
		var on = document.body.classList.toggle( 'mbaio-menu-show-all' );
		button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		// Die Beschriftung bleibt gleich; der Zustand wird über aria-pressed vermittelt.
		icon.className = 'dashicons ' + ( on ? 'dashicons-hidden' : 'dashicons-visibility' );
	} );
}() );
