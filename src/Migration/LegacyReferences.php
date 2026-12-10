<?php

namespace Glovario\Migration;

defined( 'ABSPATH' ) || exit;

/** Rewrites supported text references in place, keeping the surrounding bytes intact. */
final class LegacyReferences {
	const MAX_CONTENT_BYTES = 262144;
	const REPORT_LIMIT = 100;
	private const BLOCKS = array( 'paragraph', 'heading', 'shortcode', 'list', 'list-item', 'quote', 'group', 'columns', 'column', 'details' );
	private const PROTECTED = array( 'code', 'pre', 'script', 'style', 'textarea', 'template', 'svg', 'iframe', 'object', 'select', 'noscript' );

	public function rewrite( $content, Source $source, $mapping, $report = false ) {
		$result = array(
			'content' => $content,
			'converted' => 0,
			'unresolved' => 0,
			'example' => array(),
			'targets' => array(),
			'remaining' => array(),
			'matches' => array(),
		);
		$source_tags = implode(
			'|',
			array_map(
				static function ( $tag ) {
					return preg_quote( $tag, '~' );
				},
				$source::TAGS
			)
		);
		$token = $source->token_prefix() ? '|\{\{\s*' . preg_quote( $source->token_prefix(), '~' ) . '[^{}]*\}\}' : '';
		$result['unresolved'] = (int) preg_match_all( '~\[(?:' . $source_tags . ')(?![\w-])' . $token . '~i', $content );
		if ( ! $result['unresolved'] || ( ! $mapping && ! $report ) || strlen( $content ) > self::MAX_CONTENT_BYTES ) {
			return $result;
		}

		preg_match_all( '~\[\[?/?([a-zA-Z0-9_-]+)(?=[\s/\]])~', $content, $tags );
		$names = array_values( array_unique( $tags[1] ) );
		if ( count( $names ) > 128 ) {
			return $result;
		}
		$shortcodes = array();
		if ( $names && false === preg_match_all( '/' . get_shortcode_regex( $names ) . '/s', $content, $shortcodes, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return $result;
		}
		$ranges = $this->text_ranges( $content );
		$rewrites = array();
		foreach ( $shortcodes as $hit ) {
			$tag = strtolower( $hit[2][0] );
			if ( ! in_array( $tag, $source::TAGS, true ) ) {
				continue;
			}
			$id = $source->reference( $tag, $hit[3][0] );
			$simple = $tag === $hit[2][0] && '' === $hit[1][0] && '' === ( $hit[6][0] ?? '' ) && '' === ( $hit[5][0] ?? '' ) &&
				null !== $id && $this->inside_text( $hit[0], $ranges, $content );
			if ( $simple && isset( $mapping[ $id ] ) ) {
				$rewrites[ $hit[0][1] ] = array( $hit[0][0], $this->shortcode( $mapping[ $id ] ), $mapping[ $id ] );
				if ( $report ) {
					$this->report_reference( $result['matches'], $id, $tag, 'retry' );
				}
			} elseif ( $report ) {
				$identifier = $id ?? $source->report_identifier( $tag, $hit[3][0] );
				$this->report_reference( $result['remaining'], $identifier, $tag, $simple ? 'not_linked' : 'manual' );
			}
		}
		if ( $token ) {
			preg_match_all( '~' . substr( $token, 1 ) . '~i', $content, $tokens, PREG_OFFSET_CAPTURE );
			foreach ( $tokens[0] as $hit ) {
				$id = $source->token( $hit[0] );
				if ( null === $id || ! $this->inside_text( $hit, $ranges, $content ) ) {
					if ( $report ) {
						$this->report_reference( $result['remaining'], $id, '', 'manual' );
					}
					continue;
				}
				foreach ( $shortcodes as $shortcode ) {
					if ( $hit[1] >= $shortcode[0][1] && $hit[1] < $shortcode[0][1] + strlen( $shortcode[0][0] ) ) {
						if ( $report ) {
							$this->report_reference( $result['remaining'], $id, '', 'manual' );
						}
						continue 2;
					}
				}
				if ( ! isset( $mapping[ $id ] ) ) {
					if ( $report ) {
						$this->report_reference( $result['remaining'], $id, '', 'not_linked' );
					}
					continue;
				}
				$rewrites[ $hit[1] ] = array( $hit[0], $this->shortcode( $mapping[ $id ] ), $mapping[ $id ] );
				if ( $report ) {
					$this->report_reference( $result['matches'], $id, '', 'retry' );
				}
			}
		}
		ksort( $rewrites, SORT_NUMERIC );
		$result['example'] = $rewrites ? array_slice( reset( $rewrites ), 0, 2 ) : array();
		$result['targets'] = array_values( array_unique( array_column( $rewrites, 2 ) ) );
		$result['converted'] = count( $rewrites );
		$result['unresolved'] = max( 0, $result['unresolved'] - $result['converted'] );
		foreach ( array_reverse( $rewrites, true ) as $offset => $pair ) {
			$result['content'] = substr_replace( $result['content'], $pair[1], $offset, strlen( $pair[0] ) );
		}
		return $result;
	}

	private function report_reference( &$rows, $id, $tag, $reason ) {
		if ( count( $rows ) < self::REPORT_LIMIT ) {
			$rows[] = array(
				'key' => is_string( $id ) && preg_match( '/^(?:[a-zA-Z0-9_-]{1,60}|#[0-9]{1,20})$/D', $id ) ? $id : '',
				'tag' => $tag,
				'reason' => $reason,
			);
		}
	}

	private function shortcode( $key ) {
		return '[glvr key="' . $key . '"]';
	}

	private function inside_text( $hit, $ranges, $content ) {
		$end = $hit[1] + strlen( $hit[0] );
		// Incomplete escape delimiters are ambiguous for every supported source.
		if ( ( $hit[1] > 0 && in_array( $content[ $hit[1] - 1 ], array( '[', '{', '\\' ), true ) ) || in_array( $content[ $end ] ?? '', array( ']', '}' ), true ) ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			if ( $hit[1] >= $range[0] && $end <= $range[1] ) {
				return true;
			}
			if ( $range[0] > $hit[1] ) {
				break;
			}
		}
		return false;
	}

	private function text_ranges( $content ) {
		$ranges = array();
		$blocks = array();
		$protected = array();
		$offset = 0;
		foreach ( wp_html_split( $content ) as $part ) {
			$length = strlen( $part );
			if ( preg_match( '~^<!--\s*(/?)wp:([a-z0-9_/-]+).*?(/?)\s*-->$~sD', $part, $match ) ) {
				$name = 0 === strpos( $match[2], 'core/' ) ? substr( $match[2], 5 ) : $match[2];
				if ( '/' === $match[1] ) {
					if ( array_pop( $blocks ) !== $name ) {
						return array();
					}
				} elseif ( '/' !== $match[3] ) {
					$blocks[] = $name;
				}
			} elseif ( '<' === substr( $part, 0, 1 ) ) {
				if ( preg_match( '~^<(/?)([a-z][a-z0-9-]*)\b~i', $part, $match ) && in_array( strtolower( $match[2] ), self::PROTECTED, true ) ) {
					$name = strtolower( $match[2] );
					if ( '/' === $match[1] ) {
						if ( array_pop( $protected ) !== $name ) {
							return array();
						}
					} else {
						$protected[] = $name;
					}
				}
			} elseif ( ! $protected && ! array_diff( $blocks, self::BLOCKS ) && $length ) {
				$ranges[] = array( $offset, $offset + $length );
			}
			$offset += $length;
		}
		return $blocks || $protected ? array() : $ranges;
	}
}
