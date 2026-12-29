<?php
/**
 * Settings → 3D & AR Viewer. Site-wide defaults for every viewer.
 */

defined( 'ABSPATH' ) || exit;

class LV3D_Settings {

	const OPTION = 'lv3d_settings';

	public static function defaults(): array {
		return [
			'ar'            => 1,
			'auto_rotate'   => 1,
			'controls'      => 1,
			'height'        => '480px',
			'background'    => '#f5f5f5',
			'shadow'        => 1,
			'exposure'      => 1,
			'ar_text'       => '',
			'woo_position'  => 'gallery',
			'credit'        => 0,
		];
	}

	public static function get( ?string $key = null ) {
		$s = wp_parse_args( (array) get_option( self::OPTION, [] ), self::defaults() );
		return $key === null ? $s : ( $s[ $key ] ?? null );
	}

	public static function ar_text(): string {
		$t = trim( (string) self::get( 'ar_text' ) );
		return $t !== '' ? $t : __( 'View in your space', 'lightvision-3d-viewer' );
	}

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_init', [ __CLASS__, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
	}

	public static function assets( string $hook ): void {
		if ( 'settings_page_lv3d' === $hook ) {
			wp_enqueue_style( 'lv3d-admin', LV3D_URL . 'assets/css/admin.css', [], LV3D_VERSION );
		}
	}

	public static function menu(): void {
		add_options_page(
			__( '3D & AR Viewer', 'lightvision-3d-viewer' ),
			__( '3D & AR Viewer', 'lightvision-3d-viewer' ),
			'manage_options', 'lv3d', [ __CLASS__, 'page' ]
		);
	}

	public static function register(): void {
		register_setting( 'lv3d', self::OPTION, [
			'type'              => 'array',
			'sanitize_callback' => [ __CLASS__, 'sanitize' ],
			'default'           => self::defaults(),
		] );
	}

	public static function sanitize( $in ): array {
		$in  = is_array( $in ) ? $in : [];
		$d   = self::defaults();
		$out = [];
		foreach ( [ 'ar', 'auto_rotate', 'controls', 'credit' ] as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$out['height']       = self::css_size( $in['height'] ?? '', $d['height'] );
		$out['background']   = sanitize_hex_color( $in['background'] ?? '' ) ?: ( ( $in['background'] ?? '' ) === 'transparent' ? 'transparent' : $d['background'] );
		$out['shadow']       = max( 0, min( 2, (float) ( $in['shadow'] ?? 1 ) ) );
		$out['exposure']     = max( 0.1, min( 3, (float) ( $in['exposure'] ?? 1 ) ) );
		$out['ar_text']      = sanitize_text_field( $in['ar_text'] ?? '' );
		$out['woo_position'] = in_array( $in['woo_position'] ?? '', [ 'gallery', 'summary', 'tab' ], true ) ? $in['woo_position'] : 'gallery';
		return $out;
	}

	/** Height like 480px, 60vh or 100%. Anything else falls back to the default. */
	public static function css_size( $v, string $fallback ): string {
		$v = trim( (string) $v );
		if ( preg_match( '/^\d{1,4}$/', $v ) ) {
			return $v . 'px';
		}
		return preg_match( '/^\d{1,4}(\.\d+)?(px|vh|em|rem|%)$/', $v ) ? $v : $fallback;
	}

	/**
	 * Link to LightVision in the site's language: Polish sites get the Polish page.
	 * 'configurator' opens the configurator page, 'modeling' its 3D models section.
	 */
	public static function lv_url( string $what, string $medium, string $campaign, string $locale = '' ): string {
		$pl     = 0 === strpos( $locale ? $locale : get_user_locale(), 'pl' );
		$base   = $pl ? 'https://lightvision.pl/konfiguratory-3d/' : 'https://lightvision.pl/en/3d-product-configurator/';
		$anchor = 'modeling' === $what ? ( $pl ? '#modele-3d' : '#3d-models' ) : '';
		return $base . '?utm_source=wp-plugin&utm_medium=' . rawurlencode( $medium ) . '&utm_campaign=' . rawurlencode( $campaign ) . $anchor;
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = self::get();
		$n   = self::OPTION;
		$cta = self::lv_url( 'configurator', 'settings', 'lv3d-viewer' );
		?>
		<div class="wrap lv3d-admin">
			<h1><?php esc_html_e( '3D & AR Viewer', 'lightvision-3d-viewer' ); ?></h1>
			<div class="lv3d-admin__cols">
				<form method="post" action="options.php" class="lv3d-admin__main">
					<?php settings_fields( 'lv3d' ); ?>
					<h2><?php esc_html_e( 'Defaults for every viewer', 'lightvision-3d-viewer' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Each block, shortcode or product can override these.', 'lightvision-3d-viewer' ); ?></p>
					<table class="form-table" role="presentation">
						<tr><th scope="row"><?php esc_html_e( 'Augmented reality', 'lightvision-3d-viewer' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[ar]" value="1" <?php checked( $s['ar'] ); ?>> <?php esc_html_e( 'Show the AR button on phones and tablets', 'lightvision-3d-viewer' ); ?></label></td></tr>
						<tr><th scope="row"><label for="lv3d-ar-text"><?php esc_html_e( 'AR button text', 'lightvision-3d-viewer' ); ?></label></th>
							<td><input id="lv3d-ar-text" class="regular-text" name="<?php echo esc_attr( $n ); ?>[ar_text]" value="<?php echo esc_attr( $s['ar_text'] ); ?>" placeholder="<?php esc_attr_e( 'View in your space', 'lightvision-3d-viewer' ); ?>"></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Interaction', 'lightvision-3d-viewer' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[controls]" value="1" <?php checked( $s['controls'] ); ?>> <?php esc_html_e( 'Let visitors rotate and zoom', 'lightvision-3d-viewer' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[auto_rotate]" value="1" <?php checked( $s['auto_rotate'] ); ?>> <?php esc_html_e( 'Rotate slowly until touched', 'lightvision-3d-viewer' ); ?></label></td></tr>
						<tr><th scope="row"><label for="lv3d-height"><?php esc_html_e( 'Height', 'lightvision-3d-viewer' ); ?></label></th>
							<td><input id="lv3d-height" class="small-text" style="width:8em" name="<?php echo esc_attr( $n ); ?>[height]" value="<?php echo esc_attr( $s['height'] ); ?>"> <span class="description">480px, 60vh…</span></td></tr>
						<tr><th scope="row"><label for="lv3d-bg"><?php esc_html_e( 'Background', 'lightvision-3d-viewer' ); ?></label></th>
							<td><input id="lv3d-bg" class="small-text" style="width:8em" name="<?php echo esc_attr( $n ); ?>[background]" value="<?php echo esc_attr( $s['background'] ); ?>"> <span class="description"><?php esc_html_e( 'Hex colour or "transparent"', 'lightvision-3d-viewer' ); ?></span></td></tr>
						<tr><th scope="row"><label for="lv3d-shadow"><?php esc_html_e( 'Shadow', 'lightvision-3d-viewer' ); ?></label></th>
							<td><input id="lv3d-shadow" type="number" min="0" max="2" step="0.1" class="small-text" name="<?php echo esc_attr( $n ); ?>[shadow]" value="<?php echo esc_attr( $s['shadow'] ); ?>"></td></tr>
						<tr><th scope="row"><label for="lv3d-exposure"><?php esc_html_e( 'Brightness', 'lightvision-3d-viewer' ); ?></label></th>
							<td><input id="lv3d-exposure" type="number" min="0.1" max="3" step="0.1" class="small-text" name="<?php echo esc_attr( $n ); ?>[exposure]" value="<?php echo esc_attr( $s['exposure'] ); ?>"></td></tr>
						<?php if ( class_exists( 'WooCommerce' ) ) : ?>
						<tr><th scope="row"><label for="lv3d-woo"><?php esc_html_e( 'WooCommerce product page', 'lightvision-3d-viewer' ); ?></label></th>
							<td><select id="lv3d-woo" name="<?php echo esc_attr( $n ); ?>[woo_position]">
								<option value="gallery" <?php selected( $s['woo_position'], 'gallery' ); ?>><?php esc_html_e( 'Below the product images', 'lightvision-3d-viewer' ); ?></option>
								<option value="summary" <?php selected( $s['woo_position'], 'summary' ); ?>><?php esc_html_e( 'Below the add to cart button', 'lightvision-3d-viewer' ); ?></option>
								<option value="tab" <?php selected( $s['woo_position'], 'tab' ); ?>><?php esc_html_e( 'In a separate "3D & AR" tab', 'lightvision-3d-viewer' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Add the model in the product editor, in the "3D model" box.', 'lightvision-3d-viewer' ); ?></p></td></tr>
						<?php endif; ?>
						<tr><th scope="row"><?php esc_html_e( 'Credit link', 'lightvision-3d-viewer' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[credit]" value="1" <?php checked( $s['credit'] ); ?>> <?php esc_html_e( 'Show a small "3D viewer by LightVision" link under the viewer', 'lightvision-3d-viewer' ); ?></label>
								<p class="description"><?php esc_html_e( 'Optional and off by default. Thank you if you turn it on.', 'lightvision-3d-viewer' ); ?></p></td></tr>
					</table>
					<?php submit_button(); ?>

					<h2><?php esc_html_e( 'How to use', 'lightvision-3d-viewer' ); ?></h2>
					<ol>
						<li><?php esc_html_e( 'Upload a .glb file to the Media Library (optionally a .usdz for iPhone, otherwise it is created automatically).', 'lightvision-3d-viewer' ); ?>
							<?php if ( current_user_can( 'upload_files' ) ) : ?><br><?php esc_html_e( 'Model in FBX, OBJ, 3DS, STL or DAE?', 'lightvision-3d-viewer' ); ?> <a href="<?php echo esc_url( LV3D_Converter::url() ); ?>"><?php esc_html_e( 'Convert it to .glb', 'lightvision-3d-viewer' ); ?></a><?php endif; ?></li>
						<li><?php esc_html_e( 'Add the "3D & AR Viewer" block, or use the shortcode:', 'lightvision-3d-viewer' ); ?><br><code>[lv3d src="https://…/chair.glb" poster="https://…/chair.jpg" height="500px"]</code></li>
						<li><?php esc_html_e( 'On a phone, tap the AR button to place the product in your room.', 'lightvision-3d-viewer' ); ?></li>
					</ol>
				</form>

				<aside class="lv3d-admin__side">
					<div class="lv3d-admin__card">
						<h3><?php esc_html_e( 'Need more than a viewer?', 'lightvision-3d-viewer' ); ?></h3>
						<p><?php esc_html_e( 'LightVision builds 3D product configurators: colours, materials and sizes chosen live, price updated as the customer clicks, AR, enquiry form and a sales panel with statistics.', 'lightvision-3d-viewer' ); ?></p>
						<p><a class="button button-primary" href="<?php echo esc_url( $cta ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See configurator examples', 'lightvision-3d-viewer' ); ?></a></p>
					</div>
					<div class="lv3d-admin__card">
						<h3><?php esc_html_e( 'No 3D model yet?', 'lightvision-3d-viewer' ); ?></h3>
						<p><?php esc_html_e( 'We model furniture, lamps and other products from drawings or photos, ready for the web and AR.', 'lightvision-3d-viewer' ); ?></p>
						<p><a href="<?php echo esc_url( self::lv_url( 'modeling', 'settings', 'lv3d-modeling' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ask about 3D modelling', 'lightvision-3d-viewer' ); ?> →</a></p>
					</div>
				</aside>
			</div>
		</div>
		<?php
	}
}
