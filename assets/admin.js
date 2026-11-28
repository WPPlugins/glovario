( function () {
	'use strict';

	const adminSettings = window.glovarioAdminSettings || {};
	const localePickerSettings = adminSettings.localePicker || {};
	const localeOptions = Array.isArray( adminSettings.locales )
		? adminSettings.locales
		: [];
	let languageNames;
	let regionNames;
	let scriptNames;

	function displayNames( type ) {
		if ( ! window.Intl || ! window.Intl.DisplayNames ) {
			return null;
		}
		try {
			return new window.Intl.DisplayNames(
				[ document.documentElement.lang.replace( '_', '-' ) || 'en' ],
				{ type }
			);
		} catch {
			return null;
		}
	}

	function titleCase( value ) {
		return value.charAt( 0 ).toUpperCase() + value.slice( 1 ).toLowerCase();
	}

	function normalizeLocaleCode( value ) {
		const parts = value.trim().replace( /-/g, '_' ).split( '_' );
		if ( ! parts[ 0 ] ) {
			return '';
		}
		parts[ 0 ] = parts[ 0 ].toLowerCase();
		for ( let index = 1; index < parts.length; index++ ) {
			if ( /^[a-z]{2}$/i.test( parts[ index ] ) ) {
				parts[ index ] = parts[ index ].toUpperCase();
			} else if ( /^[a-z]{4}$/i.test( parts[ index ] ) ) {
				parts[ index ] = titleCase( parts[ index ] );
			}
		}
		return parts.join( '_' );
	}

	function humanLocaleLabel( code, fallbackName ) {
		const parts = code.split( '_' );
		const language = parts.shift().toLowerCase();
		const labels = [];
		languageNames = languageNames || displayNames( 'language' );
		regionNames = regionNames || displayNames( 'region' );
		scriptNames = scriptNames || displayNames( 'script' );
		try {
			labels.push(
				( languageNames && languageNames.of( language ) ) ||
					fallbackName ||
					language
			);
		} catch {
			labels.push( fallbackName || language );
		}

		parts.forEach( function ( part ) {
			try {
				if ( /^[A-Za-z]{2}$/.test( part ) || /^\d{3}$/.test( part ) ) {
					labels.push(
						( regionNames &&
							regionNames.of( part.toUpperCase() ) ) ||
							part.toUpperCase()
					);
				} else if ( /^[A-Za-z]{4}$/.test( part ) ) {
					labels.push(
						( scriptNames &&
							scriptNames.of( titleCase( part ) ) ) ||
							titleCase( part )
					);
				} else {
					labels.push( titleCase( part.replace( /[-_]/g, ' ' ) ) );
				}
			} catch {
				labels.push( titleCase( part ) );
			}
		} );

		return labels.join( ' — ' ) + ' (' + code + ')';
	}

	function localeOption( code ) {
		return localeOptions.find( function ( option ) {
			return option.code === code;
		} );
	}

	function localeLabel( code ) {
		const option = localeOption( code );
		if ( ! option ) {
			return (
				( localePickerSettings.customLabel || 'Custom locale' ) +
				' (' +
				code +
				')'
			);
		}
		return humanLocaleLabel( code, option.name );
	}

	function localeFlag( code ) {
		const normalized = normalizeLocaleCode( code );
		const parts = normalized.split( '_' );
		let region = parts.slice( 1 ).find( function ( part ) {
			return /^[A-Z]{2}$/.test( part );
		} );
		if ( region && [ 'UN', 'XA', 'XB', 'ZZ' ].includes( region ) ) {
			return '';
		}
		if ( ! region && window.Intl && window.Intl.Locale ) {
			try {
				region = new window.Intl.Locale(
					normalized.replace( /_/g, '-' )
				).maximize().region;
			} catch {
				region = '';
			}
		}
		if ( ! region ) {
			region = {
				ceb: 'PH',
				fil: 'PH',
				tl: 'PH',
			}[ parts[ 0 ] ];
		}
		if ( ! region || ! /^[A-Z]{2}$/.test( region ) ) {
			return '';
		}
		return String.fromCodePoint(
			...region.split( '' ).map( function ( letter ) {
				return 127397 + letter.charCodeAt( 0 );
			} )
		);
	}

	function openRuleDialog( trigger ) {
		const dialog = document.getElementById(
			trigger.dataset.glovarioRuleDialog || ''
		);
		if ( ! dialog ) {
			return;
		}
		dialog.glovarioRuleTrigger = trigger;
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		const firstField =
			dialog.querySelector( 'input[name="rule_name"]' ) ||
			dialog.querySelector( 'textarea, select, button' );
		if ( firstField ) {
			window.setTimeout( function () {
				firstField.focus();
			}, 0 );
		}
	}

	function closeRuleDialog( dialog ) {
		if ( ! dialog ) {
			return;
		}
		if ( typeof dialog.close === 'function' && dialog.open ) {
			dialog.close();
		} else {
			dialog.removeAttribute( 'open' );
			if ( dialog.glovarioRuleTrigger ) {
				dialog.glovarioRuleTrigger.focus();
			}
		}
	}

	function initLocalePicker( picker ) {
		const search = picker.querySelector( '.glovario-locale-search' );
		const toggle = picker.querySelector( '.glovario-locale-toggle' );
		const options = picker.querySelector( '.glovario-locale-options' );
		const pills = picker.querySelector( '.glovario-locale-pills' );
		const value = picker.querySelector( 'input[type="hidden"]' );
		const error = picker.querySelector( '.glovario-locale-error' );
		const multiple = picker.dataset.multiple === '1';
		const maximum = Number.parseInt( picker.dataset.max || '0', 10 );
		let selected = value.value
			.split( ',' )
			.map( normalizeLocaleCode )
			.filter( Boolean );

		function sourceLocale() {
			if ( ! picker.dataset.group || picker.dataset.role !== 'target' ) {
				return '';
			}
			const source = document.querySelector(
				'[data-glovario-locale-picker][data-group="' +
					picker.dataset.group +
					'"][data-role="source"] input[type="hidden"]'
			);
			return source ? source.value : '';
		}

		function showError( message ) {
			error.textContent = message;
			error.hidden = ! message;
			picker.classList.toggle( 'has-error', Boolean( message ) );
		}

		function notifyChange() {
			value.value = selected.join( ', ' );
			value.dispatchEvent(
				new window.Event( 'input', { bubbles: true } )
			);
			value.dispatchEvent(
				new window.Event( 'change', { bubbles: true } )
			);
		}

		function renderPills() {
			pills.replaceChildren();
			selected.forEach( function ( code ) {
				const pill = document.createElement( 'span' );
				const label = document.createElement( 'span' );
				const remove = document.createElement( 'button' );
				pill.className = 'glovario-locale-pill';
				label.textContent = localeLabel( code );
				remove.type = 'button';
				remove.className = 'glovario-locale-remove';
				remove.textContent = '×';
				remove.setAttribute(
					'aria-label',
					( localePickerSettings.remove || 'Remove' ) +
						' ' +
						label.textContent
				);
				remove.addEventListener( 'click', function () {
					selected = selected.filter( function ( item ) {
						return item !== code;
					} );
					renderPills();
					notifyChange();
					renderOptions( search.value );
				} );
				pill.append( label, remove );
				pills.append( pill );
			} );
		}

		function optionButton( option, custom ) {
			const button = document.createElement( 'button' );
			const primary = document.createElement( 'span' );
			const secondary = document.createElement( 'small' );
			button.type = 'button';
			button.className = 'glovario-locale-option';
			button.setAttribute( 'role', 'option' );
			button.dataset.locale = option.code;
			button.setAttribute(
				'aria-selected',
				selected.includes( option.code ) ? 'true' : 'false'
			);
			primary.textContent = custom
				? ( localePickerSettings.custom || 'Use custom locale code' ) +
					' — ' +
					option.code
				: localeLabel( option.code );
			if ( custom ) {
				secondary.textContent =
					localePickerSettings.customWarning || '';
			} else {
				secondary.textContent =
					option.native && option.native !== option.name
						? option.native
						: option.code;
			}
			button.append( primary, secondary );
			button.addEventListener( 'click', function () {
				selectLocale( option.code );
			} );
			return button;
		}

		function groupHeading( text ) {
			const heading = document.createElement( 'div' );
			heading.className = 'glovario-locale-option-group';
			heading.textContent = text;
			return heading;
		}

		function renderOptions( query ) {
			const normalizedQuery = query.trim().toLocaleLowerCase();
			const source = sourceLocale();
			const matches = localeOptions.filter( function ( option ) {
				if (
					option.code === source ||
					( multiple && selected.includes( option.code ) )
				) {
					return false;
				}
				const haystack = [
					option.code,
					option.name,
					option.native,
					localeLabel( option.code ),
				]
					.join( ' ' )
					.toLocaleLowerCase();
				return (
					! normalizedQuery || haystack.includes( normalizedQuery )
				);
			} );
			const relevant = matches.filter( function ( option ) {
				return option.preferred;
			} );
			const all = matches.filter( function ( option ) {
				return ! option.preferred;
			} );
			options.replaceChildren();
			if ( relevant.length ) {
				options.append(
					groupHeading(
						localePickerSettings.recommended ||
							'Relevant to this site'
					)
				);
				relevant.forEach( function ( option ) {
					options.append( optionButton( option, false ) );
				} );
			}
			if ( all.length ) {
				options.append(
					groupHeading(
						localePickerSettings.all || 'All WordPress locales'
					)
				);
				all.forEach( function ( option ) {
					options.append( optionButton( option, false ) );
				} );
			}

			const customCode = normalizeLocaleCode( query );
			const validCustom =
				/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]{2,12}){0,3}$/.test( customCode );
			if (
				normalizedQuery &&
				validCustom &&
				! localeOption( customCode ) &&
				customCode !== source &&
				! selected.includes( customCode )
			) {
				options.append(
					optionButton(
						{ code: customCode, name: customCode, native: '' },
						true
					)
				);
			}
			if ( ! options.children.length ) {
				const empty = document.createElement( 'p' );
				empty.className = 'glovario-locale-empty';
				empty.textContent =
					localePickerSettings.noResults || 'No matching locales.';
				options.append( empty );
			}
		}

		function openOptions() {
			renderOptions( search.value );
			options.hidden = false;
			search.setAttribute( 'aria-expanded', 'true' );
			toggle.setAttribute( 'aria-expanded', 'true' );
		}

		function closeOptions() {
			options.hidden = true;
			search.setAttribute( 'aria-expanded', 'false' );
			toggle.setAttribute( 'aria-expanded', 'false' );
		}

		function selectLocale( code ) {
			if (
				maximum &&
				selected.length >= maximum &&
				! selected.includes( code )
			) {
				showError(
					(
						localePickerSettings.maximum ||
						'You can select up to %d locales.'
					).replace( '%d', maximum )
				);
				return;
			}
			selected = multiple
				? Array.from( new Set( selected.concat( code ) ) )
				: [ code ];
			showError( '' );
			renderPills();
			notifyChange();
			search.value = '';
			if ( multiple ) {
				openOptions();
				search.focus();
			} else {
				closeOptions();
			}

			if ( picker.dataset.role === 'source' && picker.dataset.group ) {
				const target = document.querySelector(
					'[data-glovario-locale-picker][data-group="' +
						picker.dataset.group +
						'"][data-role="target"]'
				);
				if ( target && target.glovarioLocalePicker ) {
					target.glovarioLocalePicker.remove( code );
				}
			}
		}

		search.addEventListener( 'focus', openOptions );
		search.addEventListener( 'input', openOptions );
		search.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				event.preventDefault();
				closeOptions();
			} else if ( event.key === 'Enter' ) {
				const first = options.querySelector(
					'.glovario-locale-option'
				);
				if ( first ) {
					event.preventDefault();
					first.click();
				}
			} else if ( event.key === 'ArrowDown' ) {
				const first = options.querySelector(
					'.glovario-locale-option'
				);
				if ( first ) {
					event.preventDefault();
					first.focus();
				}
			}
		} );
		toggle.addEventListener( 'click', function () {
			if ( options.hidden ) {
				openOptions();
				search.focus();
			} else {
				closeOptions();
			}
		} );
		picker.addEventListener( 'focusout', function ( event ) {
			if ( ! picker.contains( event.relatedTarget ) ) {
				closeOptions();
			}
		} );

		picker.glovarioLocalePicker = {
			remove( code ) {
				if ( ! selected.includes( code ) ) {
					return;
				}
				selected = selected.filter( function ( item ) {
					return item !== code;
				} );
				renderPills();
				notifyChange();
			},
		};
		renderPills();
		notifyChange();
	}

	document
		.querySelectorAll( '[data-glovario-locale-picker]' )
		.forEach( initLocalePicker );
	document
		.querySelectorAll( '[data-glovario-locale-label]' )
		.forEach( function ( label ) {
			label.textContent = localeLabel(
				label.dataset.glovarioLocaleLabel
			);
		} );
	document
		.querySelectorAll( '[data-glovario-locale-flag]' )
		.forEach( function ( flag ) {
			const symbol = localeFlag( flag.dataset.glovarioLocaleFlag );
			flag.textContent = symbol;
			flag.hidden = ! symbol;
		} );

	function updateConversionSelection( form ) {
		const selected = form.querySelectorAll(
			'.glovario-conversion-item:checked:not(:disabled)'
		);
		let occurrences = 0;
		selected.forEach( function ( checkbox ) {
			occurrences +=
				Number.parseInt( checkbox.dataset.occurrences, 10 ) || 0;
		} );
		form.querySelector( '.glovario-selected-items' ).textContent =
			selected.length;
		form.querySelector( '.glovario-selected-occurrences' ).textContent =
			occurrences;
	}

	document
		.querySelectorAll( '.glovario-conversion-form' )
		.forEach( function ( form ) {
			updateConversionSelection( form );
		} );
	document
		.querySelectorAll( '.glovario-rule-modal' )
		.forEach( function ( dialog ) {
			dialog.addEventListener( 'close', function () {
				if (
					dialog.glovarioRuleTrigger &&
					! dialog.glovarioSteppedAside
				) {
					dialog.glovarioRuleTrigger.focus();
				}
			} );
			dialog.addEventListener( 'click', function ( event ) {
				if ( event.target === dialog ) {
					closeRuleDialog( dialog );
				}
			} );
		} );
	document.addEventListener(
		'keydown',
		function ( event ) {
			if ( event.key !== 'Escape' ) {
				return;
			}
			const dialog = event.target.closest( '.glovario-rule-modal[open]' );
			if (
				! dialog ||
				dialog.querySelector( '.glovario-locale-options:not([hidden])' )
			) {
				return;
			}
			event.preventDefault();
			closeRuleDialog( dialog );
		},
		true
	);

	document.addEventListener( 'submit', function ( event ) {
		let invalid = null;
		event.target
			.querySelectorAll(
				'[data-glovario-locale-picker][data-required="1"]'
			)
			.forEach( function ( picker ) {
				const value = picker.querySelector( 'input[type="hidden"]' );
				const error = picker.querySelector( '.glovario-locale-error' );
				if ( ! value.value && ! invalid ) {
					invalid = picker;
				}
				error.textContent = value.value
					? ''
					: localePickerSettings.required ||
						'Select at least one locale.';
				error.hidden = Boolean( value.value );
				picker.classList.toggle( 'has-error', ! value.value );
			} );
		if ( invalid ) {
			event.preventDefault();
			invalid.querySelector( '.glovario-locale-search' ).focus();
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		const selectAll = event.target.closest( '.glovario-select-all' );
		const selectNone = event.target.closest( '.glovario-select-none' );
		if ( selectAll || selectNone ) {
			const form = event.target.closest( '.glovario-conversion-form' );
			form.querySelectorAll(
				'.glovario-conversion-item:not(:disabled)'
			).forEach( function ( checkbox ) {
				checkbox.checked = Boolean( selectAll );
			} );
			updateConversionSelection( form );
		}
		const ruleModalOpen = event.target.closest(
			'.glovario-rule-modal-open'
		);
		if ( ruleModalOpen ) {
			openRuleDialog( ruleModalOpen );
		}
		const ruleModalClose = event.target.closest(
			'.glovario-rule-modal-close'
		);
		if ( ruleModalClose ) {
			closeRuleDialog( ruleModalClose.closest( '.glovario-rule-modal' ) );
		}
		const copyButton = event.target.closest( '.glovario-copy' );
		if ( copyButton ) {
			const originalLabel = copyButton.textContent;
			const text = copyButton.getAttribute( 'data-copy' );
			const copied = function () {
				copyButton.textContent = window.glovarioAdminSettings.copied;
				window.setTimeout( function () {
					copyButton.textContent = originalLabel;
				}, 2000 );
			};
			// Plain-HTTP admin screens (local, intranet, staging) have no
			// Clipboard API: copy through a selected, hidden text area instead.
			const fallback = function () {
				const area = document.createElement( 'textarea' );
				area.value = text;
				area.setAttribute( 'readonly', '' );
				area.style.position = 'fixed';
				area.style.opacity = '0';
				document.body.appendChild( area );
				area.select();
				let done = false;
				try {
					done = document.execCommand( 'copy' );
				} catch {
					done = false;
				}
				area.remove();
				copyButton.focus();
				if ( done ) {
					copied();
				}
			};
			if ( window.isSecureContext && window.navigator.clipboard ) {
				window.navigator.clipboard
					.writeText( text )
					.then( copied, fallback );
			} else {
				fallback();
			}
		}
		const deleteButton = event.target.closest( '.glovario-confirm-delete' );
		if (
			deleteButton &&
			// eslint-disable-next-line no-alert
			! window.confirm(
				deleteButton.dataset.confirm ||
					window.glovarioAdminSettings.confirmDelete
			)
		) {
			event.preventDefault();
		}
		const restoreButton = event.target.closest(
			'.glovario-confirm-restore'
		);
		if (
			restoreButton &&
			// eslint-disable-next-line no-alert
			! window.confirm( window.glovarioAdminSettings.confirmRestore )
		) {
			event.preventDefault();
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '.glovario-inline-category-select' ) ) {
			const form = event.target.closest(
				'.glovario-inline-category-form'
			);
			event.target.setAttribute( 'aria-busy', 'true' );
			if ( typeof form.requestSubmit === 'function' ) {
				form.requestSubmit();
			} else {
				form.submit();
			}
		}
		if ( event.target.matches( '.glovario-conversion-item' ) ) {
			updateConversionSelection(
				event.target.closest( '.glovario-conversion-form' )
			);
		}
	} );

	// Image variables: pick an image from the Media Library.
	document.addEventListener( 'click', function ( event ) {
		const choose = event.target.closest( '.glovario-image-choose' );
		const remove = event.target.closest( '.glovario-image-remove' );
		const field =
			( choose || remove ) &&
			( choose || remove ).closest( '[data-glovario-image-field]' );
		if ( ! field ) {
			return;
		}
		const input = field.querySelector( 'input[type="hidden"]' );
		const preview = field.querySelector( '.glovario-image-field__preview' );
		const removeButton = field.querySelector( '.glovario-image-remove' );
		const chooseButton = field.querySelector( '.glovario-image-choose' );
		const alt = field.querySelector( '.glovario-image-field__alt' );
		if ( remove ) {
			input.value = '';
			preview.replaceChildren();
			removeButton.hidden = true;
			chooseButton.textContent = adminSettings.chooseImage;
			if ( alt ) {
				alt.hidden = true;
			}
			return;
		}
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: adminSettings.chooseImage,
			button: { text: adminSettings.useImage },
			library: { type: 'image' },
			multiple: false,
		} );
		// Start on the library; WordPress otherwise opens new users on Upload files.
		frame.on( 'open', function () {
			frame.content.mode( 'browse' );
		} );
		// A modal dialog (the rule editor) makes the rest of the page inert, so the
		// Media Library would open underneath it. Step the dialog aside while the
		// library is open and bring it back, with its fields intact, afterwards.
		const host = field.closest( 'dialog' );
		if ( host && host.open && host.matches( ':modal' ) ) {
			host.glovarioSteppedAside = true;
			host.close();
			frame.on( 'close', function () {
				host.showModal();
				host.glovarioSteppedAside = false;
				choose.focus();
			} );
		}
		frame.on( 'select', function () {
			const attachment = frame
				.state()
				.get( 'selection' )
				.first()
				.toJSON();
			const sizes = attachment.sizes || {};
			const image = document.createElement( 'img' );
			image.src = ( sizes.thumbnail || sizes.medium || attachment ).url;
			image.alt = attachment.alt || '';
			input.value = String( attachment.id );
			preview.replaceChildren( image );
			removeButton.hidden = false;
			chooseButton.textContent = adminSettings.changeImage;
			if ( alt ) {
				alt.querySelector(
					'.glovario-image-field__alt-text'
				).textContent = attachment.alt
					? ( adminSettings.altText || '%s' ).replace(
							'%s',
							attachment.alt
						)
					: adminSettings.noAlt;
				const edit = alt.querySelector(
					'.glovario-image-field__alt-edit'
				);
				edit.href = attachment.editLink || '';
				edit.hidden = ! attachment.editLink;
				alt.hidden = false;
			}
		} );
		frame.open();
	} );

	// The variable form shows the text box or the image picker for the chosen type.
	function syncValueField() {
		const type = document.getElementById( 'glovario-type' );
		if ( ! type ) {
			return;
		}
		const wanted = 'image' === type.value ? 'image' : 'text';
		document
			.querySelectorAll( '[data-glovario-value-for]' )
			.forEach( function ( area ) {
				const active = area.dataset.glovarioValueFor === wanted;
				area.hidden = ! active;
				area.querySelectorAll( 'textarea, input' ).forEach(
					function ( control ) {
						control.disabled = ! active;
					}
				);
			} );
	}
	document.addEventListener( 'change', function ( event ) {
		if ( event.target.matches( '#glovario-type' ) ) {
			syncValueField();
		}
	} );
	syncValueField();

	// Turning title integration off while titles use variables asks first.
	document.addEventListener( 'submit', function ( event ) {
		const box = event.target.querySelector(
			'input[name="title_shortcodes"][data-glovario-confirm-off]'
		);
		if (
			box &&
			! box.checked &&
			// eslint-disable-next-line no-alert
			! window.confirm( box.dataset.glovarioConfirmOff )
		) {
			event.preventDefault();
		}
	} );

	// WordPress adds the dismiss button; remember the choice for this user.
	document.addEventListener( 'click', function ( event ) {
		const notice = event.target.closest(
			'.glovario-openlitespeed-notice .notice-dismiss'
		)
			? event.target.closest( '.glovario-openlitespeed-notice' )
			: null;
		if ( ! notice || ! window.ajaxurl ) {
			return;
		}
		const body = new window.FormData();
		body.append( 'action', 'glovario_dismiss_openlitespeed_notice' );
		body.append( '_ajax_nonce', notice.dataset.nonce );
		window.fetch( window.ajaxurl, {
			method: 'POST',
			body,
			credentials: 'same-origin',
		} );
	} );
} )();
