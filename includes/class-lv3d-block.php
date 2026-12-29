<?php
/**
 * Block "3D & AR Viewer" (lightvision/viewer). Rendered on the server by the same
 * code as the shortcode, so the editor preview and the page always match.
 */

defined( 'ABSPATH' ) || exit;

class LV3D_Block {

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'register' ] );
		// Loads model-viewer into the editor iframe, so the preview is live 3D.
		add_action( 'enqueue_block_assets', [ __CLASS__, 'editor_assets' ] );
		// "Upload 3D model": the converter window in the editor (outside the canvas iframe).
		add_action( 'enqueue_block_editor_assets', [ 'LV3D_Converter', 'enqueue_modal' ] );
	}

	public static function attributes(): array {
		$s = [ 'type' => 'string', 'default' => '' ];
		$i = [ 'type' => 'number', 'default' => 0 ];
		$b = [ 'type' => 'string', 'default' => '' ];   // '' = site default, '1' / '0' = override
		return [
			'modelId' => $i, 'modelUrl' => $s, 'iosId' => $i, 'iosUrl' => $s, 'posterId' => $i, 'posterUrl' => $s,
			'alt' => $s, 'ar' => $b, 'autoRotate' => $b, 'controls' => $b, 'height' => $s, 'background' => $s,
			'arText' => $s, 'className' => $s,
		];
	}

	public static function register(): void {
		wp_register_script(
			'lv3d-block', LV3D_URL . 'assets/js/block.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ],
			LV3D_VERSION, true
		);
		wp_set_script_translations( 'lv3d-block', 'lightvision-3d-viewer' );
		wp_localize_script( 'lv3d-block', 'LV3D_BLOCK', [ 'defaults' => LV3D_Settings::get(), 'settingsUrl' => admin_url( 'options-general.php?page=lv3d' ), 'convertUrl' => LV3D_Converter::url() ] );

		register_block_type( 'lightvision/viewer', [
			'api_version'     => 3,
			'title'           => __( '3D & AR Viewer', 'lightvision-3d-viewer' ),
			'description'     => __( 'Interactive 3D model with an AR button for phones.', 'lightvision-3d-viewer' ),
			'category'        => 'media',
			'icon'            => 'visibility',
			'keywords'        => [ '3d', 'ar', 'glb', 'model', 'augmented reality' ],
			'supports'        => [ 'align' => [ 'wide', 'full' ], 'html' => false ],
			'attributes'      => self::attributes(),
			'editor_script'   => 'lv3d-block',
			'render_callback' => [ __CLASS__, 'render' ],
		] );
	}

	public static function editor_assets(): void {
		if ( is_admin() ) {
			LV3D_Viewer::enqueue();
		}
	}

	public static function render( array $a ): string {
		$flag = static function ( $v ) {
			return $v === '' || $v === null ? null : $v === '1';
		};
		$pick = static function ( $id, $url ) {
			return $id ? (string) wp_get_attachment_url( (int) $id ) : esc_url_raw( (string) $url, [ 'http', 'https' ] );
		};
		$html = LV3D_Viewer::render( [
			'src'         => $pick( $a['modelId'] ?? 0, $a['modelUrl'] ?? '' ),
			'ios'         => $pick( $a['iosId'] ?? 0, $a['iosUrl'] ?? '' ),
			'poster'      => $pick( $a['posterId'] ?? 0, $a['posterUrl'] ?? '' ),
			'alt'         => $a['alt'] ?? '',
			'ar'          => $flag( $a['ar'] ?? '' ),
			'auto_rotate' => $flag( $a['autoRotate'] ?? '' ),
			'controls'    => $flag( $a['controls'] ?? '' ),
			'height'      => $a['height'] ?? '',
			'background'  => $a['background'] ?? '',
			'ar_text'     => $a['arText'] ?? '',
			'class'       => trim( ( $a['className'] ?? '' ) . ( ! empty( $a['align'] ) ? ' align' . $a['align'] : '' ) ),
		] );
		return $html;
	}
}
