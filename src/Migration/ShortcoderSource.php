<?php

namespace Glovario\Migration;

defined( 'ABSPATH' ) || exit;

final class ShortcoderSource extends Source {
	public const NAME = 'Shortcoder';
	public const FILE = 'shortcoder/shortcoder.php';
	public const TAGS = array( 'sc' );
	public const POST_TYPE = 'shortcoder';

	public function records() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ID, post_name, post_title, post_status, CASE WHEN OCTET_LENGTH(post_content) <= %d THEN post_content END AS post_content FROM %i WHERE post_type = %s ORDER BY ID LIMIT %d', self::MAX_VALUE_BYTES, $wpdb->posts, self::POST_TYPE, self::MAX_RECORDS + 1 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Query an external post type even when unregistered, bounding the body in SQL.
		if ( $wpdb->last_error || count( $rows ) > self::MAX_RECORDS || ( ! $rows && $this->raw_option( 'shortcoder_data' ) ) ) {
			return $this->dataset_error();
		}
		$records = array();
		foreach ( array_chunk( $rows, 50 ) as $chunk ) {
			$metadata = $this->metadata( array_column( $chunk, 'ID' ) );
			foreach ( $chunk as $row ) {
				$id = (int) $row['ID'];
				$meta = $metadata[ $id ];
				$restricted = 'publish' !== $row['post_status'] || null === $meta || count( $meta ) > 30;
				$description = '';
				foreach ( $meta ?? array() as $key => $value ) {
					if ( null === $value ) {
						$restricted = true;
					} elseif ( '_sc_description' === $key ) {
						$description = $value;
					} elseif ( '_sc_allowed_devices' === $key ) {
						$restricted = $restricted || ! in_array( $value, array( '', 'all' ), true );
					} elseif ( in_array( $key, array( '_sc_disable_sc', '_sc_disable_admin', '_sc_execute_blocks' ), true ) ) {
						$restricted = $restricted || ! in_array( $value, array( '', 'no' ), true );
					} elseif ( ! in_array( $key, array( '_sc_editor', '_sc_migrated' ), true ) ) {
						$restricted = true;
					}
				}
				$records[] = $this->record( $row['post_name'], $row['post_content'], $row['post_title'], $description, $restricted, array( '#' . $id ), $id );
			}
		}
		return $records;
	}

	private function metadata( array $ids ) {
		global $wpdb;
		$limit = 30 * count( $ids );
		$markers = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// Avoid automatic deserialization, preserve bounded descriptions, and read
		// short flags only. Refuse an incomplete batch rather than missing a restriction.
		$query = "SELECT post_id, meta_key, CASE WHEN OCTET_LENGTH(meta_value) <= IF(meta_key = %s, %d, 255) THEN meta_value END AS meta_value FROM %i WHERE post_id IN ($markers) AND meta_key LIKE %s ORDER BY meta_id LIMIT %d";
		$args = array_merge( array( '_sc_description', self::MAX_VALUE_BYTES, $wpdb->postmeta ), $ids, array( $wpdb->esc_like( '_sc_' ) . '%', $limit + 1 ) );
		$rows = $wpdb->get_results( $wpdb->prepare( $query, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Source metadata read in bounded groups; SQL varies only in the number of placeholders.
		if ( $wpdb->last_error || count( $rows ) > $limit ) {
			return array_fill_keys( $ids, null );
		}
		$grouped = array_fill_keys( $ids, array() );
		foreach ( $rows as $row ) {
			$id = $row['post_id'];
			$key = $row['meta_key'];
			$grouped[ $id ][ $key ] = array_key_exists( $key, $grouped[ $id ] ) ? null : $row['meta_value'];
		}
		return $grouped;
	}

	public function reference( $tag, $attributes ) {
		$id = $this->attribute( $attributes, 'sc_id' );
		if ( null !== $id && ctype_digit( $id ) ) {
			return '#' . (int) $id;
		}
		return $this->attribute( $attributes, 'name' );
	}
}
