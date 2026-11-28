( function (
	blocks,
	blockEditor,
	components,
	element,
	apiFetch,
	serverSideRender,
	i18n
) {
	'use strict';

	// WordPress 6.9+ exposes the named ServerSideRender export; the default
	// export it replaces remains the only option on 6.4-6.8.
	const ServerSideRender =
		serverSideRender.ServerSideRender || serverSideRender;
	const el = element.createElement;
	const useCallback = element.useCallback;
	const useEffect = element.useEffect;
	const useRef = element.useRef;
	const useState = element.useState;
	const __ = i18n.__;
	const requestCache = {};

	function loadVariables( search, include ) {
		const cacheKey = ( search || '' ) + '|' + ( include || '' );
		if ( ! requestCache[ cacheKey ] ) {
			let path = '/glovario/v1/variables?per_page=100';
			if ( search ) {
				path += '&search=' + encodeURIComponent( search );
			}
			if ( include ) {
				path += '&include=' + encodeURIComponent( include );
			}
			requestCache[ cacheKey ] = apiFetch( { path } ).catch( function () {
				delete requestCache[ cacheKey ];
				throw new Error( 'glovario_variable_request_failed' );
			} );
		}
		return requestCache[ cacheKey ];
	}

	function optionLabel( item ) {
		const context = item.builtin
			? __( 'Built-in', 'glovario' )
			: item.category || __( 'Uncategorized', 'glovario' );
		return context + ' — ' + item.label + ' (' + item.key + ')';
	}

	function Edit( props ) {
		const key = props.attributes.key || '';
		const dateFormat = props.attributes.dateFormat || 'long';
		const imageSize = props.attributes.imageSize || 'full';
		const variablesState = useState( [] );
		const variables = variablesState[ 0 ];
		const setVariables = variablesState[ 1 ];
		const loadingState = useState( true );
		const loading = loadingState[ 0 ];
		const setLoading = loadingState[ 1 ];
		const errorState = useState( false );
		const hasError = errorState[ 0 ];
		const setHasError = errorState[ 1 ];
		const timer = useRef( null );
		const requestSequence = useRef( 0 );

		const requestVariables = useCallback(
			function ( search ) {
				const sequence = ++requestSequence.current;
				setLoading( true );
				setHasError( false );
				loadVariables( search, key )
					.then( function ( items ) {
						if ( sequence !== requestSequence.current ) {
							return;
						}
						setVariables( items );
						setLoading( false );
					} )
					.catch( function () {
						if ( sequence !== requestSequence.current ) {
							return;
						}
						setHasError( true );
						setLoading( false );
					} );
			},
			[ key, setHasError, setLoading, setVariables ]
		);

		useEffect(
			function () {
				requestVariables( '' );
				return function () {
					requestSequence.current += 1;
					if ( timer.current ) {
						window.clearTimeout( timer.current );
					}
				};
			},
			[ key, requestVariables ]
		);

		const options = variables.map( function ( item ) {
			return {
				label: optionLabel( item ),
				value: item.key,
			};
		} );
		const selected = variables.find( function ( item ) {
			return item.key === key;
		} );
		const settings = window.glovarioBlockSettings || {};
		const dateFormatOptions = Array.isArray( settings.dateFormats )
			? settings.dateFormats.map( function ( format ) {
					return {
						label:
							format.label +
							( format.example ? ' — ' + format.example : '' ),
						value: format.value,
					};
				} )
			: [];
		const isCurrentDate = key === 'glovario_builtin_current_date';
		const isImage = !! selected && selected.type === 'image';
		const blockProps = blockEditor.useBlockProps();

		const picker = el( components.ComboboxControl, {
			label: __( 'Search Site Variables', 'glovario' ),
			help: __(
				'Search by label or key. Category and built-in context are shown in each result.',
				'glovario'
			),
			value: key,
			options,
			disabled: loading && ! variables.length,
			onChange( nextKey ) {
				props.setAttributes( { key: nextKey || '' } );
			},
			onFilterValueChange( value ) {
				if ( timer.current ) {
					window.clearTimeout( timer.current );
				}
				timer.current = window.setTimeout( function () {
					requestVariables( value.trim() );
				}, 250 );
			},
		} );
		const status = [
			loading ? el( components.Spinner, { key: 'loading' } ) : null,
			hasError
				? el(
						components.Notice,
						{ key: 'error', status: 'error', isDismissible: false },
						__(
							'Site Variables could not be loaded. Try reopening the editor.',
							'glovario'
						)
					)
				: null,
			! loading && ! hasError && ! variables.length
				? el(
						components.Notice,
						{ key: 'empty', status: 'info', isDismissible: false },
						__( 'No Site Variables match this search.', 'glovario' )
					)
				: null,
		];
		const links = settings.canManage
			? el(
					'p',
					{ className: 'glovario-block-management-links' },
					el(
						components.ExternalLink,
						{ href: settings.manageUrl },
						__( 'Manage Site Variables', 'glovario' )
					),
					' ',
					el(
						components.ExternalLink,
						{ href: settings.createUrl },
						__( 'Create a Site Variable', 'glovario' )
					)
				)
			: null;

		// No variable yet: a placeholder with the search, like core blocks.
		if ( ! key ) {
			return el(
				'div',
				blockProps,
				el(
					components.Placeholder,
					{
						icon: 'database',
						label: __( 'Site Variable', 'glovario' ),
						className: 'glovario-block-placeholder',
					},
					picker,
					status,
					links
				)
			);
		}

		// A variable is chosen: the page shows its value, the sidebar its settings.
		const inspector = el(
			blockEditor.InspectorControls,
			null,
			el(
				components.PanelBody,
				{ title: __( 'Site Variable', 'glovario' ) },
				picker,
				isCurrentDate
					? el( components.SelectControl, {
							label: __( 'Date format', 'glovario' ),
							help: __(
								'The locale controls names and ordering; this setting controls the amount of detail.',
								'glovario'
							),
							onChange( nextFormat ) {
								props.setAttributes( {
									dateFormat: nextFormat || 'long',
								} );
							},
							options: dateFormatOptions,
							value: dateFormat,
						} )
					: null,
				isImage
					? el( components.SelectControl, {
							label: __( 'Image size', 'glovario' ),
							onChange( nextSize ) {
								props.setAttributes( {
									imageSize: nextSize || 'full',
								} );
							},
							options: [
								{
									value: 'thumbnail',
									label: __( 'Thumbnail', 'glovario' ),
								},
								{
									value: 'medium',
									label: __( 'Medium', 'glovario' ),
								},
								{
									value: 'large',
									label: __( 'Large', 'glovario' ),
								},
								{
									value: 'full',
									label: __( 'Full size', 'glovario' ),
								},
							],
							value: imageSize,
						} )
					: null,
				status,
				links
			)
		);
		let content;
		if ( selected ) {
			content = el( ServerSideRender, {
				block: 'glovario/site-variable',
				attributes: { key, dateFormat, imageSize },
			} );
		} else if ( loading ) {
			content = el( components.Spinner );
		} else {
			content = el(
				components.Notice,
				{ status: 'warning', isDismissible: false },
				__(
					'The selected Site Variable no longer exists. Choose another variable or remove this block.',
					'glovario'
				)
			);
		}
		return el( 'div', blockProps, inspector, content );
	}

	blocks.registerBlockType( 'glovario/site-variable', {
		edit: Edit,
		save() {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.element,
	window.wp.apiFetch,
	window.wp.serverSideRender,
	window.wp.i18n
);
