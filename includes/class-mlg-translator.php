<?php
/**
 * Translates the final HTML of front-end pages.
 *
 * The page is captured with an output buffer and split into tags and text with
 * a tokenizer. Only text segments and a few attributes are replaced; every
 * other byte of the page is left as it was, so theme/builder markup, inline
 * JSON, SVG and scripts are never re-serialized.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Translator {

	/** @var MLG_Router */
	private $router;

	/** Elements whose content is never translated (attributes may still be). */
	const SKIP_CONTENT = array( 'textarea', 'code', 'kbd', 'samp', 'svg', 'math', 'noscript', 'template' );

	const VOID = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	const ATTRS = array( 'alt', 'title', 'placeholder', 'aria-label' );

	const META_KEYS = array( 'description', 'og:title', 'og:description', 'og:image:alt', 'og:site_name', 'twitter:title', 'twitter:description', 'twitter:image:alt' );

	/** Max strings sent to machine translation per page view. */
	const MT_PER_REQUEST = 60;

	public function __construct( MLG_Router $router ) {
		$this->router = $router;
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 9999 );
	}

	public function should_translate() {
		if ( $this->router->is_default() ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() || is_trackback() || is_customize_preview() ) {
			return false;
		}
		// Page-builder live editors (Avada, Elementor, Beaver ...).
		foreach ( array( 'fb-edit', 'builder', 'elementor-preview', 'fl_builder', 'mlg_skip' ) as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return false;
			}
		}
		return (bool) apply_filters( 'mlg_should_translate', true, $this->router->current );
	}

	public function start_buffer() {
		if ( $this->should_translate() ) {
			ob_start( array( $this, 'process_buffer' ) );
		}
	}

	/**
	 * Output-buffer callback.
	 */
	public function process_buffer( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		if ( false === stripos( $html, '<html' ) && false === stripos( $html, '<body' ) ) {
			return $html;
		}
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'text/html' ) ) {
				return $html;
			}
		}
		try {
			return $this->translate_html( $html, $this->router->current );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'MultiLingual: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return $html;
		}
	}

	/**
	 * Translate a full HTML document or fragment.
	 *
	 * @param string $html HTML.
	 * @param string $lang Target language code.
	 * @param bool   $is_page Whether this is the main page output (collect strings, rewrite links).
	 * @return string
	 */
	public function translate_html( $html, $lang, $is_page = true ) {
		if ( (int) ini_get( 'pcre.backtrack_limit' ) < 10000000 ) {
			@ini_set( 'pcre.backtrack_limit', '10000000' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.Risky
		}

		$pattern = '~(<!--.*?-->|<!\[CDATA\[.*?\]\]>|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<[a-zA-Z/!?](?:[^>"\']|"[^"]*"|\'[^\']*\')*>)~is';
		$tokens  = preg_split( $pattern, $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $tokens ) ) {
			return $html;
		}

		$exclude    = MLG_Settings::exclude_classes();
		$text_jobs  = array(); // token index => original key.
		$attr_jobs  = array(); // token index => [ [ attr name, original key ] ... ].
		$link_jobs  = array(); // token index => true.
		$originals  = array();
		$skip_tag   = null;
		$skip_depth = 0;
		$count      = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( 0 === $i % 2 ) { // Text between tags.
				if ( null !== $skip_tag || '' === $token ) {
					continue;
				}
				$key = $this->normalize( $token );
				if ( null !== $key ) {
					$text_jobs[ $i ]   = $key;
					$originals[ $key ] = true;
				}
				continue;
			}

			$second = isset( $token[1] ) ? $token[1] : '';
			if ( '!' === $second || '?' === $second ) {
				continue; // Comment, doctype, CDATA.
			}
			if ( ! preg_match( '~^<(/?)([a-zA-Z][a-zA-Z0-9:-]*)~', $token, $m ) ) {
				continue;
			}
			$closing = '/' === $m[1];
			$name    = strtolower( $m[2] );
			if ( 'script' === $name || 'style' === $name ) {
				continue;
			}
			$self_closing = in_array( $name, self::VOID, true ) || '/>' === substr( $token, -2 );

			if ( null !== $skip_tag ) {
				if ( $name === $skip_tag ) {
					if ( $closing ) {
						--$skip_depth;
					} elseif ( ! $self_closing ) {
						++$skip_depth;
					}
					if ( $skip_depth <= 0 ) {
						$skip_tag = null;
					}
				}
				continue;
			}
			if ( $closing ) {
				continue;
			}

			$attrs = $this->parse_attributes( $token );

			if ( $this->is_excluded( $attrs, $exclude ) ) {
				if ( ! $self_closing ) {
					$skip_tag   = $name;
					$skip_depth = 1;
				}
				continue;
			}

			// Translatable attributes.
			$jobs = array();
			foreach ( $attrs as $attr => $value ) {
				$translatable = in_array( $attr, self::ATTRS, true )
					|| ( 'value' === $attr && 'input' === $name && isset( $attrs['type'] ) && in_array( strtolower( $attrs['type'] ), array( 'submit', 'button', 'reset' ), true ) )
					|| ( 'content' === $attr && 'meta' === $name && $this->is_translatable_meta( $attrs ) );
				if ( ! $translatable ) {
					continue;
				}
				$key = $this->normalize( $value );
				if ( null !== $key ) {
					$jobs[]            = array( $attr, $key );
					$originals[ $key ] = true;
				}
			}
			if ( $jobs ) {
				$attr_jobs[ $i ] = $jobs;
			}

			if ( $is_page && ( 'a' === $name || 'form' === $name ) && ! isset( $attrs['data-mlg-lang'] ) && ! isset( $attrs['hreflang'] ) ) {
				$link_jobs[ $i ] = true;
			}
			if ( $is_page && 'meta' === $name && isset( $attrs['property'] ) && 'og:locale' === strtolower( $attrs['property'] ) ) {
				$link_jobs[ $i ] = true;
			}

			if ( ! $self_closing && in_array( $name, self::SKIP_CONTENT, true ) ) {
				$skip_tag   = $name;
				$skip_depth = 1;
			}
		}

		// One lookup for the whole page.
		$translations = array();
		if ( $originals ) {
			// Search and 404 pages echo visitor input, so they never add strings.
			$collect = $is_page && MLG_Settings::get( 'collect_strings' ) && ! is_search() && ! is_404();
			$result  = MLG_DB::lookup( array_keys( $originals ), $lang, $collect, $is_page ? $this->router->neutral_path() : '' );

			$translations = $result['translations'];

			if ( $is_page && MLG_Settings::get( 'auto_translate' ) && $result['untranslated'] && MLG_Machine::is_configured() ) {
				$machine = MLG_Machine::translate_and_store( array_slice( $result['untranslated'], 0, self::MT_PER_REQUEST ), $lang );
				if ( is_array( $machine ) ) {
					$translations = array_merge( $translations, $machine );
				}
			}

			// Remember which strings this page has, for the "Translate this page" editor link.
			if ( $is_page && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
				set_transient( 'mlg_page_' . md5( $this->router->neutral_path() ), array_map( array( 'MLG_DB', 'hash' ), array_keys( $originals ) ), WEEK_IN_SECONDS );
			}
		}

		// Apply.
		foreach ( $text_jobs as $i => $key ) {
			if ( isset( $translations[ $key ] ) ) {
				preg_match( '/^(\s*)(.*?)(\s*)$/su', $tokens[ $i ], $ws );
				$tokens[ $i ] = ( isset( $ws[1] ) ? $ws[1] : '' ) . $this->escape_text( $translations[ $key ] ) . ( isset( $ws[3] ) ? $ws[3] : '' );
			}
		}
		foreach ( $attr_jobs as $i => $jobs ) {
			foreach ( $jobs as $job ) {
				if ( isset( $translations[ $job[1] ] ) ) {
					$tokens[ $i ] = $this->replace_attribute( $tokens[ $i ], $job[0], $translations[ $job[1] ] );
				}
			}
		}
		foreach ( $link_jobs as $i => $unused ) {
			$tokens[ $i ] = $this->localize_tag_links( $tokens[ $i ], $lang );
		}

		return implode( '', $tokens );
	}

	/**
	 * Translate a single string (used by mlg_translate()).
	 */
	public function translate_string( $text, $lang ) {
		$key = $this->normalize( $text );
		if ( null === $key || $this->router->is_default( $lang ) ) {
			return $text;
		}
		$result = MLG_DB::lookup( array( $key ), $lang, true );
		return isset( $result['translations'][ $key ] ) ? $result['translations'][ $key ] : $text;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Normalized lookup key of a text, or null when there is nothing to translate.
	 */
	public function normalize( $raw ) {
		$text = html_entity_decode( (string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		$text = trim( (string) $text );
		// Needs at least two letters in a row: skips numbers, dates (2026-09-01T11:33), symbols.
		if ( '' === $text || ! preg_match( '/\p{L}\p{L}|[\x{3040}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $text ) ) {
			return null;
		}
		if ( strlen( $text ) > 10000 ) {
			return null;
		}
		// Skip URLs, e-mails and things that look like code.
		if ( preg_match( '#^(https?://|www\.|mailto:|tel:)\S+$#i', $text ) || preg_match( '/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i', $text ) ) {
			return null;
		}
		return apply_filters( 'mlg_normalized_string', $text, $raw );
	}

	private function escape_text( $text ) {
		return htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8', false );
	}

	/**
	 * Attributes of a start tag: lower-cased name => decoded value.
	 */
	private function parse_attributes( $tag ) {
		$attrs = array();
		if ( preg_match_all( '~\s([a-zA-Z_:@][-a-zA-Z0-9_:.@]*)(?:\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>=`]+)))?~', $tag, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$name = strtolower( $m[1] );
				if ( isset( $attrs[ $name ] ) ) {
					continue;
				}
				$value          = isset( $m[5] ) && '' !== $m[5] ? $m[5] : ( isset( $m[4] ) && '' !== $m[4] ? $m[4] : ( isset( $m[3] ) ? $m[3] : '' ) );
				$attrs[ $name ] = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $attrs;
	}

	private function is_excluded( array $attrs, array $exclude ) {
		if ( isset( $attrs['translate'] ) && 'no' === strtolower( $attrs['translate'] ) ) {
			return true;
		}
		if ( isset( $attrs['data-no-translation'] ) || isset( $attrs['data-mlg-skip'] ) || ( isset( $attrs['id'] ) && 'wpadminbar' === $attrs['id'] ) ) {
			return true;
		}
		if ( ! empty( $attrs['class'] ) ) {
			$classes = preg_split( '/\s+/', $attrs['class'], -1, PREG_SPLIT_NO_EMPTY );
			if ( array_intersect( $classes, $exclude ) ) {
				return true;
			}
		}
		return false;
	}

	private function is_translatable_meta( array $attrs ) {
		$key = isset( $attrs['name'] ) ? $attrs['name'] : ( isset( $attrs['property'] ) ? $attrs['property'] : '' );
		return in_array( strtolower( $key ), self::META_KEYS, true );
	}

	/**
	 * Replace the value of one attribute inside a tag.
	 */
	private function replace_attribute( $tag, $attr, $value ) {
		$escaped = htmlspecialchars( $value, ENT_QUOTES, 'UTF-8', false );
		return preg_replace_callback(
			'~(\s' . preg_quote( $attr, '~' ) . '\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>=`]+)~i',
			function ( $m ) use ( $escaped ) {
				return $m[1] . '"' . $escaped . '"';
			},
			$tag,
			1
		);
	}

	/**
	 * Add the language slug to internal <a href> / <form action> URLs
	 * that were hard-coded in content (menus and permalinks already have it).
	 */
	private function localize_tag_links( $tag, $lang ) {
		if ( 0 === stripos( $tag, '<meta' ) ) {
			return $this->replace_attribute( $tag, 'content', $lang );
		}
		$router = $this->router;
		return preg_replace_callback(
			'~(\s(?:href|action)\s*=\s*)("([^"]*)"|\'([^\']*)\')~i',
			function ( $m ) use ( $router, $lang ) {
				$raw = isset( $m[4] ) && '' !== $m[4] ? $m[4] : $m[3];
				$url = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
				if ( '' === $url || '#' === $url[0] ) {
					return $m[0];
				}
				$path = $router->relative_path( $url );
				if ( $router->is_system_path( ltrim( $path, '/' ) ) ) {
					return $m[0];
				}
				$new = $router->convert_url( $url, $lang );
				if ( $new === $url ) {
					return $m[0];
				}
				return $m[1] . '"' . esc_attr( $new ) . '"';
			},
			$tag,
			1
		);
	}
}
