/**
 * "Make variable" dialog shared by the block editor, the Classic Editor, and
 * page builders. Opens in the top-level document so it works from editor iframes.
 */
( function () {
	'use strict';

	const settings = window.glovarioMakeVariableSettings || {};
	const i18n = settings.i18n || {};
	let dialog = null;

	function create( tag, attributes, children ) {
		const node = document.createElement( tag );
		Object.keys( attributes || {} ).forEach( function ( name ) {
			if ( 'text' === name ) {
				node.textContent = attributes[ name ];
			} else {
				node.setAttribute( name, attributes[ name ] );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( child );
			}
		} );
		return node;
	}

	function field( id, label, control, help ) {
		control.id = id;
		return create( 'p', { class: 'glovario-make-variable__field' }, [
			create( 'label', { for: id, text: label } ),
			control,
			help
				? create( 'span', {
						class: 'glovario-make-variable__help',
						text: help,
					} )
				: null,
		] );
	}

	// Called once after the dialog closes, so the caller can put the cursor back.
	let afterClose = null;

	function close() {
		if ( dialog && dialog.open ) {
			dialog.close();
		}
	}

	function render( children, title ) {
		if ( ! dialog ) {
			// wp-core-ui: WordPress button styles also apply in builders
			// whose page lacks that body class (Elementor, Beaver Builder).
			dialog = create( 'dialog', {
				class: 'glovario-make-variable wp-core-ui',
				'aria-labelledby': 'glovario-make-variable-title',
			} );
			document.body.appendChild( dialog );
			dialog.addEventListener( 'close', function () {
				const callback = afterClose;
				afterClose = null;
				if ( callback ) {
					// After the browser has returned focus to the opener.
					window.setTimeout( callback, 0 );
				}
			} );
		}
		dialog.replaceChildren(
			create( 'h2', {
				id: 'glovario-make-variable-title',
				text: title || i18n.title || 'Make a Site Variable',
			} ),
			...children.filter( Boolean )
		);
		if ( ! dialog.open ) {
			dialog.showModal();
		}
	}

	function closeButton( label ) {
		const button = create( 'button', {
			type: 'button',
			class: 'button',
			text: label,
		} );
		button.addEventListener( 'click', close );
		return button;
	}

	function showMessage( text ) {
		render( [
			create( 'p', { text } ),
			create( 'p', { class: 'glovario-make-variable__actions' }, [
				closeButton( i18n.cancel || 'Close' ),
			] ),
		] );
	}

	function format( template, values ) {
		let index = 0;
		return String( template || '' ).replace(
			/%(\d+\$)?s/g,
			function ( match, position ) {
				const value = position
					? values[ parseInt( position, 10 ) - 1 ]
					: values[ index++ ];
				return String( value );
			}
		);
	}

	// The JSON of a REST answer. A page that is not JSON (a PHP error, a login
	// page after the session expired, a proxy error) becomes a readable message.
	function readJson( response ) {
		return response.text().then( function ( text ) {
			let data;
			try {
				data = JSON.parse( text );
			} catch {
				throw new Error( i18n.unexpected || i18n.failed );
			}
			if ( ! response.ok ) {
				throw new Error( ( data && data.message ) || i18n.failed );
			}
			return data;
		} );
	}

	function call( url, body ) {
		return window
			.fetch( url, {
				method: body ? 'POST' : 'GET',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': settings.nonce,
				},
				body: body ? JSON.stringify( body ) : undefined,
			} )
			.then( readJson );
	}

	function reviewNote( found ) {
		if ( ! found.review ) {
			return null;
		}
		return create( 'p', {}, [
			document.createTextNode(
				format( i18n.needsReview, [ found.review ] ) + ' '
			),
			create( 'a', {
				href: found.conversion_url,
				target: '_blank',
				rel: 'noopener',
				text: i18n.reviewLink || '',
			} ),
		] );
	}

	// More content has the text than one list holds (discovery limit).
	function limitNote( found ) {
		if ( ! found.truncated ) {
			return null;
		}
		return create( 'p', { class: 'glovario-make-variable__limit' }, [
			document.createTextNode( ( i18n.limitReached || '' ) + ' ' ),
			create( 'a', {
				href: found.conversion_url,
				target: '_blank',
				rel: 'noopener',
				text: i18n.reviewLink || '',
			} ),
		] );
	}

	// "Replace everywhere now": list the other content with the same text, then
	// replace it only after the administrator confirms that list.
	function showOccurrences( status, result, postId ) {
		const area = create( 'div', { 'aria-live': 'polite' }, [
			create( 'p', { text: i18n.searching || '…' } ),
		] );
		const actions = create(
			'p',
			{ class: 'glovario-make-variable__actions' },
			[ closeButton( i18n.done || 'OK' ) ]
		);
		render( [ status, area, actions ] );
		const url = new window.URL(
			result.occurrences_url,
			window.location.href
		);
		url.searchParams.set( 'current_post', String( postId || 0 ) );
		call( url.toString() )
			.then( function ( found ) {
				if ( ! found.items.length ) {
					area.replaceChildren(
						create( 'p', { text: i18n.notElsewhere || '' } ),
						reviewNote( found ) || ''
					);
					return;
				}
				const replace = create( 'button', {
					type: 'button',
					class: 'button button-primary',
					text: i18n.replaceAll || '',
				} );
				// One group per content item: a checkbox for the item and one per match.
				const groups = found.items.map( function ( item ) {
					const page = create( 'input', { type: 'checkbox' } );
					page.checked = true;
					const boxes = item.matches.map( function ( match ) {
						const box = create( 'input', {
							type: 'checkbox',
							'data-match': String( match.index ),
						} );
						box.checked = true;
						return box;
					} );
					const matches = create(
						'ul',
						{ class: 'glovario-make-variable__matches' },
						item.matches.map( function ( match, position ) {
							return create( 'li', {}, [
								create( 'label', {}, [
									boxes[ position ],
									document.createTextNode(
										' ' + match.before
									),
									create( 'mark', { text: match.match } ),
									document.createTextNode( match.after ),
								] ),
							] );
						} )
					);
					const more =
						item.matches.length < item.occurrences
							? create( 'p', {
									class: 'glovario-make-variable__help',
									text: format( i18n.moreMatches, [
										item.matches.length,
									] ),
								} )
							: null;
					page.addEventListener( 'change', function () {
						boxes.forEach( function ( box ) {
							box.checked = page.checked;
						} );
						update();
					} );
					boxes.forEach( function ( box ) {
						box.addEventListener( 'change', update );
					} );
					return {
						item,
						page,
						boxes,
						node: create( 'li', {}, [
							create(
								'label',
								{ class: 'glovario-make-variable__page' },
								[
									page,
									document.createTextNode(
										' ' +
											item.title +
											' (' +
											item.occurrences +
											')'
									),
								]
							),
							matches,
							more,
						] ),
					};
				} );
				function chosen( group ) {
					return group.boxes.filter( function ( box ) {
						return box.checked;
					} );
				}
				function update() {
					let selected = 0;
					let total = 0;
					groups.forEach( function ( group ) {
						const count = chosen( group ).length;
						group.page.checked = count === group.boxes.length;
						group.page.indeterminate =
							count > 0 && count < group.boxes.length;
						selected += count;
						total += group.boxes.length;
					} );
					replace.disabled = 0 === selected;
					replace.textContent =
						selected === total
							? i18n.replaceAll || ''
							: format( i18n.replaceSelected, [ selected ] );
				}
				const list = create(
					'ul',
					{ class: 'glovario-make-variable__occurrences' },
					groups.map( function ( group ) {
						return group.node;
					} )
				);
				area.replaceChildren(
					create( 'p', {
						text: i18n.foundElsewhere || '',
					} ),
					list,
					limitNote( found ) || '',
					reviewNote( found ) || '',
					create( 'p', {
						class: 'glovario-make-variable__help',
						text: i18n.replaceConfirm || '',
					} )
				);
				actions.prepend( replace );
				replace.addEventListener( 'click', function () {
					replace.disabled = true;
					replace.textContent = i18n.replacing || '…';
					const selection = {};
					const ids = [];
					groups.forEach( function ( group ) {
						const picked = chosen( group );
						if ( picked.length ) {
							ids.push( group.item.id );
							selection[ group.item.id ] = {
								matches: picked.map( function ( box ) {
									return parseInt( box.dataset.match, 10 );
								} ),
								hash: group.item.hash,
							};
						}
					} );
					call( result.replace_url, {
						post_ids: ids,
						selection,
						current_post: postId || 0,
					} )
						.then( function ( report ) {
							replace.remove();
							area.replaceChildren(
								create( 'p', {
									role: 'status',
									text: format( i18n.replaced, [
										report.replacements,
										report.succeeded,
									] ),
								} ),
								limitNote( found ) || '',
								report.failed
									? create( 'p', {
											class: 'glovario-make-variable__error',
											text: format( i18n.replaceFailed, [
												report.failed,
											] ),
										} )
									: '',
								// Which pages were left unchanged, and why.
								report.failed
									? create(
											'ul',
											{
												class: 'glovario-make-variable__failures',
											},
											( report.items || [] )
												.filter( function ( item ) {
													return ! item.success;
												} )
												.map( function ( item ) {
													return create( 'li', {
														text:
															item.title +
															': ' +
															item.message,
													} );
												} )
										)
									: ''
							);
						} )
						.catch( function ( problem ) {
							update();
							area.appendChild(
								create( 'p', {
									class: 'glovario-make-variable__error',
									role: 'alert',
									text: problem.message,
								} )
							);
						} );
				} );
			} )
			.catch( function () {
				area.replaceChildren(
					create( 'p', {}, [
						create( 'a', {
							href: result.conversion_url,
							target: '_blank',
							rel: 'noopener',
							text:
								i18n.findOthers ||
								'Find this text elsewhere on the site',
						} ),
					] )
				);
			} );
	}

	function showCreated( result, postId ) {
		const status = create( 'p', {
			role: 'status',
			text: format( i18n.created, [ result.insert ] ),
		} );
		// Variables stored outside this site (network variables) cannot replace site content.
		if ( ! result.occurrences_url ) {
			render( [
				status,
				create( 'p', { class: 'glovario-make-variable__actions' }, [
					closeButton( i18n.done || 'OK' ),
				] ),
			] );
			return;
		}
		showOccurrences( status, result, postId );
	}

	/**
	 * A value field for one language, as used by the dialog and by extensions.
	 *
	 * @param {string} locale  Locale code.
	 * @param {string} [label] Language name; defaults to the configured label.
	 * @return {Element} Field.
	 */
	function languageField( locale, label ) {
		const input = create( 'textarea', {
			rows: '2',
			class: 'large-text',
			'data-locale': locale,
		} );
		const name =
			label ||
			( locale === settings.secondLocale
				? settings.secondLocaleLabel
				: '' ) ||
			locale;
		return field(
			'glovario-make-variable-' + locale,
			( i18n.translation || '%s' ).replace( '%s', name ),
			input
		);
	}

	const sections = [];

	/**
	 * Add a section to the "Make variable" form (for extensions).
	 *
	 * @param {Object}   section                     Section definition.
	 * @param {string}   section.id                  Unique identifier.
	 * @param {number}   [section.order]             Position; lower comes first (below 100: after the language fields; otherwise after the Free options).
	 * @param {Function} section.render              Called with ( container, context ) when the form opens.
	 * @param {Function} [section.collect]           Called with ( payload, context ) on submit; may add
	 *                                               request parameters or return an error message.
	 * @param {Function} [section.onCreated]         Called with ( result, context ) after creation.
	 * @param {boolean}  [section.supportsMigration] Disable options that do not apply to a site-local migration.
	 */
	function registerSection( section ) {
		if (
			! section ||
			! section.id ||
			'function' !== typeof section.render ||
			sections.some( function ( existing ) {
				return existing.id === section.id;
			} )
		) {
			return;
		}
		sections.push( section );
		sections.sort( function ( a, b ) {
			return ( a.order || 200 ) - ( b.order || 200 );
		} );
	}

	function storedInsertAs() {
		try {
			return window.localStorage.getItem(
				'glovarioMakeVariableInsertAs'
			);
		} catch {
			return null;
		}
	}

	function storeInsertAs( value ) {
		try {
			window.localStorage.setItem(
				'glovarioMakeVariableInsertAs',
				value
			);
		} catch {}
	}

	// Shortcode or token, remembered between dialogs; only offered where tokens resolve.
	function insertAsField() {
		const remembered = 'token' === storedInsertAs() ? 'token' : 'shortcode';
		return create(
			'fieldset',
			{ class: 'glovario-make-variable__insert-as' },
			[
				create( 'legend', { text: i18n.insertAs || '' } ),
				...[
					[ 'shortcode', i18n.asShortcode ],
					[ 'token', i18n.asToken ],
				].map( function ( choice ) {
					const radio = create( 'input', {
						type: 'radio',
						name: 'glovario-make-variable-insert-as',
						value: choice[ 0 ],
					} );
					radio.checked = choice[ 0 ] === remembered;
					return create( 'label', {}, [
						radio,
						document.createTextNode( ' ' + choice[ 1 ] ),
					] );
				} ),
				create( 'span', {
					class: 'glovario-make-variable__help',
					text: i18n.insertAsHelp || '',
				} ),
			]
		);
	}

	function chosenInsertAs( fieldset ) {
		if ( ! fieldset ) {
			return 'shortcode';
		}
		const chosen = fieldset.querySelector( 'input:checked' ).value;
		storeInsertAs( chosen );
		return chosen;
	}

	function open( options ) {
		if ( ! settings.canCreate ) {
			return;
		}
		options = options || {};
		afterClose = options.onClose || null;
		const migration = options.migration;
		const text = String( options.text || '' ).trim();
		if ( ! text && ! migration ) {
			showMessage( i18n.noSelection || '' );
			return;
		}

		const label = create( 'input', {
			type: 'text',
			class: 'regular-text',
			required: 'required',
			value: options.label || text.replace( /\s+/g, ' ' ).slice( 0, 60 ),
		} );
		const key = create( 'input', {
			type: 'text',
			class: 'regular-text code',
			pattern: '[a-z0-9_\\-]+',
			autocomplete: 'off',
		} );
		if ( migration ) {
			key.value = options.key;
			key.readOnly = true;
		}
		const type = create( 'select' );
		( settings.types || [] ).forEach( function ( option ) {
			type.appendChild(
				create( 'option', { value: option.value, text: option.label } )
			);
		} );
		type.value = /\n/.test( text ) ? 'multiline' : 'text';
		const value = create( 'textarea', { rows: '3', class: 'large-text' } );
		value.value = text;
		value.required = !! migration;
		// The value in the second language, when the site has one.
		const secondField = settings.secondLocale
			? languageField( settings.secondLocale )
			: null;

		let category = null;
		if ( ( settings.categories || [] ).length ) {
			category = create( 'select' );
			category.appendChild(
				create( 'option', { value: '0', text: i18n.noCategory || '—' } )
			);
			settings.categories.forEach( function ( option ) {
				category.appendChild(
					create( 'option', {
						value: String( option.id ),
						text: option.name,
					} )
				);
			} );
		}

		const scheduleValue = create( 'textarea', {
			rows: '2',
			class: 'large-text',
		} );
		const activeFrom = create( 'input', { type: 'datetime-local' } );
		const activeUntil = create( 'input', { type: 'datetime-local' } );
		const schedule = create(
			'details',
			{ class: 'glovario-make-variable__schedule' },
			[
				create( 'summary', { text: i18n.schedule || '' } ),
				field(
					'glovario-make-variable-schedule-value',
					i18n.scheduleValue || '',
					scheduleValue
				),
				create( 'div', { class: 'glovario-make-variable__dates' }, [
					field(
						'glovario-make-variable-active-from',
						i18n.activeFrom || '',
						activeFrom
					),
					field(
						'glovario-make-variable-active-until',
						i18n.activeUntil || '',
						activeUntil
					),
				] ),
				create( 'p', {
					class: 'glovario-make-variable__help',
					text: i18n.scheduleHelp || '',
				} ),
			]
		);

		const insertAs = options.tokens ? insertAsField() : null;

		const context = { text, options, settings };
		const activeSections = migration
			? sections.filter(
					( section ) => section.supportsMigration !== false
				)
			: sections;
		const sectionNodes = activeSections.map( function ( section ) {
			const container = create( 'div', {
				class: 'glovario-make-variable__section',
				'data-section': section.id,
			} );
			section.render( container, context );
			return container;
		} );
		// Sections ordered below 100 follow the language fields; the others follow the Free options.
		const early = sectionNodes.filter( function ( node, index ) {
			return ( activeSections[ index ].order || 200 ) < 100;
		} );
		const late = sectionNodes.filter( function ( node ) {
			return ! early.includes( node );
		} );

		const error = create( 'p', {
			class: 'glovario-make-variable__error',
			role: 'alert',
		} );
		error.hidden = true;
		const createLabel = migration ? i18n.migrationCreate : i18n.create;
		const submit = create( 'button', {
			type: 'submit',
			class: 'button button-primary',
			text: createLabel || 'Create',
		} );
		const form = create( 'form', { method: 'dialog' }, [
			create( 'p', {
				text: ( migration ? i18n.migrationIntro : i18n.intro ) || '',
			} ),
			field(
				'glovario-make-variable-label',
				i18n.label || 'Label',
				label
			),
			field(
				'glovario-make-variable-key',
				( migration ? i18n.migrationKey : i18n.key ) || 'Key',
				key,
				migration ? null : i18n.keyHelp
			),
			field( 'glovario-make-variable-type', i18n.type || 'Type', type ),
			category
				? field(
						'glovario-make-variable-category',
						i18n.category || 'Category',
						category
					)
				: null,
			field(
				'glovario-make-variable-value',
				i18n.value || 'Value',
				value
			),
			secondField,
			...early,
			schedule,
			insertAs,
			...late,
			error,
			create( 'p', { class: 'glovario-make-variable__actions' }, [
				submit,
				closeButton( i18n.cancel || 'Cancel' ),
			] ),
		] );

		function fail( message ) {
			error.textContent = message || i18n.failed;
			error.hidden = false;
			submit.disabled = false;
			submit.textContent = createLabel || 'Create';
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			const payload = {
				label: label.value,
				key: key.value,
				type: type.value,
				value: value.value,
				translation: secondField
					? secondField.querySelector( 'textarea' ).value
					: '',
				category_id: category ? parseInt( category.value, 10 ) : 0,
				schedule: {
					value: scheduleValue.value,
					from: activeFrom.value,
					until: activeUntil.value,
				},
			};
			if ( migration ) {
				payload.migration = migration;
			}
			error.hidden = true;
			for ( const section of activeSections ) {
				const problem = section.collect
					? section.collect( payload, context )
					: null;
				if ( problem ) {
					fail( String( problem ) );
					return;
				}
			}
			const chosen = chosenInsertAs( insertAs );
			submit.disabled = true;
			submit.textContent = i18n.creating || '…';
			call( settings.restUrl, payload )
				.then( function ( result ) {
					if ( migration ) {
						afterClose = () => options.onCreated?.( result );
						render(
							[
								create( 'p', { text: i18n.migrationSaved } ),
								closeButton( i18n.done ),
							],
							createLabel
						);
						return;
					}
					result.insert =
						'token' === chosen ? result.token : result.shortcode;
					if ( options.onCreated ) {
						options.onCreated( result );
					}
					sections.forEach( function ( section ) {
						if ( section.onCreated ) {
							section.onCreated( result, context );
						}
					} );
					showCreated( result, options.postId );
				} )
				.catch( function ( problem ) {
					fail( problem.message );
				} );
		} );

		render( [ form ], migration ? createLabel : undefined );
		label.focus();
		label.select();
	}

	function pick( options ) {
		if ( ! settings.canInsert ) {
			return;
		}
		afterClose = ( options && options.onClose ) || null;
		const search = create( 'input', {
			type: 'search',
			class: 'regular-text',
			autocomplete: 'off',
			placeholder: i18n.search || '',
		} );
		const results = create( 'ul', {
			class: 'glovario-make-variable__results',
			'aria-live': 'polite',
		} );
		const insertAs = options && options.tokens ? insertAsField() : null;
		let timer = 0;
		let request = 0;

		function choose( item ) {
			const reference =
				'token' === chosenInsertAs( insertAs )
					? '{{glvr:' + item.key + '}}'
					: '[glvr key="' + item.key + '"]';
			if ( options && options.onPick ) {
				options.onPick( reference, item );
			}
			close();
		}

		function load() {
			const current = ++request;
			const url = new window.URL(
				settings.listUrl,
				window.location.href
			);
			url.searchParams.set( 'search', search.value.trim() );
			url.searchParams.set( 'per_page', '30' );
			results.replaceChildren(
				create( 'li', { text: i18n.loading || '…' } )
			);
			window
				.fetch( url.toString(), {
					credentials: 'same-origin',
					// A JSON request, so _locale=user gives the user's language.
					headers: {
						Accept: 'application/json',
						'X-WP-Nonce': settings.nonce,
					},
				} )
				.then( readJson )
				.then( function ( items ) {
					if ( current !== request ) {
						return;
					}
					if ( ! items.length ) {
						results.replaceChildren(
							create( 'li', { text: i18n.noResults || '' } )
						);
						return;
					}
					results.replaceChildren(
						...items.map( function ( item ) {
							const button = create(
								'button',
								{
									type: 'button',
									class: 'glovario-make-variable__result',
								},
								[
									create( 'strong', { text: item.label } ),
									create( 'code', { text: item.key } ),
									create( 'span', {
										text: item.category || '',
									} ),
									create( 'span', {
										class: 'glovario-make-variable__value',
										text: item.value || '',
									} ),
								]
							);
							button.addEventListener( 'click', function () {
								choose( item );
							} );
							return create( 'li', {}, [ button ] );
						} )
					);
				} )
				.catch( function ( problem ) {
					if ( current === request ) {
						results.replaceChildren(
							create( 'li', {
								class: 'glovario-make-variable__error',
								role: 'alert',
								text: problem.message,
							} )
						);
					}
				} );
		}

		search.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( load, 250 );
		} );
		search.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				const first = results.querySelector( 'button' );
				if ( first ) {
					first.click();
				}
			}
		} );
		// Arrow keys move between the search and the results (Safari's Tab
		// skips buttons unless the user changed a system setting).
		function arrows( event ) {
			if ( 'ArrowDown' !== event.key && 'ArrowUp' !== event.key ) {
				return;
			}
			const items = [ search ].concat(
				Array.from( results.querySelectorAll( 'button' ) )
			);
			const next =
				items[
					items.indexOf( event.target ) +
						( 'ArrowDown' === event.key ? 1 : -1 )
				];
			if ( next ) {
				event.preventDefault();
				next.focus();
			}
		}
		search.addEventListener( 'keydown', arrows );
		results.addEventListener( 'keydown', arrows );
		render(
			[
				field(
					'glovario-insert-variable-search',
					i18n.search || 'Search',
					search
				),
				results,
				insertAs,
				create( 'p', { class: 'glovario-make-variable__actions' }, [
					closeButton( i18n.cancel || 'Cancel' ),
				] ),
			],
			i18n.insertTitle
		);
		search.focus();
		load();
	}

	window.glovarioMakeVariable = {
		readJson,
		open,
		pick,
		registerSection,
		languageField,
		settings,
	};
} )();
