/**
 * MediaBees All In One – Medienordner.
 *
 * Ordnerleiste für die Mediathek (Raster, Liste) und für jedes Mediathek-Fenster
 * (wp.media – genutzt von Elementor, Block-Editor, ACF …). Ordner sind virtuell; die
 * Auswahl eines Ordners setzt nur einen Filter auf die Abfrage der Mediathek.
 */
( function ( $ ) {
	'use strict';

	var D = window.mbaioMediaFolders;
	if ( ! D || ! $ ) {
		return;
	}
	var I = D.i18n;
	var TYPE_FILES = 'text/x-mbaio-files';
	var TYPE_FOLDER = 'text/x-mbaio-folder';
	var STORE_KEY = 'mbaio_mf_open';
	var panels = [];
	var lastPanel = null;
	var dragFolderId = 0;
	var uid = 0;

	/* ---------------------------------------------------------------------
	 * Hilfsfunktionen
	 * ------------------------------------------------------------------- */

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text ).replace( /%(\d+\$)?[sd]/g, function ( match, pos ) {
			var value = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return undefined === value ? '' : String( value );
		} );
	}

	function esc( text ) {
		return String( text ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function speak( message ) {
		if ( window.wp && window.wp.a11y && window.wp.a11y.speak ) {
			window.wp.a11y.speak( message );
		}
	}

	function loadOpen() {
		try {
			var raw = window.localStorage.getItem( STORE_KEY );
			var list = raw ? JSON.parse( raw ) : [];
			return Array.isArray( list ) ? list.map( Number ) : [];
		} catch ( e ) {
			return [];
		}
	}

	function saveOpen( list ) {
		try {
			window.localStorage.setItem( STORE_KEY, JSON.stringify( list ) );
		} catch ( e ) {}
	}

	/** Daten des Baums: Ordner nach ID, Kinder nach Elternordner. */
	var tree = { byId: {}, children: {}, total: 0, none: 0 };

	function indexTree( data ) {
		tree = { byId: {}, children: {}, total: data.total || 0, none: data.none || 0 };
		( data.folders || [] ).forEach( function ( f ) {
			tree.byId[ f.id ] = f;
		} );
		( data.folders || [] ).forEach( function ( f ) {
			var parent = tree.byId[ f.parent ] ? f.parent : 0;
			( tree.children[ parent ] = tree.children[ parent ] || [] ).push( f );
		} );
	}

	function childrenOf( id ) {
		return tree.children[ id ] || [];
	}

	function descendants( id ) {
		var out = [];
		childrenOf( id ).forEach( function ( c ) {
			out.push( c.id );
			out = out.concat( descendants( c.id ) );
		} );
		return out;
	}

	function ancestors( id ) {
		var out = [];
		var f = tree.byId[ id ];
		var guard = 0;
		while ( f && f.parent && tree.byId[ f.parent ] && guard++ < 60 ) {
			out.push( f.parent );
			f = tree.byId[ f.parent ];
		}
		return out;
	}

	function folderLabel( value ) {
		if ( 'all' === value ) {
			return I.all;
		}
		if ( 'none' === value || 0 === value || '0' === value ) {
			return I.none;
		}
		return tree.byId[ value ] ? tree.byId[ value ].name : '';
	}

	/** Eingerückte Ordnerliste für Auswahlfelder. */
	function flatList( exclude ) {
		var out = [];
		( function walk( parent, depth ) {
			childrenOf( parent ).forEach( function ( f ) {
				if ( exclude && -1 !== exclude.indexOf( f.id ) ) {
					return;
				}
				out.push( { id: f.id, name: f.name, depth: depth } );
				if ( depth < 50 ) {
					walk( f.id, depth + 1 );
				}
			} );
		}( 0, 0 ) );
		return out;
	}

	function optionsHtml( list, first ) {
		var html = first ? '<option value="' + esc( first[ 0 ] ) + '">' + esc( first[ 1 ] ) + '</option>' : '';
		list.forEach( function ( f ) {
			html += '<option value="' + f.id + '">' + new Array( f.depth + 1 ).join( '   ' ) + esc( f.name ) + '</option>';
		} );
		return html;
	}

	/** AJAX: liefert den neuen Baum mit und aktualisiert alle Leisten. */
	function request( action, data ) {
		return $.post( D.ajaxUrl, $.extend( { action: action, nonce: D.nonce }, data || {} ) ).then(
			function ( res ) {
				if ( ! res || ! res.success ) {
					return $.Deferred().reject( res && res.data && res.data.message ? res.data.message : I.error );
				}
				if ( res.data && res.data.tree ) {
					indexTree( res.data.tree );
					renderAll();
				}
				return res.data;
			},
			function ( xhr ) {
				var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				return $.Deferred().reject( msg || I.error );
			}
		);
	}

	function fail( message ) {
		speak( message );
		window.alert( message ); // eslint-disable-line no-alert
	}

	function refreshTree() {
		request( 'mbaio_mf_tree' );
	}

	function renderAll() {
		panels = panels.filter( function ( p ) {
			return p.alive();
		} );
		panels.forEach( function ( p ) {
			p.render();
		} );
	}

	/* ---------------------------------------------------------------------
	 * Dialog (Zielordner wählen) – natives <dialog>, liegt über allem, auch dem Mediathek-Fenster.
	 * ------------------------------------------------------------------- */

	function chooseFolder( title, options, onConfirm ) {
		var id = 'mbaio-mf-dialog-' + ( ++uid );
		var dialog = document.createElement( 'dialog' );
		dialog.className = 'mbaio-mf-dialog';
		dialog.setAttribute( 'aria-labelledby', id + '-title' );
		dialog.innerHTML =
			'<form method="dialog">' +
				'<h2 id="' + id + '-title">' + esc( title ) + '</h2>' +
				'<label for="' + id + '-select">' + esc( I.target ) + '</label>' +
				'<select id="' + id + '-select">' + options + '</select>' +
				'<div class="mbaio-mf-dialog__actions">' +
					'<button type="button" class="button mbaio-mf-dialog__cancel">' + esc( I.cancel ) + '</button>' +
					'<button type="submit" class="button button-primary">' + esc( I.move ) + '</button>' +
				'</div>' +
			'</form>';
		document.body.appendChild( dialog );
		var opener = document.activeElement;
		var select = dialog.querySelector( 'select' );
		dialog.querySelector( '.mbaio-mf-dialog__cancel' ).addEventListener( 'click', function () {
			dialog.close();
		} );
		dialog.querySelector( 'form' ).addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var value = select.value;
			dialog.close();
			onConfirm( value );
		} );
		dialog.addEventListener( 'close', function () {
			dialog.remove();
			if ( opener && opener.focus && document.contains( opener ) ) {
				opener.focus();
			}
		} );
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		select.focus();
	}

	/* ---------------------------------------------------------------------
	 * Aktionsmenü eines Ordners
	 * ------------------------------------------------------------------- */

	var menu = null;

	function closeMenu( returnFocus ) {
		if ( ! menu ) {
			return;
		}
		var opener = menu.opener;
		$( menu.el ).remove();
		$( opener ).attr( 'aria-expanded', 'false' );
		$( document ).off( '.mbaioMfMenu' );
		menu = null;
		if ( returnFocus && opener && document.contains( opener ) ) {
			opener.focus();
		}
	}

	function openMenu( panel, opener, folderId ) {
		closeMenu( false );
		var f = tree.byId[ folderId ];
		if ( ! f ) {
			return;
		}
		var siblings = childrenOf( tree.byId[ f.parent ] ? f.parent : 0 );
		var pos = siblings.findIndex( function ( s ) {
			return s.id === folderId;
		} );
		var items = D.canManage ? [
			[ 'sub', I.newSub, 'dashicons-plus-alt2' ],
			[ 'rename', I.rename, 'dashicons-edit' ],
			[ 'up', I.moveUp, 'dashicons-arrow-up-alt2', pos <= 0 ],
			[ 'down', I.moveDown, 'dashicons-arrow-down-alt2', pos >= siblings.length - 1 ],
			[ 'moveto', I.moveTo, 'dashicons-migrate' ]
		] : [];
		if ( D.download ) {
			items.push( [ 'download', I.download, 'dashicons-download' ] );
		}
		if ( D.canManage ) {
			items.push( [ 'delete', I.delete, 'dashicons-trash' ] );
		}
		var el = document.createElement( 'div' );
		el.className = 'mbaio-mf-menu';
		el.setAttribute( 'role', 'menu' );
		el.setAttribute( 'aria-label', format( I.actionsFor, f.name ) );
		el.innerHTML = items.map( function ( item ) {
			return '<button type="button" role="menuitem" tabindex="-1" data-act="' + item[ 0 ] + '"' + ( item[ 3 ] ? ' aria-disabled="true"' : '' ) + ( 'delete' === item[ 0 ] ? ' class="is-danger"' : '' ) + '>' +
				'<span class="dashicons ' + item[ 2 ] + '" aria-hidden="true"></span>' + esc( item[ 1 ] ) + '</button>';
		} ).join( '' );
		document.body.appendChild( el );

		var rect = opener.getBoundingClientRect();
		var top = rect.bottom + 4;
		var left = Math.max( 8, Math.min( rect.right - el.offsetWidth, window.innerWidth - el.offsetWidth - 8 ) );
		if ( top + el.offsetHeight > window.innerHeight - 8 ) {
			top = Math.max( 8, rect.top - el.offsetHeight - 4 );
		}
		el.style.top = top + 'px';
		el.style.left = left + 'px';

		menu = { el: el, opener: opener };
		$( opener ).attr( 'aria-expanded', 'true' );
		var buttons = $( el ).find( '[role="menuitem"]' );
		buttons.first().trigger( 'focus' );

		$( el ).on( 'keydown', function ( event ) {
			var list = buttons.toArray();
			var index = list.indexOf( document.activeElement );
			if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
				event.preventDefault();
				index = ( index + ( 'ArrowDown' === event.key ? 1 : -1 ) + list.length ) % list.length;
				list[ index ].focus();
			} else if ( 'Home' === event.key || 'End' === event.key ) {
				event.preventDefault();
				list[ 'Home' === event.key ? 0 : list.length - 1 ].focus();
			} else if ( 'Escape' === event.key ) {
				event.preventDefault();
				event.stopPropagation();
				closeMenu( true );
			} else if ( 'Tab' === event.key ) {
				closeMenu( false );
			}
		} );
		$( el ).on( 'click', '[role="menuitem"]', function () {
			if ( 'true' === this.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			var act = this.getAttribute( 'data-act' );
			closeMenu( 'rename' !== act && 'sub' !== act && 'delete' !== act );
			panel.action( act, folderId );
		} );
		setTimeout( function () {
			$( document ).on( 'mousedown.mbaioMfMenu', function ( event ) {
				if ( menu && ! menu.el.contains( event.target ) && event.target !== opener && ! opener.contains( event.target ) ) {
					closeMenu( false );
				}
			} );
			$( window ).one( 'resize.mbaioMfMenu', function () {
				closeMenu( false );
			} );
		}, 0 );
	}

	/* ---------------------------------------------------------------------
	 * Ordnerleiste
	 * ------------------------------------------------------------------- */

	/**
	 * @param {Object} opts mode: 'collection' | 'list'; collection, selection (Backbone); current.
	 */
	function Panel( opts ) {
		this.mode = opts.mode;
		this.frame = opts.frame || null;
		this.collection = opts.collection || null;
		this.selection = opts.selection || null;
		this.current = String( opts.current || 'all' );
		this.id = 'mbaio-mf-' + ( ++uid );
		this.open = loadOpen();
		this.editing = null;
		this.$el = $( '<div class="mbaio-mf-panel" role="region"></div>' ).attr( 'aria-label', I.folders ).attr( 'id', this.id );
		this.bind();
		panels.push( this );
		this.render();
	}

	Panel.prototype.alive = function () {
		return ! this.dead;
	};

	Panel.prototype.visible = function () {
		return this.$el.is( ':visible' );
	};

	Panel.prototype.setCollection = function ( collection, selection ) {
		this.collection = collection;
		this.selection = selection || null;
		this.applyFilter( true );
	};

	/** Ordner einer Datei aus Sicht dieser Leiste: 'all', 'none' oder ID. */
	Panel.prototype.isOpen = function ( id ) {
		return -1 !== this.open.indexOf( id );
	};

	Panel.prototype.setOpen = function ( id, open ) {
		this.open = this.open.filter( function ( x ) {
			return x !== id;
		} );
		if ( open ) {
			this.open.push( id );
		}
		saveOpen( this.open );
	};

	Panel.prototype.rowHtml = function ( f, depth ) {
		var kids = childrenOf( f.id );
		var open = kids.length && ( this.isOpen( f.id ) || -1 !== ancestors( Number( this.current ) ).indexOf( f.id ) );
		var current = String( f.id ) === this.current;
		var html = '<li class="mbaio-mf-item" data-folder="' + f.id + '" style="--mbaio-mf-depth:' + depth + '">';
		html += '<div class="mbaio-mf-row' + ( current ? ' is-current' : '' ) + '" data-folder="' + f.id + '"' + ( D.canManage ? ' draggable="true"' : '' ) + '>';
		if ( kids.length ) {
			html += '<button type="button" class="mbaio-mf-toggle" aria-expanded="' + ( open ? 'true' : 'false' ) + '" aria-controls="' + this.id + '-c' + f.id + '" aria-label="' + esc( format( I.toggleFor, f.name ) ) + '"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>';
		} else {
			html += '<span class="mbaio-mf-spacer" aria-hidden="true"></span>';
		}
		html += '<button type="button" class="mbaio-mf-folder" data-folder="' + f.id + '"' + ( current ? ' aria-current="true"' : '' ) + '>' +
			'<span class="dashicons ' + ( open ? 'dashicons-open-folder' : 'dashicons-category' ) + '" aria-hidden="true"></span>' +
			'<span class="mbaio-mf-name">' + esc( f.name ) + '</span>' +
			'<span class="mbaio-mf-count"><span aria-hidden="true">' + f.count + '</span><span class="mbaio-mf-sr">, ' + esc( format( I.filesCount, f.count ) ) + '</span></span>' +
			'</button>';
		if ( D.canManage || D.download ) {
			html += '<button type="button" class="mbaio-mf-more" aria-haspopup="menu" aria-expanded="false" data-folder="' + f.id + '" aria-label="' + esc( format( I.actionsFor, f.name ) ) + '"><span class="dashicons dashicons-ellipsis" aria-hidden="true"></span></button>';
		}
		html += '</div>';
		if ( kids.length ) {
			html += '<ul class="mbaio-mf-children" role="list" id="' + this.id + '-c' + f.id + '"' + ( open ? '' : ' hidden' ) + '>';
			for ( var i = 0; i < kids.length; i++ ) {
				html += this.rowHtml( kids[ i ], depth + 1 );
			}
			html += '</ul>';
		}
		return html + '</li>';
	};

	Panel.prototype.specialHtml = function ( key, label, icon, count ) {
		var current = key === this.current;
		return '<li class="mbaio-mf-item mbaio-mf-item--special">' +
			'<div class="mbaio-mf-row' + ( current ? ' is-current' : '' ) + '" data-folder="' + key + '">' +
			'<span class="mbaio-mf-spacer" aria-hidden="true"></span>' +
			'<button type="button" class="mbaio-mf-folder" data-folder="' + key + '"' + ( current ? ' aria-current="true"' : '' ) + '>' +
			'<span class="dashicons ' + icon + '" aria-hidden="true"></span>' +
			'<span class="mbaio-mf-name">' + esc( label ) + '</span>' +
			'<span class="mbaio-mf-count"><span aria-hidden="true">' + count + '</span><span class="mbaio-mf-sr">, ' + esc( format( I.filesCount, count ) ) + '</span></span>' +
			'</button></div></li>';
	};

	Panel.prototype.render = function () {
		// Gewählter Ordner gelöscht? Zurück zu „Alle Dateien“.
		if ( /^\d+$/.test( this.current ) && ! tree.byId[ this.current ] ) {
			this.select( 'all', true );
		}
		var focusInfo = this.focusInfo();
		var html = '<div class="mbaio-mf-head"><h2 class="mbaio-mf-title" id="' + this.id + '-t">' + esc( I.folders ) + '</h2>';
		if ( D.canManage ) {
			html += '<button type="button" class="button mbaio-mf-new"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>' + esc( I.newFolder ) + '</button>';
		}
		html += '</div><ul class="mbaio-mf-tree" role="list" aria-labelledby="' + this.id + '-t">';
		html += this.specialHtml( 'all', I.all, 'dashicons-admin-media', tree.total );
		html += this.specialHtml( 'none', I.none, 'dashicons-portfolio', tree.none );
		html += '<li class="mbaio-mf-sep" aria-hidden="true"></li>';
		var top = childrenOf( 0 );
		for ( var i = 0; i < top.length; i++ ) {
			html += this.rowHtml( top[ i ], 0 );
		}
		html += '</ul>';
		if ( ! top.length ) {
			html += '<p class="mbaio-mf-empty">' + esc( I.empty ) + '</p>';
		}
		if ( D.canManage ) {
			html += '<div class="mbaio-mf-rootdrop" aria-hidden="true">' + esc( I.topLevel ) + '</div>';
		}
		this.$el.html( html );
		this.restoreFocus( focusInfo );
	};

	Panel.prototype.focusInfo = function () {
		var active = document.activeElement;
		if ( ! active || ! this.$el[ 0 ].contains( active ) ) {
			return null;
		}
		var cls = [ 'mbaio-mf-folder', 'mbaio-mf-toggle', 'mbaio-mf-more', 'mbaio-mf-new' ].filter( function ( c ) {
			return active.classList.contains( c );
		} )[ 0 ];
		return cls ? { cls: cls, folder: $( active ).closest( '[data-folder]' ).attr( 'data-folder' ) } : null;
	};

	Panel.prototype.restoreFocus = function ( info ) {
		if ( ! info ) {
			return;
		}
		var sel = '.' + info.cls + ( info.folder && 'mbaio-mf-new' !== info.cls ? '[data-folder="' + info.folder + '"], [data-folder="' + info.folder + '"] > .' + info.cls : '' );
		var el = this.$el.find( sel ).first();
		if ( ! el.length ) {
			el = this.$el.find( '.mbaio-mf-folder[aria-current="true"]' ).first();
		}
		el.trigger( 'focus' );
	};

	/** Ordner öffnen (Filter setzen bzw. in der Listenansicht neu laden). */
	Panel.prototype.select = function ( value, silent ) {
		value = String( value );
		lastPanel = this;
		if ( 'list' === this.mode ) {
			if ( value === this.current ) {
				return;
			}
			var url = new URL( window.location.href );
			url.searchParams.delete( 'paged' );
			if ( 'all' === value ) {
				url.searchParams.delete( D.param );
			} else {
				url.searchParams.set( D.param, value );
			}
			window.location.href = url.toString();
			return;
		}
		this.current = value;
		if ( this.frame ) {
			this.frame.mbaioFolder = value;
		}
		this.applyFilter();
		if ( ! silent ) {
			this.render();
			this.$el.find( '.mbaio-mf-folder[aria-current="true"]' ).trigger( 'focus' );
			speak( format( I.opened, folderLabel( value ) ) );
		}
	};

	Panel.prototype.applyFilter = function () {
		if ( ! this.collection || ! this.collection.props ) {
			return;
		}
		if ( 'all' === this.current ) {
			this.collection.props.unset( D.param );
		} else {
			this.collection.props.set( D.param, this.current );
		}
	};

	/** Ordner für Uploads: nur ein echter Ordner. */
	Panel.prototype.uploadFolder = function () {
		return /^\d+$/.test( this.current ) ? this.current : '';
	};

	Panel.prototype.bind = function () {
		// Ereignisse hängen am Dokument (siehe setupEvents): WordPress baut Ansichten des
		// Mediathek-Fensters neu auf und entfernt dabei jQuery-Ereignisse der Leiste.
		this.$el[ 0 ].mbaioPanel = this;
	};

	/* ----- Anlegen / Umbenennen (Eingabefeld direkt in der Leiste) ----- */

	Panel.prototype.inputHtml = function ( value ) {
		var id = this.id + '-input';
		return '<div class="mbaio-mf-edit"><label class="mbaio-mf-sr" for="' + id + '">' + esc( I.nameLabel ) + '</label>' +
			'<input type="text" id="' + id + '" class="mbaio-mf-input" maxlength="100" autocomplete="off" placeholder="' + esc( I.namePlaceholder ) + '" value="' + esc( value || '' ) + '" /></div>';
	};

	Panel.prototype.bindInput = function ( $input, onCommit ) {
		var self = this;
		var done = false;
		function finish( commit ) {
			if ( done ) {
				return;
			}
			done = true;
			var value = $.trim( $input.val() );
			self.editing = null;
			if ( commit && value ) {
				onCommit( value );
			} else {
				self.render();
				self.$el.find( '.mbaio-mf-folder[aria-current="true"]' ).trigger( 'focus' );
			}
		}
		$input.on( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				finish( true );
			} else if ( 'Escape' === event.key ) {
				event.preventDefault();
				event.stopPropagation();
				finish( false );
			}
		} );
		$input.on( 'blur', function () {
			finish( true );
		} );
		$input.trigger( 'focus' ).trigger( 'select' );
	};

	Panel.prototype.startCreate = function ( parent ) {
		var self = this;
		var $li = $( '<li class="mbaio-mf-item mbaio-mf-item--new"></li>' ).css( '--mbaio-mf-depth', parent ? ( ancestors( parent ).length + 1 ) : 0 ).html( this.inputHtml( '' ) );
		if ( parent ) {
			this.setOpen( parent, true );
			this.render();
			var $item = this.$el.find( '.mbaio-mf-item[data-folder="' + parent + '"]' );
			var $kids = $item.children( '.mbaio-mf-children' );
			if ( ! $kids.length ) {
				$kids = $( '<ul class="mbaio-mf-children" role="list"></ul>' ).appendTo( $item );
			}
			$kids.prop( 'hidden', false ).append( $li );
		} else {
			this.$el.find( '.mbaio-mf-empty' ).remove();
			this.$el.find( '.mbaio-mf-tree' ).append( $li );
		}
		this.editing = true;
		this.bindInput( $li.find( 'input' ), function ( name ) {
			request( 'mbaio_mf_create', { name: name, parent: parent } ).then( function ( data ) {
				speak( format( I.created, name ) );
				var btn = self.$el.find( '.mbaio-mf-folder[data-folder="' + data.id + '"]' );
				( btn.length ? btn : self.$el.find( '.mbaio-mf-new' ) ).trigger( 'focus' );
			}, function ( message ) {
				self.render();
				fail( message );
			} );
		} );
	};

	Panel.prototype.startRename = function ( id ) {
		var self = this;
		var f = tree.byId[ id ];
		if ( ! f ) {
			return;
		}
		var $btn = this.$el.find( '.mbaio-mf-folder[data-folder="' + id + '"]' );
		$btn.replaceWith( this.inputHtml( f.name ) );
		this.editing = true;
		this.bindInput( this.$el.find( '.mbaio-mf-input' ), function ( name ) {
			if ( name === f.name ) {
				self.render();
				self.$el.find( '.mbaio-mf-folder[data-folder="' + id + '"]' ).trigger( 'focus' );
				return;
			}
			request( 'mbaio_mf_rename', { id: id, name: name } ).then( function () {
				speak( I.renamed );
				self.$el.find( '.mbaio-mf-folder[data-folder="' + id + '"]' ).trigger( 'focus' );
			}, function ( message ) {
				self.render();
				fail( message );
			} );
		} );
	};

	/** Aktionen aus dem Menü. */
	Panel.prototype.action = function ( act, id ) {
		var self = this;
		var f = tree.byId[ id ];
		if ( ! f ) {
			return;
		}
		var parent = tree.byId[ f.parent ] ? f.parent : 0;
		var siblings = childrenOf( parent ).map( function ( s ) {
			return s.id;
		} );
		var pos = siblings.indexOf( id );

		if ( 'download' === act ) {
			speak( I.downloading );
			window.location.href = D.download + '&folder=' + encodeURIComponent( id );
		} else if ( 'sub' === act ) {
			this.startCreate( id );
		} else if ( 'rename' === act ) {
			this.startRename( id );
		} else if ( 'up' === act || 'down' === act ) {
			var to = pos + ( 'up' === act ? -1 : 1 );
			if ( to < 0 || to >= siblings.length ) {
				return;
			}
			siblings.splice( pos, 1 );
			siblings.splice( to, 0, id );
			this.moveFolder( id, parent, siblings );
		} else if ( 'moveto' === act ) {
			var exclude = [ id ].concat( descendants( id ) );
			chooseFolder( I.moveDialog, optionsHtml( flatList( exclude ), [ '0', I.topLevel ] ), function ( value ) {
				var target = Number( value ) || 0;
				if ( target === parent ) {
					return;
				}
				self.setOpen( target, true );
				self.moveFolder( id, target, [] );
			} );
		} else if ( 'delete' === act ) {
			if ( ! window.confirm( format( I.confirmDelete, f.name ) ) ) { // eslint-disable-line no-alert
				this.$el.find( '.mbaio-mf-folder[data-folder="' + id + '"]' ).trigger( 'focus' );
				return;
			}
			var affected = [ id ].concat( descendants( id ) ).map( String );
			request( 'mbaio_mf_delete', { id: id } ).then( function () {
				panels.forEach( function ( p ) {
					if ( -1 !== affected.indexOf( p.current ) ) {
						p.select( 'all', true );
						p.render();
					}
				} );
				speak( I.deleted );
				self.$el.find( '.mbaio-mf-folder[aria-current="true"]' ).trigger( 'focus' );
			}, fail );
		}
	};

	Panel.prototype.moveFolder = function ( id, parent, order ) {
		var self = this;
		request( 'mbaio_mf_move', { id: id, parent: parent, order: order.join( ',' ) } ).then( function () {
			speak( I.reordered );
			self.$el.find( '.mbaio-mf-folder[data-folder="' + id + '"]' ).trigger( 'focus' );
		}, fail );
	};

	/* ----- Dateien einsortieren ----- */

	Panel.prototype.assign = function ( ids, folder ) {
		var self = this;
		folder = 'none' === folder ? 0 : Number( folder );
		return request( 'mbaio_mf_assign', { ids: ids.join( ',' ), folder: folder } ).then( function ( data ) {
			speak( format( I.moved, data.moved, folderLabel( folder ) ) );
			if ( 'list' === self.mode ) {
				window.location.reload();
				return;
			}
			removeMismatched( ids, folder );
		}, fail );
	};

	/* ----- Drag & Drop ----- */

	/* ---------------------------------------------------------------------
	 * Ereignisse (einmal, am Dokument)
	 * ------------------------------------------------------------------- */

	/** Eigener Zieh-Vorgang? (am Inhalt erkannt, nicht an einem Merker, der hängen bleiben könnte) */
	function isInternal( event ) {
		var types = event.dataTransfer && event.dataTransfer.types ? Array.prototype.slice.call( event.dataTransfer.types ) : [];
		return -1 !== types.indexOf( TYPE_FILES ) || -1 !== types.indexOf( TYPE_FOLDER );
	}

	function panelOf( el ) {
		var node = el && el.closest ? el.closest( '.mbaio-mf-panel' ) : null;
		return node && node.mbaioPanel ? node.mbaioPanel : null;
	}

	function setupEvents() {
		var $doc = $( document );

		$doc.on( 'click', '.mbaio-mf-panel .mbaio-mf-folder', function () {
			var panel = panelOf( this );
			if ( panel ) {
				panel.select( this.getAttribute( 'data-folder' ) );
			}
		} );
		$doc.on( 'click', '.mbaio-mf-panel .mbaio-mf-toggle', function () {
			var panel = panelOf( this );
			if ( ! panel ) {
				return;
			}
			var id = Number( $( this ).closest( '[data-folder]' ).attr( 'data-folder' ) );
			var open = 'true' !== this.getAttribute( 'aria-expanded' );
			panel.setOpen( id, open );
			this.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			$( document.getElementById( this.getAttribute( 'aria-controls' ) ) ).prop( 'hidden', ! open );
			$( this ).siblings( '.mbaio-mf-folder' ).find( '.dashicons' ).first().toggleClass( 'dashicons-open-folder', open ).toggleClass( 'dashicons-category', ! open );
		} );
		$doc.on( 'click', '.mbaio-mf-panel .mbaio-mf-more', function () {
			var panel = panelOf( this );
			if ( ! panel ) {
				return;
			}
			if ( menu && menu.opener === this ) {
				closeMenu( true );
				return;
			}
			openMenu( panel, this, Number( this.getAttribute( 'data-folder' ) ) );
		} );
		$doc.on( 'click', '.mbaio-mf-panel .mbaio-mf-new', function () {
			var panel = panelOf( this );
			if ( panel ) {
				panel.startCreate( 0 );
			}
		} );

		// Tastatur: Pfeiltasten zwischen Ordnern, F2 umbenennen, Entf löschen.
		$doc.on( 'keydown', '.mbaio-mf-panel .mbaio-mf-folder', function ( event ) {
			var panel = panelOf( this );
			if ( ! panel ) {
				return;
			}
			var list = panel.$el.find( '.mbaio-mf-folder:visible' ).toArray();
			var index = list.indexOf( this );
			var folder = this.getAttribute( 'data-folder' );
			var toggle = $( this ).closest( '.mbaio-mf-row' ).children( '.mbaio-mf-toggle' );
			if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
				event.preventDefault();
				event.stopPropagation();
				var next = list[ index + ( 'ArrowDown' === event.key ? 1 : -1 ) ];
				if ( next ) {
					next.focus();
				}
			} else if ( 'ArrowRight' === event.key && toggle.length ) {
				event.preventDefault();
				event.stopPropagation();
				if ( 'true' !== toggle.attr( 'aria-expanded' ) ) {
					toggle.trigger( 'click' );
				}
			} else if ( 'ArrowLeft' === event.key ) {
				event.preventDefault();
				event.stopPropagation();
				if ( toggle.length && 'true' === toggle.attr( 'aria-expanded' ) ) {
					toggle.trigger( 'click' );
				} else {
					$( this ).closest( '.mbaio-mf-children' ).closest( '.mbaio-mf-item' ).children( '.mbaio-mf-row' ).find( '.mbaio-mf-folder' ).trigger( 'focus' );
				}
			} else if ( 'F2' === event.key && D.canManage && /^\d+$/.test( folder ) ) {
				event.preventDefault();
				panel.startRename( Number( folder ) );
			} else if ( 'Delete' === event.key && D.canManage && /^\d+$/.test( folder ) ) {
				event.preventDefault();
				event.stopPropagation();
				panel.action( 'delete', Number( folder ) );
			}
		} );

		// Ordner ziehen (nur mit Recht zum Verwalten).
		$doc.on( 'dragstart', '.mbaio-mf-panel .mbaio-mf-row[draggable="true"]', function ( event ) {
			var panel = panelOf( this );
			var dt = event.originalEvent.dataTransfer;
			dragFolderId = Number( this.getAttribute( 'data-folder' ) );
			dt.effectAllowed = 'move';
			dt.setData( TYPE_FOLDER, String( dragFolderId ) );
			dt.setData( 'text/plain', folderLabel( dragFolderId ) );
			if ( panel ) {
				panel.$el.addClass( 'is-dragging-folder' );
			}
		} );

		// Eigene Zieh-Vorgänge komplett selbst behandeln (Erfassungsphase): So erreicht nichts
		// davon die Upload-Ablagefläche von WordPress („Dateien hier ablegen“).
		[ 'dragenter', 'dragover', 'dragleave', 'drop' ].forEach( function ( type ) {
			window.addEventListener( type, function ( event ) {
				if ( ! isInternal( event ) ) {
					return;
				}
				event.stopPropagation();
				var target = event.target && event.target.closest ? event.target.closest( '.mbaio-mf-panel .mbaio-mf-row, .mbaio-mf-panel .mbaio-mf-rootdrop' ) : null;
				var panel = target ? panelOf( target ) : null;
				if ( 'dragleave' === type ) {
					if ( target && ! target.contains( event.relatedTarget ) ) {
						$( target ).removeClass( 'is-drop-into is-drop-before is-drop-after' ).removeAttr( 'data-zone' );
					}
					return;
				}
				if ( 'drop' === type ) {
					event.preventDefault();
				}
				if ( ! panel ) {
					return;
				}
				if ( 'drop' === type ) {
					panel.handleDrop( target, event.dataTransfer );
				} else {
					panel.handleOver( target, event );
				}
			}, true );
		} );
		document.addEventListener( 'dragend', function () {
			dragFolderId = 0;
			$( '.mbaio-mf-panel' ).removeClass( 'is-dragging-folder' );
			$( '.mbaio-mf-panel .is-drop-into, .mbaio-mf-panel .is-drop-before, .mbaio-mf-panel .is-drop-after' ).removeClass( 'is-drop-into is-drop-before is-drop-after' ).removeAttr( 'data-zone' );
		}, true );
	}

	/** Ziehen über einem Ordner: Ziel markieren und Ablegen erlauben. */
	Panel.prototype.handleOver = function ( el, event ) {
		var dt = event.dataTransfer;
		var types = Array.prototype.slice.call( dt.types || [] );
		var target = el.getAttribute( 'data-folder' );
		var isRoot = el.classList.contains( 'mbaio-mf-rootdrop' );
		this.clearDropMarks();

		if ( -1 !== types.indexOf( TYPE_FILES ) && ! isRoot && 'all' !== target ) {
			event.preventDefault();
			dt.dropEffect = 'move';
			el.classList.add( 'is-drop-into' );
			return;
		}
		if ( -1 !== types.indexOf( TYPE_FOLDER ) && dragFolderId ) {
			if ( isRoot ) {
				event.preventDefault();
				el.classList.add( 'is-drop-into' );
				return;
			}
			var id = Number( target );
			if ( ! id || id === dragFolderId || -1 !== descendants( dragFolderId ).indexOf( id ) ) {
				return;
			}
			event.preventDefault();
			dt.dropEffect = 'move';
			var rect = el.getBoundingClientRect();
			var y = event.clientY - rect.top;
			var zone = y < rect.height * 0.28 ? 'before' : ( y > rect.height * 0.72 ? 'after' : 'into' );
			el.classList.add( 'is-drop-' + zone );
			el.setAttribute( 'data-zone', zone );
		}
	};

	/** Ablegen auf einem Ordner. */
	Panel.prototype.handleDrop = function ( el, dt ) {
		var files = dt.getData( TYPE_FILES );
		var folderDrag = dt.getData( TYPE_FOLDER );
		var target = el.getAttribute( 'data-folder' );
		var zone = el.getAttribute( 'data-zone' ) || 'into';
		var isRoot = el.classList.contains( 'mbaio-mf-rootdrop' );
		this.clearDropMarks();
		this.$el.removeClass( 'is-dragging-folder' );

		if ( files && ! isRoot && 'all' !== target ) {
			var ids = files.split( ',' ).map( Number ).filter( Boolean );
			if ( ids.length ) {
				this.assign( ids, target );
			}
			return;
		}
		if ( ! folderDrag ) {
			return;
		}
		var id = Number( folderDrag );
		if ( isRoot ) {
			this.moveFolder( id, 0, [] );
			return;
		}
		var targetId = Number( target );
		if ( ! targetId || targetId === id || -1 !== descendants( id ).indexOf( targetId ) ) {
			return;
		}
		if ( 'into' === zone ) {
			if ( tree.byId[ id ] && tree.byId[ id ].parent === targetId ) {
				return; // Liegt schon darin.
			}
			this.setOpen( targetId, true );
			this.moveFolder( id, targetId, [] );
			return;
		}
		var t = tree.byId[ targetId ];
		var parent = tree.byId[ t.parent ] ? t.parent : 0;
		var order = childrenOf( parent ).map( function ( f ) {
			return f.id;
		} ).filter( function ( x ) {
			return x !== id;
		} );
		order.splice( order.indexOf( targetId ) + ( 'after' === zone ? 1 : 0 ), 0, id );
		this.moveFolder( id, parent, order );
	};

	Panel.prototype.clearDropMarks = function () {
		this.$el.find( '.is-drop-into, .is-drop-before, .is-drop-after' ).removeClass( 'is-drop-into is-drop-before is-drop-after' ).removeAttr( 'data-zone' );
	};

	/** Nach dem Verschieben: Dateien aus Ansichten nehmen, deren Ordnerfilter nicht mehr passt. */
	function removeMismatched( ids, folder ) {
		var target = 0 === folder ? 'none' : String( folder );
		panels.forEach( function ( p ) {
			if ( 'collection' !== p.mode || ! p.collection || 'all' === p.current || p.current === target ) {
				return;
			}
			ids.forEach( function ( id ) {
				var model = p.collection.get( id );
				if ( model ) {
					p.collection.remove( model );
				}
				if ( p.selection && p.selection.get( id ) ) {
					p.selection.remove( p.selection.get( id ) );
				}
			} );
		} );
	}

	/** Ziehbild mit Anzahl. */
	function dragImage( count ) {
		var el = document.getElementById( 'mbaio-mf-dragimage' );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.id = 'mbaio-mf-dragimage';
			el.className = 'mbaio-mf-dragimage';
			document.body.appendChild( el );
		}
		el.textContent = 1 === count ? I.dragFile : format( I.dragFiles, count );
		return el;
	}

	function startFileDrag( event, ids ) {
		var dt = event.originalEvent.dataTransfer;
		if ( ! dt || ! ids.length ) {
			return;
		}
		dt.effectAllowed = 'move';
		dt.setData( TYPE_FILES, ids.join( ',' ) );
		dt.setData( 'text/plain', ids.join( ',' ) );
		if ( dt.setDragImage ) {
			dt.setDragImage( dragImage( ids.length ), 12, 12 );
		}
	}

	/* ---------------------------------------------------------------------
	 * Mediathek-Fenster (wp.media): Raster und Auswahlfenster
	 * ------------------------------------------------------------------- */

	function panelFor( el ) {
		var browser = el.closest ? el.closest( '.attachments-browser' ) : null;
		return browser && browser.mbaioPanel ? browser.mbaioPanel : null;
	}

	// Dateien im Raster/Fenster ziehbar machen – erst beim Anfassen und nur in Ansichten mit
	// Ordnerleiste (sonst stört es z. B. das Sortieren von Galerien).
	$( document ).on( 'pointerdown mousedown', '.attachments-browser.mbaio-mf-browser li.attachment[data-id]', function () {
		if ( 'true' !== this.getAttribute( 'draggable' ) ) {
			this.setAttribute( 'draggable', 'true' );
		}
	} );
	$( document ).on( 'dragstart', '.attachments-browser li.attachment[data-id]', function ( event ) {
		var panel = panelFor( this );
		if ( ! panel ) {
			return;
		}
		var id = Number( this.getAttribute( 'data-id' ) );
		var ids = [ id ];
		if ( panel.selection && panel.selection.get( id ) && panel.selection.length > 1 ) {
			ids = panel.selection.pluck( 'id' );
		}
		startFileDrag( event, ids );
	} );

	/** Feld „Ordner“ in den Datei-Details mit allen Ordnern füllen (der Server liefert nur die Auswahl). */
	function fillFieldSelects( root ) {
		$( root || document ).find( 'select.mbaio-mf-field' ).each( function () {
			if ( this.getAttribute( 'data-mbaio-filled' ) ) {
				return;
			}
			var current = this.getAttribute( 'data-mbaio-current' ) || '0';
			this.innerHTML = optionsHtml( flatList(), [ '0', I.noneOption || ( '— ' + I.none + ' —' ) ] );
			this.value = tree.byId[ current ] ? current : '0';
			this.setAttribute( 'data-mbaio-filled', '1' );
		} );
	}
	$( document ).on( 'focus mousedown keydown', 'select.mbaio-mf-field', function () {
		fillFieldSelects( this.parentNode );
	} );

	// Feld „Ordner“ in den Datei-Details: Leisten nach dem Speichern aktualisieren.
	$( document ).on( 'change', 'select.mbaio-mf-field', function () {
		var match = /attachments\[(\d+)\]/.exec( this.name || '' );
		var folder = Number( this.value ) || 0;
		if ( match ) {
			removeMismatched( [ Number( match[ 1 ] ) ], folder );
		}
		setTimeout( refreshTree, 1200 );
	} );

	function setupMediaViews() {
		var media = window.wp && window.wp.media;
		if ( ! media || ! media.view || ! media.view.AttachmentsBrowser ) {
			return;
		}

		if ( media.view.AttachmentCompat ) {
			var origCompatRender = media.view.AttachmentCompat.prototype.render;
			media.view.AttachmentCompat.prototype.render = function () {
				var result = origCompatRender.apply( this, arguments );
				fillFieldSelects( this.el );
				return result;
			};
		}

		var Browser = media.view.AttachmentsBrowser;
		var origInit = Browser.prototype.initialize;
		var gridPanel = null;

		Browser.prototype.initialize = function () {
			origInit.apply( this, arguments );
			var collection = this.collection;
			// Nur echte Mediathek-Abfragen (nicht z. B. „Galerie bearbeiten“).
			if ( ! collection || ! collection.props || ! collection.props.get( 'query' ) ) {
				return;
			}
			var selection = this.options.selection || null;

			if ( this.controller.isModeActive && this.controller.isModeActive( 'grid' ) ) {
				// Raster der Mediathek: Leiste neben dem Raster, außerhalb des Fensters.
				if ( ! gridPanel ) {
					gridPanel = new Panel( { mode: 'collection', collection: collection, selection: selection } );
				} else {
					gridPanel.setCollection( collection, selection );
				}
				this.$el.addClass( 'mbaio-mf-browser' );
				this.el.mbaioPanel = gridPanel;
				lastPanel = gridPanel;
				placeGridPanel( gridPanel );
				addBulkButton( this, gridPanel );
				return;
			}

			// Auswahlfenster (Elementor, Block-Editor …): Leiste links im Fenster.
			// WordPress baut die Ansicht bei jedem Reiterwechsel neu – zuletzt gewählten Ordner übernehmen.
			var frame = this.controller;
			var start = ( frame && frame.mbaioFolder ) || collection.props.get( D.param ) || 'all';
			var panel = new Panel( { mode: 'collection', collection: collection, selection: selection, frame: frame, current: start } );
			panel.$el.addClass( 'mbaio-mf-panel--modal' );
			this.$el.addClass( 'mbaio-mf-browser' ).prepend( panel.$el );
			this.el.mbaioPanel = panel;
			panel.applyFilter();
			this.on( 'ready', function () {
				lastPanel = panel;
			} );
			lastPanel = panel;
		};

		// WordPress baut die Ansicht beim Rendern neu auf – Leiste wieder einsetzen.
		var origRender = Browser.prototype.render;
		Browser.prototype.render = function () {
			var result = origRender.apply( this, arguments );
			var panel = this.el.mbaioPanel;
			if ( panel && panel.$el.hasClass( 'mbaio-mf-panel--modal' ) && ! this.el.contains( panel.$el[ 0 ] ) ) {
				this.$el.prepend( panel.$el );
			}
			return result;
		};

		// Fenster geschlossen und Ansicht verworfen: Leiste nicht mehr aktualisieren.
		var origDispose = Browser.prototype.dispose;
		Browser.prototype.dispose = function () {
			var panel = this.el.mbaioPanel;
			if ( panel && panel.$el.hasClass( 'mbaio-mf-panel--modal' ) ) {
				panel.dead = true;
			}
			return origDispose.apply( this, arguments );
		};

		// Uploads landen im geöffneten Ordner.
		if ( window.wp.Uploader && window.wp.Uploader.prototype ) {
			var origUploaderInit = window.wp.Uploader.prototype.init;
			window.wp.Uploader.prototype.init = function () {
				if ( origUploaderInit ) {
					origUploaderInit.apply( this, arguments );
				}
				if ( ! this.uploader || ! this.uploader.bind ) {
					return;
				}
				this.uploader.bind( 'BeforeUpload', function ( up ) {
					var folder = currentUploadFolder();
					up.settings.multipart_params = up.settings.multipart_params || {};
					if ( folder ) {
						up.settings.multipart_params[ D.param ] = folder;
					} else {
						delete up.settings.multipart_params[ D.param ];
					}
				} );
				this.uploader.bind( 'UploadComplete', function () {
					refreshTree();
				} );
			};
		}
	}

	/** Ordner der zuletzt benutzten, sichtbaren Leiste – sonst des offenen Mediathek-Fensters (Reiter „Hochladen“). */
	function currentUploadFolder() {
		var candidates = lastPanel ? [ lastPanel ].concat( panels ) : panels;
		for ( var i = 0; i < candidates.length; i++ ) {
			var p = candidates[ i ];
			if ( p && 'collection' === p.mode && p.alive() && p.visible() ) {
				return p.uploadFolder();
			}
		}
		var frame = window.wp && window.wp.media && window.wp.media.frame;
		if ( frame && frame.mbaioFolder && /^\d+$/.test( frame.mbaioFolder ) && frame.$el && frame.$el.is( ':visible' ) ) {
			return frame.mbaioFolder;
		}
		return '';
	}

	function placeGridPanel( panel ) {
		var place = function () {
			if ( panel.$el.parent().length ) {
				return true;
			}
			var $frame = $( '#wp-media-grid > .media-frame' );
			if ( ! $frame.length ) {
				return false;
			}
			if ( ! panel.$el.parent().length ) {
				var $layout = $( '<div class="mbaio-mf-layout"></div>' );
				$frame.before( $layout );
				$layout.append( panel.$el ).append( $frame );
			}
			return true;
		};
		if ( ! place() ) {
			$( function () {
				setTimeout( place, 0 );
			} );
		}
	}

	/** Raster: Button „In Ordner verschieben“ in der Mehrfachauswahl. */
	function addBulkButton( browser, panel ) {
		var media = window.wp.media;
		if ( ! browser.toolbar || ! media.view.Button ) {
			return;
		}
		var controller = browser.controller;
		var selection = controller.state().get( 'selection' );
		var button = new media.view.Button( {
			text: I.bulkMove,
			className: 'media-button mbaio-mf-bulk',
			disabled: true,
			priority: -85,
			click: function () {
				var ids = selection ? selection.pluck( 'id' ) : [];
				if ( ! ids.length ) {
					speak( I.noneSelected );
					return;
				}
				chooseFolder( I.assignDialog, optionsHtml( flatList(), [ '0', I.none ] ), function ( value ) {
					panel.assign( ids, Number( value ) || 0 ).then( function () {
						if ( 'all' !== panel.current ) {
							return;
						}
						selection.reset();
					} );
				} );
			}
		} ).render();
		browser.toolbar.set( 'mbaioBulkMove', button );
		// Sichtbarkeit per style: render() setzt die Klassen bei jeder Änderung neu.
		button.$el.hide();
		controller.on( 'select:activate select:deactivate', function () {
			button.$el.toggle( controller.isModeActive( 'select' ) );
		} );
		if ( selection ) {
			selection.on( 'add remove reset', function () {
				button.model.set( 'disabled', ! selection.length );
			} );
		}
	}

	/* ---------------------------------------------------------------------
	 * Listenansicht
	 * ------------------------------------------------------------------- */

	function setupList() {
		var $form = $( '#posts-filter' );
		if ( ! $form.length ) {
			return;
		}
		var panel = new Panel( { mode: 'list', current: D.current } );
		var $layout = $( '<div class="mbaio-mf-layout mbaio-mf-layout--list"></div>' );
		$form.before( $layout );
		$layout.append( panel.$el ).append( $form );

		// Zeilen ziehbar machen.
		$( '#the-list > tr[id^="post-"]' ).attr( 'draggable', 'true' );
		$( document ).on( 'dragstart', '#the-list > tr[id^="post-"]', function ( event ) {
			var id = Number( this.id.replace( 'post-', '' ) );
			var ids = [ id ];
			if ( $( this ).find( '.check-column input[type="checkbox"]' ).is( ':checked' ) ) {
				ids = $( '#the-list .check-column input[type="checkbox"]:checked' ).map( function () {
					return Number( this.value );
				} ).get();
			}
			startFileDrag( event, ids );
		} );

		// Sammelaktion „In Ordner verschieben“.
		$form.on( 'submit', function ( event ) {
			var action = $( '#bulk-action-selector-top' ).val();
			var action2 = $( '#bulk-action-selector-bottom' ).val();
			if ( 'mbaio_mf_move' !== action && 'mbaio_mf_move' !== action2 ) {
				return;
			}
			event.preventDefault();
			var ids = $( '#the-list .check-column input[type="checkbox"]:checked' ).map( function () {
				return Number( this.value );
			} ).get();
			if ( ! ids.length ) {
				fail( I.noneSelected );
				return;
			}
			chooseFolder( I.assignDialog, optionsHtml( flatList(), [ '0', I.none ] ), function ( value ) {
				panel.assign( ids, Number( value ) || 0 );
			} );
		} );

		// Ordner-Auswahl über der Liste: sofort filtern.
		$( '#mbaio-mf-filter' ).on( 'change', function () {
			panel.select( this.value || 'all' );
		} );
	}

	/* ---------------------------------------------------------------------
	 * Start
	 * ------------------------------------------------------------------- */

	indexTree( D.tree );
	setupEvents();
	setupMediaViews();
	if ( D.list ) {
		$( setupList );
	}

}( window.jQuery ) );
