/* 3D model converter. Runs in the browser: reads FBX / OBJ / 3DS / STL / DAE / glTF (+ textures or ZIP),
 * fixes materials, unit and up axis, puts the model on the floor, exports one .glb and saves it to the Media Library.
 * A ready .glb is uploaded as it is (re-exporting could drop compression and extensions).
 *
 * Used in two places:
 *  - Media → Convert 3D model (mounts itself on .lv3c[data-mount="page"]),
 *  - a window over the block editor / product editor: openModal( { files, onUse } ), opened through
 *    window.lv3dConvert() from convert-launcher.js. */
import * as THREE from '../vendor/three/three.module.js';
import { FBXLoader } from '../vendor/three/loaders/FBXLoader.js';
import { OBJLoader } from '../vendor/three/loaders/OBJLoader.js';
import { MTLLoader } from '../vendor/three/loaders/MTLLoader.js';
import { TDSLoader } from '../vendor/three/loaders/TDSLoader.js';
import { STLLoader } from '../vendor/three/loaders/STLLoader.js';
import { ColladaLoader } from '../vendor/three/loaders/ColladaLoader.js';
import { GLTFLoader } from '../vendor/three/loaders/GLTFLoader.js';
import { GLTFExporter } from '../vendor/three/exporters/GLTFExporter.js';
import { unzipSync } from '../vendor/three/libs/fflate.module.js';
import { RoomEnvironment } from '../vendor/three/environments/RoomEnvironment.js';

const C = window.LV3D_CONV || {};
const T = C.i18n || {};

const MODEL_ORDER = [ 'glb', 'gltf', 'fbx', 'dae', 'obj', '3ds', 'stl' ];
const NEEDS_EXPORT = { skp: 'skp', dwg: 'cad', dxf: 'cad', rvt: 'cad', ifc: 'cad', max: 'max', blend: 'blend', c4d: 'other', '3dm': 'other', ma: 'other', mb: 'other' };
const METRIC_FORMATS = [ 'glb', 'gltf', 'dae' ];   // already in metres
const ZUP_FORMATS = [ '3ds', 'stl' ];                // usually exported Z-up
const ACCEPT = '.fbx,.obj,.mtl,.3ds,.stl,.dae,.gltf,.glb,.bin,.zip,.jpg,.jpeg,.png,.tga,.bmp,.webp,.gif,.skp,.dwg,.dxf,.max,.blend,.rvt,.ifc,.c4d,.3dm';

const ext = n => ( n.split( '.' ).pop() || '' ).toLowerCase();
const base = p => p.split( /[\\/]/ ).pop();
const fmt = ( s, v ) => String( s ).replace( '%s', v );
const esc = s => String( s == null ? '' : s ).replace( /[&<>"']/g, c => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );

/* ---------- 1. Files (loose or ZIP) ---------- */

async function collect( list ) {
	const files = new Map();   // lower-case base name => { name, ext, file }
	const add = ( name, file ) => {
		if ( ! name || name.startsWith( '.' ) ) return;
		files.set( name.toLowerCase(), { name, ext: ext( name ), file } );
	};
	for ( const f of list ) {
		if ( ext( f.name ) === 'zip' ) {
			const entries = unzipSync( new Uint8Array( await f.arrayBuffer() ) );
			for ( const [ path, data ] of Object.entries( entries ) ) {
				if ( path.endsWith( '/' ) || path.includes( '__MACOSX' ) ) continue;
				add( base( path ), new File( [ data ], base( path ) ) );
			}
		} else {
			add( f.name, f );
		}
	}
	return files;
}

/* ---------- 2. Loading ---------- */

let placeholder = '';
function placeholderUrl() {
	if ( ! placeholder ) {
		const c = document.createElement( 'canvas' );
		c.width = c.height = 2;
		const g = c.getContext( '2d' );
		g.fillStyle = '#cccccc';
		g.fillRect( 0, 0, 2, 2 );
		placeholder = c.toDataURL( 'image/png' );
	}
	return placeholder;
}

const blobNames = new Map();   // blob URL => original file name (to recognise normal maps by name)

/** Loading manager that finds every referenced file (texture, .bin, .mtl) by its name among the dropped files. */
function makeManager( files, missing ) {
	const m = new THREE.LoadingManager();
	let busy = false;
	const waiters = [];
	m.onStart = () => { busy = true; };
	m.onLoad = () => { busy = false; waiters.splice( 0 ).forEach( r => r() ); };
	m.idle = () => new Promise( resolve => setTimeout( () => {
		if ( ! busy ) return resolve();
		waiters.push( resolve );
		setTimeout( resolve, 60000 );
	}, 50 ) );
	m.setURLModifier( url => {
		if ( /^(blob|data):/.test( url ) ) return url;
		let n = url.split( '?' )[ 0 ];
		try { n = decodeURIComponent( n ); } catch ( e ) { /* keep as is */ }
		n = base( n );
		const hit = files.get( n.toLowerCase() );
		if ( hit ) {
			hit.url = hit.url || URL.createObjectURL( hit.file );
			blobNames.set( hit.url, hit.name );
			return hit.url;
		}
		if ( n ) missing.add( n );
		return /\.(bin)$/i.test( n ) ? url : placeholderUrl();
	} );
	return m;
}

async function loadModel( main, files, manager ) {
	const buf = await main.file.arrayBuffer();
	const text = () => new TextDecoder().decode( buf );
	switch ( main.ext ) {
		case 'fbx':
			return new FBXLoader( manager ).parse( buf, '' );
		case 'obj': {
			const src = text();
			const loader = new OBJLoader( manager );
			const lib = ( src.match( /^mtllib\s+(.+)$/m ) || [] )[ 1 ];
			let mtl = lib ? files.get( base( lib.trim() ).toLowerCase() ) : null;
			mtl = mtl || [ ...files.values() ].find( f => f.ext === 'mtl' );
			if ( mtl ) {
				const mats = new MTLLoader( manager ).parse( await mtl.file.text(), '' );
				mats.preload();
				loader.setMaterials( mats );
			}
			return loader.parse( src );
		}
		case '3ds': {
			const loader = new TDSLoader( manager );
			loader.setResourcePath( '' );
			return loader.parse( buf, '' );
		}
		case 'stl': {
			const geo = new STLLoader().parse( buf );
			if ( ! geo.attributes.normal ) geo.computeVertexNormals();
			const mat = new THREE.MeshStandardMaterial( { color: 0xbbbbbb, roughness: 0.6, metalness: 0, vertexColors: !! geo.hasColors } );
			return new THREE.Mesh( geo, mat );
		}
		case 'dae':
			return new ColladaLoader( manager ).parse( text(), '' ).scene;
		case 'gltf':
		case 'glb':
			return ( await new GLTFLoader( manager ).parseAsync( main.ext === 'gltf' ? text() : buf, '' ) ).scene;
	}
	throw new Error( 'Unsupported format' );
}

/* ---------- 3. Clean-up ---------- */

/** OBJ (Blender and others) and 3DS store a normal map as "bump". glTF has no bump map, so a texture
 *  whose file name says it is a normal map becomes the normal map; a real bump (height) map is left out. */
function normalFromBump( t ) {
	if ( ! t ) return null;
	const img = t.image || ( t.source && t.source.data );
	const name = ( img && img.src && blobNames.get( img.src ) ) || t.name || '';
	return /norm|nrm|(^|[_\-. ])n\.[a-z]+$/i.test( name ) ? t : null;
}

/** Phong / Lambert (FBX, OBJ, 3DS, DAE) → PBR material the glTF format and AR viewers understand. */
function toStandard( m ) {
	if ( ! m || m.isMeshStandardMaterial || m.isMeshBasicMaterial ) return m;
	// FBX from Blender and Max often has emissive colour white with strength 0: the glTF file has no
	// strength for the colour, so it must be multiplied in, or the whole model glows white.
	const emissive = m.emissive ? m.emissive.clone().multiplyScalar( typeof m.emissiveIntensity === 'number' ? m.emissiveIntensity : 1 ) : new THREE.Color( 0 );
	const s = new THREE.MeshStandardMaterial( {
		name: m.name,
		// With a texture, the colour is usually the exporter default (0.8 or 0.6 grey) and would only darken the texture.
		color: m.map || ! m.color ? new THREE.Color( 0xffffff ) : m.color.clone(),
		map: m.map || null,
		normalMap: m.normalMap || normalFromBump( m.bumpMap ),
		alphaMap: m.alphaMap || null,
		aoMap: m.aoMap || null,
		emissive,
		emissiveMap: m.emissiveMap || null,
		opacity: m.opacity,
		transparent: m.transparent,
		alphaTest: m.alphaTest,
		side: m.side,
		vertexColors: m.vertexColors,
		metalness: 0,
		roughness: typeof m.shininess === 'number' ? Math.min( 0.95, Math.max( 0.08, Math.sqrt( 2 / ( m.shininess + 2 ) ) ) ) : 0.7,
	} );
	if ( s.map ) s.map.colorSpace = THREE.SRGBColorSpace;
	if ( s.emissiveMap ) s.emissiveMap.colorSpace = THREE.SRGBColorSpace;
	return s;
}

function clean( model ) {
	const drop = [];
	let tris = 0;
	const textures = new Set();
	model.traverse( o => {
		if ( o.isLight || o.isCamera || o.isLine || o.isPoints || o.isSprite ) {
			drop.push( o );
			return;
		}
		if ( ! o.isMesh ) return;
		o.material = Array.isArray( o.material ) ? o.material.map( toStandard ) : toStandard( o.material );
		( Array.isArray( o.material ) ? o.material : [ o.material ] ).forEach( m => {
			[ 'map', 'normalMap', 'roughnessMap', 'metalnessMap', 'aoMap', 'emissiveMap', 'alphaMap' ].forEach( k => m && m[ k ] && textures.add( m[ k ] ) );
		} );
		const g = o.geometry;
		if ( g ) tris += ( g.index ? g.index.count : ( g.attributes.position ? g.attributes.position.count : 0 ) ) / 3;
	} );
	drop.forEach( o => o.parent && o.parent.remove( o ) );
	return { tris: Math.round( tris ), textures: textures.size };
}

/* ---------- 4. Unit, axis, floor ---------- */

function rawSize( model, zup ) {
	const g = new THREE.Group();
	const parent = model.parent;
	g.add( model );
	g.rotation.x = zup ? -Math.PI / 2 : 0;
	g.updateMatrixWorld( true );
	const size = new THREE.Box3().setFromObject( g ).getSize( new THREE.Vector3() );
	g.remove( model );
	if ( parent ) parent.add( model );
	return size;
}

function guessUnit( size, format ) {
	if ( METRIC_FORMATS.includes( format ) ) return '1';
	const d = Math.max( size.x, size.y, size.z );
	if ( d > 1000 ) return '0.001';
	if ( d > 20 ) return '0.01';
	return '1';
}

/** Model scaled to metres, standing upright, centred and resting on the floor (y = 0) for AR. */
function arrange( model, unit, zup ) {
	const fix = new THREE.Group();
	fix.add( model );
	fix.rotation.x = zup ? -Math.PI / 2 : 0;
	fix.scale.setScalar( unit );
	const scene = new THREE.Group();
	scene.add( fix );
	scene.updateMatrixWorld( true );
	const box = new THREE.Box3().setFromObject( scene );
	const c = box.getCenter( new THREE.Vector3() );
	fix.position.set( -c.x, -box.min.y, -c.z );
	scene.updateMatrixWorld( true );
	return { scene, size: box.getSize( new THREE.Vector3() ) };
}

/* ---------- 5. Poster and upload ---------- */

/** Poster image rendered here (not a screenshot of the preview, which can be scaled down by the browser).
 *  Same angle as the viewer's default camera, transparent background, whole model in frame. */
async function renderPoster( scene, px = 1200 ) {
	const r = new THREE.WebGLRenderer( { antialias: true, alpha: true, preserveDrawingBuffer: true } );
	try {
		r.setSize( px, px, false );
		r.outputColorSpace = THREE.SRGBColorSpace;
		r.toneMapping = THREE.ACESFilmicToneMapping;
		const pm = new THREE.PMREMGenerator( r );
		const env = pm.fromScene( new RoomEnvironment( r ), 0.04 ).texture;
		const stage = new THREE.Scene();
		stage.environment = env;
		stage.add( scene );
		const box = new THREE.Box3().setFromObject( scene );
		const center = box.getCenter( new THREE.Vector3() );
		const radius = Math.max( box.getSize( new THREE.Vector3() ).length() / 2, 0.001 );
		const cam = new THREE.PerspectiveCamera( 30, 1, radius / 100, radius * 100 );
		const phi = THREE.MathUtils.degToRad( 75 );   // model-viewer default: front, slightly from above
		cam.position.copy( center ).add( new THREE.Vector3( 0, Math.cos( phi ), Math.sin( phi ) ).multiplyScalar( radius / Math.sin( THREE.MathUtils.degToRad( 15 ) ) * 1.05 ) );
		cam.lookAt( center );
		r.render( stage, cam );
		const blob = await new Promise( res => r.domElement.toBlob( res, 'image/webp', 0.85 ) );
		stage.remove( scene );
		env.dispose();
		pm.dispose();
		return blob;
	} finally {
		r.dispose();
		r.forceContextLoss();
	}
}

function slug( name ) {
	return ( name || 'model' ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /\.[a-z0-9]+$/i, '' )
		.replace( /[^a-zA-Z0-9_-]+/g, '-' ).replace( /^-+|-+$/g, '' ).toLowerCase() || 'model';
}

async function upload( blob, filename, type ) {
	const r = await fetch( C.rest, {
		method: 'POST',
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': type, 'Content-Disposition': 'attachment; filename="' + filename + '"' },
		body: blob,
	} );
	const j = await r.json().catch( () => ( {} ) );
	if ( ! r.ok ) throw new Error( j.message || 'HTTP ' + r.status );
	return j;
}

/** What the block and the product box need from a REST media item. */
const media = j => ( { id: j.id, url: j.source_url, title: ( j.title && ( j.title.raw || j.title.rendered ) ) || '', filename: base( j.source_url || '' ) } );

/* ---------- 6. Markup ---------- */

function template( modal ) {
	const units = [ [ '0.001', T.mm ], [ '0.01', T.cm ], [ '0.0254', T.inch ], [ '1', T.m ] ];
	return '' +
		'<div class="lv3c__drop" tabindex="0" role="button">' +
			'<input type="file" class="lv3c__input" multiple accept="' + ACCEPT + '">' +
			'<strong>' + esc( T.dropTitle ) + '</strong>' +
			'<span class="lv3c__formats">' + esc( T.dropFormats ) + '</span>' +
			'<span class="lv3c__tex">' + esc( T.dropTextures ) + '</span>' +
			'<details class="lv3c__zip"><summary>' + esc( T.zipHow ) + '</summary><p>' + esc( T.zipWin ) + '</p><p>' + esc( T.zipMac ) + '</p></details>' +
		'</div>' +
		'<div class="lv3c__status" role="status" aria-live="polite" hidden></div>' +
		'<div class="lv3c__work" hidden>' +
			'<div class="lv3c__preview"><model-viewer class="lv3c__mv" camera-controls shadow-intensity="1" exposure="1" environment-image="neutral" interaction-prompt="none"></model-viewer></div>' +
			'<div class="lv3c__side">' +
				'<p class="lv3c__file"></p>' +
				'<table class="lv3c__stats"><tbody></tbody></table>' +
				'<div class="lv3c__warn" hidden></div>' +
				'<input type="file" class="lv3c__more" multiple hidden accept=".jpg,.jpeg,.png,.tga,.bmp,.webp,.gif,.mtl,.bin,.zip">' +
				'<p><label><strong>' + esc( T.unit ) + '</strong><br><select class="lv3c__unit">' +
					units.map( u => '<option value="' + u[ 0 ] + '">' + esc( u[ 1 ] ) + '</option>' ).join( '' ) + '</select></label></p>' +
				'<p><label><input type="checkbox" class="lv3c__zup"> ' + esc( T.zup ) + '</label></p>' +
				'<p><label><strong>' + esc( T.fileName ) + '</strong><br><input type="text" class="lv3c__name regular-text"></label></p>' +
				'<p><label><input type="checkbox" class="lv3c__poster" checked> ' + esc( T.posterToo ) + '</label></p>' +
				'<p class="lv3c__buttons"><button type="button" class="button button-primary button-large lv3c__save" disabled>' + esc( modal ? T.use : T.save ) + '</button> ' +
					'<button type="button" class="button-link lv3c__reset">' + esc( T.again ) + '</button></p>' +
			'</div>' +
		'</div>' +
		'<div class="lv3c__done" hidden></div>' +
		'<div class="lv3c__cta" hidden></div>';
}

/* ---------- 7. One converter on a page or in a window ---------- */

/**
 * @param {HTMLElement} root
 * @param {{ modal?: boolean, onUse?: ( model: object, poster: object|null ) => void }} opts
 */
export function mount( root, opts = {} ) {
	const modal = !! opts.modal;
	root.classList.add( 'lv3c' );
	root.classList.toggle( 'lv3c--modal', modal );
	root.innerHTML = template( modal );

	const $ = s => root.querySelector( s );
	const el = {
		drop: $( '.lv3c__drop' ), input: $( '.lv3c__input' ), more: $( '.lv3c__more' ), status: $( '.lv3c__status' ), work: $( '.lv3c__work' ),
		mv: $( '.lv3c__mv' ), file: $( '.lv3c__file' ), stats: $( '.lv3c__stats tbody' ), warn: $( '.lv3c__warn' ),
		unit: $( '.lv3c__unit' ), zup: $( '.lv3c__zup' ), name: $( '.lv3c__name' ), poster: $( '.lv3c__poster' ),
		save: $( '.lv3c__save' ), reset: $( '.lv3c__reset' ), done: $( '.lv3c__done' ), cta: $( '.lv3c__cta' ),
	};

	let state = null;   // { model, ext, files, missing, blob, url, tris, textures, scene }
	let list = [];      // the files the person gave, so missing textures can be added later
	let busy = false;

	function status( text, kind ) {
		el.status.hidden = ! text;
		el.status.className = 'lv3c__status' + ( kind ? ' is-' + kind : '' );
		el.status.textContent = text || '';
	}

	function showCta( messageKey ) {
		el.cta.hidden = false;
		el.cta.innerHTML = ( messageKey ? '<p>' + esc( T[ messageKey ] ) + '</p><hr>' : '' ) +
			'<h3>' + esc( T.ctaTitle ) + '</h3><p>' + esc( T.ctaText ) + '</p>' +
			'<p><a class="button" href="' + esc( C.cta ) + '" target="_blank" rel="noopener">' + esc( T.ctaLink ) + ' →</a></p>';
	}

	async function rebuild() {
		if ( ! state ) return;
		el.save.disabled = true;
		status( T.exporting );
		const { scene, size } = arrange( state.model, parseFloat( el.unit.value ), el.zup.checked );
		state.scene = scene;
		const glb = await new GLTFExporter().parseAsync( scene, { binary: true, onlyVisible: true, maxTextureSize: 2048 } );
		state.blob = new Blob( [ glb ], { type: 'model/gltf-binary' } );
		if ( state.url ) URL.revokeObjectURL( state.url );
		state.url = URL.createObjectURL( state.blob );
		el.mv.src = state.url;

		const cm = v => ( Math.round( v * 1000 ) / 10 ).toLocaleString();
		const mb = state.blob.size / 1048576;
		const rows = [
			[ T.size, cm( size.x ) + ' × ' + cm( size.y ) + ' × ' + cm( size.z ) + ' cm' ],
			[ T.tris, state.tris.toLocaleString() ],
			[ T.textures, String( state.textures - state.missing.size > 0 ? state.textures - state.missing.size : 0 ) ],
			[ T.fileSize, mb.toFixed( 1 ) + ' MB' ],
		];
		el.stats.innerHTML = rows.map( r => '<tr><th>' + esc( r[ 0 ] ) + '</th><td>' + esc( r[ 1 ] ) + '</td></tr>' ).join( '' ) +
			'<tr><td colspan="2" class="lv3c__hint">' + esc( T.checkSize ) + '</td></tr>';

		const warn = [];
		if ( state.missing.size ) {
			warn.push( '<p>' + esc( T.missing + ' ' + [ ...state.missing ].join( ', ' ) ) + '</p>' +
				'<p><button type="button" class="button lv3c__addtex">' + esc( T.addTextures ) + '</button></p>' );
		}
		if ( state.tris > 500000 ) warn.push( '<p>' + esc( fmt( T.heavyTris, state.tris.toLocaleString() ) ) + '</p>' );
		if ( C.maxMb && mb > C.maxMb ) warn.push( '<p>' + esc( fmt( T.tooBig, C.maxMb ) ) + '</p>' );
		else if ( mb > 15 ) warn.push( '<p>' + esc( fmt( T.heavySize, mb.toFixed( 1 ) ) ) + '</p>' );
		el.warn.hidden = ! warn.length;
		el.warn.innerHTML = warn.join( '' );
		const add = el.warn.querySelector( '.lv3c__addtex' );
		if ( add ) add.addEventListener( 'click', () => el.more.click() );

		status( '' );
		el.save.disabled = !! ( C.maxMb && mb > C.maxMb );
	}

	function finish( model, poster ) {
		if ( modal ) {
			if ( opts.onUse ) opts.onUse( model, poster );
			return;
		}
		const code = '[lv3d src="' + model.id + '"' + ( poster ? ' poster="' + poster.id + '"' : '' ) + ']';
		el.done.hidden = false;
		el.done.innerHTML = '<p><strong>' + esc( T.saved ) + '</strong>' + ( poster ? ' ' + esc( T.savedPoster ) : '' ) + '</p>' +
			'<p>' + esc( T.nextStep ) + '</p>' +
			'<div class="lv3c__code"><input type="text" readonly value="' + esc( code ) + '"><button type="button" class="button">' + esc( T.copy ) + '</button></div>' +
			'<p style="margin-top:8px"><a href="' + esc( C.editUrl + model.id ) + '">' + esc( T.open ) + ' →</a></p>';
		const input = el.done.querySelector( 'input' );
		el.done.querySelector( 'button' ).addEventListener( 'click', e => {
			input.select();
			( navigator.clipboard ? navigator.clipboard.writeText( input.value ) : Promise.reject() ).catch( () => document.execCommand( 'copy' ) );
			e.currentTarget.textContent = T.copied;
		} );
	}

	async function save() {
		if ( ! state || ! state.blob ) return;
		el.save.disabled = true;
		el.done.hidden = true;
		status( T.saving );
		try {
			const name = slug( el.name.value );
			let poster = null;
			if ( el.poster.checked ) {
				try {
					const img = await renderPoster( state.scene );
					if ( img && img.size ) poster = media( await upload( img, name + '-poster.webp', 'image/webp' ) );
				} catch ( e ) { /* the model still gets saved */ }
			}
			const model = media( await upload( state.blob, name + '.glb', 'model/gltf-binary' ) );
			status( '' );
			finish( model, poster );
		} catch ( e ) {
			status( T.error + ' ' + e.message, 'error' );
		}
		el.save.disabled = false;
	}

	/** A ready .glb goes to the Media Library unchanged. */
	async function uploadGlb( main ) {
		status( T.saving );
		const model = media( await upload( main.file, slug( main.name ) + '.glb', 'model/gltf-binary' ) );
		status( '' );
		if ( ! modal ) {
			root.classList.remove( 'is-working' );   // drop area back for the next model
			status( T.glbAsIs, 'info' );
		}
		finish( model, null );
	}

	function reset() {
		if ( state && state.url ) URL.revokeObjectURL( state.url );
		if ( state ) state.files.forEach( f => f.url && URL.revokeObjectURL( f.url ) );
		state = null;
		list = [];
		el.mv.removeAttribute( 'src' );
		el.work.hidden = true;
		el.done.hidden = true;
		el.cta.hidden = true;
		el.input.value = '';
		el.more.value = '';
		root.classList.remove( 'is-working' );
		status( '' );
	}

	async function start( fileList, keepSettings ) {
		const given = Array.from( fileList || [] );   // copy first: reset() clears the input and its FileList
		const keep = keepSettings && state ? { unit: el.unit.value, zup: el.zup.checked, name: el.name.value } : null;
		reset();
		if ( ! given.length || busy ) return;
		list = given;
		busy = true;
		root.classList.add( 'is-working' );
		try {
			status( T.reading );
			const files = await collect( given );
			const all = [ ...files.values() ];
			const main = MODEL_ORDER.map( e => all.find( f => f.ext === e ) ).find( Boolean );
			if ( ! main ) {
				const other = all.find( f => NEEDS_EXPORT[ f.ext ] );
				root.classList.remove( 'is-working' );
				if ( other ) {
					status( other.name + ': ' + T[ 'fmt_' + NEEDS_EXPORT[ other.ext ] ], 'info' );
					showCta( '' );
				} else {
					status( all.length && all.every( f => /^(jpe?g|png|tga|bmp|webp|gif)$/.test( f.ext ) ) ? T.onlyTextures : T.noModel, 'error' );
				}
				return;
			}
			if ( main.ext === 'glb' ) {
				await uploadGlb( main );
				return;
			}

			status( T.loading );
			const missing = new Set();
			const manager = makeManager( files, missing );
			const model = await loadModel( main, files, manager );
			await manager.idle();
			const info = clean( model );
			if ( ! info.tris ) throw new Error( T.empty );

			const zup = ZUP_FORMATS.includes( main.ext );
			state = { model, ext: main.ext, files, missing, tris: info.tris, textures: info.textures };
			el.zup.checked = keep ? keep.zup : zup;
			el.unit.value = keep ? keep.unit : guessUnit( rawSize( model, zup ), main.ext );
			el.name.value = keep ? keep.name : slug( main.name );
			el.file.textContent = main.name + ( files.size > 1 ? ' (+' + ( files.size - 1 ) + ')' : '' );
			el.work.hidden = false;
			if ( ! modal ) showCta( '' );   // the window has its own one-line offer at the bottom
			await rebuild();
		} catch ( e ) {
			root.classList.remove( 'is-working' );
			status( T.error + ' ' + ( e && e.message ? e.message : e ), 'error' );
			console.error( e ); // eslint-disable-line no-console
		} finally {
			busy = false;
		}
	}

	/** More files for the same model (missing textures): load again with everything together. */
	function addFiles( more ) {
		const extra = Array.from( more || [] );
		if ( extra.length ) start( list.concat( extra ), true );
	}

	el.input.addEventListener( 'change', () => start( el.input.files ) );
	el.more.addEventListener( 'change', () => addFiles( el.more.files ) );
	el.drop.addEventListener( 'click', e => { if ( ! e.target.closest( 'details' ) && e.target !== el.input ) el.input.click(); } );
	el.drop.addEventListener( 'keydown', e => { if ( ( e.key === 'Enter' || e.key === ' ' ) && ! e.target.closest( 'details' ) ) { e.preventDefault(); el.input.click(); } } );
	root.addEventListener( 'dragover', e => { e.preventDefault(); el.drop.classList.add( 'is-over' ); } );
	root.addEventListener( 'dragleave', e => { if ( ! root.contains( e.relatedTarget ) ) el.drop.classList.remove( 'is-over' ); } );
	root.addEventListener( 'drop', e => {
		e.preventDefault();
		el.drop.classList.remove( 'is-over' );
		// While a model is open, dropped files are its missing textures; otherwise a new model.
		if ( state ) addFiles( e.dataTransfer.files );
		else start( e.dataTransfer.files );
	} );
	el.unit.addEventListener( 'change', rebuild );
	el.zup.addEventListener( 'change', rebuild );
	el.save.addEventListener( 'click', save );
	el.reset.addEventListener( 'click', reset );

	return { start, reset, addFiles };
}

/* ---------- 8. Window over the editor ---------- */

/**
 * Opens the converter in a window. files: optional, files dropped on the block.
 * onUse( model, poster ): called with { id, url, title, filename } after saving; poster may be null.
 */
export function openModal( { files, onUse } = {} ) {
	const doc = document;
	const last = doc.activeElement;
	const wrap = doc.createElement( 'div' );
	wrap.className = 'lv3c-modal';
	wrap.innerHTML = '<div class="lv3c-modal__box" role="dialog" aria-modal="true" aria-labelledby="lv3c-modal-title">' +
		'<div class="lv3c-modal__head"><h2 id="lv3c-modal-title">' + esc( T.modalTitle ) + '</h2>' +
		'<button type="button" class="lv3c-modal__close" aria-label="' + esc( T.close ) + '">×</button></div>' +
		'<div class="lv3c-modal__body"></div>' +
		'<p class="lv3c-modal__foot">' + esc( T.offerLine ) + ' <a href="' + esc( C.ctaWindow || C.cta ) + '" target="_blank" rel="noopener">' + esc( T.ctaLink ) + ' →</a></p>' +
		'</div>';
	doc.body.appendChild( wrap );

	const close = () => {
		inst.reset();
		wrap.remove();
		doc.removeEventListener( 'keydown', onKey, true );
		if ( last && last.focus ) last.focus();
	};
	const onKey = e => { if ( e.key === 'Escape' ) { e.stopPropagation(); close(); } };
	doc.addEventListener( 'keydown', onKey, true );
	wrap.querySelector( '.lv3c-modal__close' ).addEventListener( 'click', close );

	const inst = mount( wrap.querySelector( '.lv3c-modal__body' ), {
		modal: true,
		onUse: ( model, poster ) => {
			close();
			if ( onUse ) onUse( model, poster );
		},
	} );
	if ( files && files.length ) inst.start( files );
	else wrap.querySelector( '.lv3c__drop' ).focus();
	return { close };
}

// Media → Convert 3D model
const pageRoot = document.querySelector( '.lv3c[data-mount="page"]' );
if ( pageRoot ) mount( pageRoot );
