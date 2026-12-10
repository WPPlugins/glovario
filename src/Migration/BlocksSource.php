<?php

namespace Glovario\Migration;

defined( 'ABSPATH' ) || exit;

final class BlocksSource extends Source {
	public const NAME = 'Blocks: Reusable Content, Shortcodes & Site Variables';
	public const FILE = 'blocks/blocks.php';
	public const TAGS = array( 'blocks', 'block' );
	public const POST_TYPE = 'wpcmsb_cms_block';
	private $tokens_enabled = null;
	private $saved_tokens = array();

	public function records() {
		$records = array();
		$attributes = array( 'tokens' => '1' === $this->raw_option( 'blocks_variables_everywhere' ) );
		foreach ( array( 'site_title', 'tagline', 'company_name', 'email', 'phone', 'address', 'facebook', 'twitter', 'instagram', 'linkedin', 'youtube' ) as $key ) {
			$value = $this->raw_option( 'blocks_' . $key );
			if ( null !== $value && '' !== $value ) {
				// The source escapes these values as text; never reinterpret them as HTML.
				$records[] = $this->record( $key, $value, ucwords( str_replace( '_', ' ', $key ) ), '', false !== strpos( $value, '<' ) ? 'literal_markup' : false, array(), null, $attributes );
			}
		}
		global $wpdb;
		// Reusable block entities require a block renderer and can carry locale or display rules.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ID, post_title FROM %i WHERE post_type = %s ORDER BY ID LIMIT %d', $wpdb->posts, self::POST_TYPE, self::MAX_RECORDS + 1 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect only external entity identifiers and titles.
		// The scalar settings and reusable-content catalog are separate stores.
		if ( $wpdb->last_error || count( $rows ) > self::MAX_RECORDS ) {
			return $this->dataset_error();
		}
		foreach ( $rows as $row ) {
			$records[] = $this->record( '#' . $row['ID'], null, $row['post_title'], '', 'reusable_block' );
		}
		return $records;
	}

	public function reference( $tag, $attributes ) {
		if ( 'blocks' !== $tag ) {
			return null;
		}
		// "field" applies field-specific URL formatting. Convert only "var".
		$key = $this->attribute( $attributes, 'var' );
		return null === $key ? null : strtolower( $key );
	}

	public function token_prefix() {
		return 'blocks:';
	}

	public function token( $token ) {
		if ( null === $this->tokens_enabled ) {
			$setting = $this->raw_option( 'blocks_variables_everywhere' );
			$this->tokens_enabled = '1' === $setting;
			if ( null !== $setting ) {
				$this->saved_tokens = array();
			}
		}
		if ( ! preg_match( '/^\{\{\s*blocks:([a-z0-9_]{1,40})\s*\}\}$/iD', $token, $parts ) ) {
			return null;
		}
		$key = strtolower( $parts[1] );
		return $this->tokens_enabled || in_array( $key, $this->saved_tokens, true ) ? $key : null;
	}

	public function use_saved_tokens( array $identifiers ) {
		$this->saved_tokens = $identifiers;
	}
}
