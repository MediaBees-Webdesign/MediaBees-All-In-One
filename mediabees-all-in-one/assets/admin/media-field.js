/**
 * MediaBees All In One – Bildauswahl über die Mediathek.
 *
 * Markup: Admin_Ui::image_field() bzw. die SEO-Box ([data-mbaio-media]).
 * Bei jeder Änderung wird am Container das Ereignis „mbaio-media-change“
 * ausgelöst (detail: { id, url, width, height } oder null).
 */
( function () {
	'use strict';

	function fmt( str, values ) {
		var i = 0;
		return String( str || '' ).replace( /%(\d)\$d|%d/g, function ( match, pos ) {
			var index = pos ? parseInt( pos, 10 ) - 1 : i++;
			return String( values[ index ] );
		} );
	}

	function init( root ) {
		var input = root.querySelector( '.mbaio-media__input' );
		var preview = root.querySelector( '.mbaio-media__preview' );
		var info = root.querySelector( '.mbaio-media__info' );
		var warning = root.querySelector( '.mbaio-media__warning' );
		var select = root.querySelector( '.mbaio-media__select' );
		var remove = root.querySelector( '.mbaio-media__remove' );
		var status = root.querySelector( '.mbaio-media__status' );
		var data = root.dataset;
		var frame = null;

		if ( ! input || ! select || ! remove || ! window.wp || ! window.wp.media ) {
			return;
		}

		select.hidden = false;
		remove.hidden = ! input.value;

		function announce( text ) {
			if ( ! status ) {
				return;
			}
			status.textContent = '';
			window.setTimeout( function () {
				status.textContent = text;
			}, 100 );
		}

		function render( attachment ) {
			if ( preview ) {
				preview.textContent = '';
				if ( attachment ) {
					var size = attachment.sizes && ( attachment.sizes.medium || attachment.sizes.large || attachment.sizes.full );
					var img = document.createElement( 'img' );
					img.src = size ? size.url : attachment.url;
					img.alt = attachment.alt || '';
					preview.appendChild( img );
				} else {
					var empty = document.createElement( 'span' );
					empty.className = 'mbaio-media__empty';
					empty.textContent = data.empty || '';
					preview.appendChild( empty );
				}
			}
			if ( info ) {
				info.textContent = attachment && attachment.width ? attachment.width + ' × ' + attachment.height + ' px' : '';
			}
			if ( warning ) {
				var minW = parseInt( data.minWidth || '0', 10 );
				var minH = parseInt( data.minHeight || '0', 10 );
				var small = attachment && minW && ( attachment.width < minW || attachment.height < minH );
				warning.hidden = ! small;
				warning.textContent = small ? fmt( data.small, [ attachment.width, attachment.height, minW, minH ] ) : '';
			}
			select.textContent = attachment ? data.change : data.choose;
			remove.hidden = ! attachment;
		}

		function set( attachment ) {
			input.value = attachment ? String( attachment.id ) : '';
			render( attachment );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			root.dispatchEvent(
				new CustomEvent( 'mbaio-media-change', {
					bubbles: true,
					detail: attachment
						? { id: attachment.id, url: attachment.url, width: attachment.width, height: attachment.height }
						: null,
				} )
			);
		}

		select.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: data.frameTitle,
					button: { text: data.frameButton },
					library: { type: 'image' },
					multiple: false,
				} );
				frame.on( 'open', function () {
					var selection = frame.state().get( 'selection' );
					selection.reset();
					var id = parseInt( input.value, 10 );
					if ( id ) {
						var current = window.wp.media.attachment( id );
						current.fetch();
						selection.add( current );
					}
				} );
				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first();
					if ( ! attachment ) {
						return;
					}
					var json = attachment.toJSON();
					if ( 'image' !== json.type ) {
						return;
					}
					set( json );
					announce( data.selected );
				} );
			}
			frame.open();
		} );

		remove.addEventListener( 'click', function () {
			set( null );
			announce( data.removed );
			select.focus();
		} );
	}

	document.querySelectorAll( '[data-mbaio-media]' ).forEach( init );
} )();
