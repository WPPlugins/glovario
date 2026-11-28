<?php

namespace Glovario\Locale;

defined( 'ABSPATH' ) || exit;

/**
 * Standalone language selector: a visitor cookie switches the WordPress request
 * locale and Site Variables together when no multilingual plugin is active.
 * Visitors choose between the default and the second language.
 */
final class StandaloneLocale {
	const MODE   = 'standalone';
	const COOKIE = 'glovario_locale';
	const QUERY  = 'glovario_locale';

	private $manager;

	public function __construct( LocaleManager $manager ) {
		$this->manager = $manager;
	}

	public function register() {
		add_filter( 'glovario_locale_modes', array( $this, 'add_mode' ) );
		add_filter( 'glovario_locale_for_mode', array( $this, 'locale_for_mode' ), 10, 3 );
		add_filter( 'glovario_locale_status', array( $this, 'status' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'handle_standalone_request' ), 0 );
		add_action( 'template_redirect', array( $this, 'activate_standalone_locale' ), 1 );
	}

	public function add_mode( $modes ) {
		$modes   = (array) $modes;
		$modes[] = self::MODE;
		return $modes;
	}

	public function locale_for_mode( $locale, $mode, $context ) {
		if ( self::MODE !== $mode || ( is_admin() && ! wp_doing_ajax() ) || $this->manager->is_rest_request() ) {
			return $locale;
		}
		if ( $this->standalone_available() ) {
			return $this->standalone_selection();
		}
		$integration = $this->manager->integration();
		return $integration['locale'] ? $integration['locale'] : $locale;
	}

	public function status( $status, $settings ) {
		if ( self::MODE !== $settings['mode'] ) {
			return $status;
		}
		if ( $this->standalone_available() ) {
			$status['source'] = /* translators: Glovario is the product name; do not translate it. */ __( 'Standalone Glovario selector', 'glovario' );
			$status['locale'] = $this->standalone_selection();
		} elseif ( $status['integration']['locale'] ) {
			$status['locale'] = $status['integration']['locale'];
		}
		return $status;
	}

	/**
	 * Whether visitors may select a locale: the default or the second language.
	 *
	 * @param string $locale Locale code.
	 * @return bool
	 */
	public function is_selectable( $locale ) {
		$settings   = $this->manager->settings();
		$selectable = $locale === $settings['default_locale'] || ( '' !== $settings['second_locale'] && $locale === $settings['second_locale'] );
		/**
		 * Filters whether visitors may select a locale in Standalone mode .
		 *
		 * @param bool   $selectable Whether the locale is the default or the second language.
		 * @param string $locale     Locale code.
		 */
		return (bool) apply_filters( 'glovario_standalone_locale_allowed', $selectable, $locale );
	}

	public function mode() {
		return $this->manager->mode();
	}

	public function settings() {
		return $this->manager->settings();
	}

	public function activate_standalone_locale() {
		if ( ! $this->standalone_available() || is_admin() || wp_doing_ajax() || $this->manager->is_rest_request() ) {
			return;
		}

		$target   = $this->standalone_selection();
		$original = determine_locale();
		$switched = function_exists( 'switch_to_locale' ) ? switch_to_locale( $target ) : false;

		add_filter( 'pre_determine_locale', array( $this, 'pre_determine_locale' ), 5 );
		add_filter( 'locale', array( $this, 'filter_wordpress_locale' ), 5 );

		if ( ! $switched && $target !== $original ) {
			$this->refresh_wordpress_locale( $target );
		}
	}

	public function pre_determine_locale( $locale ) {
		if ( is_string( $locale ) && '' !== $locale ) {
			return $locale;
		}
		if ( ! $this->standalone_available() || ( is_admin() && ! wp_doing_ajax() ) || $this->manager->is_rest_request() ) {
			return $locale;
		}
		return $this->standalone_selection();
	}

	public function filter_wordpress_locale( $locale ) {
		if ( ! $this->standalone_available() || is_admin() || wp_doing_ajax() || $this->manager->is_rest_request() ) {
			return $locale;
		}
		return $this->standalone_selection();
	}

	public function global_switcher_enabled() {
		return ! empty( $this->manager->settings()['global_switcher'] );
	}

	/**
	 * Locale chosen through the standalone cookie when it differs from the default.
	 *
	 * Responses for such a visitor differ from the cookieless page on the same URL.
	 *
	 * @return string Locale code, or an empty string when the default page applies.
	 */
	public function cookie_variant_locale() {
		if ( ! $this->standalone_available() ) {
			return '';
		}
		$selected = $this->standalone_selection();
		return $selected !== $this->manager->settings()['default_locale'] ? $selected : '';
	}

	/**
	 * The language settings this selector follows.
	 *
	 * @return LocaleManager
	 */
	public function manager() {
		return $this->manager;
	}

	public function standalone_available() {
		return 'standalone' === $this->mode() && ! $this->manager->has_multilingual_integration();
	}

	public function handle_standalone_request() {
		if ( ! $this->standalone_available() || ! isset( $_GET[ self::QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public language link, see the comment below.
			return;
		}
		// Public switcher links are followed by anonymous visitors on cacheable pages, so no nonce is
		// possible; the request only sets a preference cookie to an administrator-allowlisted locale.
		$locale = sanitize_locale_name( wp_unslash( $_GET[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See comment above.
		if ( '' === $locale || ! $this->is_selectable( $locale ) ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$locale,
			array(
				'expires'  => time() + YEAR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::COOKIE ] = $locale;
		wp_safe_redirect( remove_query_arg( self::QUERY, self::request_path() ) );
		exit;
	}

	/**
	 * The requested path and query, always relative to this site.
	 *
	 * A request such as "//other.example/" would otherwise turn into a
	 * protocol-relative link or redirect to another host.
	 *
	 * @return string Path starting with a single slash.
	 */
	public static function request_path() {
		$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized here and escaped as a URL where it is output.
		return '/' . ltrim( (string) $request, '/\\' );
	}

	private function standalone_selection() {
		$settings = $this->manager->settings();
		$selected = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_locale_name( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strictly allowlisted below.
		return '' !== $selected && $this->is_selectable( $selected ) ? $selected : $settings['default_locale'];
	}

	private function refresh_wordpress_locale( $locale ) {
		global $l10n, $wp_locale;

		load_default_textdomain( $locale );
		$domains = is_array( $l10n ) ? array_keys( $l10n ) : array();
		foreach ( $domains as $domain ) {
			if ( 'default' === $domain ) {
				continue;
			}
			unload_textdomain( $domain, true );
			get_translations_for_domain( $domain );
		}
		if ( class_exists( 'WP_Locale' ) ) {
			$wp_locale = new \WP_Locale(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Mirrors core locale switching when no installed language pack is registered.
		}
		if ( class_exists( 'WP_Translation_Controller' ) ) {
			\WP_Translation_Controller::get_instance()->set_locale( $locale );
		}
		do_action( 'change_locale', $locale ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own action, fired as switch_to_locale() does.
	}
}
