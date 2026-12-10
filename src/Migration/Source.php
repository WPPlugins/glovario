<?php

namespace Glovario\Migration;

defined( 'ABSPATH' ) || exit;

/** Source adapters read data without loading or calling the source plugin. */
abstract class Source {
	const MAX_RECORDS = 1000;
	const MAX_VALUE_BYTES = 16384;

	public const NAME = '';
	public const FILE = '';
	public const TAGS = array();
	public const POST_TYPE = '';

	abstract public function records();

	/**
	 * Return the source identifier only for an unambiguous supported invocation.
	 *
	 * @param string $tag        Shortcode name.
	 * @param string $attributes Raw shortcode arguments.
	 * @return string|null
	 */
	abstract public function reference( $tag, $attributes );

	public function token( $token ) {
		return null;
	}

	public function token_prefix() {
		return '';
	}

	/**
	 * Identify an unsupported invocation for the report only, never for rewriting.
	 *
	 * @param string $tag        Shortcode name.
	 * @param string $attributes Raw arguments, which are not stored in the report.
	 * @return string|null
	 */
	public function report_identifier( $tag, $attributes ) {
		$names = array( 'slug', 'name', 'var' );
		if ( 'sc' === $tag ) {
			$names = array( 'name', 'sc_id' );
		} elseif ( 'block' === $tag ) {
			$names = array( 'id' );
		} elseif ( 'blocks' === $tag ) {
			$names = array( 'var', 'field' );
		} elseif ( 'cgv' === $tag ) {
			return preg_match( '/^\s+([a-zA-Z0-9_-]{1,60})(?=\s|$)/D', $attributes, $match ) ? $match[1] : null;
		}
		$parsed = (array) shortcode_parse_atts( $attributes );
		$found = array_intersect_key( $parsed, array_fill_keys( $names, true ) );
		if ( 1 !== count( $found ) ) {
			return null;
		}
		$key = key( $found );
		$value = $found[ $key ];
		return in_array( $key, array( 'id', 'sc_id' ), true ) && ctype_digit( $value ) ? '#' . $value : $value;
	}

	protected function record( $id, $value, $label = '', $description = '', $review = false, $aliases = array(), $original_id = null, $attributes = array() ) {
		return array(
			'id'          => (string) $id,
			'value'       => $value,
			'label'       => '' === $label ? (string) $id : $label,
			'description' => $description,
			'review'      => $review,
			'aliases'     => $aliases,
			'original_id' => (string) ( $original_id ?? $id ),
			'attributes'  => $attributes,
		);
	}

	public function dataset_error() {
		return new \WP_Error( 'migration_source_format', __( 'The source data is unreadable, too large, or uses an unrecognized format.', 'glovario' ) );
	}

	protected function attribute( $attributes, $name ) {
		$pattern = '/^\s+' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([a-zA-Z0-9_-]+)"|\x27([a-zA-Z0-9_-]+)\x27|([a-zA-Z0-9_-]+))\s*$/D';
		if ( ! preg_match( $pattern, $attributes, $parts, PREG_UNMATCHED_AS_NULL ) ) {
			return null;
		}
		return $parts[1] ?? $parts[2] ?? $parts[3];
	}

	protected function raw_option( $key ) {
		global $wpdb;
		// Read a bounded string without running option filters or unserializing source values.
		return $wpdb->get_var( $wpdb->prepare( 'SELECT LEFT(option_value, %d) FROM %i WHERE option_name = %s', self::MAX_VALUE_BYTES + 1, $wpdb->options, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh snapshot of an external option.
	}
}
