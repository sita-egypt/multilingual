<?php
/**
 * Translates the final HTML of front-end pages.
 *
 * The page is captured with an output buffer and split into tags and text with
 * a tokenizer. Only text segments and a few attributes are replaced; every
 * other byte of the page is left as it was, so theme/builder markup, inline
 * JSON, SVG and scripts are never re-serialized.
 *
 * In editor preview mode (see MLG_Editor) every translatable text is also
 * marked so the visual editor can select it.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Translator {

	/** @var MLG_Router */
	private $router;

	/** Elements whose content is never translated (attributes may still be). */
	const SKIP_CONTENT = array( 'textarea', 'code', 'kbd', 'samp', 'svg', 'math', 'noscript', 'template' );

	/** Elements whose text may be translated but must not contain markup (editor markers). */
	const NO_MARKUP = array( 'title', 'option' );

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
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() || is_trackback() || is_customize_preview() ) {
			return false;
		}
		// Page-builder live editors (Avada, Elementor, Beaver ...).
		foreach ( array( 'fb-edit', 'builder', 'elementor-preview', 'fl_builder', 'mlg_skip' ) as $param ) {
			if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return false;
			}
		}
		if ( $this->router->is_excluded_path() ) {
			return false;
		}
		if ( $this->router->is_default() && ! MLG_Editor::is_preview() ) {
			return false;
		}
		return (bool) apply_filters( 'mlg_should_translate', true, $this->router->current );
	}

	/**
	 * Whether this page view may add strings to the list or start automatic machine translation.
	 *
	 * Visitor input must never get in: search and 404 pages echo it, and so can any URL with a
	 * query string or a POST (e.g. a held comment shown with ?unapproved=…&moderation-hash=…).
	 * Administrators and the editor preview are trusted.
	 */
	public function may_learn() {
		if ( is_search() || is_404() ) {
			return false;
		}
		if ( MLG_Editor::is_preview() || current_user_can( MLG_Editor::CAP ) ) {
			return true;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$query  = isset( $_SERVER['QUERY_STRING'] ) ? (string) $_SERVER['QUERY_STRING'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared with ''.
		return ( 'GET' === $method || 'HEAD' === $method ) && '' === $query;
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
	 * @param string $html    HTML.
	 * @param string $lang    Target language code.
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

		$preview    = $is_page && MLG_Editor::is_preview();
		$is_default = $this->router->is_default( $lang );
		$exclude    = MLG_Settings::exclude_classes();
		$mt_exclude = MLG_Settings::list_setting( 'mt_exclude_classes' );
		$text_jobs  = array(); // token index => original key.
		$attr_jobs  = array(); // token index => [ [ attr name, original key ] ... ].
		$link_jobs  = array(); // token index => true.
		$originals  = array(); // original => type.
		$no_mt      = array(); // originals that must not be machine-translated.
		$skip_tag   = null;
		$skip_depth = 0;
		$mt_tag     = null;
		$mt_depth   = 0;
		$no_markup  = null; // Inside <title> / <option>.
		$count      = count( $tokens );
		$links      = $is_page && ! $is_default && MLG_Settings::get( 'force_custom_links' );

		// Editor preview: only the markers added below may exist, never copies in the page's own markup.
		if ( $preview ) {
			for ( $i = 1; $i < $count; $i += 2 ) {
				if ( false !== stripos( $tokens[ $i ], 'data-mlg-' ) && preg_match( '~^<[a-zA-Z]~', $tokens[ $i ] ) ) {
					$tokens[ $i ] = $this->strip_markers( $tokens[ $i ] );
				}
			}
		}

		// Translation blocks: elements whose content can be translated as one string.
		$candidates = array(); // start index => [ end index, key, tags ].
		foreach ( $this->block_candidates( $tokens ) as $start => $end ) {
			$built = MLG_Blocks::build( $tokens, $start, $end );
			if ( $built ) {
				$candidates[ $start ] = array( $end, $built[0], $built[1] );
			}
		}
		$merged = array();
		if ( $candidates ) {
			$hashes = array();
			foreach ( $candidates as $c ) {
				$hashes[] = MLG_DB::hash( $c[1] );
			}
			$merged = MLG_DB::block_hashes( $hashes );
		}
		$block_jobs  = array(); // start index => [ end index, key, tags ].
		$block_marks = array(); // start index => key (preview: blocks that can be merged).
		$block_until = -1;

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( 0 === $i % 2 ) { // Text between tags.
				if ( null !== $skip_tag || '' === $token || $i < $block_until ) {
					continue;
				}
				$key = $this->normalize( $token );
				if ( null !== $key ) {
					$text_jobs[ $i ] = array( $key, null === $no_markup );
					if ( ! isset( $originals[ $key ] ) ) {
						$originals[ $key ] = null !== $no_markup ? $no_markup : 'text';
					}
					if ( null !== $mt_tag ) {
						$no_mt[ $key ] = true;
					}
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
			if ( null !== $mt_tag && $name === $mt_tag ) {
				if ( $closing ) {
					--$mt_depth;
				} elseif ( ! $self_closing ) {
					++$mt_depth;
				}
				if ( $mt_depth <= 0 ) {
					$mt_tag = null;
				}
			}
			if ( in_array( $name, self::NO_MARKUP, true ) ) {
				$no_markup = $closing ? null : $name;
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
			if ( null === $mt_tag && $mt_exclude && ! $self_closing && $this->has_class( $attrs, $mt_exclude ) ) {
				$mt_tag   = $name;
				$mt_depth = 1;
			}

			// Translatable attributes.
			$jobs = array();
			foreach ( $attrs as $attr => $value ) {
				$is_meta      = 'content' === $attr && 'meta' === $name && $this->is_translatable_meta( $attrs );
				$translatable = in_array( $attr, self::ATTRS, true )
					|| ( 'value' === $attr && 'input' === $name && isset( $attrs['type'] ) && in_array( strtolower( $attrs['type'] ), array( 'submit', 'button', 'reset' ), true ) )
					|| $is_meta;
				if ( ! $translatable ) {
					continue;
				}
				$key = $this->normalize( $value );
				if ( null !== $key ) {
					$jobs[] = array( $attr, $key );
					if ( ! isset( $originals[ $key ] ) ) {
						$originals[ $key ] = $is_meta ? 'meta' : ( 'title' === $attr ? 'title_attr' : $attr );
					}
					if ( null !== $mt_tag ) {
						$no_mt[ $key ] = true;
					}
				}
			}
			if ( $jobs ) {
				$attr_jobs[ $i ] = $jobs;
			}

			if ( $links && ( 'a' === $name || 'form' === $name ) && ! isset( $attrs['data-mlg-lang'] ) && ! isset( $attrs['hreflang'] ) ) {
				$link_jobs[ $i ] = true;
			}
			if ( $is_page && ! $is_default && 'meta' === $name && isset( $attrs['property'] ) && 'og:locale' === strtolower( $attrs['property'] ) ) {
				$link_jobs[ $i ] = true;
			}

			if ( ! $self_closing && in_array( $name, self::SKIP_CONTENT, true ) ) {
				$skip_tag   = $name;
				$skip_depth = 1;
			}

			if ( isset( $candidates[ $i ] ) && null === $skip_tag && $i > $block_until ) {
				list( $end, $key ) = $candidates[ $i ];
				if ( isset( $merged[ MLG_DB::hash( $key ) ] ) ) {
					$block_jobs[ $i ] = $candidates[ $i ];
					$block_until      = $end;
					$originals[ $key ] = 'block';
					if ( null !== $mt_tag ) {
						$no_mt[ $key ] = true;
					}
				} elseif ( $preview ) {
					$block_marks[ $i ] = $key;
				}
			}
		}

		if ( ! $originals ) {
			return $preview ? $this->inject_preview( implode( '', $tokens ), $lang, array(), array() ) : implode( '', $tokens );
		}

		// One lookup for the whole page.
		// Only page views that cannot carry visitor input add strings (see may_learn(); the editor always collects).
		$learn   = $is_page && $this->may_learn();
		$collect = $learn && ( $preview || MLG_Settings::get( 'collect_strings' ) );
		$path    = $is_page ? $this->router->neutral_path() : '';
		$keys    = array_keys( $originals );

		$all = array();
		if ( $preview ) {
			$all          = MLG_DB::lookup_all( $keys, array_keys( MLG_Settings::translation_languages() ), $collect, $path );
			$translations = array();
			foreach ( $all as $original => $row ) {
				if ( isset( $row['t'][ $lang ] ) ) {
					$translations[ $original ] = $row['t'][ $lang ];
				}
			}
			$untranslated = $is_default ? array() : array_values( array_diff( $keys, array_keys( $translations ) ) );
		} else {
			$result       = MLG_DB::lookup( $keys, $lang, $collect, $path );
			$translations = $result['translations'];
			$untranslated = $result['untranslated'];
		}

		// Automatic machine translation: same rule as collecting, and only for texts already in the strings list,
		// so a visitor can never have their own text translated (and paid for).
		if ( $learn && ! $is_default && $untranslated && MLG_Machine::auto_allowed() ) {
			$candidates = array_values( array_diff( $untranslated, array_keys( $no_mt ) ) );
			$candidates = array_slice( array_values( array_intersect( $candidates, array_keys( MLG_DB::known( $candidates ) ) ) ), 0, self::MT_PER_REQUEST );
			$machine    = $candidates ? MLG_Machine::translate_and_store( $candidates, $lang ) : array();
			if ( is_array( $machine ) ) {
				$translations = array_merge( $translations, $machine );
				foreach ( $machine as $original => $text ) {
					$all[ $original ]['t'][ $lang ] = $text;
					$all[ $original ]['s'][ $lang ] = MLG_DB::STATUS_MACHINE;
				}
			}
		}

		// Remember which strings this page has, for the "Translate this page" link.
		if ( $is_page && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			set_transient( 'mlg_page_' . md5( $path ), array_map( array( 'MLG_DB', 'hash' ), $keys ), WEEK_IN_SECONDS );
		}

		// Apply.
		foreach ( $text_jobs as $i => $job ) {
			list( $key, $markup_ok ) = $job;
			$has = ! $is_default && isset( $translations[ $key ] );
			if ( ! $has && ! ( $preview && $markup_ok ) ) {
				continue;
			}
			preg_match( '/^(\s*)(.*?)(\s*)$/su', $tokens[ $i ], $ws );
			$inner = $has ? $this->escape_text( $translations[ $key ] ) : ( isset( $ws[2] ) ? $ws[2] : '' );
			if ( $preview && $markup_ok ) {
				$inner = '<mlg-t data-mlg-h="' . MLG_DB::hash( $key ) . '">' . $inner . '</mlg-t>';
			}
			$tokens[ $i ] = ( isset( $ws[1] ) ? $ws[1] : '' ) . $inner . ( isset( $ws[3] ) ? $ws[3] : '' );
		}
		foreach ( $attr_jobs as $i => $jobs ) {
			$marks = array();
			foreach ( $jobs as $job ) {
				if ( ! $is_default && isset( $translations[ $job[1] ] ) ) {
					$tokens[ $i ] = $this->replace_attribute( $tokens[ $i ], $job[0], $translations[ $job[1] ] );
				}
				$marks[] = $job[0] . ':' . MLG_DB::hash( $job[1] );
			}
			if ( $preview && 0 !== stripos( $tokens[ $i ], '<meta' ) ) {
				$tokens[ $i ] = preg_replace( '~\s*(/?)>$~', ' data-mlg-attr="' . esc_attr( implode( ';', $marks ) ) . '"$1>', $tokens[ $i ], 1 );
			}
		}
		foreach ( $link_jobs as $i => $unused ) {
			$tokens[ $i ] = $this->localize_tag_links( $tokens[ $i ], $lang );
		}

		// Blocks last: their placeholders are filled with the tags translated above.
		$block_tags = array();
		$escape     = function ( $text ) {
			return $this->escape_text( $text );
		};
		foreach ( $block_jobs as $start => $job ) {
			list( $end, $key, $tags ) = $job;
			if ( $preview ) {
				$block_tags[ $key ] = MLG_Blocks::tag_html( $tags, $tokens );
			}
			$inner = ! $is_default && isset( $translations[ $key ] ) ? MLG_Blocks::render( $translations[ $key ], $tags, $tokens, $escape ) : null;
			if ( null !== $inner ) {
				$tokens[ $start + 1 ] = $inner;
				for ( $k = $start + 2; $k < $end; $k++ ) {
					$tokens[ $k ] = '';
				}
			}
			if ( $preview ) {
				$tokens[ $start + 1 ] = '<mlg-t data-mlg-h="' . MLG_DB::hash( $key ) . '" data-mlg-block="1">' . $tokens[ $start + 1 ];
				$tokens[ $end - 1 ]  .= '</mlg-t>';
			}
		}
		$blocks = array();
		foreach ( $block_marks as $start => $key ) {
			$h              = MLG_DB::hash( $key );
			$blocks[ $h ]   = $key;
			$tokens[ $start ] = preg_replace( '~\s*(/?)>$~', ' data-mlg-block="' . $h . '"$1>', $tokens[ $start ], 1 );
		}

		$html = implode( '', $tokens );
		return $preview ? $this->inject_preview( $html, $lang, $originals, $all, $blocks, $block_tags ) : $html;
	}

	/**
	 * Add the editor's string list and preview script to a page.
	 */
	private function inject_preview( $html, $lang, array $originals, array $all, array $blocks = array(), array $block_tags = array() ) {
		$strings = array();
		foreach ( $originals as $original => $type ) {
			$item = array(
				'h'    => MLG_DB::hash( $original ),
				'o'    => $original,
				'type' => $type,
				't'    => isset( $all[ $original ]['t'] ) ? (object) $all[ $original ]['t'] : new stdClass(),
				's'    => isset( $all[ $original ]['s'] ) ? (object) $all[ $original ]['s'] : new stdClass(),
			);
			if ( isset( $block_tags[ $original ] ) ) {
				$item['tags'] = (object) $block_tags[ $original ];
			}
			$strings[] = $item;
		}
		$urls = array();
		foreach ( MLG_Settings::languages() as $code => $l ) {
			$urls[ $code ] = $this->router->url_for_language( $code );
		}
		$data = array(
			'lang'    => $lang,
			'url'     => MLG_Editor::clean_url( $this->router->current_url() ),
			'urls'    => $urls,
			'strings' => $strings,
			'blocks'  => (object) $blocks,
			'i18n'    => array(
				'merge' => __( 'Translate entire block element', 'multilingual' ),
				'split' => __( 'Split block to translate strings individually', 'multilingual' ),
			),
		);
		$inject  = '<script type="application/json" id="mlg-preview-data">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
		$inject .= '<link rel="stylesheet" href="' . esc_url( MLG_URL . 'assets/css/preview.css?ver=' . MLG_VERSION ) . '">';
		$inject .= '<script src="' . esc_url( MLG_URL . 'assets/js/preview.js?ver=' . MLG_VERSION ) . '"></script>';

		$pos = strripos( $html, '</body>' );
		return false === $pos ? $html . $inject : substr_replace( $html, $inject, $pos, 0 );
	}

	/**
	 * Elements that contain only inline markup and text: start index => end index.
	 */
	private function block_candidates( array $tokens ) {
		$frames  = array();
		$out     = array();
		$count   = count( $tokens );
		$exclude = MLG_Settings::exclude_classes();
		for ( $i = 1; $i < $count; $i += 2 ) {
			$t = $tokens[ $i ];
			if ( ! preg_match( '~^<(/?)([a-zA-Z][a-zA-Z0-9:-]*)~', $t, $m ) ) {
				foreach ( $frames as $k => $f ) {
					$frames[ $k ]['ok'] = false; // Comment, CDATA ...
				}
				continue;
			}
			$name   = strtolower( $m[2] );
			$inline = in_array( $name, MLG_Blocks::INLINE_TAGS, true );
			if ( '/' === $m[1] ) {
				if ( in_array( $name, MLG_Blocks::BLOCK_TAGS, true ) ) {
					for ( $k = count( $frames ) - 1; $k >= 0 && $frames[ $k ]['name'] !== $name; $k-- ) {
						continue;
					}
					if ( $k >= 0 ) {
						$frames = array_slice( $frames, 0, $k + 1 );
						$f      = array_pop( $frames );
						if ( $f['ok'] && $f['inline'] ) {
							$out[ $f['start'] ] = $i;
						}
						continue;
					}
				}
				if ( ! $inline ) {
					foreach ( $frames as $k => $f ) {
						$frames[ $k ]['ok'] = false;
					}
				}
				continue;
			}
			if ( $frames ) {
				$bad = ! $inline || $this->is_excluded( $this->parse_attributes( $t ), $exclude );
				foreach ( $frames as $k => $f ) {
					if ( $bad ) {
						$frames[ $k ]['ok'] = false;
					} else {
						$frames[ $k ]['inline'] = true;
					}
				}
			}
			if ( in_array( $name, MLG_Blocks::BLOCK_TAGS, true ) && '/>' !== substr( $t, -2 ) ) {
				$frames[] = array( 'name' => $name, 'start' => $i, 'ok' => true, 'inline' => false );
			}
		}
		return $out;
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
		if ( '' === $text || strlen( $text ) > 10000 ) {
			return null;
		}
		// Needs at least two letters in a row: skips numbers, dates (2026-09-01T11:33), symbols.
		$has_words = preg_match( '/\p{L}\p{L}|[\x{3040}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $text );
		if ( ! $has_words ) {
			// Optional: numbers such as phone numbers (Translate numbers and numerals).
			if ( ! MLG_Settings::get( 'translate_numbers' ) || ! preg_match( '/\p{N}/u', $text ) ) {
				return null;
			}
		}
		// Skip URLs and e-mails.
		if ( preg_match( '#^(https?://|www\.|mailto:|tel:)\S+$#i', $text ) || preg_match( '/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i', $text ) ) {
			return null;
		}
		return apply_filters( 'mlg_normalized_string', $text, $raw );
	}

	private function escape_text( $text ) {
		return htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8', false );
	}

	/**
	 * Attributes of a start tag with their position, read the way a browser reads them:
	 * an attribute starts after whitespace or "/", and a quoted value is one piece.
	 *
	 * Only the first attribute of a name counts (browsers ignore repeats).
	 *
	 * @return array lower-cased name => [ 'name' => as written, 'value' => decoded value,
	 *               'start' => offset of the attribute name, 'end' => offset after the attribute,
	 *               'vstart' => offset of the raw value (with quotes) or null, 'vlen' => its length, 'quoted' => bool ].
	 */
	private function attribute_spans( $tag ) {
		$spans = array();
		foreach ( $this->attribute_list( $tag ) as $span ) {
			$key = strtolower( $span['name'] );
			if ( ! isset( $spans[ $key ] ) ) {
				$spans[ $key ] = $span;
			}
		}
		return $spans;
	}

	/**
	 * Every attribute of a start tag in order, repeats included (see attribute_spans()).
	 *
	 * @return array[]
	 */
	private function attribute_list( $tag ) {
		$spans = array();
		$len   = strlen( $tag );
		$ws    = " \t\n\r\f";
		// Skip "<" and the tag name.
		$i = 1 + strcspn( $tag, $ws . '/>', 1 );
		while ( $i < $len ) {
			// Before an attribute name: whitespace and "/" are skipped.
			$i += strspn( $tag, $ws . '/', $i );
			if ( $i >= $len || '>' === $tag[ $i ] ) {
				break;
			}
			// Attribute name (its first character may be "=").
			$start = $i;
			$i    += 1 + strcspn( $tag, $ws . '/>=', $i + 1 );
			$name  = substr( $tag, $start, $i - $start );
			$end   = $i;
			$vstart = null;
			$raw    = '';
			$j      = $i + strspn( $tag, $ws, $i );
			if ( $j < $len && '=' === $tag[ $j ] ) {
				$j += 1 + strspn( $tag, $ws, $j + 1 );
				if ( $j < $len && ( '"' === $tag[ $j ] || "'" === $tag[ $j ] ) ) {
					$close = strpos( $tag, $tag[ $j ], $j + 1 );
					$close = false === $close ? $len - 1 : $close;
					$vstart = $j;
					$raw    = substr( $tag, $j, $close - $j + 1 );
				} elseif ( $j < $len && '>' !== $tag[ $j ] ) {
					$vstart = $j;
					$raw    = substr( $tag, $j, strcspn( $tag, $ws . '>', $j ) );
				}
				$i   = null === $vstart ? $j : $vstart + strlen( $raw );
				$end = $i;
			}
			$quoted  = null !== $vstart && ( '"' === $raw[0] || "'" === $raw[0] );
			$spans[] = array(
				'name'   => $name,
				'value'  => html_entity_decode( $quoted ? substr( $raw, 1, -1 ) : $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'start'  => $start,
				'end'    => $end,
				'vstart' => $vstart,
				'vlen'   => strlen( $raw ),
				'quoted' => $quoted,
			);
		}
		return $spans;
	}

	/**
	 * Attributes of a start tag: lower-cased name => decoded value.
	 */
	private function parse_attributes( $tag ) {
		$attrs = array();
		foreach ( $this->attribute_spans( $tag ) as $name => $span ) {
			$attrs[ $name ] = $span['value'];
		}
		return $attrs;
	}

	private function has_class( array $attrs, array $classes ) {
		if ( empty( $attrs['class'] ) ) {
			return false;
		}
		return (bool) array_intersect( preg_split( '/\s+/', $attrs['class'], -1, PREG_SPLIT_NO_EMPTY ), $classes );
	}

	private function is_excluded( array $attrs, array $exclude ) {
		if ( isset( $attrs['translate'] ) && 'no' === strtolower( $attrs['translate'] ) ) {
			return true;
		}
		if ( isset( $attrs['data-no-translation'] ) || isset( $attrs['data-mlg-skip'] ) || ( isset( $attrs['id'] ) && 'wpadminbar' === $attrs['id'] ) ) {
			return true;
		}
		return $this->has_class( $attrs, $exclude );
	}

	private function is_translatable_meta( array $attrs ) {
		$key = isset( $attrs['name'] ) ? $attrs['name'] : ( isset( $attrs['property'] ) ? $attrs['property'] : '' );
		return in_array( strtolower( $key ), self::META_KEYS, true );
	}

	/**
	 * Replace the value of one attribute inside a tag.
	 */
	private function replace_attribute( $tag, $attr, $value ) {
		$spans = $this->attribute_spans( $tag );
		$key   = strtolower( $attr );
		if ( ! isset( $spans[ $key ] ) || null === $spans[ $key ]['vstart'] ) {
			return $tag;
		}
		// Replace exactly the value the attribute was read from, never text inside another attribute.
		$span = $spans[ $key ];
		return substr_replace( $tag, '"' . htmlspecialchars( $value, ENT_QUOTES, 'UTF-8', false ) . '"', $span['vstart'], $span['vlen'] );
	}

	/**
	 * Remove the editor's own marker attributes from page markup (preview only),
	 * so content cannot pose as a string marker the preview script acts on.
	 */
	private function strip_markers( $tag ) {
		$spans = array();
		foreach ( $this->attribute_list( $tag ) as $span ) {
			if ( in_array( strtolower( $span['name'] ), array( 'data-mlg-attr', 'data-mlg-h', 'data-mlg-block' ), true ) ) {
				$spans[] = $span; // Every copy: removing only the first would promote a repeat.
			}
		}
		usort(
			$spans,
			function ( $a, $b ) {
				return $b['start'] - $a['start'];
			}
		);
		foreach ( $spans as $span ) {
			$tag = substr_replace( $tag, '', $span['start'], $span['end'] - $span['start'] );
		}
		return $tag;
	}

	/**
	 * Add the language slug to internal <a href> / <form action> URLs
	 * that were hard-coded in content (menus and permalinks already have it).
	 */
	private function localize_tag_links( $tag, $lang ) {
		if ( 0 === stripos( $tag, '<meta' ) ) {
			return $this->replace_attribute( $tag, 'content', $lang );
		}
		// The first quoted href / action of the tag, read by position (see attribute_spans()).
		$link = null;
		foreach ( $this->attribute_spans( $tag ) as $name => $span ) {
			if ( ( 'href' === $name || 'action' === $name ) && $span['quoted'] && ( null === $link || $span['start'] < $link['start'] ) ) {
				$link = $span;
			}
		}
		if ( null === $link ) {
			return $tag;
		}
		$url = $link['value'];
		if ( '' === $url || '#' === $url[0] ) {
			return $tag;
		}
		$path = $this->router->relative_path( $url );
		if ( $this->router->is_system_path( ltrim( $path, '/' ) ) ) {
			return $tag;
		}
		$new = $this->router->convert_url( $url, $lang );
		if ( $new === $url ) {
			return $tag;
		}
		return substr_replace( $tag, '"' . esc_attr( $new ) . '"', $link['vstart'], $link['vlen'] );
	}
}
