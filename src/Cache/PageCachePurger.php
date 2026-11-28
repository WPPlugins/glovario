<?php

namespace Glovario\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Purges the full-page caches Glovario knows how to address.
 */
final class PageCachePurger {
	/**
	 * Purge supported page caches and let other caches react.
	 *
	 * @param string $reason Machine-readable reason: locale_settings, rule_boundary, or content_changed.
	 * @param array  $data   Reason-specific details.
	 */
	public static function purge( $reason, $data = array() ) {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's documented API action.

		/**
		 * Fires after Glovario purged the page caches it supports (WP Super Cache,
		 * W3 Total Cache, LiteSpeed Cache). Use it to purge any other cache.
		 *
		 * @param string $reason locale_settings when the standalone-locale configuration or the site-wide flag
		 *                       changed, rule_boundary when a dated rule started or ended,
		 *                       content_changed when variables or rules were saved or deleted.
		 * @param array  $data   Reason-specific details.
		 */
		do_action( 'glovario_page_cache_purged', $reason, $data );
	}
}
