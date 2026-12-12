/**
 * MediaBees All In One – Code Snippets: Code-Editor, Hinweise und Seitenauswahl.
 */
( function ( $ ) {
	'use strict';

	var D = window.mbaioSnippets || {};
	var I = D.i18n || {};

	function speak( message ) {
		if ( window.wp && window.wp.a11y && window.wp.a11y.speak ) {
			window.wp.a11y.speak( message );
		}
	}

	function format( text, value ) {
		return String( text || '' ).replace( /%[sd]/, value );
	}

	/* Rückfragen vor dem Löschen */
	$( document ).on( 'submit', '.mbaio-wrap form[data-mbaio-confirm]', function ( event ) {
		if ( ! window.confirm( this.getAttribute( 'data-mbaio-confirm' ) ) ) { // eslint-disable-line no-alert
			event.preventDefault();
		}
	} );

	var $form = $( '#mbaio-main-form' );
	var $code = $( '#mbaio-snip-code' );
	if ( ! $form.length || ! $code.length ) {
		return;
	}

	/* Code-Editor (WordPress/CodeMirror), Modus passend zur Art */
	var editor = null;
	if ( D.editor && window.wp && window.wp.codeEditor && ! $code.prop( 'disabled' ) ) {
		editor = window.wp.codeEditor.initialize( $code[ 0 ], D.editor );
	}

	function currentType() {
		return $form.find( 'input[name="snippet[type]"]:checked' ).val() || 'html';
	}

	function currentLocation() {
		return $form.find( 'input[name="snippet[location]"]:checked' ).val() || 'head';
	}

	function codeValue() {
		return editor ? editor.codemirror.getValue() : $code.val();
	}

	function applyMode() {
		if ( editor && D.modes ) {
			editor.codemirror.setOption( 'mode', D.modes[ currentType() ] || 'text/html' );
		}
	}

	/* Hinweis: sichtbare Elemente im Kopfbereich */
	var $warn = $( '#mbaio-snip-headwarn' );
	var lastWarn = false;
	function checkHead() {
		var show = 'head' === currentLocation() && 'html' === currentType() &&
			/<(div|p|span|a|img|iframe|h[1-6]|ul|ol|li|table|button|form|input|section|header|footer|nav|main|article|video|audio|svg|br|hr|strong|em|picture)\b/i.test( codeValue() );
		$warn.find( 'p' ).text( I.headWarn || '' );
		$warn.prop( 'hidden', ! show );
		if ( show && ! lastWarn ) {
			speak( I.headWarn );
		}
		lastWarn = show;
	}

	var timer = null;
	function scheduleCheck() {
		window.clearTimeout( timer );
		timer = window.setTimeout( checkHead, 500 );
	}

	$form.on( 'change', 'input[name="snippet[type]"]', function () {
		applyMode();
		checkHead();
	} );
	$form.on( 'change', 'input[name="snippet[location]"]', checkHead );
	if ( editor ) {
		editor.codemirror.on( 'change', scheduleCheck );
		// Vor dem Absenden den Editor-Inhalt ins Textfeld schreiben.
		$form.on( 'submit', function () {
			editor.codemirror.save();
		} );
	} else {
		$code.on( 'input', scheduleCheck );
	}
	applyMode();
	checkHead();

	/* Seitenauswahl */
	var $picker = $( '#mbaio-snip-picker' );
	var $input = $( '#mbaio-snip-q' );
	var $results = $( '#mbaio-snip-results' );
	var $chips = $( '#mbaio-snip-chips' );
	var $none = $( '#mbaio-snip-none' );
	var $status = $( '#mbaio-snip-status' );
	var request = null;
	var searchTimer = null;

	$form.on( 'change', 'input[name="snippet[scope]"]', function () {
		var scope = $form.find( 'input[name="snippet[scope]"]:checked' ).val();
		$picker.prop( 'hidden', 'include' !== scope && 'exclude' !== scope );
	} );

	function selectedIds() {
		return $chips.find( '.mbaio-snip-chip' ).map( function () {
			return Number( this.getAttribute( 'data-id' ) );
		} ).get();
	}

	function updateNone() {
		$none.prop( 'hidden', $chips.children().length > 0 );
	}

	function addChip( item ) {
		if ( -1 !== selectedIds().indexOf( item.id ) ) {
			return;
		}
		var $li = $( '<li class="mbaio-snip-chip"></li>' ).attr( 'data-id', item.id );
		$li.append( $( '<input type="hidden" name="snippet[posts][]" />' ).val( item.id ) );
		$li.append( $( '<span></span>' ).text( item.title ) );
		$li.append( $( '<span class="mbaio-snip-meta"></span>' ).text( item.meta ) );
		$li.append(
			$( '<button type="button"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>' )
				.attr( 'aria-label', format( I.remove, item.title ) )
		);
		$chips.append( $li );
		updateNone();
		speak( format( I.added, item.title ) );
	}

	$chips.on( 'click', 'button', function () {
		var $li = $( this ).closest( '.mbaio-snip-chip' );
		var title = $li.children( 'span' ).first().text();
		var $next = $li.next().find( 'button' );
		if ( ! $next.length ) {
			$next = $li.prev().find( 'button' );
		}
		$li.remove();
		updateNone();
		renderResults( lastItems );
		speak( format( I.removed, title ) );
		( $next.length ? $next : $input ).trigger( 'focus' );
	} );

	var lastItems = [];
	function renderResults( items ) {
		lastItems = items || [];
		var ids = selectedIds();
		$results.empty();
		lastItems.forEach( function ( item ) {
			var chosen = -1 !== ids.indexOf( item.id );
			var $li = $( '<li></li>' );
			var $text = $( '<span></span>' ).append( $( '<span></span>' ).text( item.title + ' ' ) ).append( $( '<span class="mbaio-snip-meta"></span>' ).text( item.meta ) );
			var $btn = $( '<button type="button" class="button mbaio-button-ghost"></button>' )
				.text( chosen ? I.already : I.add )
				.prop( 'disabled', chosen )
				.attr( 'aria-label', chosen ? item.title + ': ' + I.already : I.add + ': ' + item.title )
				.on( 'click', function () {
					addChip( item );
					renderResults( lastItems );
					var $first = $results.find( 'button:not(:disabled)' ).first();
					( $first.length ? $first : $input ).trigger( 'focus' );
				} );
			$li.append( $text ).append( $btn );
			$results.append( $li );
		} );
	}

	function search() {
		if ( request ) {
			request.abort();
		}
		request = $.get( D.ajaxUrl, { action: D.action, nonce: D.nonce, q: $input.val() } )
			.done( function ( res ) {
				var items = res && res.success ? res.data : [];
				renderResults( items );
				$status.text( items.length ? format( I.results, items.length ) : I.noResults );
			} )
			.fail( function ( xhr, state ) {
				if ( 'abort' !== state ) {
					$status.text( I.error );
				}
			} );
	}

	$input.on( 'input', function () {
		window.clearTimeout( searchTimer );
		searchTimer = window.setTimeout( search, 300 );
	} );
	$input.on( 'focus', function () {
		if ( ! lastItems.length ) {
			search();
		}
	} );
	$input.on( 'keydown', function ( event ) {
		// Enter soll nicht das ganze Formular speichern.
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			window.clearTimeout( searchTimer );
			search();
		}
	} );
}( window.jQuery ) );
