( function (
	blocks,
	blockEditor,
	components,
	element,
	serverSideRender,
	i18n
) {
	'use strict';

	// WordPress 6.9+ exposes the named ServerSideRender export; the default
	// export it replaces remains the only option on 6.4-6.8.
	const ServerSideRender =
		serverSideRender.ServerSideRender || serverSideRender;
	const el = element.createElement;
	const __ = i18n.__;

	blocks.registerBlockType( 'glovario/locale-switcher', {
		edit( props ) {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{
							title: __( 'Switcher settings', 'glovario' ),
						},
						el( components.ToggleControl, {
							label: __( 'Show locale codes', 'glovario' ),
							checked: Boolean( props.attributes.showCodes ),
							onChange( showCodes ) {
								props.setAttributes( { showCodes } );
							},
						} )
					)
				),
				el( ServerSideRender, {
					block: 'glovario/locale-switcher',
					attributes: props.attributes,
				} )
			);
		},
		save() {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.element,
	window.wp.serverSideRender,
	window.wp.i18n
);
