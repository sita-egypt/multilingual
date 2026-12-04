<?php
/**
 * Translation blocks: translate a whole element (a paragraph with links or
 * bold words in it) as one string instead of text node by text node.
 *
 * A block is stored as its inner content with the inline tags replaced by
 * numbered placeholders, without their attributes:
 *
 *   Read <a href="/x/" class="y">our <b>terms</b></a> first.
 *   => Read {1}our {2}terms{/2}{/1} first.
 *
 * The translation uses the same placeholders in any order. When the page is
 * rendered the placeholders are filled with the page's current tags, so links
 * keep their (language-prefixed) URLs and attributes.
 *
 * Only blocks merged in the visual editor are translated this way
 * (mlg_strings.is_block = 1); every other element keeps per-node strings.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Blocks {

	/** Elements that can be merged into one block. */
	const BLOCK_TAGS = array( 'p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'td', 'th', 'dt', 'dd', 'figcaption', 'blockquote', 'label', 'caption', 'summary', 'legend' );

	/** Inline elements a block may contain. */
	const INLINE_TAGS = array( 'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'del', 'dfn', 'em', 'font', 'i', 'img', 'ins', 'mark', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'wbr' );

	const PLACEHOLDER = '~\{(/?)(\d+)(/?)\}~';

	/**
	 * Build the key of a candidate block from its inner tokens.
	 *
	 * @param array $tokens Token list (even = text, odd = tag).
	 * @param int   $start  Index of the block's opening tag.
	 * @param int   $end    Index of the block's closing tag.
	 * @return array|null [ key, tags ] where tags is n => [ open index, close index|null ], or null.
	 */
	public static function build( array $tokens, $start, $end ) {
		$key   = '';
		$tags  = array();
		$stack = array();
		$n     = 0;
		for ( $i = $start + 1; $i < $end; $i++ ) {
			$t = $tokens[ $i ];
			if ( 0 === $i % 2 ) {
				$key .= str_replace( array( '{', '}' ), array( '(', ')' ), html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				continue;
			}
			if ( ! preg_match( '~^<(/?)([a-zA-Z][a-zA-Z0-9:-]*)~', $t, $m ) ) {
				return null;
			}
			$name = strtolower( $m[2] );
			if ( '/' === $m[1] ) {
				$top = end( $stack );
				if ( ! $top || $top[1] !== $name ) {
					return null;
				}
				array_pop( $stack );
				$tags[ $top[0] ][1] = $i;
				$key               .= '{/' . $top[0] . '}';
				continue;
			}
			++$n;
			if ( in_array( $name, MLG_Translator::VOID, true ) || '/>' === substr( $t, -2 ) ) {
				$tags[ $n ] = array( $i, null );
				$key       .= '{' . $n . '/}';
			} else {
				$tags[ $n ] = array( $i, null );
				$stack[]    = array( $n, $name );
				$key       .= '{' . $n . '}';
			}
		}
		if ( $stack || ! $n ) {
			return null;
		}
		$key = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $key ) );
		if ( '' === $key || strlen( $key ) > 10000 ) {
			return null;
		}
		// Only worth a block when the text is split in two or more pieces with words
		// ("Read {1}our terms{/1} first"), not a single link ("{1}Home{/1}").
		// Some of the words must sit outside every tag (so a row of icon links is not a block).
		$pieces = 0;
		$outer  = false;
		$depth  = 0;
		$parts  = preg_split( self::PLACEHOLDER, $key, -1, PREG_SPLIT_DELIM_CAPTURE );
		for ( $i = 0, $c = count( $parts ); $i < $c; $i += 4 ) {
			if ( preg_match( '/\p{L}\p{L}|[\x{3040}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $parts[ $i ] ) ) {
				++$pieces;
				$outer = $outer || 0 === $depth;
			}
			if ( isset( $parts[ $i + 1 ] ) && '/' !== $parts[ $i + 3 ] ) {
				$depth += '/' === $parts[ $i + 1 ] ? -1 : 1;
			}
		}
		if ( $pieces < 2 || ! $outer ) {
			return null;
		}
		return array( $key, $tags );
	}

	/**
	 * Whether a text looks like a block key (has placeholders).
	 */
	public static function is_key( $text ) {
		return (bool) preg_match( self::PLACEHOLDER, (string) $text );
	}

	/**
	 * Sorted placeholder list of a text, or null when they are not properly nested.
	 */
	public static function placeholders( $text ) {
		preg_match_all( self::PLACEHOLDER, (string) $text, $m, PREG_SET_ORDER );
		$stack = array();
		$list  = array();
		foreach ( $m as $p ) {
			$list[] = $p[0];
			if ( '/' === $p[3] ) {
				continue;
			}
			if ( '/' === $p[1] ) {
				if ( end( $stack ) !== $p[2] ) {
					return null;
				}
				array_pop( $stack );
			} else {
				$stack[] = $p[2];
			}
		}
		if ( $stack ) {
			return null;
		}
		sort( $list );
		return $list;
	}

	/**
	 * A translation must keep exactly the placeholders of the original, properly nested.
	 */
	public static function valid( $original, $translation ) {
		$a = self::placeholders( $original );
		$b = self::placeholders( $translation );
		return null !== $a && null !== $b && $a === $b;
	}

	/**
	 * Fill a translation's placeholders with the page's tags.
	 *
	 * @param string   $translation Translated key.
	 * @param array    $tags        n => [ open index, close index ].
	 * @param string[] $tokens      Current tokens (attributes and links already translated).
	 * @param callable $escape      Escapes a text piece.
	 * @return string|null HTML, or null when a placeholder is unknown.
	 */
	public static function render( $translation, array $tags, array $tokens, $escape ) {
		$parts = preg_split( self::PLACEHOLDER, $translation, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';
		for ( $i = 0, $c = count( $parts ); $i < $c; $i += 4 ) {
			$html .= call_user_func( $escape, $parts[ $i ] );
			if ( ! isset( $parts[ $i + 1 ] ) ) {
				break;
			}
			$n = (int) $parts[ $i + 2 ];
			if ( ! isset( $tags[ $n ] ) ) {
				return null;
			}
			$index = '/' === $parts[ $i + 1 ] ? $tags[ $n ][1] : $tags[ $n ][0];
			if ( null === $index ) {
				return null;
			}
			$html .= $tokens[ $index ];
		}
		return $html;
	}

	/**
	 * Tag map for the editor preview (n => [ open tag, close tag ]).
	 */
	public static function tag_html( array $tags, array $tokens ) {
		$out = array();
		foreach ( $tags as $n => $pair ) {
			$out[ $n ] = array( $tokens[ $pair[0] ], null === $pair[1] ? '' : $tokens[ $pair[1] ] );
		}
		return $out;
	}

	/**
	 * Placeholders to HTML for machine translation: {1}x{/1} => <span data-i="1">x</span>.
	 */
	public static function to_machine( $key, $escape ) {
		$parts = preg_split( self::PLACEHOLDER, $key, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';
		for ( $i = 0, $c = count( $parts ); $i < $c; $i += 4 ) {
			$html .= call_user_func( $escape, $parts[ $i ] );
			if ( ! isset( $parts[ $i + 1 ] ) ) {
				break;
			}
			if ( '/' === $parts[ $i + 3 ] ) {
				$html .= '<span data-v="' . (int) $parts[ $i + 2 ] . '"></span>';
			} elseif ( '/' === $parts[ $i + 1 ] ) {
				$html .= '</span>';
			} else {
				$html .= '<span data-i="' . (int) $parts[ $i + 2 ] . '">';
			}
		}
		return $html;
	}

	/**
	 * Machine-translated HTML back to placeholders. Other tags (e.g. translate="no" wrappers) are dropped.
	 */
	public static function from_machine( $html ) {
		$parts = preg_split( '~(<[^>]+>)~', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		$stack = array();
		foreach ( $parts as $p ) {
			if ( '' === $p ) {
				continue;
			}
			if ( '<' !== $p[0] ) {
				$out .= str_replace( array( '{', '}' ), array( '(', ')' ), html_entity_decode( $p, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			} elseif ( preg_match( '~^<span[^>]*\bdata-v="(\d+)"~i', $p, $m ) ) {
				$out .= '{' . $m[1] . '/}';
				$stack[] = null; // Its </span> follows.
			} elseif ( preg_match( '~^<span[^>]*\bdata-i="(\d+)"~i', $p, $m ) ) {
				$out    .= '{' . $m[1] . '}';
				$stack[] = $m[1];
			} elseif ( preg_match( '~^<span\b~i', $p ) ) {
				$stack[] = false; // Unrelated span.
			} elseif ( preg_match( '~^</span~i', $p ) ) {
				$n = array_pop( $stack );
				if ( is_string( $n ) ) {
					$out .= '{/' . $n . '}';
				}
			}
		}
		return trim( (string) preg_replace( '/[ \t]+/u', ' ', $out ) );
	}
}
