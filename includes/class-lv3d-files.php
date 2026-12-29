<?php
/**
 * Upload support for 3D files: GLB, glTF and USDZ.
 * WordPress blocks them by default because they are not on the MIME list
 * and finfo reports them as application/octet-stream or zip.
 */

defined( 'ABSPATH' ) || exit;

class LV3D_Files {

	const TYPES = [
		'glb'  => 'model/gltf-binary',
		'gltf' => 'model/gltf+json',
		'usdz' => 'model/vnd.usdz+zip',
	];

	public static function init(): void {
		add_filter( 'upload_mimes', [ __CLASS__, 'mimes' ] );
		// Late priority: also overrides filters that accept these extensions without looking inside.
		add_filter( 'wp_check_filetype_and_ext', [ __CLASS__, 'check' ], 99, 4 );
	}

	public static function mimes( array $mimes ): array {
		if ( ! current_user_can( 'upload_files' ) ) {
			return $mimes;
		}
		return array_merge( $mimes, self::TYPES );
	}

	/** GLB, glTF and USDZ pass only when the file content matches the format it claims. */
	public static function check( array $data, string $file, string $filename, $mimes ): array {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( ! isset( self::TYPES[ $ext ] ) ) {
			return $data;
		}
		if ( ! self::looks_valid( $file, $ext ) ) {
			return [ 'ext' => false, 'type' => false, 'proper_filename' => false ];
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return $data;   // other plugins decide for their own upload forms
		}
		return [ 'ext' => $ext, 'type' => self::TYPES[ $ext ], 'proper_filename' => $data['proper_filename'] ?? false ];
	}

	private static function looks_valid( string $file, string $ext ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$h = @fopen( $file, 'rb' );
		if ( ! $h ) {
			return false;
		}
		$head = (string) fread( $h, 64 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		switch ( $ext ) {
			case 'glb':
				return strncmp( $head, 'glTF', 4 ) === 0;
			case 'usdz':
				return strncmp( $head, "PK\x03\x04", 4 ) === 0;
			case 'gltf':
				return strpos( ltrim( $head ), '{' ) === 0;
		}
		return false;
	}

	public static function is_model( string $url ): bool {
		$ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		return in_array( $ext, [ 'glb', 'gltf' ], true );
	}
}
