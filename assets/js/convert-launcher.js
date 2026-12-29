/* Opens the 3D model converter in a window over the editor. Plain script, so the block and the
 * product box can call it; the converter itself (three.js loaders) loads only when it is needed.
 *
 *   window.lv3dConvert( { files, onUse: ( model, poster ) => { ... } } )
 *   model / poster: { id, url, title, filename }, poster may be null. */
( function () {
	'use strict';
	let loading = null;
	window.lv3dConvert = function ( opts ) {
		const C = window.LV3D_CONV || {};
		loading = loading || import( C.module );
		return loading.then( m => m.openModal( opts || {} ) ).catch( e => {
			loading = null;
			window.alert( ( ( C.i18n || {} ).error || 'Error:' ) + ' ' + ( e && e.message ? e.message : e ) ); // eslint-disable-line no-alert
		} );
	};
} )();
