/* 3D & AR Viewer block. Plain JS (no build step), uses WordPress globals. */
( function ( wp ) {
	'use strict';
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, MediaUpload, MediaUploadCheck, BlockControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, Button, TextControl, SelectControl, Placeholder, ToolbarGroup, ToolbarButton, ToolbarDropdownMenu, DropZone, ExternalLink } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { __ } = wp.i18n;
	const D = ( window.LV3D_BLOCK || {} ).defaults || {};

	const MODEL_TYPES  = [ 'model/gltf-binary', 'model/gltf+json', 'application/octet-stream' ];
	const USDZ_TYPES   = [ 'model/vnd.usdz+zip', 'model/vnd.pixar.usd', 'application/zip' ];
	const fileName     = url => ( url || '' ).split( '/' ).pop();

	function mediaButton( label, allowed, value, onSelect, onClear ) {
		return el( MediaUploadCheck, null,
			el( MediaUpload, {
				allowedTypes: allowed,
				value,
				onSelect,
				render: ( { open } ) => el( 'div', { className: 'lv3d-media-row', style: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '12px', marginBottom: '12px' } },
					el( Button, { variant: value ? 'secondary' : 'primary', onClick: open }, label ),
					value ? el( Button, { variant: 'link', isDestructive: true, onClick: onClear }, __( 'Remove', 'lightvision-3d-viewer' ) ) : null
				),
			} )
		);
	}

	// "Upload 3D model": any format, converted in a window over the editor (convert-launcher.js).
	const canConvert = () => typeof window.lv3dConvert === 'function';
	const FORMATS = __( 'GLB, FBX, OBJ, 3DS, STL, DAE or ZIP', 'lightvision-3d-viewer' );

	const tri = ( label, value, def, onChange ) => el( SelectControl, {
		label,
		value,
		options: [
			{ value: '', label: __( 'Site default', 'lightvision-3d-viewer' ) + ' (' + ( def ? __( 'on', 'lightvision-3d-viewer' ) : __( 'off', 'lightvision-3d-viewer' ) ) + ')' },
			{ value: '1', label: __( 'On', 'lightvision-3d-viewer' ) },
			{ value: '0', label: __( 'Off', 'lightvision-3d-viewer' ) },
		],
		onChange,
	} );

	registerBlockType( 'lightvision/viewer', {
		apiVersion: 3,
		title: __( '3D & AR Viewer', 'lightvision-3d-viewer' ),
		icon: el( 'svg', { viewBox: '0 0 24 24', width: 24, height: 24 },
			el( 'path', { d: 'M12 2 3 7v10l9 5 9-5V7l-9-5Zm0 2.3 6.6 3.7L12 11.7 5.4 8 12 4.3ZM5 9.7l6 3.4v6.6l-6-3.4V9.7Zm8 10v-6.6l6-3.4v6.6l-6 3.4Z' } ) ),
		category: 'media',
		edit( { attributes: a, setAttributes: set } ) {
			const props    = useBlockProps();
			const hasModel = a.modelId || a.modelUrl;
			const pickModel = m => set( { modelId: m.id, modelUrl: m.url, alt: a.alt || m.title || '' } );
			// A new poster comes with a converted model; a plain .glb keeps the current one.
			const convert = files => window.lv3dConvert( {
				files,
				onUse: ( m, poster ) => set( Object.assign(
					{ modelId: m.id, modelUrl: m.url, alt: a.alt || m.title || '' },
					poster ? { posterId: poster.id, posterUrl: poster.url } : {}
				) ),
			} );
			const uploadButton = variant => canConvert() ? el( Button, { variant, icon: 'upload', onClick: () => convert() }, __( 'Upload 3D model', 'lightvision-3d-viewer' ) ) : null;

			const inspector = el( InspectorControls, null,
				el( PanelBody, { title: __( 'Files', 'lightvision-3d-viewer' ), initialOpen: true },
					el( 'p', null, el( 'strong', null, __( '3D model (.glb)', 'lightvision-3d-viewer' ) ), el( 'br' ), fileName( a.modelUrl ) || '-' ),
					canConvert() ? el( 'div', { style: { marginBottom: '8px' } }, uploadButton( 'primary' ), el( 'p', { style: { margin: '6px 0 0' } }, el( 'small', null, FORMATS ) ) ) : null,
					mediaButton( hasModel ? __( 'Replace from Media Library', 'lightvision-3d-viewer' ) : __( 'Media Library', 'lightvision-3d-viewer' ), MODEL_TYPES, a.modelId, pickModel, () => set( { modelId: 0, modelUrl: '' } ) ),
					el( TextControl, { label: __( 'or model URL', 'lightvision-3d-viewer' ), value: a.modelId ? '' : a.modelUrl, onChange: v => set( { modelId: 0, modelUrl: v } ), placeholder: 'https://…/model.glb' } ),
					el( 'hr' ),
					el( 'p', null, el( 'strong', null, __( 'Poster image', 'lightvision-3d-viewer' ) ), el( 'br' ), el( 'small', null, __( 'Shown while the model loads. Recommended.', 'lightvision-3d-viewer' ) ) ),
					mediaButton( a.posterId ? __( 'Replace poster', 'lightvision-3d-viewer' ) : __( 'Choose poster', 'lightvision-3d-viewer' ), [ 'image' ], a.posterId, m => set( { posterId: m.id, posterUrl: m.url } ), () => set( { posterId: 0, posterUrl: '' } ) ),
					el( 'hr' ),
					el( 'p', null, el( 'strong', null, __( 'iPhone file (.usdz)', 'lightvision-3d-viewer' ) ), el( 'br' ), el( 'small', null, __( 'Optional. Without it, the iPhone version is created automatically.', 'lightvision-3d-viewer' ) ) ),
					mediaButton( a.iosId ? fileName( a.iosUrl ) : __( 'Choose .usdz', 'lightvision-3d-viewer' ), USDZ_TYPES, a.iosId, m => set( { iosId: m.id, iosUrl: m.url } ), () => set( { iosId: 0, iosUrl: '' } ) )
				),
				el( PanelBody, { title: __( 'Display', 'lightvision-3d-viewer' ), initialOpen: false },
					tri( __( 'AR button', 'lightvision-3d-viewer' ), a.ar, D.ar, v => set( { ar: v } ) ),
					el( TextControl, { label: __( 'AR button text', 'lightvision-3d-viewer' ), value: a.arText, onChange: v => set( { arText: v } ), placeholder: D.ar_text || __( 'View in your space', 'lightvision-3d-viewer' ) } ),
					tri( __( 'Rotate and zoom', 'lightvision-3d-viewer' ), a.controls, D.controls, v => set( { controls: v } ) ),
					tri( __( 'Auto-rotate', 'lightvision-3d-viewer' ), a.autoRotate, D.auto_rotate, v => set( { autoRotate: v } ) ),
					el( TextControl, { label: __( 'Height', 'lightvision-3d-viewer' ), value: a.height, onChange: v => set( { height: v } ), placeholder: D.height || '480px' } ),
					el( TextControl, { label: __( 'Background', 'lightvision-3d-viewer' ), value: a.background, onChange: v => set( { background: v } ), placeholder: D.background || '#f5f5f5', help: __( 'Hex colour or "transparent"', 'lightvision-3d-viewer' ) } ),
					el( TextControl, { label: __( 'Description for screen readers', 'lightvision-3d-viewer' ), value: a.alt, onChange: v => set( { alt: v } ) } ),
					el( ExternalLink, { href: ( window.LV3D_BLOCK || {} ).settingsUrl }, __( 'Site-wide defaults', 'lightvision-3d-viewer' ) )
				)
			);

			if ( ! hasModel ) {
				return el( 'div', props, inspector,
					el( Placeholder, {
						icon: 'visibility',
						label: __( '3D & AR Viewer', 'lightvision-3d-viewer' ),
						instructions: canConvert()
							? __( 'Upload a 3D model in any common format or drop it here. With textures: select the model together with its texture files, or drop one ZIP with everything. Visitors can rotate the model and, on a phone, place it in their room.', 'lightvision-3d-viewer' )
							: __( 'Choose a .glb model from the Media Library or paste its URL. Visitors can rotate it and, on a phone, place it in their room.', 'lightvision-3d-viewer' ),
					},
						canConvert() ? el( DropZone, { onFilesDrop: files => convert( files ), label: __( 'Drop the 3D model or ZIP here', 'lightvision-3d-viewer' ) } ) : null,
						el( 'div', { style: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '12px', width: '100%' } },
							uploadButton( 'primary' ),
							mediaButton( __( 'Media Library', 'lightvision-3d-viewer' ), MODEL_TYPES, 0, pickModel, () => {} )
						),
						canConvert() ? el( 'p', { style: { width: '100%', margin: '0 0 8px' } }, el( 'small', null, FORMATS ) ) : null,
						el( TextControl, { value: a.modelUrl, onChange: v => set( { modelUrl: v } ), placeholder: 'https://…/model.glb', __nextHasNoMarginBottom: true } )
					)
				);
			}

			return el( 'div', props,
				inspector,
				el( BlockControls, null,
					el( ToolbarGroup, null,
						el( MediaUploadCheck, null, el( MediaUpload, {
							allowedTypes: MODEL_TYPES, value: a.modelId, onSelect: pickModel,
							// "Replace model": upload any format (converted here) or pick a .glb from the Media Library.
							render: ( { open } ) => canConvert() && ToolbarDropdownMenu
								? el( ToolbarDropdownMenu, {
									icon: null,
									text: __( 'Replace model', 'lightvision-3d-viewer' ),
									label: __( 'Replace model', 'lightvision-3d-viewer' ),
									controls: [
										{ title: __( 'Upload 3D model', 'lightvision-3d-viewer' ) + ' (' + FORMATS + ')', icon: 'upload', onClick: () => convert() },
										{ title: __( 'Media Library', 'lightvision-3d-viewer' ), icon: 'admin-media', onClick: open },
									],
								} )
								: el( ToolbarButton, { onClick: open }, __( 'Replace model', 'lightvision-3d-viewer' ) ),
						} ) )
					)
				),
				el( ServerSideRender, { block: 'lightvision/viewer', attributes: Object.assign( {}, a, { className: '' } ) } )
			);
		},
		save: () => null,
	} );
} )( window.wp );
