<?php
/**
 * WooCommerce: a "3D model" box in the product editor and the viewer on the product page.
 */

defined( 'ABSPATH' ) || exit;

class LV3D_Woo {

	const META = '_lv3d';

	public static function init(): void {
		add_action( 'add_meta_boxes', [ __CLASS__, 'meta_box' ] );
		add_action( 'save_post_product', [ __CLASS__, 'save' ], 10, 2 );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_assets' ] );
		add_action( 'wp', [ __CLASS__, 'hook_display' ] );
	}

	public static function data( int $product_id ): array {
		$d = get_post_meta( $product_id, self::META, true );
		return wp_parse_args( is_array( $d ) ? $d : [], [ 'model' => 0, 'ios' => 0, 'poster' => 0, 'ar' => '' ] );
	}

	// ── Editor ───────────────────────────────────────────────────────────────

	public static function meta_box(): void {
		add_meta_box( 'lv3d-product', __( '3D model & AR', 'lightvision-3d-viewer' ), [ __CLASS__, 'box' ], 'product', 'side', 'default' );
	}

	public static function admin_assets( string $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || get_post_type() !== 'product' ) {
			return;
		}
		wp_enqueue_media();
		$deps = LV3D_Converter::enqueue_modal() ? [ 'jquery', 'lv3d-convert-launcher' ] : [ 'jquery' ];
		wp_enqueue_script( 'lv3d-product', LV3D_URL . 'assets/js/product-admin.js', $deps, LV3D_VERSION, true );
		wp_localize_script( 'lv3d-product', 'LV3D_PRODUCT', [
			'choose' => __( 'Choose file', 'lightvision-3d-viewer' ),
			'use'    => __( 'Use this file', 'lightvision-3d-viewer' ),
		] );
	}

	public static function box( WP_Post $post ): void {
		$d = self::data( $post->ID );
		wp_nonce_field( 'lv3d_save', 'lv3d_nonce' );
		$field = static function ( string $key, string $label, string $type, string $help = '' ) use ( $d ) {
			$id  = (int) $d[ $key ];
			$url = $id ? (string) wp_get_attachment_url( $id ) : '';
			?>
			<div class="lv3d-field" data-type="<?php echo esc_attr( $type ); ?>" data-key="<?php echo esc_attr( $key ); ?>">
				<p><strong><?php echo esc_html( $label ); ?></strong><?php if ( $help ) : ?><br><small><?php echo esc_html( $help ); ?></small><?php endif; ?></p>
				<input type="hidden" name="lv3d[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $id ); ?>">
				<p class="lv3d-field__name" style="word-break:break-all"><?php echo $url ? esc_html( wp_basename( $url ) ) : '&ndash;'; ?></p>
				<?php if ( $type === 'model' && $key === 'model' && current_user_can( 'upload_files' ) ) : ?>
					<button type="button" class="button button-primary lv3d-upload"><?php esc_html_e( 'Upload 3D model', 'lightvision-3d-viewer' ); ?></button>
					<button type="button" class="button lv3d-pick"><?php esc_html_e( 'Media Library', 'lightvision-3d-viewer' ); ?></button>
					<p><small><?php esc_html_e( 'GLB, FBX, OBJ, 3DS, STL, DAE or ZIP', 'lightvision-3d-viewer' ); ?></small></p>
				<?php else : ?>
					<button type="button" class="button lv3d-pick"><?php esc_html_e( 'Choose', 'lightvision-3d-viewer' ); ?></button>
				<?php endif; ?>
				<button type="button" class="button-link lv3d-clear" <?php echo $id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'lightvision-3d-viewer' ); ?></button>
			</div>
			<?php
		};
		$field( 'model', __( '3D model', 'lightvision-3d-viewer' ), 'model' );
		$field( 'poster', __( 'Poster image', 'lightvision-3d-viewer' ), 'image', __( 'Optional. By default the product image is used.', 'lightvision-3d-viewer' ) );
		$field( 'ios', __( 'iPhone file (.usdz)', 'lightvision-3d-viewer' ), 'model', __( 'Optional. Created automatically when empty.', 'lightvision-3d-viewer' ) );
		?>
		<p><label><?php esc_html_e( 'AR button', 'lightvision-3d-viewer' ); ?>
			<select name="lv3d[ar]">
				<option value="" <?php selected( $d['ar'], '' ); ?>><?php esc_html_e( 'Site default', 'lightvision-3d-viewer' ); ?></option>
				<option value="1" <?php selected( $d['ar'], '1' ); ?>><?php esc_html_e( 'On', 'lightvision-3d-viewer' ); ?></option>
				<option value="0" <?php selected( $d['ar'], '0' ); ?>><?php esc_html_e( 'Off', 'lightvision-3d-viewer' ); ?></option>
			</select></label></p>
		<?php
	}

	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['lv3d_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lv3d_nonce'] ) ), 'lv3d_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in  = isset( $_POST['lv3d'] ) && is_array( $_POST['lv3d'] ) ? wp_unslash( $_POST['lv3d'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		$out = [
			'model'  => absint( $in['model'] ?? 0 ),
			'ios'    => absint( $in['ios'] ?? 0 ),
			'poster' => absint( $in['poster'] ?? 0 ),
			'ar'     => in_array( $in['ar'] ?? '', [ '0', '1' ], true ) ? $in['ar'] : '',
		];
		if ( ! $out['model'] && ! $out['ios'] && ! $out['poster'] && $out['ar'] === '' ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		update_post_meta( $post_id, self::META, $out );
	}

	// ── Product page ─────────────────────────────────────────────────────────

	public static function hook_display(): void {
		if ( ! is_product() ) {
			return;
		}
		switch ( LV3D_Settings::get( 'woo_position' ) ) {
			case 'summary':
				add_action( 'woocommerce_single_product_summary', [ __CLASS__, 'output' ], 35 );
				break;
			case 'tab':
				add_filter( 'woocommerce_product_tabs', [ __CLASS__, 'tab' ] );
				break;
			default:
				add_action( 'woocommerce_product_thumbnails', [ __CLASS__, 'output' ], 30 );
		}
	}

	public static function html( int $product_id ): string {
		$d = self::data( $product_id );
		if ( ! $d['model'] ) {
			return '';
		}
		$poster = $d['poster'] ?: (int) get_post_thumbnail_id( $product_id );
		$size   = apply_filters( 'lv3d_poster_size', 'woocommerce_single' );
		return LV3D_Viewer::render( [
			'src'    => (string) wp_get_attachment_url( (int) $d['model'] ),
			'ios'    => $d['ios'] ? (string) wp_get_attachment_url( (int) $d['ios'] ) : '',
			'poster' => $poster ? (string) wp_get_attachment_image_url( $poster, $size ) : '',
			'alt'    => get_the_title( $product_id ),
			'ar'     => $d['ar'] === '' ? null : $d['ar'] === '1',
			'class'  => 'lv3d--product',
		] );
	}

	public static function output(): void {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo self::html( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in LV3D_Viewer::render().
		}
	}

	public static function tab( array $tabs ): array {
		global $product;
		if ( $product instanceof WC_Product && self::data( $product->get_id() )['model'] ) {
			$tabs['lv3d'] = [
				'title'    => __( '3D & AR', 'lightvision-3d-viewer' ),
				'priority' => 15,
				'callback' => [ __CLASS__, 'output' ],
			];
		}
		return $tabs;
	}
}
