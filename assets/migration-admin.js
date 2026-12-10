( function () {
	'use strict';

	const page = document.querySelector( '.glovario-migration' );
	if ( ! page ) {
		return;
	}

	// Only the matching preview reloads, and only after the archived undo finishes.
	const recheckKey = ( id ) => 'glovarioMigrationRecheck:' + id;
	try {
		if ( page.dataset.refreshedMigration ) {
			window.localStorage.setItem(
				recheckKey( page.dataset.refreshedMigration ),
				String( Date.now() )
			);
		}
		if ( page.dataset.currentMigration ) {
			const key = recheckKey( page.dataset.currentMigration );
			const refreshIfNeeded = () => {
				if ( ! document.hidden && window.localStorage.getItem( key ) ) {
					window.localStorage.removeItem( key );
					window.location.reload();
				}
			};
			window.addEventListener( 'focus', refreshIfNeeded );
			document.addEventListener( 'visibilitychange', refreshIfNeeded );
			window.addEventListener( 'storage', ( event ) => {
				if ( event.key === key ) {
					refreshIfNeeded();
				}
			} );
		}
	} catch {
		// If storage is unavailable, the server still rejects an outdated preview.
	}

	page.querySelectorAll( '[data-glovario-previous-window]' ).forEach(
		( link ) => {
			link.addEventListener( 'click', ( event ) => {
				if (
					event.ctrlKey ||
					event.metaKey ||
					event.shiftKey ||
					event.altKey
				) {
					return;
				}
				const detail = window.open(
					'about:blank',
					'_blank',
					'popup,width=1120,height=820'
				);
				if ( detail ) {
					detail.opener = null;
					detail.location.replace( link.href );
					event.preventDefault();
				}
			} );
		}
	);

	if ( window.glovarioMakeVariable?.settings.canCreate ) {
		page.querySelectorAll( '[data-glovario-manual]' ).forEach(
			( trigger ) => {
				trigger.hidden = false;
				trigger.addEventListener( 'click', () => {
					const { id, step, identifier, signature, label, key } =
						trigger.dataset;
					window.glovarioMakeVariable.open( {
						migration: { id, step, identifier, signature },
						label,
						key,
						onCreated: () => window.location.reload(),
					} );
				} );
			}
		);
	}

	page.querySelectorAll( '[data-glovario-migration-help]' ).forEach(
		( help ) => {
			const summary = help.querySelector( 'summary' );
			let pinned = false;
			help.addEventListener( 'pointerenter', ( event ) => {
				if ( event.pointerType === 'mouse' ) {
					help.open = true;
				}
			} );
			help.addEventListener( 'pointerleave', ( event ) => {
				if ( event.pointerType === 'mouse' && ! pinned ) {
					help.open = false;
				}
			} );
			summary.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				pinned = ! pinned;
				help.open = pinned;
			} );
			document.addEventListener( 'pointerdown', ( event ) => {
				if ( ! help.contains( event.target ) ) {
					pinned = false;
					help.open = false;
				}
			} );
			document.addEventListener( 'keydown', ( event ) => {
				if ( event.key === 'Escape' && help.open ) {
					pinned = false;
					help.open = false;
				}
			} );
		}
	);

	page.querySelectorAll( '[data-glovario-migration-confirm]' ).forEach(
		( disclosure ) => {
			const modal = document.createElement( 'dialog' );
			const body = disclosure.querySelector(
				'[data-glovario-migration-confirm-body]'
			);
			const summary = disclosure.querySelector( 'summary' );
			if (
				! body ||
				! summary ||
				typeof modal.showModal !== 'function'
			) {
				return;
			}
			const cancel = body.querySelector(
				'[data-glovario-migration-close]'
			);
			const heading = body.querySelector( 'h3' );
			modal.id = heading.id + '-dialog';
			modal.className = 'glovario-rule-modal glovario-migration-modal';
			modal.setAttribute( 'aria-labelledby', heading.id );
			const trigger = document.createElement( 'button' );
			trigger.type = 'button';
			trigger.className = summary.className;
			trigger.textContent = summary.textContent;
			trigger.setAttribute( 'aria-haspopup', 'dialog' );
			trigger.setAttribute( 'aria-controls', modal.id );
			disclosure.replaceWith( trigger, modal );
			modal.append( body );
			cancel.hidden = false;
			trigger.addEventListener( 'click', () => {
				modal.showModal();
				cancel.focus();
			} );
			cancel.addEventListener( 'click', () => modal.close() );
			modal.addEventListener( 'close', () => trigger.focus() );
		}
	);

	const next = page.querySelector( '[data-glovario-migration-auto]' );
	if (
		next?.form &&
		! page.querySelector( '[data-glovario-migration-error]' )
	) {
		// Each request processes only one bounded batch; a reload can resume it.
		const scan = [ 'scan', 'refresh_preview' ].includes(
			next.form.querySelector( '[name="operation"]' )?.value
		);
		if ( scan ) {
			next.hidden = true;
			window.setTimeout( () => ( next.hidden = false ), 6000 );
		}
		const timer = window.setTimeout( () => next.click(), scan ? 100 : 600 );
		page.addEventListener( 'submit', () => window.clearTimeout( timer ), {
			once: true,
		} );
	}
} )();
