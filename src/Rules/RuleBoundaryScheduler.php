<?php

namespace Glovario\Rules;

use Glovario\Cache\PageCachePurger;
use Glovario\Repository\RuleRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Purges page caches when a dated rule starts or ends.
 *
 * A page cached before a rule's "from" or after-"until" moment would keep the
 * previous value until the cache expired. One single WP-Cron event always
 * points at the next upcoming boundary across all enabled rules.
 */
final class RuleBoundaryScheduler {
	const HOOK      = 'glovario_rule_boundary';
	const CHECK_KEY = 'glovario_rule_boundary_checked';

	private $rules;
	private $pending = false;

	public function __construct( RuleRepository $rules ) {
		$this->rules = $rules;
	}

	public function register() {
		add_action( self::HOOK, array( $this, 'boundary_reached' ) );
		add_action( 'glovario_rules_changed', array( $this, 'queue_reschedule' ) );
		add_action( 'shutdown', array( $this, 'maybe_reschedule' ) );
		add_action( 'admin_init', array( $this, 'ensure_scheduled' ) );
	}

	public static function deactivate( $network_wide ) {
		wp_clear_scheduled_hook( self::HOOK );
		if ( ! $network_wide || ! is_multisite() ) {
			return;
		}

		$current = get_current_blog_id();
		$limit   = 100;
		for ( $offset = 0; ; $offset += $limit ) {
			$sites = get_sites(
				array(
					'fields'       => 'ids',
					'network_id'   => get_current_network_id(),
					'site__not_in' => array( $current ),
					'number'       => $limit,
					'offset'       => $offset,
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( $site );
				try {
					wp_clear_scheduled_hook( self::HOOK );
				} finally {
					restore_current_blog();
				}
			}
			if ( count( $sites ) < $limit ) {
				break;
			}
		}
	}

	public function queue_reschedule() {
		$this->pending = true;
	}

	/**
	 * Reschedule once per request, after bulk imports or reverts finished writing.
	 */
	public function maybe_reschedule() {
		if ( $this->pending ) {
			$this->pending = false;
			$this->reschedule();
		}
	}

	/**
	 * Self-heal when no event exists (rules created before this feature, or a
	 * cleared cron array); checked at most twice a day from the admin.
	 */
	public function ensure_scheduled() {
		if ( wp_next_scheduled( self::HOOK ) || get_transient( self::CHECK_KEY ) ) {
			return;
		}
		set_transient( self::CHECK_KEY, 1, 12 * HOUR_IN_SECONDS );
		$this->reschedule();
	}

	public function boundary_reached() {
		PageCachePurger::purge( 'rule_boundary', array( 'timestamp' => time() ) );
		$this->reschedule();
	}

	public function reschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		$next = $this->next_boundary( time() );
		if ( $next ) {
			wp_schedule_single_event( $next, self::HOOK );
		}
	}

	/**
	 * Earliest moment after $now at which any enabled rule starts or stops matching.
	 *
	 * @param int $now Unix timestamp.
	 * @return int|null
	 */
	public function next_boundary( $now ) {
		$next = null;
		foreach ( $this->rules->all( true ) as $rule ) {
			$date = isset( $rule['conditions']['date'] ) && is_array( $rule['conditions']['date'] ) ? $rule['conditions']['date'] : array();
			$candidates = array();
			if ( ! empty( $date['from'] ) ) {
				$candidates[] = RuleEngine::site_timestamp( $date['from'] );
			}
			$until = empty( $date['until'] ) ? null : RuleEngine::site_timestamp( $date['until'] );
			if ( null !== $until ) {
				// RuleEngine keeps matching through the "until" second itself.
				$candidates[] = $until + 1;
			}
			foreach ( $candidates as $timestamp ) {
				if ( null !== $timestamp && $timestamp > $now && ( null === $next || $timestamp < $next ) ) {
					$next = $timestamp;
				}
			}
		}
		return $next;
	}
}
