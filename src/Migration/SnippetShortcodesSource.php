<?php

namespace Glovario\Migration;

defined( 'ABSPATH' ) || exit;

final class SnippetShortcodesSource extends Source {
	public const NAME = 'Snippet Shortcodes';
	public const FILE = 'shortcode-variables/shortcode-variables.php';
	public const TAGS = array( 'sv', 'shortcode-variables', 's-var' );

	public function records() {
		global $wpdb;
		if ( is_multisite() ) {
			return new \WP_Error( 'migration_shared_source', __( 'This source uses shared storage. Import is unavailable on multisite.', 'glovario' ) );
		}
		$table = $wpdb->prefix . 'SH_CD_SHORTCODES';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect a known source table without loading the external plugin or caching its data.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return array();
		}
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		$conditions = array( 'disabled', 'multisite', 'header', 'footer', 'roles', 'visibility_start', 'visibility_end', 'target_pages', 'device_type' );
		$expected = array_merge( $conditions, array( 'id', 'slug', 'data', 'previous_slug', 'editor', 'render_count' ) );
		if ( $wpdb->last_error || array_diff( $columns, $expected ) || array_diff( array( 'id', 'slug', 'data', 'disabled' ), $columns ) ) {
			return $this->dataset_error();
		}
		$present = array_intersect( $conditions, $columns );
		$fields = str_repeat( ', LEFT(%i, 1024) AS %i', count( $present ) );
		$args = array( self::MAX_VALUE_BYTES );
		foreach ( $present as $field ) {
			$args[] = $field;
			$args[] = $field;
		}
		$args[] = $table;
		$args[] = self::MAX_RECORDS + 1;
		$sql = "SELECT id, slug, CASE WHEN OCTET_LENGTH(data) <= %d THEN data END AS data $fields FROM %i ORDER BY id LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only the number of identifier placeholders varies.
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->last_error || count( $rows ) > self::MAX_RECORDS ) {
			return $this->dataset_error();
		}
		$records = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $row['slug'], $row['id'] ) || ! array_key_exists( 'data', $row ) || ! array_key_exists( 'disabled', $row ) ) {
				return $this->dataset_error();
			}
			$restricted = false;
			foreach ( array( 'disabled', 'multisite', 'header', 'footer', 'roles', 'visibility_start', 'visibility_end', 'target_pages' ) as $field ) {
				$value = $row[ $field ] ?? '';
				$restricted = $restricted || ! in_array( $value, array( '', '0', 0, "\0", '[]', '0000-00-00 00:00:00' ), true );
			}
			if ( isset( $row['device_type'] ) ) {
				$devices = json_decode( $row['device_type'], true );
				$restricted = $restricted || ! is_array( $devices ) || count( $devices ) !== 3 || (bool) array_diff( array( 'desktop', 'mobile', 'tablet' ), $devices );
			}
			$review = $restricted ? true : ( in_array( $row['data'], array( null, '' ), true ) ? 'format' : false );
			$records[] = $this->record( $row['slug'], is_string( $row['data'] ) ? stripslashes( $row['data'] ) : null, '', '', $review, array(), $row['id'] );
		}
		return $records;
	}

	public function reference( $tag, $attributes ) {
		return $this->attribute( $attributes, 'slug' );
	}
}
