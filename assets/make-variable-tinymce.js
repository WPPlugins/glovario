/**
 * Classic Editor and TinyMCE-based page-builder text widgets: "Make variable"
 * and "Insert variable" toolbar buttons, plus a right-click menu with both
 * entries when text is selected. Shift + right-click always opens the
 * browser's own menu.
 */
/* global tinymce */
( function () {
	'use strict';

	function api() {
		try {
			return (
				window.glovarioMakeVariable || window.top.glovarioMakeVariable
			);
		} catch {
			return window.glovarioMakeVariable;
		}
	}

	tinymce.PluginManager.add( 'glovariomakevariable', function ( editor ) {
		const dialog = api();
		if (
			! dialog ||
			! ( dialog.settings.canCreate || dialog.settings.canInsert )
		) {
			return;
		}
		const i18n = dialog.settings.i18n;
		let menu = null;

		function removeMenu() {
			if ( menu ) {
				menu.remove();
				menu = null;
			}
		}

		// A DOM range, not an index bookmark: index bookmarks resolve to the wrong
		// place once earlier insertions have split the paragraph into text nodes.
		function replaceSelection( range, shortcode ) {
			editor.focus();
			editor.selection.setRng( range );
			editor.undoManager.transact( function () {
				editor.selection.setContent( shortcode );
			} );
			editor.getBody().normalize();
			// Builders such as Elementor sync their models on these events.
			editor.fire( 'change' );
			editor.fire( 'keyup' );
			editor.save();
		}

		// The post being edited: Classic Editor, Elementor, or Beaver Builder.
		function currentPostId() {
			const field = document.getElementById( 'post_ID' );
			if ( field ) {
				return parseInt( field.value, 10 ) || 0;
			}
			try {
				const top = window.top;
				if ( top.elementor && top.elementor.config.document ) {
					return top.elementor.config.document.id || 0;
				}
				if ( top.FLBuilderConfig ) {
					return top.FLBuilderConfig.postId || 0;
				}
			} catch {}
			return 0;
		}

		function make() {
			removeMenu();
			const range = editor.selection.getRng().cloneRange();
			dialog.open( {
				text: editor.selection.getContent( { format: 'text' } ),
				postId: currentPostId(),
				// Only the Classic Editor's post content expands tokens; builder widgets may not.
				tokens: 'content' === editor.id,
				onCreated( result ) {
					replaceSelection( range, result.insert );
				},
				onClose() {
					editor.focus();
				},
			} );
		}

		function insert() {
			removeMenu();
			const range = editor.selection.getRng().cloneRange();
			dialog.pick( {
				tokens: 'content' === editor.id,
				onPick( shortcode ) {
					replaceSelection( range, shortcode );
				},
				onClose() {
					editor.focus();
				},
			} );
		}

		if ( dialog.settings.canCreate ) {
			editor.addButton( 'glovariomakevariable', {
				icon: 'glovario-make-variable',
				tooltip: i18n.button,
				onclick: make,
			} );
		}
		if ( dialog.settings.canInsert ) {
			editor.addButton( 'glovarioinsertvariable', {
				icon: 'glovario-insert-variable',
				tooltip: i18n.insertButton,
				onclick: insert,
			} );
		}

		editor.on( 'contextmenu', function ( event ) {
			removeMenu();
			if (
				event.shiftKey ||
				! editor.selection.getContent( { format: 'text' } ).trim()
			) {
				return;
			}
			event.preventDefault();
			const frame = editor.iframeElement
				? editor.iframeElement.getBoundingClientRect()
				: { left: 0, top: 0 };
			const ownerDocument = editor.getContainer().ownerDocument;
			menu = ownerDocument.createElement( 'div' );
			menu.className = 'glovario-make-variable-menu';
			menu.style.left =
				frame.left +
				ownerDocument.defaultView.scrollX +
				event.clientX +
				'px';
			menu.style.top =
				frame.top +
				ownerDocument.defaultView.scrollY +
				event.clientY +
				'px';
			[
				dialog.settings.canCreate && [ i18n.button, make ],
				dialog.settings.canInsert && [ i18n.insertButton, insert ],
			]
				.filter( Boolean )
				.forEach( function ( entry ) {
					const item = ownerDocument.createElement( 'button' );
					item.type = 'button';
					item.textContent = entry[ 0 ];
					item.addEventListener( 'click', entry[ 1 ] );
					menu.appendChild( item );
				} );
			ownerDocument.body.appendChild( menu );
			menu.querySelector( 'button' ).focus();
			function dismiss( outside ) {
				if (
					( 'keydown' === outside.type &&
						'Escape' !== outside.key ) ||
					( 'mousedown' === outside.type &&
						menu &&
						menu.contains( outside.target ) )
				) {
					return;
				}
				removeMenu();
				ownerDocument.removeEventListener( 'keydown', dismiss );
				ownerDocument.removeEventListener( 'mousedown', dismiss );
			}
			ownerDocument.addEventListener( 'keydown', dismiss );
			ownerDocument.addEventListener( 'mousedown', dismiss );
		} );
		// Not on blur: focusing the menu item itself blurs the editor.
		editor.on( 'click keydown', removeMenu );
	} );
} )();
