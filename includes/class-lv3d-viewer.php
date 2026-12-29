<?php
/**
 * Renders <model-viewer>. Used by the shortcode, the block and WooCommerce.
 * model-viewer (Google, Apache 2.0) is bundled in assets/vendor and loaded only
 * on pages that actually show a viewer.
 */

defined( 'ABSPATH' ) || exit;

class LV3D_Viewer {

	private static $count = 0;

	public static function init(): void {
		add_action( 'init', [ __CLASS__, 'register_assets' ] );
		add_shortcode( 'lv3d', [ __CLASS__, 'shortcode' ] );
		add_filter( 'script_loader_tag', [ __CLASS__, 'module_tag' ], 10, 2 );
	}

	public static function register_assets(): void {
		wp_register_script( 'lv3d-model-viewer', LV3D_URL . 'assets/vendor/model-viewer.min.js', [], '4.0.0', true );
		wp_register_script( 'lv3d-viewer', LV3D_URL . 'assets/js/viewer.js', [], LV3D_VERSION, true );
		wp_register_style( 'lv3d-viewer', LV3D_URL . 'assets/css/viewer.css', [], LV3D_VERSION );

		// Dekodery skompresowanych modeli (Draco, KTX2/Basis) z plików wtyczki zamiast
		// z gstatic.com: strona klienta nie łączy się wtedy z serwerami Google.
		// Włącza się samo, gdy pliki leżą w assets/vendor/draco i assets/vendor/basis.
		$loc = self::decoder_locations();
		if ( $loc ) {
			wp_add_inline_script( 'lv3d-model-viewer', 'customElements.whenDefined("model-viewer").then(function(){var M=customElements.get("model-viewer"),L=' . wp_json_encode( $loc ) . ';for(var k in L){M[k]=L[k];}});', 'before' );
		}
	}

	/** Lokalne dekodery, które są na miejscu (puste = model-viewer bierze je z gstatic.com). */
	public static function decoder_locations(): array {
		$loc = [];
		if ( is_readable( LV3D_PATH . 'assets/vendor/draco/draco_decoder.wasm' ) && is_readable( LV3D_PATH . 'assets/vendor/draco/draco_wasm_wrapper.js' ) ) {
			$loc['dracoDecoderLocation'] = LV3D_URL . 'assets/vendor/draco/';
		}
		if ( is_readable( LV3D_PATH . 'assets/vendor/basis/basis_transcoder.wasm' ) && is_readable( LV3D_PATH . 'assets/vendor/basis/basis_transcoder.js' ) ) {
			$loc['ktx2TranscoderLocation'] = LV3D_URL . 'assets/vendor/basis/';
		}
		return $loc;
	}

	/** model-viewer is an ES module. */
	public static function module_tag( string $tag, string $handle ): string {
		if ( $handle !== 'lv3d-model-viewer' || preg_match( '/<script[^>]*type="module"[^>]*\ssrc=/', $tag ) ) {
			return $tag;
		}
		// Tylko tag z src: przed nim może stać skrypt inline (ustawienie dekoderów), który ma zostać zwykły.
		return preg_replace( '/<script(?![^>]*type=)(?=[^>]*\ssrc=)/', '<script type="module"', $tag, 1 );
	}

	public static function enqueue(): void {
		wp_enqueue_script( 'lv3d-model-viewer' );
		wp_enqueue_script( 'lv3d-viewer' );
		wp_enqueue_style( 'lv3d-viewer' );
	}

	/**
	 * [lv3d src="…glb" ios="…usdz" poster="…jpg" alt="" ar="1" auto_rotate="1"
	 *       controls="1" height="480px" background="#f5f5f5" shadow="1" exposure="1" ar_text=""]
	 * src, ios and poster also accept a Media Library attachment ID.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( [
			'src' => '', 'ios' => '', 'poster' => '', 'alt' => '', 'ar' => null, 'auto_rotate' => null,
			'controls' => null, 'height' => '', 'background' => '', 'shadow' => null, 'exposure' => null, 'ar_text' => '',
		], (array) $atts, 'lv3d' );
		return self::render( [
			'src'         => self::url( $atts['src'] ),
			'ios'         => self::url( $atts['ios'] ),
			'poster'      => self::url( $atts['poster'] ),
			'alt'         => $atts['alt'],
			'ar'          => self::flag( $atts['ar'] ),
			'auto_rotate' => self::flag( $atts['auto_rotate'] ),
			'controls'    => self::flag( $atts['controls'] ),
			'height'      => $atts['height'],
			'background'  => $atts['background'],
			'shadow'      => $atts['shadow'],
			'exposure'    => $atts['exposure'],
			'ar_text'     => $atts['ar_text'],
		] );
	}

	private static function flag( $v ): ?bool {
		if ( $v === null || $v === '' ) {
			return null;
		}
		return ! in_array( strtolower( (string) $v ), [ '0', 'false', 'no', 'off' ], true );
	}

	/** Attachment ID or URL → URL. */
	public static function url( $v ): string {
		$v = trim( (string) $v );
		if ( $v === '' ) {
			return '';
		}
		if ( ctype_digit( $v ) ) {
			return (string) wp_get_attachment_url( (int) $v );
		}
		return esc_url_raw( $v, [ 'http', 'https' ] );
	}

	/**
	 * @param array $o src, ios, poster, alt, ar, auto_rotate, controls, height, background,
	 *                 shadow, exposure, ar_text, class. Missing values use the site defaults.
	 */
	public static function render( array $o ): string {
		$d   = LV3D_Settings::get();
		$src = (string) ( $o['src'] ?? '' );
		if ( $src === '' ) {
			return current_user_can( 'edit_posts' )
				? '<p class="lv3d-missing">' . esc_html__( '3D & AR Viewer: choose a .glb model.', 'lightvision-3d-viewer' ) . '</p>'
				: '';
		}
		self::enqueue();
		self::$count++;

		$pick = static function ( $k ) use ( $o, $d ) {
			return ( isset( $o[ $k ] ) && $o[ $k ] !== null && $o[ $k ] !== '' ) ? $o[ $k ] : $d[ $k ];
		};
		$ar       = (bool) $pick( 'ar' );
		$rotate   = (bool) $pick( 'auto_rotate' );
		$controls = (bool) $pick( 'controls' );
		$height   = LV3D_Settings::css_size( $pick( 'height' ), '480px' );
		$bg       = (string) $pick( 'background' );
		$bg       = $bg === 'transparent' ? 'transparent' : ( sanitize_hex_color( $bg ) ?: '#f5f5f5' );
		$shadow   = max( 0, min( 2, (float) $pick( 'shadow' ) ) );
		$exposure = max( 0.1, min( 3, (float) $pick( 'exposure' ) ) );
		$ar_text  = trim( (string) ( $o['ar_text'] ?? '' ) ) ?: LV3D_Settings::ar_text();
		$alt      = trim( (string) ( $o['alt'] ?? '' ) ) ?: __( '3D model', 'lightvision-3d-viewer' );
		$id       = 'lv3d-' . self::$count;

		$attrs = [
			'id'               => $id,
			'class'            => 'lv3d__mv',
			'src'              => esc_url( $src ),
			'alt'              => esc_attr( $alt ),
			'loading'          => self::$count > 1 ? 'lazy' : 'auto',
			'reveal'           => 'auto',
			'shadow-intensity' => esc_attr( (string) $shadow ),
			'exposure'         => esc_attr( (string) $exposure ),
			'environment-image'=> 'neutral',
			'touch-action'     => 'pan-y',
			'interaction-prompt' => $controls ? 'auto' : 'none',
		];
		if ( ! empty( $o['ios'] ) ) {
			$attrs['ios-src'] = esc_url( (string) $o['ios'] );
		}
		if ( ! empty( $o['poster'] ) ) {
			$attrs['poster'] = esc_url( (string) $o['poster'] );
		}
		$html_attrs = '';
		foreach ( $attrs as $k => $v ) {
			$html_attrs .= ' ' . $k . '="' . $v . '"';
		}
		if ( $controls ) {
			$html_attrs .= ' camera-controls';
		}
		if ( $rotate ) {
			$html_attrs .= ' auto-rotate auto-rotate-delay="1500" rotation-per-second="18deg"';
		}
		if ( $ar ) {
			// webxr first (Android Chrome, best placement), then Scene Viewer, then Quick Look on iOS.
			// Without ios-src, model-viewer builds the USDZ for iPhone in the browser.
			$html_attrs .= ' ar ar-modes="webxr scene-viewer quick-look" ar-scale="fixed"';
		}

		$style = '--lv3d-h:' . $height . ';--lv3d-bg:' . $bg . ';';
		$class = 'lv3d' . ( ! empty( $o['class'] ) ? ' ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $o['class'] ) ) ) : '' );

		ob_start();
		?>
		<figure class="<?php echo esc_attr( $class ); ?>" style="<?php echo esc_attr( $style ); ?>">
			<model-viewer<?php echo $html_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each value escaped above. ?>>
				<div class="lv3d__progress" slot="progress-bar"><span></span></div>
				<?php if ( $ar ) : ?>
					<button type="button" class="lv3d__ar" slot="ar-button">
						<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 2 3 7v10l9 5 9-5V7l-9-5Zm0 2.3 6.6 3.7L12 11.7 5.4 8 12 4.3ZM5 9.7l6 3.4v6.6l-6-3.4V9.7Zm8 10v-6.6l6-3.4v6.6l-6 3.4Z"/></svg>
						<?php echo esc_html( $ar_text ); ?>
					</button>
				<?php endif; ?>
				<div class="lv3d__ar-failed" hidden><?php esc_html_e( 'AR could not start. Try Chrome on Android or Safari on iPhone.', 'lightvision-3d-viewer' ); ?></div>
				<?php if ( $ar ) : ?>
					<?php // Desktop only (viewer.js shows it): overlay in the bottom-right corner of the viewer. ?>
					<div class="lv3d__phone" hidden>
						<div class="lv3d__phone-pop" hidden>
							<p><?php esc_html_e( 'Open this page on your phone to place the product in your room. Copy the link or send it to yourself:', 'lightvision-3d-viewer' ); ?></p>
							<div class="lv3d__phone-row"><input type="text" readonly class="lv3d__phone-url"><button type="button" class="lv3d__phone-copy"><?php esc_html_e( 'Copy', 'lightvision-3d-viewer' ); ?></button></div>
						</div>
						<button type="button" class="lv3d__phone-btn" aria-expanded="false">
							<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm0 3v13h10V5H7Zm4 14.5a1 1 0 1 0 2 0 1 1 0 0 0-2 0Z"/></svg>
							<?php esc_html_e( 'See it in AR on your phone', 'lightvision-3d-viewer' ); ?>
						</button>
					</div>
				<?php endif; ?>
			</model-viewer>
			<?php if ( $d['credit'] ) : ?>
				<figcaption class="lv3d__credit"><?php
					/* translators: %s: link with the brand name */
					printf( esc_html__( '3D viewer by %s', 'lightvision-3d-viewer' ), '<a href="' . esc_url( 0 === strpos( get_locale(), 'pl' ) ? 'https://lightvision.pl/' : 'https://lightvision.pl/en/' ) . '">LightVision</a>' );
				?></figcaption>
			<?php endif; ?>
		</figure>
		<?php
		return (string) ob_get_clean();
	}
}
