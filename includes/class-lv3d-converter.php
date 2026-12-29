<?php
/**
 * 3D model converter: Media → Convert 3D model, and the same converter in a window over the
 * block editor and the product editor ("Upload 3D model").
 * Converts FBX, OBJ, 3DS, STL, DAE and glTF (with separate files) to a single .glb in the browser
 * and saves it to the Media Library. A .glb is uploaded as it is. Nothing is sent anywhere except
 * the finished file to this site.
 */

defined( 'ABSPATH' ) || exit;

class LV3D_Converter {

	const SLUG = 'lv3d-convert';
	const HOOK = 'media_page_lv3d-convert';

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
		add_action( 'post-upload-ui', [ __CLASS__, 'upload_hint' ] );
		add_filter( 'script_loader_tag', [ __CLASS__, 'module_tag' ], 10, 2 );
	}

	public static function url(): string {
		return admin_url( 'upload.php?page=' . self::SLUG );
	}

	public static function menu(): void {
		add_media_page(
			__( 'Convert 3D model', 'lightvision-3d-viewer' ),
			__( 'Convert 3D model', 'lightvision-3d-viewer' ),
			'upload_files',
			self::SLUG,
			[ __CLASS__, 'page' ]
		);
	}

	/** A line under the Media Library uploader. */
	public static function upload_hint(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		echo '<p class="lv3d-upload-hint">';
		printf(
			/* translators: %s: link to the converter */
			esc_html__( '3D model in FBX, OBJ, 3DS, STL or DAE? %s', 'lightvision-3d-viewer' ),
			'<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Convert it to .glb', 'lightvision-3d-viewer' ) . '</a>'
		);
		echo '</p>';
	}

	public static function module_tag( string $tag, string $handle ): string {
		if ( $handle !== 'lv3d-converter' || strpos( $tag, 'type="module"' ) !== false ) {
			return $tag;
		}
		// Only the tag with src (not the inline data before it); drop a classic type if WordPress added one.
		return preg_replace( '/<script(\s+type=(["\'])text\/javascript\2)?(?=[^>]*\ssrc=)/', '<script type="module"', $tag, 1 );
	}

	public static function assets( string $hook ): void {
		if ( $hook !== self::HOOK ) {
			return;
		}
		self::enqueue_modal();
		wp_enqueue_script( 'lv3d-converter', LV3D_URL . 'assets/js/converter.js', [ 'lv3d-convert-launcher' ], LV3D_VERSION, true );
	}

	/**
	 * Everything the "Upload 3D model" window needs: model-viewer for the preview, the styles and
	 * window.lv3dConvert() with the settings and texts. The converter module loads on first use.
	 * For people who cannot upload files nothing is added (the window would have nowhere to save).
	 */
	public static function enqueue_modal(): bool {
		if ( ! current_user_can( 'upload_files' ) ) {
			return false;
		}
		LV3D_Viewer::enqueue();
		wp_enqueue_style( 'lv3d-converter', LV3D_URL . 'assets/css/converter.css', [], LV3D_VERSION );
		if ( ! wp_script_is( 'lv3d-convert-launcher', 'registered' ) ) {
			wp_register_script( 'lv3d-convert-launcher', LV3D_URL . 'assets/js/convert-launcher.js', [ 'lv3d-model-viewer' ], LV3D_VERSION, true );
			wp_localize_script( 'lv3d-convert-launcher', 'LV3D_CONV', self::config() );
		}
		wp_enqueue_script( 'lv3d-convert-launcher' );
		return true;
	}

	private static function config(): array {
		return [
			'module'  => add_query_arg( 'ver', LV3D_VERSION, LV3D_URL . 'assets/js/converter.js' ),
			'rest'    => esc_url_raw( rest_url( 'wp/v2/media' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'editUrl' => admin_url( 'post.php?action=edit&post=' ),
			'maxMb'   => (int) floor( wp_max_upload_size() / MB_IN_BYTES ),
			'cta'       => LV3D_Settings::lv_url( 'modeling', 'converter', 'lv3d-modeling' ),
			'ctaWindow' => LV3D_Settings::lv_url( 'modeling', 'converter-window', 'lv3d-modeling' ),
			'i18n'    => [
				'modalTitle'   => __( 'Upload 3D model', 'lightvision-3d-viewer' ),
				'close'        => __( 'Close', 'lightvision-3d-viewer' ),
				'dropTitle'    => __( 'Drop the 3D model here or click to choose', 'lightvision-3d-viewer' ),
				'dropFormats'  => __( 'GLB, FBX, OBJ, 3DS, STL, DAE, glTF or a ZIP with any of them', 'lightvision-3d-viewer' ),
				'dropTextures' => __( 'Model with textures? Select the model file together with all its texture files, or drop one ZIP with everything. GLB and FBX with embedded textures work on their own.', 'lightvision-3d-viewer' ),
				'zipHow'       => __( 'How to make a ZIP', 'lightvision-3d-viewer' ),
				'zipWin'       => __( 'Windows: select the model and its textures, right-click, Send to → Compressed (zipped) folder.', 'lightvision-3d-viewer' ),
				'zipMac'       => __( 'Mac: select the model and its textures, right-click, Compress.', 'lightvision-3d-viewer' ),
				'reading'      => __( 'Reading files…', 'lightvision-3d-viewer' ),
				'loading'      => __( 'Loading the model and textures…', 'lightvision-3d-viewer' ),
				'exporting'    => __( 'Creating the .glb file…', 'lightvision-3d-viewer' ),
				'saving'       => __( 'Saving to the Media Library…', 'lightvision-3d-viewer' ),
				'glbAsIs'      => __( 'This is already a .glb file, so it was saved without changes.', 'lightvision-3d-viewer' ),
				'noModel'      => __( 'No 3D model found. Drop an .fbx, .obj, .3ds, .stl, .dae or .gltf file, or a ZIP that contains one.', 'lightvision-3d-viewer' ),
				'onlyTextures' => __( 'These are only images. Drop them together with the model file, or put everything in one ZIP.', 'lightvision-3d-viewer' ),
				'error'        => __( 'The model could not be converted:', 'lightvision-3d-viewer' ),
				'empty'        => __( 'The file was read but it contains no visible geometry.', 'lightvision-3d-viewer' ),
				'missing'      => __( 'Textures not found (add them to the files or the ZIP):', 'lightvision-3d-viewer' ),
				'addTextures'  => __( 'Add missing textures', 'lightvision-3d-viewer' ),
				/* translators: %s: number of triangles in the model, e.g. 250,000 */
				'heavyTris'    => __( 'Many triangles (%s). The model may be slow on phones; consider simplifying it.', 'lightvision-3d-viewer' ),
				/* translators: %s: file size in megabytes, e.g. 12.5 */
				'heavySize'    => __( 'The file is large (%s MB). Pages will load slower; consider smaller textures or a simpler model.', 'lightvision-3d-viewer' ),
				/* translators: %s: upload limit of the site in megabytes, e.g. 8 */
				'tooBig'       => __( 'The file is larger than the upload limit of this site (%s MB). Ask your host to raise it or simplify the model.', 'lightvision-3d-viewer' ),
				'size'         => __( 'Size (width × height × depth)', 'lightvision-3d-viewer' ),
				'tris'         => __( 'Triangles', 'lightvision-3d-viewer' ),
				'textures'     => __( 'Textures', 'lightvision-3d-viewer' ),
				'fileSize'     => __( '.glb file', 'lightvision-3d-viewer' ),
				'checkSize'    => __( 'Check the size: it is what customers will see in AR. If it is wrong, change the unit.', 'lightvision-3d-viewer' ),
				'unit'         => __( 'Model unit', 'lightvision-3d-viewer' ),
				'mm'           => __( 'millimetres', 'lightvision-3d-viewer' ),
				'cm'           => __( 'centimetres', 'lightvision-3d-viewer' ),
				'inch'         => __( 'inches', 'lightvision-3d-viewer' ),
				'm'            => __( 'metres', 'lightvision-3d-viewer' ),
				'zup'          => __( 'Model lies on its side (Z axis up): stand it upright', 'lightvision-3d-viewer' ),
				'fileName'     => __( 'File name', 'lightvision-3d-viewer' ),
				'posterToo'    => __( 'Also save the current view as a poster image', 'lightvision-3d-viewer' ),
				'save'         => __( 'Save .glb to Media Library', 'lightvision-3d-viewer' ),
				'use'          => __( 'Use this model', 'lightvision-3d-viewer' ),
				'again'        => __( 'Start again', 'lightvision-3d-viewer' ),
				'saved'        => __( 'Saved to the Media Library.', 'lightvision-3d-viewer' ),
				'savedPoster'  => __( 'Poster image saved too.', 'lightvision-3d-viewer' ),
				'nextStep'     => __( 'Now add the "3D & AR Viewer" block and choose this model, or use the shortcode:', 'lightvision-3d-viewer' ),
				'open'         => __( 'Open in Media Library', 'lightvision-3d-viewer' ),
				'copy'         => __( 'Copy', 'lightvision-3d-viewer' ),
				'copied'       => __( 'Copied', 'lightvision-3d-viewer' ),
				'fmt_skp'      => __( 'SketchUp files (.skp) cannot be read in the browser. In SketchUp choose File → Export → 3D Model, save as .dae (Collada) or .fbx and drop that file here together with its textures (or as a ZIP).', 'lightvision-3d-viewer' ),
				'fmt_cad'      => __( 'CAD files (.dwg, .dxf, .rvt, .ifc) are usually 2D plans or building models, not a product model ready for AR. Export a 3D model from your CAD software to FBX or OBJ, or let us build the model from your drawings.', 'lightvision-3d-viewer' ),
				'fmt_max'      => __( '3ds Max files (.max) cannot be read outside 3ds Max. Choose File → Export → FBX (or glTF in Max 2023 and newer) and drop the exported file here.', 'lightvision-3d-viewer' ),
				'fmt_blend'    => __( 'Blender files (.blend) cannot be read outside Blender. Choose File → Export → glTF 2.0, format "glTF Binary (.glb)", and upload the .glb straight to the Media Library.', 'lightvision-3d-viewer' ),
				'fmt_other'    => __( 'This format cannot be read here. Export the model from your 3D software to FBX, OBJ or glTF.', 'lightvision-3d-viewer' ),
				'ctaTitle'     => __( 'No time to convert?', 'lightvision-3d-viewer' ),
				'ctaText'      => __( 'LightVision prepares 3D models for the web and AR from any source: SketchUp, CAD drawings, photos or sketches.', 'lightvision-3d-viewer' ),
				'ctaLink'      => __( 'Ask about a 3D model', 'lightvision-3d-viewer' ),
				'offerLine'    => __( 'No time to prepare the model? LightVision builds 3D models for AR from SketchUp files, CAD drawings, photos or sketches.', 'lightvision-3d-viewer' ),
			],
		];
	}

	public static function page(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Convert 3D model', 'lightvision-3d-viewer' ); ?></h1>
			<p class="lv3c__intro"><?php esc_html_e( 'Turn an FBX, OBJ, 3DS, STL, DAE or glTF model into a single .glb file that works in the viewer and in AR on phones. The conversion runs in your browser; only the finished file is saved to your Media Library.', 'lightvision-3d-viewer' ); ?></p>
			<p class="lv3c__intro"><?php esc_html_e( 'Tip: in the "3D & AR Viewer" block and in the product editor, "Upload 3D model" does the same without leaving the page.', 'lightvision-3d-viewer' ); ?></p>
			<div class="lv3c" data-mount="page"></div>
		</div>
		<?php
	}
}
