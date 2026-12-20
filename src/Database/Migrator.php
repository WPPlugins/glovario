<?php

namespace Glovario\Database;

defined( 'ABSPATH' ) || exit;

final class Migrator {
	const OPTION = 'glovario_db_version';
	const RETRY = 'glovario_schema_retry_after';

	public static function activate() {
		$result = self::migrate();
		if ( null === $result ) {
			// Reuse the WordPress updater's translated lock message.
			wp_die( esc_html__( 'Another update is currently in progress.', 'default' ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- This message belongs to WordPress core.
		}
		if ( ! $result ) {
			wp_die( esc_html( self::failure_message() ) );
		}
	}

	public static function maybe_upgrade() {
		if ( GLOVARIO_DB_VERSION === get_option( self::OPTION ) ) {
			return;
		}
		// A busy worker is already checking the schema. Let public requests continue.
		if ( (int) get_option( self::RETRY ) <= time() && false !== self::migrate( true ) ) {
			return;
		}
		add_action( 'admin_notices', array( self::class, 'failure_notice' ) );
		add_action( 'network_admin_notices', array( self::class, 'failure_notice' ) );
	}

	public static function failure_notice() {
		if ( current_user_can( 'activate_plugins' ) ) {
			wp_admin_notice( esc_html( self::failure_message() ), array( 'type' => 'error' ) );
		}
	}

	private static function failure_message() {
		/* translators: Glovario is the product name; do not translate it. */
		return __( 'Glovario could not prepare its database tables. Ask your host to allow the WordPress database user to create and alter tables and indexes, then try again.', 'glovario' );
	}

	/**
	 * Run schema changes on one database connection per site.
	 *
	 * @param bool $automatic Whether this is a lazy upgrade rather than an explicit setup.
	 * @return bool|null Whether setup succeeded. Null means another connection holds the lock.
	 */
	public static function migrate( $automatic = false ) {
		global $wpdb;

		// Named locks are scoped to the database server and released on disconnect.
		$lock       = 'glovario_schema_' . md5( DB_NAME . '|' . $wpdb->options );
		$suppressed = $wpdb->suppress_errors();
		$acquired   = false;
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks are connection-specific and cannot be cached.
			$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $lock, $automatic ? 0 : 5 ) );
			if ( null === $result ) {
				update_option( self::RETRY, (string) ( time() + MINUTE_IN_SECONDS ), false );
				return false;
			}
			$acquired = '1' === (string) $result;
			if ( ! $acquired ) {
				return null;
			}

			if ( $automatic ) {
				// Bypass the request's options cache so we see the previous lock owner's writes.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The decision must use the live options under the advisory lock.
				$state = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name IN ( %s, %s )', $wpdb->options, self::OPTION, self::RETRY ), OBJECT_K );
				if ( $wpdb->last_error ) {
					return false;
				}
				if ( GLOVARIO_DB_VERSION === ( $state[ self::OPTION ]->option_value ?? '' ) ) {
					return true;
				}
				if ( (int) ( $state[ self::RETRY ]->option_value ?? 0 ) > time() ) {
					return false;
				}
			}

			return self::migrate_schema();
		} finally {
			if ( $acquired ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the advisory lock on this connection.
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
			}
			$wpdb->suppress_errors( $suppressed );
		}
	}

	private static function migrate_schema() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table      = $wpdb->prefix . 'glovario_variables';
		$categories = $wpdb->prefix . 'glovario_categories';
		$rules      = $wpdb->prefix . 'glovario_rules';
		$charset    = $wpdb->get_charset_collate();
		$schema     = array(
			"CREATE TABLE {$categories} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY name (name)
		) {$charset};",
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			variable_key varchar(191) NOT NULL,
			label varchar(191) NOT NULL,
			type varchar(32) NOT NULL,
			value longtext NOT NULL,
			description text NULL,
			category_id bigint(20) unsigned NULL,
			migration_source varchar(24) NULL,
			migration_origin text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY variable_key (variable_key),
			KEY type (type),
			KEY category_id (category_id),
			KEY migration_source (migration_source)
		) {$charset};",
			"CREATE TABLE {$rules} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			variable_id bigint(20) unsigned NOT NULL,
			name varchar(191) NULL,
			alternative_value longtext NOT NULL,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			priority int(11) NOT NULL DEFAULT 10,
			conditions longtext NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY variable_id (variable_id),
			KEY resolution (variable_id,enabled,priority)
		) {$charset};",
		);
		// dbDelta reports proposed changes even when the database rejects a write.
		// Recheck the live schema before marking the migration as complete.
		dbDelta( $schema );
		if ( dbDelta( $schema, false ) ) {
			update_option( self::RETRY, (string) ( time() + MINUTE_IN_SECONDS ), false );
			return false;
		}
		delete_option( self::RETRY );

		// Read on every front-end request: keep them in WordPress's autoloaded options
		// (one query for all) instead of one query each. Existing installs switch here.
		update_option( self::OPTION, GLOVARIO_DB_VERSION, true );
		$autoloaded = array( self::OPTION, \Glovario\Frontend\TitleShortcodes::OPTION, \Glovario\Locale\LocaleManager::OPTION );
		// Available since WordPress 6.4, the minimum version; guarded all the same.
		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array_fill_keys( $autoloaded, true ) );
			return true;
		}
		// update_option() keeps the autoload flag of an unchanged value: store it again.
		foreach ( $autoloaded as $name ) {
			$value = get_option( $name, null );
			if ( null !== $value && delete_option( $name ) ) {
				add_option( $name, $value, '', true );
			}
		}
		return true;
	}
}
