<?php

namespace Glovario\Migration;

defined( 'ABSPATH' ) || exit;

final class CustomGlobalVariablesSource extends Source {
	public const NAME = 'Custom Global Variables';
	public const FILE = 'custom-global-variables/custom-global-variables.php';
	public const TAGS = array( 'cgv' );

	public function records() {
		// This file is shared by the network. A site administrator cannot import it.
		if ( is_multisite() ) {
			return new \WP_Error( 'migration_shared_source', __( 'This source uses shared storage. Import is unavailable on multisite.', 'glovario' ) );
		}
		$directory = WP_CONTENT_DIR . '/custom-global-variables';
		if ( ! defined( 'AUTH_KEY' ) || ! is_string( AUTH_KEY ) || '' === AUTH_KEY ) {
			return is_dir( $directory ) ? $this->dataset_error() : array();
		}
		$path = $directory . '/' . md5( AUTH_KEY ) . '.json';
		if ( ! file_exists( $path ) ) {
			return array();
		}
		if ( is_link( $path ) || is_link( dirname( $path ) ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->dataset_error();
		}
		$json = file_get_contents( $path, false, null, 0, 2 * MB_IN_BYTES + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local read of the source plugin's fixed data file.
		if ( '' === $json ) {
			return array();
		}
		$data = is_string( $json ) && strlen( $json ) <= 2 * MB_IN_BYTES ? json_decode( $json, true, 8 ) : null;
		// The verified releases save a flat name-to-value dictionary. A versioned
		// wrapper with a nested dictionary is a different storage format.
		if ( ! is_array( $data ) || count( $data ) > self::MAX_RECORDS ||
			( ( isset( $data['schema'] ) || isset( $data['schema_version'] ) || isset( $data['version'] ) ) && ( is_array( $data['variables'] ?? null ) || is_array( $data['items'] ?? null ) || is_array( $data['data'] ?? null ) ) ) ) {
			return $this->dataset_error();
		}
		$records = array();
		foreach ( $data as $key => $value ) {
			$records[] = $this->record( $key, $value );
		}
		return $records;
	}

	public function reference( $tag, $attributes ) {
		return preg_match( '/^\s+([a-zA-Z0-9_-]+)\s*$/D', $attributes, $parts ) ? $parts[1] : null;
	}
}
