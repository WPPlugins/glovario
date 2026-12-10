<?php

namespace Glovario\Domain;

defined( 'ABSPATH' ) || exit;

final class Renderer {
	private $types;

	public function __construct( TypeRegistry $types ) {
		$this->types = $types;
	}

	public function render( $value, $type, $context = array() ) {
		switch ( $type ) {
			case 'html':
				$output = self::render_static_html( $value, $context );
				break;
			case 'multiline':
				$output = nl2br( esc_html( (string) $value ) );
				break;
			case 'url':
				$output = esc_url( (string) $value );
				break;
			case 'email':
				$output = esc_html( (string) $value );
				break;
			case 'image':
				$output = $this->image( $value, $context );
				break;
			default:
				$output = esc_html( (string) $value );
		}
		$filtered = apply_filters( 'glovario_rendered_value', $output, $value, $type, $context );
		if ( $filtered === $output ) {
			return $output;
		}
		if ( 'html' === $type ) {
			return self::render_static_html( $filtered, $context );
		}
		// A callback may have added markup: allow only what post content allows.
		return wp_kses( (string) $filtered, self::allowed_html() );
	}

	private static function render_static_html( $value, $context ) {
		$clean = TypeRegistry::static_html( (string) $value );
		$plain = in_array( $context['source'] ?? '', array( 'token_menu', 'token_excerpt' ), true ) || ! TypeRegistry::balanced_inline_html( $clean );
		// Encode opening brackets so other rendering passes cannot execute a shortcode.
		return str_replace( '[', '&#91;', $plain ? esc_html( self::text( $clean, 'html' ) ) : $clean );
	}

	/**
	 * Post content markup plus the responsive image attributes that
	 * wp_get_attachment_image() prints, for output changed by a filter.
	 *
	 * @return array Allowed HTML for wp_kses().
	 */
	private static function allowed_html() {
		$allowed        = wp_kses_allowed_html( 'post' );
		$allowed['img'] = array_merge(
			$allowed['img'] ?? array(),
			array(
				'srcset'        => true,
				'sizes'         => true,
				'decoding'      => true,
				'fetchpriority' => true,
			)
		);
		return $allowed;
	}

	/**
	 * A value as plain text, for places that cannot show markup such as titles,
	 * menus, and search results; an image becomes its alternative text.
	 *
	 * @param mixed  $value Resolved value.
	 * @param string $type  Variable type.
	 * @return string
	 */
	public static function text( $value, $type ) {
		if ( 'html' === $type ) {
			return wp_strip_all_tags( (string) $value );
		}
		if ( 'image' !== $type ) {
			return (string) $value;
		}
		if ( ! TypeRegistry::is_image( $value ) ) {
			return '';
		}
		$alt = trim( (string) get_post_meta( absint( $value ), '_wp_attachment_image_alt', true ) );
		return '' !== $alt ? $alt : get_the_title( absint( $value ) );
	}

	/**
	 * Responsive image markup from the Media Library, with its alternative text.
	 *
	 * @param mixed $value   Attachment ID.
	 * @param array $context Render context; image_size selects a registered size.
	 * @return string
	 */
	private function image( $value, $context ) {
		if ( ! TypeRegistry::is_image( $value ) ) {
			return '';
		}
		$size = sanitize_key( (string) ( $context['image_size'] ?? '' ) );
		if ( ! in_array( $size, array_merge( get_intermediate_image_sizes(), array( 'full' ) ), true ) ) {
			$size = 'full';
		}
		return wp_get_attachment_image( absint( $value ), $size, false, array( 'class' => 'glovario-image' ) );
	}
}
