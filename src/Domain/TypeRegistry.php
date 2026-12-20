<?php

namespace Glovario\Domain;

defined( 'ABSPATH' ) || exit;

final class TypeRegistry {
	public function all() {
		$types = array(
			'text'      => array( 'label' => __( 'Text', 'glovario' ) ),
			'multiline' => array( 'label' => __( 'Multiline text', 'glovario' ) ),
			'html'      => array( 'label' => __( 'Static HTML', 'glovario' ) ),
			'url'       => array( 'label' => __( 'URL', 'glovario' ) ),
			'email'     => array( 'label' => __( 'Email', 'glovario' ) ),
			'number'    => array( 'label' => __( 'Number', 'glovario' ) ),
			'image'     => array( 'label' => __( 'Image', 'glovario' ) ),
		);

		/**
		 * Filter registered variable types.
		 *
		 * Each type requires a translatable label. Custom sanitization, validation,
		 * and rendering can use the dedicated filters below.
		 */
		return apply_filters( 'glovario_supported_variable_types', $types );
	}

	public function exists( $type ) {
		// Imports and filters can pass anything; only a string can name a type.
		return is_string( $type ) && isset( $this->all()[ $type ] );
	}

	public function sanitize( $value, $type ) {
		switch ( $type ) {
			case 'html':
				$value = self::static_html( (string) $value );
				break;
			case 'multiline':
				$value = sanitize_textarea_field( $value );
				break;
			case 'url':
				$value = esc_url_raw( $value );
				break;
			case 'email':
				$value = sanitize_email( $value );
				break;
			case 'number':
				$value = sanitize_text_field( $value );
				break;
			case 'image':
				// The attachment ID of an image in the Media Library.
				$value = absint( $value ) ? (string) absint( $value ) : '';
				break;
			default:
				$value = sanitize_text_field( $value );
		}
		return apply_filters( 'glovario_sanitized_variable_value', $value, $type );
	}

	public function validate( $value, $type ) {
		if ( ! $this->exists( $type ) ) {
			return new \WP_Error( 'invalid_type', __( 'Select a supported variable type.', 'glovario' ) );
		}
		if ( 'html' === $type && ! self::valid_static_html( (string) $value ) ) {
			return new \WP_Error( 'invalid_html', __( 'Use static inline HTML without scripts, shortcodes, or dynamic placeholders.', 'glovario' ) );
		}
		if ( 'url' === $type && '' !== $value && ! self::valid_link( $value ) ) {
			return new \WP_Error( 'invalid_url', __( 'Enter a valid HTTP or HTTPS URL.', 'glovario' ) );
		}
		if ( 'email' === $type && '' !== $value && ! is_email( $value ) ) {
			return new \WP_Error( 'invalid_email', __( 'Enter a valid email address.', 'glovario' ) );
		}
		if ( 'number' === $type && '' !== $value && ! is_numeric( $value ) ) {
			return new \WP_Error( 'invalid_number', __( 'Enter a valid number.', 'glovario' ) );
		}
		if ( 'image' === $type && '' !== (string) $value && ! self::is_image( $value ) ) {
			return new \WP_Error( 'invalid_image', __( 'Choose an image from the Media Library.', 'glovario' ) );
		}
		return apply_filters( 'glovario_validate_variable_value', true, $value, $type );
	}

	private static function valid_link( $value ) {
		// This value is an href, so validation must not resolve the destination.
		$parts = wp_parse_url( (string) $value );
		return ! empty( $parts['host'] )
			&& ! isset( $parts['user'] )
			&& in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
			&& filter_var( $value, FILTER_VALIDATE_URL );
	}

	public static function static_html( $value ) {
		$clean = wp_kses(
			$value,
			array(
				'a'      => array(
					'href'   => true,
					'title'  => true,
					'rel'    => true,
					'target' => true,
				),
				'abbr'   => array( 'title' => true ),
				'b'      => array(),
				'br'     => array(),
				'em'     => array(),
				'i'      => array(),
				'mark'   => array(),
				's'      => array(),
				'small'  => array(),
				'span'   => array(),
				'strong' => array(),
				'sub'    => array(),
				'sup'    => array(),
				'u'      => array(),
			),
			array( 'http', 'https', 'mailto', 'tel' )
		);
		$links = new \WP_HTML_Tag_Processor( $clean );
		while ( $links->next_tag( 'A' ) ) {
			$rel = $links->get_attribute( 'rel' );
			$target = $links->get_attribute( 'target' );
			$tokens = is_string( $rel ) ? preg_split( '/[\x09\x0A\x0C\x0D ]+/', strtolower( $rel ), -1, PREG_SPLIT_NO_EMPTY ) : array();
			$safe_rel = null === $rel || ( $tokens && ! array_diff( $tokens, array( 'noopener', 'noreferrer', 'nofollow', 'sponsored', 'ugc', 'external' ) ) );
			if ( ! $safe_rel ) {
				$links->remove_attribute( 'rel' );
			}
			// A new tab must not be able to access the originating window.
			$target_name = is_string( $target ) ? strtolower( $target ) : '';
			$safe_target = '_self' === $target_name || ( '_blank' === $target_name && $safe_rel && array_intersect( $tokens, array( 'noopener', 'noreferrer' ) ) );
			if ( null !== $target && ! $safe_target ) {
				$links->remove_attribute( 'target' );
			}
		}
		return $links->get_updated_html();
	}

	public static function valid_static_html( $value ) {
		return ! preg_match( '~<\s*[!?]|(?:\[\[?/?[a-z][\w-]*(?:\s|/|\]))|\{\{|%%|\$\$~i', $value )
			&& self::html_comparison( self::static_html( $value ) ) === self::html_comparison( wp_kses_normalize_entities( $value ) )
			&& self::balanced_inline_html( $value );
	}

	/**
	 * Ignore serialization differences for well-formed links, but never ignore
	 * attributes being added or removed. WordPress versions can reorder them.
	 *
	 * @param string $value HTML to compare, not to render.
	 * @return string
	 */
	public static function html_comparison( $value ) {
		$attribute = '([a-z][a-z0-9-]*)\s*=\s*("([^"<>]*)"|\x27([^\x27<>]*)\x27)';
		return preg_replace_callback(
			'~<a((?:\s+' . $attribute . ')+)\s*>~i',
			static function ( $match ) use ( $attribute ) {
				preg_match_all( '~\s+' . $attribute . '~i', $match[1], $parts, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
				$attrs = array();
				foreach ( $parts as $part ) {
					$attrs[] = strtolower( $part[1] ) . '="' . esc_attr( html_entity_decode( $part[3] ?? $part[4], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '"';
				}
				sort( $attrs, SORT_STRING );
				return '<a ' . implode( ' ', $attrs ) . '>';
			},
			$value
		) ?? $value;
	}

	public static function balanced_inline_html( $value ) {
		$tags = new \WP_HTML_Tag_Processor( $value );
		$open = array();
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $tags->get_tag();
			if ( 'BR' === $tag ) {
				continue;
			}
			if ( $tags->is_tag_closer() ) {
				if ( array_pop( $open ) !== $tag ) {
					return false;
				}
			} else {
				if ( 'A' === $tag && in_array( 'A', $open, true ) ) {
					return false;
				}
				$open[] = $tag;
			}
		}
		return ! $open;
	}

	/**
	 * Whether a value is the ID of an image attachment.
	 *
	 * @param mixed $value Candidate attachment ID.
	 * @return bool
	 */
	public static function is_image( $value ) {
		$id = is_scalar( $value ) && ctype_digit( trim( (string) $value ) ) ? absint( $value ) : 0;
		return $id && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id );
	}
}
