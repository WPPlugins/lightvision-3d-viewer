/* Product editor: the 3D model (upload in any format or pick a .glb), poster and USDZ. */
( function ( $ ) {
	'use strict';
	const L = window.LV3D_PRODUCT || {};
	const fill = ( box, item ) => {
		box.find( 'input[type=hidden]' ).val( item.id );
		box.find( '.lv3d-field__name' ).text( item.filename || item.url );
		box.find( '.lv3d-clear' ).prop( 'hidden', false );
	};
	// Upload 3D model: converter window; a poster made from the model fills an empty poster field.
	$( document ).on( 'click', '.lv3d-upload', function ( e ) {
		e.preventDefault();
		const box = $( this ).closest( '.lv3d-field' );
		if ( typeof window.lv3dConvert !== 'function' ) return;
		window.lv3dConvert( {
			onUse: ( model, poster ) => {
				fill( box, model );
				const pb = $( '.lv3d-field[data-key=poster]' );
				if ( poster && pb.length && ! pb.find( 'input[type=hidden]' ).val() ) fill( pb, poster );
			},
		} );
	} );
	$( document ).on( 'click', '.lv3d-pick', function ( e ) {
		e.preventDefault();
		const box   = $( this ).closest( '.lv3d-field' );
		const isImg = box.data( 'type' ) === 'image';
		const frame = wp.media( {
			title: L.choose,
			button: { text: L.use },
			multiple: false,
			library: isImg ? { type: 'image' } : {},
		} );
		frame.on( 'select', () => {
			fill( box, frame.state().get( 'selection' ).first().toJSON() );
		} );
		frame.open();
	} );
	$( document ).on( 'click', '.lv3d-clear', function ( e ) {
		e.preventDefault();
		const box = $( this ).closest( '.lv3d-field' );
		box.find( 'input[type=hidden]' ).val( '' );
		box.find( '.lv3d-field__name' ).text( '–' );
		$( this ).prop( 'hidden', true );
	} );
} )( jQuery );
