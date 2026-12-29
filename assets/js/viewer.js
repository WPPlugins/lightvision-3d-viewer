/* 3D & AR Viewer: loading bar, AR fallback message, "open on your phone" on desktops. */
( function () {
	'use strict';

	function setup( fig ) {
		if ( fig.dataset.lv3dReady ) return;
		fig.dataset.lv3dReady = '1';
		const mv = fig.querySelector( 'model-viewer' );
		if ( ! mv ) return;

		const bar = fig.querySelector( '.lv3d__progress' );
		mv.addEventListener( 'progress', e => {
			const p = e.detail.totalProgress;
			if ( ! bar ) return;
			bar.firstElementChild.style.width = Math.round( p * 100 ) + '%';
			bar.classList.toggle( 'is-done', p >= 1 );
		} );

		const failed = fig.querySelector( '.lv3d__ar-failed' );
		mv.addEventListener( 'ar-status', e => {
			if ( failed ) failed.hidden = e.detail.status !== 'failed';
		} );

		// Desktop: AR is not possible here, so offer to open the page on a phone.
		const phone = fig.querySelector( '.lv3d__phone' );
		if ( ! phone ) return;
		mv.addEventListener( 'load', () => {
			const touch = matchMedia( '(pointer: coarse)' ).matches;
			phone.hidden = mv.canActivateAR || touch;
		}, { once: true } );
		const btn = phone.querySelector( '.lv3d__phone-btn' );
		const pop = phone.querySelector( '.lv3d__phone-pop' );
		const url = phone.querySelector( '.lv3d__phone-url' );
		const toggle = open => {
			pop.hidden = ! open;
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) {
				url.value = location.href.split( '#' )[ 0 ];
				url.select();
			}
		};
		btn.addEventListener( 'click', () => toggle( pop.hidden ) );
		// Close on a click outside the box (e.g. when the visitor starts rotating the model) or Escape.
		document.addEventListener( 'pointerdown', e => { if ( ! pop.hidden && ! phone.contains( e.target ) ) toggle( false ); } );
		document.addEventListener( 'keydown', e => { if ( e.key === 'Escape' && ! pop.hidden ) { toggle( false ); btn.focus(); } } );
		phone.querySelector( '.lv3d__phone-copy' ).addEventListener( 'click', e => {
			const b = e.currentTarget;
			const done = () => { const t = b.textContent; b.textContent = '✓'; setTimeout( () => { b.textContent = t; }, 1500 ); };
			if ( navigator.clipboard ) navigator.clipboard.writeText( url.value ).then( done, () => { url.select(); document.execCommand( 'copy' ); done(); } );
			else { url.select(); document.execCommand( 'copy' ); done(); }
		} );
	}

	function scan( root ) {
		( root || document ).querySelectorAll( '.lv3d' ).forEach( setup );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', () => scan() );
	else scan();
	// Viewers added later (editor preview, AJAX-loaded content, WooCommerce variations).
	new MutationObserver( muts => muts.forEach( m => m.addedNodes.forEach( n => {
		if ( n.nodeType !== 1 ) return;
		if ( n.matches( '.lv3d' ) ) setup( n ); else scan( n );
	} ) ) ).observe( document.documentElement, { childList: true, subtree: true } );
} )();
