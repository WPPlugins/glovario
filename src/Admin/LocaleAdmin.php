<?php

namespace Glovario\Admin;

use Glovario\Locale\LocaleCatalog;
use Glovario\Locale\LocaleManager;
use Glovario\Locale\PageCacheCompatibility;
use Glovario\Locale\StandaloneLocale;
use Glovario\Repository\VariableRepository;

defined( 'ABSPATH' ) || exit;

final class LocaleAdmin {
	/** User option holding the LiteSpeed rule change the user dismissed the OpenLiteSpeed notice for. */
	const OPENLITESPEED_DISMISSED = 'glovario_openlitespeed_notice';

	private $manager;
	private $catalog;
	private $variables;
	private $hook;

	public function __construct( LocaleManager $manager, LocaleCatalog $catalog, VariableRepository $variables ) {
		$this->manager   = $manager;
		$this->catalog   = $catalog;
		$this->variables = $variables;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_glovario_save_locale_settings', array( $this, 'save' ) );
		add_action( 'wp_ajax_glovario_dismiss_openlitespeed_notice', array( $this, 'dismiss_openlitespeed_notice' ) );
		add_action( 'glovario_admin_after_variable_form', array( $this, 'preview_panel' ), 5 );
		add_action( 'admin_bar_menu', array( $this, 'toolbar' ), 90 );
		add_filter( 'glovario_admin_settings', array( $this, 'picker_settings' ) );
		add_action( 'glovario_admin_before_variable_list', array( $this, 'two_language_warning' ) );
	}

	/**
	 * When a multilingual plugin is active, state plainly that values exist for
	 * two languages only and which languages of that plugin show default values.
	 */
	/**
	 * Whether LiteSpeed Cache reports an OpenLiteSpeed server, which reads
	 * .htaccess changes (such as its cookie vary rule) only after a restart.
	 */
	public static function on_openlitespeed() {
		return defined( 'LITESPEED_SERVER_TYPE' ) && 'LITESPEED_SERVER_OLS' === LITESPEED_SERVER_TYPE;
	}

	/**
	 * Whether the current user should see the OpenLiteSpeed restart notice:
	 * until they dismiss it, and again once the cache rule changes (the
	 * server then needs another restart). PHP cannot tell whether it restarted.
	 */
	private function show_openlitespeed_notice() {
		if ( ! self::on_openlitespeed() ) {
			return false;
		}
		$dismissed = get_user_option( self::OPENLITESPEED_DISMISSED );
		return false === $dismissed || (string) get_option( PageCacheCompatibility::LITESPEED_CHANGED, '' ) !== $dismissed;
	}

	public function dismiss_openlitespeed_notice() {
		check_ajax_referer( 'glovario_dismiss_openlitespeed_notice' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_option( get_current_user_id(), self::OPENLITESPEED_DISMISSED, (string) get_option( PageCacheCompatibility::LITESPEED_CHANGED, '' ) );
		wp_send_json_success();
	}

	public function two_language_warning() {
		/**
		 * Filters whether the two-language notice is shown when a multilingual plugin is active.
		 *
		 * @param bool $show Whether to show the notice.
		 */
		if ( ! $this->manager->has_multilingual_integration() || ! apply_filters( 'glovario_show_language_limit_notice', true ) ) {
			return;
		}
		$settings     = $this->manager->settings();
		$providers    = $this->manager->detected_providers();
		$plugin       = $providers ? $providers[0]['label'] : $this->manager->integration()['label'];
		$unconfigured = $this->manager->unconfigured_provider_locales();
		if ( ! $unconfigured ) {
			// The plugin's languages are exactly the two Glovario handles: nothing to warn about.
			return;
		}
		if ( '' === $settings['second_locale'] && 1 === count( $unconfigured ) ) {
			// Two languages in total: Free supports them; only the second one is not chosen yet.
			?>
			<div class="notice notice-warning inline glovario-two-language-warning">
				<p>
					<?php
					/* translators: 1: multilingual plugin name, 2: locale code. */
					echo esc_html( sprintf( __( '%1$s also uses %2$s. Choose it as the second language under Locale Settings so variables can have a value in it.', 'glovario' ), $plugin, $unconfigured[0] ) );
					?>
				</p>
			</div>
			<?php
			return;
		}
		?>
		<div class="notice notice-error inline glovario-two-language-warning">
			<p><strong><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'Glovario supports only two languages.', 'glovario' ); ?></strong></p>
			<p>
				<?php
				if ( '' === $settings['second_locale'] ) {
					/* translators: 1: multilingual plugin name, 2: default locale code. */
					echo esc_html( sprintf( __( '%1$s is active on this site. Variables can have a value in the default language (%2$s) and in one second language, which you can choose under Locale Settings. Visitors in any other language see the default value.', 'glovario' ), $plugin, $settings['default_locale'] ) );
				} else {
					/* translators: 1: multilingual plugin name, 2: default locale code, 3: second locale code. */
					echo esc_html( sprintf( __( '%1$s is active on this site. Variables can have a value in the default language (%2$s) and in the second language (%3$s) only. Visitors in any other language see the default value.', 'glovario' ), $plugin, $settings['default_locale'], $settings['second_locale'] ) );
				}
				?>
			</p>
			<?php if ( $unconfigured ) : ?>
				<p>
					<?php
					/* translators: 1: multilingual plugin name, 2: comma-separated locale codes. */
					echo esc_html( sprintf( __( 'Languages of %1$s that show the default value: %2$s.', 'glovario' ), $plugin, implode( ', ', $unconfigured ) ) );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Locale choices and labels for the shared locale picker script.
	 *
	 * @param array $settings Admin script settings.
	 * @return array
	 */
	public function picker_settings( $settings ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		/**
		 * Filters whether a Glovario admin screen loads the full list of WordPress
		 * locales for its language pickers. The full list may need a request to
		 * WordPress.org when its three-hour cache has expired, so only screens
		 * where any language can be chosen load it.
		 *
		 * @param bool   $full Whether this screen loads the full list.
		 * @param string $page Admin page slug.
		 */
		$full = (bool) apply_filters( 'glovario_admin_full_locale_list', 'glovario-locale-settings' === $page, $page );
		if ( $full ) {
			$settings['locales'] = $this->catalog->options();
		} elseif ( 'glovario' === $page && in_array( $action, array( 'edit', 'add' ), true ) ) {
			// The preview and rule pickers offer the site's languages: the cached list is enough.
			$cached              = get_site_transient( 'available_translations' );
			$settings['locales'] = $this->catalog->options( is_array( $cached ) ? $cached : array() );
		} else {
			return $settings;
		}
		$settings['localePicker'] = array(
			'recommended'   => __( 'Relevant to this site', 'glovario' ),
			'all'           => __( 'All WordPress locales', 'glovario' ),
			'noResults'     => __( 'No matching locales.', 'glovario' ),
			'remove'        => __( 'Remove', 'glovario' ),
			'required'      => __( 'Select at least one locale.', 'glovario' ),
			'custom'        => __( 'Use custom locale code', 'glovario' ),
			'customLabel'   => __( 'Custom locale', 'glovario' ),
			'customWarning' => __( 'Custom locales only match when WordPress or a multilingual integration returns the exact same code.', 'glovario' ),
			/* translators: %d: maximum number of selectable locales. */
			'maximum'       => __( 'You can select up to %d locales.', 'glovario' ),
		);
		return $settings;
	}

	public function menu() {
		$this->hook = add_submenu_page(
			'glovario',
			__( 'Locale Settings', 'glovario' ),
			__( 'Locale Settings', 'glovario' ),
			'manage_options',
			'glovario-locale-settings',
			array( $this, 'page' )
		);
	}

	public function page() {
		$this->guard();
		$settings    = $this->manager->settings();
		$status      = $this->manager->status();
		$integration = $status['integration'];
		$missing     = $this->manager->missing_wordpress_language_packs();
		$diagnostics = $this->manager->diagnostics();
		$providers   = $diagnostics['providers'];
		$provider_labels = wp_list_pluck( $providers, 'label' );
		?>
		<div class="wrap glovario-wrap glovario-locale-settings-page">
			<h1><?php esc_html_e( 'Locale Settings', 'glovario' ); ?></h1>
			<?php $this->notice(); ?>
			<p><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'Choose how Glovario determines the language used by language-specific values. Standalone mode also switches available WordPress, theme, and plugin translation files, but it never rewrites authored posts, menus, or URLs.', 'glovario' ); ?></p>
			<div class="glovario-locale-status">
				<h2><?php esc_html_e( 'Current detection', 'glovario' ); ?></h2>
				<p><strong><?php esc_html_e( 'Source:', 'glovario' ); ?></strong> <?php echo esc_html( $status['source'] ); ?><br><strong><?php esc_html_e( 'Detected locale:', 'glovario' ); ?></strong> <code><?php echo esc_html( $status['locale'] ); ?></code></p>
				<?php if ( 'wordpress' !== $integration['provider'] ) : ?>
					<?php /* translators: %s: detected multilingual plugin name. */ ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: Glovario is the product name; do not translate it. */ __( '%s is active. Automatic mode defers to its current frontend language and does not display the standalone Glovario selector.', 'glovario' ), $integration['label'] ) ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( count( $providers ) > 1 ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: 1: comma-separated provider names, 2: selected provider name. Glovario is the product name; do not translate it. */
					echo esc_html( sprintf( __( 'Multiple multilingual providers are active: %1$s. Glovario currently follows %2$s according to adapter precedence. Running more than one provider can create conflicting language routes, cookies, and content filters; keep only the provider that owns this site\'s translations active.', 'glovario' ), implode( ', ', $provider_labels ), $integration['label'] ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( 'standalone' === $settings['mode'] && 'wordpress' !== $integration['provider'] ) : ?>
				<div class="notice notice-warning inline"><p><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'A multilingual integration is active, so the standalone selector is suspended and Glovario safely follows that provider. Select Automatic mode to make this behavior explicit.', 'glovario' ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'standalone' === $settings['mode'] && $missing ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: %s: comma-separated WordPress locale codes without an installed language pack. */
					echo esc_html( sprintf( __( 'WordPress language packs are not installed for: %s. The request locale and Site Variables will still switch, but WordPress, theme, or plugin interface text may remain in its fallback language until those packs are installed.', 'glovario' ), implode( ', ', $missing ) ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( 'standalone' === $settings['mode'] && 'wordpress' === $integration['provider'] && $this->show_openlitespeed_notice() ) : ?>
				<div class="notice notice-info inline is-dismissible glovario-openlitespeed-notice" data-nonce="<?php echo esc_attr( wp_create_nonce( 'glovario_dismiss_openlitespeed_notice' ) ); ?>"><p><?php esc_html_e( 'This site runs on OpenLiteSpeed, which applies the cache rule for the language cookie only after the web server restarts. After switching to Standalone mode, restart OpenLiteSpeed (for example from your hosting control panel); until then, visitors who chose another language may get cached pages in the default language.', 'glovario' ); ?></p></div>
			<?php endif; ?>
			<?php $proxy = 'standalone' === $settings['mode'] && 'wordpress' === $integration['provider'] ? PageCacheCompatibility::proxy_in_front() : ''; ?>
			<?php if ( '' !== $proxy ) : ?>
				<div class="notice notice-warning inline glovario-proxy-notice"><p>
					<?php
					/* translators: %1$s: name of the caching proxy or CDN, such as Cloudflare or Varnish. */
					echo esc_html( sprintf( __( 'This site is served through %1$s. Visitors choose their language with the glovario_locale cookie on the same address, so %1$s must not give them a cached page in the other language. Its standard setup does not cache visitors who have cookies; if it caches every page (for example with a Cloudflare “Cache Everything” rule), add a rule that skips the cache when the glovario_locale cookie is present. The plugin’s FAQ, “Does the standalone language switcher work with page caching?”, has ready-made rules.', 'glovario' ), $proxy ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( $diagnostics['provider_raw_locale'] && $integration['locale'] && ! $this->manager->is_supported_locale( $integration['locale'] ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: 1: provider locale, 2: normalized WordPress locale. */
					echo esc_html( sprintf( __( 'The provider locale %1$s resolves to %2$s, which is not one of the languages configured below. Language-specific values for it are not shown until you select it here.', 'glovario' ), $diagnostics['provider_raw_locale'], $integration['locale'] ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php $this->two_language_warning(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="glovario_save_locale_settings">
				<?php wp_nonce_field( 'glovario_save_locale_settings' ); ?>
				<fieldset class="glovario-locale-mode-list">
					<legend class="screen-reader-text"><?php esc_html_e( 'Locale resolution mode', 'glovario' ); ?></legend>
					<label><input type="radio" name="locale_mode" value="auto" <?php checked( $settings['mode'], 'auto' ); ?>> <strong><?php esc_html_e( 'Automatic / multilingual integration — Recommended', 'glovario' ); ?></strong><span><?php esc_html_e( 'Use a recognized multilingual plugin when present; otherwise use the locale WordPress determined for the request.', 'glovario' ); ?></span></label>
					<label><input type="radio" name="locale_mode" value="wordpress" <?php checked( $settings['mode'], 'wordpress' ); ?>> <strong><?php esc_html_e( 'WordPress request locale', 'glovario' ); ?></strong><span><?php esc_html_e( 'Ignore provider-specific adapters and use only WordPress locale detection.', 'glovario' ); ?></span></label>
					<label><input type="radio" name="locale_mode" value="standalone" <?php checked( $settings['mode'], 'standalone' ); ?>> <strong><?php esc_html_e( 'Standalone language selector', 'glovario' ); ?></strong><span><?php esc_html_e( 'When no multilingual provider is active, switch the WordPress request locale, installed translation files, formatting, and Site Variables together. Authored page content is not translated automatically.', 'glovario' ); ?></span></label>
				</fieldset>
				<?php
				/**
				 * Lets an extension render its own language fields.
				 *
				 * @param bool  $rendered Whether the fields were rendered.
				 * @param array $settings Language settings.
				 */
				if ( ! apply_filters( 'glovario_locale_languages_field_rendered', false, $settings ) ) {
					LocalePicker::render(
						array(
							'id'          => 'glovario-default-locale',
							'name'        => 'default_locale',
							'label'       => __( 'Default language', 'glovario' ),
							'selected'    => array( $settings['default_locale'] ),
							'required'    => true,
							'description' => __( 'The language of your variable values as you enter them.', 'glovario' ),
						)
					);
					LocalePicker::render(
						array(
							'id'          => 'glovario-second-locale',
							'name'        => 'second_locale',
							'label'       => __( 'Second language (optional)', 'glovario' ),
							'selected'    => '' === $settings['second_locale'] ? array() : array( $settings['second_locale'] ),
							'description' => __( 'Variables can have a different value in this language. Used by language-specific values, previews, and, in Standalone mode, the public language switcher.', 'glovario' ),
						)
					);
				}
				?>
				<fieldset class="glovario-global-switcher-setting">
					<legend><?php esc_html_e( 'Site-wide switcher', 'glovario' ); ?></legend>
					<label>
						<input type="checkbox" name="global_switcher" value="1" <?php checked( ! empty( $settings['global_switcher'] ) ); ?>>
						<strong><?php esc_html_e( 'Show a compact flag switcher on every public page', 'glovario' ); ?></strong>
					</label>
					<p class="description"><?php esc_html_e( 'Off by default. In Standalone mode, the current-language flag appears in the top-right corner (bottom-right on phones, away from the menu button of the theme) and opens the available languages. It remains hidden when another multilingual provider is active.', 'glovario' ); ?></p>
				</fieldset>
				<?php submit_button( __( 'Save locale settings', 'glovario' ) ); ?>
			</form>
			<?php ProNotice::render(); ?>
			<?php $this->diagnostics_table( $diagnostics ); ?>
			<section class="glovario-locale-embed-help">
				<h2><?php esc_html_e( 'Manual placement', 'glovario' ); ?></h2>
				<p><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'Instead of, or in addition to, the site-wide flag, insert the Glovario Language Switcher block or place this shortcode where an inline language list should appear:', 'glovario' ); ?></p>
				<p><code>[glvr_locale_switcher]</code> <button type="button" class="button-link glovario-copy" data-copy="[glvr_locale_switcher]"><?php esc_html_e( 'Copy', 'glovario' ); ?></button></p>
				<p class="description"><?php /* translators: Glovario is the product name; do not translate it. */ esc_html_e( 'The selection is stored in a first-party, HTTP-only cookie. Full-page caches must vary by this cookie or bypass caching on pages whose Glovario values differ by locale.', 'glovario' ); ?></p>
			</section>
		</div>
		<?php
	}

	private function diagnostics_table( $diagnostics ) {
		$providers    = array();
		$destinations = array();
		foreach ( $diagnostics['providers'] as $provider ) {
			$mapping = $provider['label'];
			if ( $provider['raw_locale'] || $provider['locale'] ) {
				$mapping .= ': ' . ( $provider['raw_locale'] ? $provider['raw_locale'] : '—' ) . ' → ' . ( $provider['locale'] ? $provider['locale'] : '—' );
			}
			$providers[] = $mapping;
			foreach ( $provider['destinations'] as $destination ) {
				$destinations[] = $provider['label'] . ': ' . $destination;
			}
		}
		$rows = array(
			__( 'Resolution mode', 'glovario' )                  => $diagnostics['mode'],
			__( 'Detected providers', 'glovario' )               => $providers ? implode( '; ', $providers ) : __( 'None', 'glovario' ),
			__( 'Selected provider', 'glovario' )                => $diagnostics['integration']['label'],
			__( 'Provider-reported locale', 'glovario' )         => $diagnostics['provider_raw_locale'] ? $diagnostics['provider_raw_locale'] : __( 'Not available', 'glovario' ),
			/* translators: Glovario is the product name; do not translate it. */ __( 'Resolved Glovario locale', 'glovario' )              => $diagnostics['resolved_locale'],
			__( 'WordPress request locale', 'glovario' )         => $diagnostics['wordpress_locale'],
			__( 'WordPress site locale', 'glovario' )            => $diagnostics['site_locale'],
			__( 'Configured languages', 'glovario' )             => implode( ', ', $diagnostics['configured_locales'] ),
			/* translators: Glovario is the product name; do not translate it. */ __( 'Default Glovario locale', 'glovario' )               => $diagnostics['default_locale'],
			__( 'Provider destination languages', 'glovario' )   => $destinations ? implode( ', ', $destinations ) : __( 'Not reported', 'glovario' ),
			__( 'Missing WordPress language packs', 'glovario' ) => $diagnostics['missing_packs'] ? implode( ', ', $diagnostics['missing_packs'] ) : __( 'None', 'glovario' ),
		);
		?>
		<section class="glovario-locale-diagnostics" aria-labelledby="glovario-locale-diagnostics-heading">
			<h2 id="glovario-locale-diagnostics-heading"><?php esc_html_e( 'Locale diagnostics', 'glovario' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Use these request-specific values when checking provider mappings, rule locales, language packs, or an unexpected frontend result.', 'glovario' ); ?></p>
			<table class="widefat striped"><tbody>
			<?php foreach ( $rows as $label => $value ) : ?>
				<tr><th class="glovario-locale-diagnostics__label" scope="row"><?php echo esc_html( $label ); ?></th><td class="glovario-locale-diagnostics__value"><code><?php echo esc_html( $value ); ?></code></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</section>
		<?php
	}

	public function save() {
		$this->guard();
		check_admin_referer( 'glovario_save_locale_settings' );
		$mode            = isset( $_POST['locale_mode'] ) ? sanitize_key( wp_unslash( $_POST['locale_mode'] ) ) : '';
		$global_switcher = ! empty( $_POST['global_switcher'] );
		/**
		 * Short-circuits saving the language fields.
		 * Nonce and capability are verified before this filter runs.
		 *
		 * @param array|\WP_Error|null $result          Null to save the default and the second language.
		 * @param string               $mode            Resolution mode.
		 * @param bool                 $global_switcher Whether the site-wide switcher is enabled.
		 */
		$result = apply_filters( 'glovario_pre_save_locale_settings', null, $mode, $global_switcher );
		if ( null === $result ) {
			$default = isset( $_POST['default_locale'] ) ? sanitize_locale_name( wp_unslash( $_POST['default_locale'] ) ) : '';
			$second  = isset( $_POST['second_locale'] ) ? sanitize_locale_name( wp_unslash( $_POST['second_locale'] ) ) : '';
			$result  = $this->manager->save_settings( $mode, $default, $second, array( 'global_switcher' => $global_switcher ) );
		}
		if ( is_wp_error( $result ) ) {
			$this->redirect( $result->get_error_message(), 'error' );
		}
		$this->redirect( __( 'Locale settings saved.', 'glovario' ) );
	}

	public function preview_panel( $variable ) {
		if ( empty( $variable['id'] ) ) {
			return;
		}
		$selected = $this->manager->preview_request_locale();
		if ( ! $selected ) {
			$selected = $this->manager->status()['locale'];
		}
		$value = glovario_get_rendered_value(
			$variable['variable_key'],
			array(
				'locale' => $selected,
				'source' => 'admin_locale_preview',
			)
		);
		?>
		<section class="glovario-locale-preview" aria-labelledby="glovario-locale-preview-heading">
			<h2 id="glovario-locale-preview-heading"><?php esc_html_e( 'Language preview', 'glovario' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="glovario">
				<input type="hidden" name="action" value="edit">
				<input type="hidden" name="id" value="<?php echo esc_attr( $variable['id'] ); ?>">
				<input type="hidden" name="_glovario_locale_nonce" value="<?php echo esc_attr( wp_create_nonce( 'glovario_preview_locale' ) ); ?>">
				<?php
				LocalePicker::render(
					array(
						'id'          => 'glovario-variable-preview-locale',
						'name'        => LocaleManager::PREVIEW_QUERY,
						'label'       => __( 'Preview this variable as', 'glovario' ),
						'selected'    => array( $selected ),
						'required'    => true,
						'description' => __( 'Previewing does not change the public site or save a visitor language.', 'glovario' ),
					)
				);
				?>
				<button class="button" type="submit"><?php esc_html_e( 'Update preview', 'glovario' ); ?></button>
			</form>
			<div class="glovario-locale-preview__value"><span><?php echo esc_html( $selected ); ?></span><div><?php echo wp_kses_post( $value ); ?></div></div>
		</section>
		<?php
	}

	public function toolbar( $admin_bar ) {
		if ( is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$active = $this->manager->preview_request_locale();
		$active = $active ? $active : $this->manager->status()['locale'];
		$admin_bar->add_node(
			array(
				'id'    => 'glovario-locale-preview',
				/* translators: %s: locale code currently used for Site Variable previewing. Glovario is the product name; do not translate it. */
				'title' => esc_html( sprintf( __( 'Glovario locale: %s', 'glovario' ), $active ) ),
				'href'  => admin_url( 'admin.php?page=glovario-locale-settings' ),
			)
		);
		$current = $this->current_url();
		foreach ( $this->manager->preview_locales() as $locale ) {
			$url = add_query_arg(
				array(
					LocaleManager::PREVIEW_QUERY => $locale,
					'_glovario_locale_nonce'          => wp_create_nonce( 'glovario_preview_locale' ),
				),
				$current
			);
			$admin_bar->add_node(
				array(
					'parent' => 'glovario-locale-preview',
					'id'     => 'glovario-locale-preview-' . sanitize_html_class( $locale ),
					'title'  => esc_html( $locale ),
					'href'   => $url,
				)
			);
		}
		if ( $this->manager->preview_request_locale() ) {
			$admin_bar->add_node(
				array(
					'parent' => 'glovario-locale-preview',
					'id'     => 'glovario-locale-preview-clear',
					'title'  => esc_html__( 'Clear locale preview', 'glovario' ),
					'href'   => remove_query_arg( array( LocaleManager::PREVIEW_QUERY, '_glovario_locale_nonce' ), $current ),
				)
			);
		}
	}

	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to use this feature.', 'glovario' ), 403 );
		}
	}

	private function redirect( $message, $type = 'success' ) {
		set_transient(
			'glovario_locale_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=glovario-locale-settings' ) );
		exit;
	}

	private function notice() {
		$key    = 'glovario_locale_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['message'] ) );
		}
	}

	private function current_url() {
		return StandaloneLocale::request_path();
	}
}
