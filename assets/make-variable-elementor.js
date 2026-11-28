/**
 * Elementor 4 atomic widgets (Paragraph, Heading, Button): "Make variable"
 * and "Insert variable" buttons in the formatting toolbar of their TipTap
 * text editors, both in the panel and in the floating toolbar used for
 * inline editing on the canvas.
 */
( function () {
	'use strict';

	const dialog = window.glovarioMakeVariable;
	if (
		! dialog ||
		! ( dialog.settings.canCreate || dialog.settings.canInsert )
	) {
		return;
	}
	const i18n = dialog.settings.i18n;
	const DONE = 'glovarioAtomic';
	// The editor that last had focus; the canvas toolbar edits the one in the preview iframe.
	let lastEditor = null;

	function tiptap( element ) {
		return element && element.editor && element.editor.state
			? element.editor
			: null;
	}

	function rememberFocus( event ) {
		const target =
			event.target && event.target.closest
				? event.target.closest( '.ProseMirror' )
				: null;
		if ( tiptap( target ) ) {
			lastEditor = tiptap( target );
		}
	}

	// A toolbar inside a panel control belongs to that control's editor; the
	// floating canvas toolbar has none and edits the last focused editor.
	function editorFor( toolbar ) {
		const body = toolbar.ownerDocument.body;
		let node = toolbar.parentElement;
		// In the panel the editor sits two levels above its toolbar; the floating
		// toolbar's wider containers also hold the panel, so look no further.
		for ( let depth = 0; node && node !== body && depth < 3; depth++ ) {
			const own = tiptap( node.querySelector( '.ProseMirror' ) );
			if ( own && ! own.isDestroyed ) {
				return own;
			}
			node = node.parentElement;
		}
		// The floating toolbar of inline editing belongs to the editor in the preview.
		const frame = document.getElementById( 'elementor-preview-iframe' );
		const inline =
			frame && frame.contentDocument
				? Array.from(
						frame.contentDocument.querySelectorAll( '.ProseMirror' )
					)
						.map( tiptap )
						.filter( function ( editor ) {
							return editor && ! editor.isDestroyed;
						} )
				: [];
		return (
			inline.find( function ( editor ) {
				return editor.isFocused;
			} ) ||
			inline[ 0 ] ||
			( lastEditor && ! lastEditor.isDestroyed ? lastEditor : null )
		);
	}

	function postId() {
		try {
			return window.elementor.config.document.id || 0;
		} catch {
			return 0;
		}
	}

	function replace( editor, range, text ) {
		editor.chain().focus().insertContentAt( range, text ).run();
	}

	function make( editor ) {
		const range = {
			from: editor.state.selection.from,
			to: editor.state.selection.to,
		};
		dialog.open( {
			text: editor.state.doc.textBetween( range.from, range.to, ' ' ),
			postId: postId(),
			// Builders always get the shortcode.
			tokens: false,
			onCreated( result ) {
				replace( editor, range, result.insert );
			},
			onClose() {
				editor.commands.focus();
			},
		} );
	}

	function insert( editor ) {
		const range = {
			from: editor.state.selection.from,
			to: editor.state.selection.to,
		};
		dialog.pick( {
			tokens: false,
			onPick( shortcode ) {
				replace( editor, range, shortcode );
			},
			onClose() {
				editor.commands.focus();
			},
		} );
	}

	function button( toolbar, kind, label, action ) {
		const doc = toolbar.ownerDocument;
		const item = doc.createElement( 'button' );
		const template = toolbar.querySelector( 'button' );
		item.type = 'button';
		item.className =
			( template ? template.className : '' ) +
			' glovario-atomic-button glovario-atomic-button--' +
			kind;
		item.setAttribute( 'aria-label', label );
		item.title = label;
		item.appendChild( doc.createElement( 'span' ) );
		// Keep the editor's selection while the button is pressed.
		item.addEventListener( 'mousedown', function ( event ) {
			event.preventDefault();
		} );
		item.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			event.stopPropagation();
			const editor = editorFor( toolbar );
			if ( editor ) {
				action( editor );
			}
		} );
		toolbar.appendChild( item );
	}

	function decorate( root ) {
		root.querySelectorAll( '[role="group"]' ).forEach(
			function ( toolbar ) {
				if (
					toolbar.dataset[ DONE ] &&
					toolbar.querySelector( '.glovario-atomic-button' )
				) {
					return;
				}
				if ( ! toolbar.querySelector( 'button[value="bold"]' ) ) {
					return;
				}
				toolbar.dataset[ DONE ] = '1';
				if ( dialog.settings.canCreate ) {
					button( toolbar, 'make', i18n.button, make );
				}
				if ( dialog.settings.canInsert ) {
					button( toolbar, 'insert', i18n.insertButton, insert );
				}
			}
		);
	}

	/*
	 * Canvas preview. Atomic widgets render their text as typed, so the canvas
	 * would show "[glvr key=…]". Text nodes of widgets that are not being edited
	 * show the current value instead; the original text comes back on
	 * pointerdown, before inline editing starts, so the editor and the saved
	 * setting always keep the shortcode.
	 */
	const CODE = /\[glvr\b|\{\{glvr:/;
	const previews = new Map();
	const originals = new WeakMap();
	// Text nodes currently showing a value, so a refresh can restore them.
	const shown = new Set();
	let requesting = false;

	function codeNodes( doc ) {
		const nodes = [];
		doc.querySelectorAll( '[data-atomic]' ).forEach( function ( widget ) {
			if ( widget.querySelector( '[contenteditable="true"]' ) ) {
				return;
			}
			const walker = doc.createTreeWalker(
				widget,
				window.NodeFilter.SHOW_TEXT
			);
			while ( walker.nextNode() ) {
				const node = walker.currentNode;
				if ( ! originals.has( node ) && CODE.test( node.nodeValue ) ) {
					nodes.push( node );
				}
			}
		} );
		return nodes;
	}

	function showValues( doc ) {
		if ( ! dialog.settings.previewUrl ) {
			return;
		}
		const nodes = codeNodes( doc );
		const missing = Array.from(
			new Set(
				nodes
					.map( function ( node ) {
						return node.nodeValue;
					} )
					.filter( function ( text ) {
						return ! previews.has( text );
					} )
			)
		).slice( 0, 50 );
		if ( missing.length ) {
			if ( requesting ) {
				return;
			}
			requesting = true;
			window
				.fetch( dialog.settings.previewUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': dialog.settings.nonce,
					},
					body: JSON.stringify( {
						texts: missing,
						post_id: postId(),
					} ),
				} )
				.then( function ( response ) {
					return response.ok ? response.json() : [];
				} )
				.then( function ( values ) {
					missing.forEach( function ( text, index ) {
						previews.set(
							text,
							'string' === typeof values[ index ]
								? values[ index ]
								: text
						);
					} );
				} )
				.catch( function () {
					missing.forEach( function ( text ) {
						previews.set( text, text );
					} );
				} )
				.then( function () {
					requesting = false;
					showValues( doc );
				} );
			return;
		}
		nodes.forEach( function ( node ) {
			const value = previews.get( node.nodeValue );
			if ( undefined !== value && value !== node.nodeValue ) {
				originals.set( node, node.nodeValue );
				shown.add( node );
				node.nodeValue = value;
			}
		} );
	}

	function restoreCodes( event ) {
		const doc = event.currentTarget;
		const widget =
			event.target && event.target.closest
				? event.target.closest( '[data-atomic]' )
				: null;
		if ( ! widget ) {
			return;
		}
		const walker = doc.createTreeWalker(
			widget,
			window.NodeFilter.SHOW_TEXT
		);
		while ( walker.nextNode() ) {
			const node = walker.currentNode;
			if ( originals.has( node ) ) {
				node.nodeValue = originals.get( node );
				originals.delete( node );
				shown.delete( node );
			}
		}
		// Show the values again if no inline editing started.
		window.setTimeout( function () {
			showValues( doc );
		}, 800 );
	}

	function watch( doc ) {
		if ( ! doc || doc.glovarioAtomicWatched ) {
			return;
		}
		doc.glovarioAtomicWatched = true;
		doc.addEventListener( 'focusin', rememberFocus, true );
		doc.addEventListener( 'mouseup', rememberFocus, true );
		let queued = false;
		new window.MutationObserver( function () {
			if ( queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( function () {
				queued = false;
				decorate( doc );
				if ( doc !== document ) {
					showValues( doc );
				}
			} );
		} ).observe( doc.body, { childList: true, subtree: true } );
		decorate( doc );
		if ( doc !== document ) {
			doc.addEventListener( 'pointerdown', restoreCodes, true );
			showValues( doc );
		}
	}

	function watchPreview() {
		const frame = document.getElementById( 'elementor-preview-iframe' );
		if ( frame && frame.contentDocument && frame.contentDocument.body ) {
			watch( frame.contentDocument );
		}
	}

	/*
	 * Values may change in another tab (the Site Variables screens) while the
	 * editor stays open: fetch them again when this tab is shown again.
	 */
	function refreshValues() {
		if ( 'visible' !== document.visibilityState || ! previews.size ) {
			return;
		}
		previews.clear();
		shown.forEach( function ( node ) {
			if ( originals.has( node ) ) {
				node.nodeValue = originals.get( node );
				originals.delete( node );
			}
		} );
		shown.clear();
		const frame = document.getElementById( 'elementor-preview-iframe' );
		if ( frame && frame.contentDocument && frame.contentDocument.body ) {
			showValues( frame.contentDocument );
		}
	}

	watch( document );
	document.addEventListener( 'visibilitychange', refreshValues );
	if ( window.elementor && window.elementor.on ) {
		window.elementor.on( 'preview:loaded', watchPreview );
	}
	// The preview iframe is replaced when the document reloads.
	window.addEventListener( 'load', watchPreview );
	document.addEventListener(
		'load',
		function ( event ) {
			if (
				event.target &&
				'elementor-preview-iframe' === event.target.id
			) {
				watchPreview();
			}
		},
		true
	);
} )();
