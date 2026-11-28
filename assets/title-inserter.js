( function () {
	'use strict';

	const settings = window.glovarioTitleInserter || {};
	const variables = Array.isArray( settings.variables )
		? settings.variables
		: [];

	function shortcode( key ) {
		return key ? '[glvr key="' + key + '"]' : '';
	}

	function appendToTitle( title, value ) {
		if ( ! title ) {
			return value;
		}
		return title + ( /\s$/.test( title ) ? '' : ' ' ) + value;
	}

	// "Make variable" from the selected part of the title, or from the whole title.
	function makeApi() {
		const api = window.glovarioMakeVariable;
		return settings.canCreate && api && api.settings.canCreate ? api : null;
	}

	function makeFromTitle( title, start, end, postId, apply, onClose ) {
		const api = makeApi();
		if ( ! api ) {
			return;
		}
		if ( start === end ) {
			start = 0;
			end = title.length;
		}
		const text = title.slice( start, end );
		if ( ! text.trim() ) {
			return;
		}
		api.open( {
			text,
			postId,
			// Titles resolve shortcodes only.
			tokens: false,
			onCreated( result ) {
				apply(
					title.slice( 0, start ) + result.insert + title.slice( end )
				);
			},
			onClose,
		} );
	}

	// The selection inside the block editor's title, which may sit in the editor iframe.
	function blockTitleSelection( title ) {
		const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		const documents = [ document ];
		if ( frame && frame.contentDocument ) {
			documents.unshift( frame.contentDocument );
		}
		for ( const doc of documents ) {
			const node = doc.querySelector( '.editor-post-title__input' );
			if ( ! node ) {
				continue;
			}
			const selection = doc.getSelection();
			if ( ! selection || ! selection.rangeCount ) {
				break;
			}
			const range = selection.getRangeAt( 0 );
			if (
				! node.contains( range.startContainer ) ||
				! node.contains( range.endContainer )
			) {
				break;
			}
			const selected = range.toString();
			if ( node.textContent === title ) {
				const before = doc.createRange();
				before.selectNodeContents( node );
				before.setEnd( range.startContainer, range.startOffset );
				const start = before.toString().length;
				return { start, end: start + selected.length };
			}
			// The stored title differs from the visible text: fall back to the first match.
			const start = selected ? title.indexOf( selected ) : -1;
			if ( start >= 0 ) {
				return { start, end: start + selected.length };
			}
			break;
		}
		return { start: 0, end: 0 };
	}

	function initClassicEditor() {
		const select = document.querySelector( '.glovario-title-variable' );
		const button = document.querySelector(
			'.glovario-insert-title-shortcode'
		);
		const title = document.querySelector( '#title' );
		if ( ! select || ! button || ! title ) {
			return;
		}
		select.addEventListener( 'change', function () {
			button.disabled = ! select.value;
		} );
		button.addEventListener( 'click', function () {
			const value = shortcode( select.value );
			if ( ! value ) {
				return;
			}
			const start = Number.isInteger( title.selectionStart )
				? title.selectionStart
				: title.value.length;
			const end = Number.isInteger( title.selectionEnd )
				? title.selectionEnd
				: start;
			title.value =
				title.value.slice( 0, start ) +
				value +
				title.value.slice( end );
			title.focus();
			title.setSelectionRange(
				start + value.length,
				start + value.length
			);
			title.dispatchEvent(
				new window.Event( 'input', { bubbles: true } )
			);
			title.dispatchEvent(
				new window.Event( 'change', { bubbles: true } )
			);
		} );

		const make = document.querySelector( '.glovario-make-title-variable' );
		if ( make ) {
			make.addEventListener( 'click', function () {
				const field = document.getElementById( 'post_ID' );
				makeFromTitle(
					title.value,
					title.selectionStart || 0,
					title.selectionEnd || 0,
					field ? parseInt( field.value, 10 ) || 0 : 0,
					function ( value ) {
						title.value = value;
						title.dispatchEvent(
							new window.Event( 'input', { bubbles: true } )
						);
						title.dispatchEvent(
							new window.Event( 'change', { bubbles: true } )
						);
					},
					// Back to the title field, as the editors do after the dialog.
					function () {
						title.focus();
					}
				);
			} );
		}
	}

	function initBlockEditor() {
		const editorPackage = window.wp
			? window.wp.editor || window.wp.editPost
			: null;
		if (
			! window.wp ||
			! window.wp.plugins ||
			! editorPackage ||
			! editorPackage.PluginDocumentSettingPanel
		) {
			return false;
		}
		const element = window.wp.element.createElement;
		const useState = window.wp.element.useState;
		const SelectControl = window.wp.components.SelectControl;
		const Button = window.wp.components.Button;
		const Panel = editorPackage.PluginDocumentSettingPanel;

		function TitlePanel() {
			const state = useState( '' );
			const selected = state[ 0 ];
			const setSelected = state[ 1 ];
			const options = [ { label: settings.choose, value: '' } ].concat(
				variables.map( function ( variable ) {
					return {
						label: variable.label + ' (' + variable.key + ')',
						value: variable.key,
					};
				} )
			);
			return element(
				Panel,
				{ name: 'glovario-title-inserter', title: settings.panelTitle },
				element( SelectControl, {
					label: settings.select,
					onChange: setSelected,
					options,
					value: selected,
				} ),
				element(
					Button,
					{
						disabled: ! selected,
						onClick() {
							const editor =
								window.wp.data.select( 'core/editor' );
							const dispatch =
								window.wp.data.dispatch( 'core/editor' );
							const title =
								editor.getEditedPostAttribute( 'title' ) || '';
							dispatch.editPost( {
								title: appendToTitle(
									title,
									shortcode( selected )
								),
							} );
						},
						variant: 'secondary',
					},
					settings.insert
				),
				element(
					'p',
					{ className: 'components-base-control__help' },
					settings.help
				),
				makeApi()
					? element(
							Button,
							{
								className: 'glovario-make-title-variable',
								onClick() {
									const editor =
										window.wp.data.select( 'core/editor' );
									const title =
										editor.getEditedPostAttribute(
											'title'
										) || '';
									const range = blockTitleSelection( title );
									makeFromTitle(
										title,
										range.start,
										range.end,
										editor.getCurrentPostId() || 0,
										function ( value ) {
											window.wp.data
												.dispatch( 'core/editor' )
												.editPost( { title: value } );
										}
									);
								},
								variant: 'secondary',
							},
							settings.make
						)
					: null,
				makeApi()
					? element(
							'p',
							{ className: 'components-base-control__help' },
							settings.makeHelp
						)
					: null
			);
		}

		window.wp.plugins.registerPlugin( 'glovario-title-inserter', {
			render: TitlePanel,
		} );
		return true;
	}

	if ( ! initBlockEditor() ) {
		initClassicEditor();
	}
} )();
