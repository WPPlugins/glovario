/*
 * Block editor: "Make variable" and "Insert variable" buttons on the block
 * toolbar of every text (RichText) field, including blocks from block-based
 * builders. "Make variable" is enabled while text is selected; "Insert
 * variable" inserts at the cursor or replaces the selection.
 */
( function ( richText, blockEditor, components, element ) {
	'use strict';

	const api = window.glovarioMakeVariable;
	if (
		! api ||
		! ( api.settings.canCreate || api.settings.canInsert ) ||
		! richText ||
		! blockEditor ||
		! components
	) {
		return;
	}
	const el = element.createElement;
	const i18n = api.settings.i18n;

	// The plugin logo with a badge cut out of its corner: + to make, an arrow to insert.
	const BRACES =
		'M74 66C54 66 54 74 54 92v18c0 12-5 18-16 18 11 0 16 6 16 18v18c0 18 0 26 20 26M182 66c20 0 20 8 20 26v18c0 12 5 18 16 18-11 0-16 6-16 18v18c0 18 0 26-20 26';
	const LETTER = 'M150 100a38 38 0 1 0 14 31h-30';
	function logoIcon( name, badge ) {
		const mask = 'glovario-' + name + '-mask';
		return el(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				viewBox: '0 0 24 24',
				width: 24,
				height: 24,
				'aria-hidden': true,
				focusable: false,
			},
			el(
				'defs',
				null,
				el(
					'mask',
					{ id: mask },
					el( 'rect', { width: 24, height: 24, fill: '#fff' } ),
					el( 'circle', { cx: 18.5, cy: 18.5, r: 6, fill: '#000' } )
				)
			),
			el(
				'g',
				{
					fill: 'none',
					stroke: 'currentColor',
					strokeLinecap: 'round',
					strokeLinejoin: 'round',
				},
				el(
					'g',
					{ mask: 'url(#' + mask + ')' },
					el(
						'g',
						{
							transform:
								'translate(1 2) scale(.122) translate(-38 -66)',
						},
						el( 'path', { strokeWidth: 15, d: BRACES } ),
						el( 'path', { strokeWidth: 17, d: LETTER } )
					)
				),
				el( 'path', { strokeWidth: 2, d: badge } )
			)
		);
	}
	const makeIcon = logoIcon( 'make', 'M18.5 15v7M15 18.5h7' );
	const insertIcon = logoIcon( 'insert', 'M18.5 14.5v7.5M15.5 19l3 3 3-3' );

	// Tokens are expanded in post content only, not in templates, patterns, or widgets.
	function currentPost() {
		const editor = window.wp.data && window.wp.data.select( 'core/editor' );
		const type = editor && editor.getCurrentPostType();
		if (
			! type ||
			[
				'wp_template',
				'wp_template_part',
				'wp_block',
				'wp_navigation',
			].includes( type )
		) {
			return { id: 0, tokens: false };
		}
		return { id: editor.getCurrentPostId() || 0, tokens: true };
	}

	richText.registerFormatType( 'glovario/make-variable', {
		title: i18n.button,
		tagName: 'span',
		className: 'glovario-make-variable-format',
		edit( props ) {
			const value = props.value;
			const replace = function ( shortcode ) {
				props.onChange( richText.insert( value, shortcode ) );
			};
			// Back to the text, right after the inserted reference.
			const refocus = function () {
				// Firefox moves focus into the editor iframe only after its
				// window has focus; otherwise the iframe's body gets it.
				const node = props.contentRef && props.contentRef.current;
				const view = node && node.ownerDocument.defaultView;
				if ( view && view !== window ) {
					view.focus();
				}
				if ( props.onFocus ) {
					props.onFocus();
				}
			};
			return el(
				blockEditor.BlockControls,
				{ group: 'other' },
				api.settings.canCreate
					? el( components.ToolbarButton, {
							icon: makeIcon,
							label: i18n.button,
							disabled: richText.isCollapsed( value ),
							onClick() {
								const post = currentPost();
								api.open( {
									text: richText.getTextContent(
										richText.slice( value )
									),
									postId: post.id,
									tokens: post.tokens,
									onCreated( result ) {
										replace( result.insert );
									},
									onClose: refocus,
								} );
							},
						} )
					: null,
				api.settings.canInsert
					? el( components.ToolbarButton, {
							icon: insertIcon,
							label: i18n.insertButton,
							onClick() {
								api.pick( {
									tokens: currentPost().tokens,
									onPick: replace,
									onClose: refocus,
								} );
							},
						} )
					: null
			);
		},
	} );
} )(
	window.wp.richText,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.element
);
