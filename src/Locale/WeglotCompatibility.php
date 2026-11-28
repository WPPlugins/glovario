<?php

namespace Glovario\Locale;

defined( 'ABSPATH' ) || exit;

/**
 * Weglot translates the finished page, including values Glovario already supplied
 * in the visitor's language (a language rule), and its machine translation can
 * change them (for example "Lun–Sab" became "lun–sab"). Values that come from
 * a language rule are marked so Weglot leaves them alone.
 *
 * Only shortcodes, tokens, and the Site Variable block can carry the mark, and
 * only for text, multiline, and number values: titles, menus, and HTML
 * attributes cannot hold markup (README explains Weglot's own exclusions).
 */
final class WeglotCompatibility {
	/**
	 * Values from language rules in this request, as keys.
	 *
	 * @var array
	 */
	private $language_values = array();

	public function register() {
		add_filter( 'glovario_rule_alternative_value', array( $this, 'remember' ), 99, 2 );
		add_filter( 'glovario_rendered_value', array( $this, 'mark' ), 10, 4 );
	}

	public static function active() {
		/**
		 * Filters whether Weglot translates the page, so values from language
		 * rules are marked with data-wg-notranslate.
		 *
		 * @param bool $active Whether the Weglot plugin is loaded.
		 */
		return (bool) apply_filters( 'glovario_weglot_active', defined( 'WEGLOT_VERSION' ) || function_exists( 'weglot_get_current_language' ) );
	}

	/**
	 * Remember a value that comes from a language rule.
	 *
	 * @param mixed $value Alternative value of the matching rule.
	 * @param array $rule  Matching rule.
	 * @return mixed
	 */
	public function remember( $value, $rule ) {
		$conditions = is_array( $rule['conditions'] ?? null ) ? $rule['conditions'] : json_decode( (string) ( $rule['conditions'] ?? '' ), true );
		if ( self::active() && ! empty( $conditions['locales'] ) && is_scalar( $value ) ) {
			$this->language_values[ (string) $value ] = true;
		}
		return $value;
	}

	/**
	 * Wrap a remembered value so Weglot does not translate it again.
	 *
	 * @param string $output  Escaped output.
	 * @param mixed  $value   Resolved value.
	 * @param string $type    Variable type.
	 * @param array  $context Resolution context.
	 * @return string
	 */
	public function mark( $output, $value, $type, $context ) {
		$source = is_array( $context ) ? (string) ( $context['source'] ?? '' ) : '';
		if (
			'' === (string) $output
			|| ! in_array( $type, array( 'text', 'multiline', 'number' ), true )
			|| ! ( in_array( $source, array( 'shortcode', 'block' ), true ) || 0 === strpos( $source, 'token_' ) )
			|| ! is_scalar( $value )
			|| ! isset( $this->language_values[ (string) $value ] )
			|| ! self::active()
		) {
			return $output;
		}
		return '<span data-wg-notranslate>' . $output . '</span>';
	}
}
