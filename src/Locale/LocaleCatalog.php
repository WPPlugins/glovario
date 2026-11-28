<?php

namespace Glovario\Locale;

use Glovario\Repository\RuleRepository;

defined( 'ABSPATH' ) || exit;

final class LocaleCatalog {
	private $options;
	private $rules;

	public function __construct( ?RuleRepository $rules = null ) {
		$this->rules = $rules;
	}

	public function options( $translations = null ) {
		$full = null === $translations;
		if ( $full && null !== $this->options ) {
			return $this->options;
		}

		$options   = $this->fallback_options();
		$preferred = array_fill_keys( $this->preferred_locales(), true );
		if ( null === $translations ) {
			if ( ! function_exists( 'wp_get_available_translations' ) ) {
				require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			}
			$translations = wp_get_available_translations();
		}

		foreach ( (array) $translations as $translation ) {
			if ( ! is_array( $translation ) || empty( $translation['language'] ) ) {
				continue;
			}
			$code = sanitize_locale_name( $translation['language'] );
			if ( ! $this->is_valid( $code ) ) {
				continue;
			}
			$options[ $code ] = array(
				'code'      => $code,
				'name'      => sanitize_text_field( $translation['english_name'] ?? $code ),
				'native'    => sanitize_text_field( $translation['native_name'] ?? '' ),
				'preferred' => isset( $preferred[ $code ] ),
			);
		}
		foreach ( array_keys( $preferred ) as $code ) {
			if ( ! $this->is_valid( $code ) ) {
				continue;
			}
			if ( ! isset( $options[ $code ] ) ) {
				$options[ $code ] = array(
					'code'      => $code,
					'name'      => $code,
					'native'    => '',
					'preferred' => true,
				);
			} else {
				$options[ $code ]['preferred'] = true;
			}
		}

		uasort(
			$options,
			static function ( $left, $right ) {
				if ( ! empty( $left['preferred'] ) !== ! empty( $right['preferred'] ) ) {
					return ! empty( $left['preferred'] ) ? -1 : 1;
				}
				return strcasecmp( $left['name'], $right['name'] );
			}
		);

		$options = array_values( $options );
		// Remember only the full list, not one built from a given (partial) list.
		if ( $full ) {
			$this->options = $options;
		}

		return $options;
	}

	/**
	 * Human-readable name for a locale, without any remote request: the built-in
	 * list, then WordPress's cached translation list when it is already available.
	 *
	 * @param string $code Locale code.
	 * @return string Native name and code, for example "Italiano (it_IT)", or the code.
	 */
	public function label( $code ) {
		$code    = sanitize_locale_name( (string) $code );
		$options = $this->fallback_options();
		$native  = $options[ $code ]['native'] ?? '';
		if ( '' === $native ) {
			$cached = get_site_transient( 'available_translations' );
			$native = is_array( $cached ) && isset( $cached[ $code ]['native_name'] ) ? sanitize_text_field( $cached[ $code ]['native_name'] ) : '';
		}
		return '' === $native ? $code : $native . ' (' . $code . ')';
	}

	/**
	 * English name of a locale for public labels such as the language switcher,
	 * without any remote request.
	 *
	 * @param string $code Locale code.
	 * @return string Name, or the code when it is unknown.
	 */
	public function name( $code ) {
		$code    = sanitize_locale_name( (string) $code );
		$options = $this->fallback_options();
		if ( isset( $options[ $code ] ) ) {
			return $options[ $code ]['name'];
		}
		$cached = get_site_transient( 'available_translations' );
		return is_array( $cached ) && ! empty( $cached[ $code ]['english_name'] ) ? sanitize_text_field( $cached[ $code ]['english_name'] ) : $code;
	}

	private function fallback_options() {
		$locales = array(
			'ar'    => array( 'Arabic', 'العربية' ),
			'bg_BG' => array( 'Bulgarian', 'Български' ),
			'ca'    => array( 'Catalan', 'Català' ),
			'zh_CN' => array( 'Chinese', '简体中文' ),
			'zh_TW' => array( 'Chinese', '繁體中文' ),
			'hr'    => array( 'Croatian', 'Hrvatski' ),
			'cs_CZ' => array( 'Czech', 'Čeština' ),
			'da_DK' => array( 'Danish', 'Dansk' ),
			'nl_NL' => array( 'Dutch', 'Nederlands' ),
			'en_US' => array( 'English', 'English' ),
			'en_GB' => array( 'English', 'English' ),
			'et'    => array( 'Estonian', 'Eesti' ),
			'fi'    => array( 'Finnish', 'Suomi' ),
			'fr_FR' => array( 'French', 'Français' ),
			'de_DE' => array( 'German', 'Deutsch' ),
			'el'    => array( 'Greek', 'Ελληνικά' ),
			'he_IL' => array( 'Hebrew', 'עברית' ),
			'hi_IN' => array( 'Hindi', 'हिन्दी' ),
			'hu_HU' => array( 'Hungarian', 'Magyar' ),
			'id_ID' => array( 'Indonesian', 'Bahasa Indonesia' ),
			'it_IT' => array( 'Italian', 'Italiano' ),
			'ja'    => array( 'Japanese', '日本語' ),
			'ko_KR' => array( 'Korean', '한국어' ),
			'lv'    => array( 'Latvian', 'Latviešu valoda' ),
			'lt_LT' => array( 'Lithuanian', 'Lietuvių kalba' ),
			'nb_NO' => array( 'Norwegian Bokmål', 'Norsk bokmål' ),
			'pl_PL' => array( 'Polish', 'Polski' ),
			'pt_BR' => array( 'Portuguese', 'Português do Brasil' ),
			'pt_PT' => array( 'Portuguese', 'Português' ),
			'ro_RO' => array( 'Romanian', 'Română' ),
			'ru_RU' => array( 'Russian', 'Русский' ),
			'sr_RS' => array( 'Serbian', 'Српски' ),
			'sk_SK' => array( 'Slovak', 'Slovenčina' ),
			'sl_SI' => array( 'Slovenian', 'Slovenščina' ),
			'es_ES' => array( 'Spanish', 'Español' ),
			'es_MX' => array( 'Spanish', 'Español de México' ),
			'sv_SE' => array( 'Swedish', 'Svenska' ),
			'th'    => array( 'Thai', 'ไทย' ),
			'tr_TR' => array( 'Turkish', 'Türkçe' ),
			'uk'    => array( 'Ukrainian', 'Українська' ),
			'vi'    => array( 'Vietnamese', 'Tiếng Việt' ),
		);

		$options = array();
		foreach ( $locales as $code => $names ) {
			$options[ $code ] = array(
				'code'      => $code,
				'name'      => $names[0],
				'native'    => $names[1],
				'preferred' => false,
			);
		}
		return $options;
	}

	private function preferred_locales() {
		$locales = array_merge(
			array( determine_locale(), get_locale() ),
			get_available_languages(),
			$this->rules ? $this->rules->used_locales() : array()
		);
		/**
		 * Filters locales that should appear first in Glovario pickers.
		 *
		 * Multilingual integrations can add locales already assigned to site content.
		 *
		 * @param string[] $locales WordPress locale identifiers.
		 */
		$locales = apply_filters( 'glovario_relevant_locales', $locales );
		$locales = array_map( 'sanitize_locale_name', (array) $locales );
		return array_values( array_unique( array_filter( $locales ) ) );
	}

	private function is_valid( $locale ) {
		return (bool) preg_match( '/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]{2,12}){0,3}$/', $locale );
	}
}
