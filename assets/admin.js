/**
 * WooCommerce → “Feeds”: the “Copy” buttons next to the addresses (without the clipboard there are no buttons)
 * and a refresh of the page while the feeds are being built.
 */
( function () {
	if ( navigator.clipboard ) {
		document.querySelectorAll( '.uapf__copy' ).forEach( ( button ) => {
			const label = button.textContent;
			button.hidden = false;
			button.addEventListener( 'click', async () => {
				try {
					await navigator.clipboard.writeText( button.dataset.copy );
					button.textContent = button.dataset.copied;
					setTimeout( () => {
						button.textContent = label;
					}, 2000 );
				} catch ( e ) {
					button.previousElementSibling?.select();
				}
			} );
		} );
	}

	const cards = document.querySelector( '.uapf__cards[data-refresh]' );
	if ( cards ) {
		setInterval( () => {
			// Not while the person reads the steps, copies an address or looks at another tab.
			if ( ! document.hidden && ! cards.querySelector( 'details[open]' ) && ! cards.contains( document.activeElement ) ) {
				window.location.replace( cards.dataset.refresh );
			}
		}, 15000 );
	}
} )();
