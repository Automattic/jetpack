( function () {
	const box = document.getElementById( 'jp-bulk-email' );
	const bulkTitles = document.getElementById( 'bulk-titles' );
	const status = document.querySelector( '#bulk-edit select[name="_status"]' );
	const col = status?.closest( '.inline-edit-col' );
	if ( ! box || ! bulkTitles || ! status || ! col ) {
		return;
	}

	col.appendChild( box );
	const multiple = box.querySelector( '[data-jp-bulk-mode="multiple"]' );
	const single = box.querySelector( '[data-jp-bulk-mode="single"]' );
	const subsLine = box.querySelector( '[data-jp-bulk-subs]' );
	let active = null;
	let fetched = false;

	function update() {
		let count = 0;
		for ( const btn of bulkTitles.querySelectorAll( 'button.ntdelbutton[id^="_"]' ) ) {
			const row = document.getElementById( 'inline_' + btn.id.slice( 1 ) );
			if ( row?.querySelector( '._status' )?.textContent.trim() !== 'publish' ) {
				count += 1;
			}
		}
		for ( const span of box.querySelectorAll( '.jp-bulk-email-count' ) ) {
			span.textContent = count.toLocaleString();
		}

		const block = count >= 2 ? multiple : single;
		const next = status.value === 'publish' && count > 0 ? block : null;
		box.hidden = ! next;
		multiple.hidden = next !== multiple;
		single.hidden = next !== single;

		if ( next !== active ) {
			active = next;
			box.querySelectorAll( 'input' ).forEach( input => {
				input.checked = false;
				input.disabled = ! active || ! active.contains( input );
			} );
			if ( active ) {
				window.wp?.a11y?.speak?.( active.querySelector( 'p' ).textContent.trim(), 'polite' );
			}
		}

		if ( active && ! fetched && typeof window.wp?.apiFetch === 'function' ) {
			fetched = true;
			window.wp
				.apiFetch( { path: '/wpcom/v2/subscribers/counts' } )
				.then( res => {
					const n = Number( res?.counts?.email_subscribers ?? 0 );
					if ( Number.isFinite( n ) && n > 0 && subsLine ) {
						subsLine.querySelector( 'span' ).textContent = n.toLocaleString();
						subsLine.hidden = false;
					}
				} )
				.catch( () => {} );
		}
	}

	status.addEventListener( 'change', update );
	new MutationObserver( records => {
		if ( records.some( record => record.target === bulkTitles ) ) {
			active = null;
		}
		update();
	} ).observe( bulkTitles, { childList: true, subtree: true } );
	update();
} )();
