<?php
/**
 * Language detection from the URL and language-aware URLs.
 *
 * The language is read from the first path segment (/ar/about/) at plugin
 * load, before WordPress parses the request. home_url() is then filtered to
 * include the slug, so WP::parse_request() strips "/ar" itself and every link
 * WordPress builds (permalinks, menus, canonical) stays in the current language.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Router {

	/** @var string Current language code. */
	public $current;

	/** @var bool Visitor used the default language's slug (/en/...) and should be sent to the clean URL. */
	private $redirect_to_default = false;

	/** @var bool Temporarily disable the home_url filter. */
	private $bypass = false;

	public function __construct() {
		$this->current = $this->detect();

		if ( ! $this->is_default() ) {
			add_filter( 'home_url', array( $this, 'filter_home_url' ), 20, 4 );
			add_filter( 'locale', array( $this, 'filter_locale' ), PHP_INT_MAX );
			add_filter( 'determine_locale', array( $this, 'filter_locale' ), PHP_INT_MAX );
		}

		if ( ! $this->is_default() ) {
			add_filter( 'option_date_format', array( $this, 'date_format' ) );
		}
		add_action( 'after_setup_theme', array( $this, 'set_text_direction' ), 0 );
		add_filter( 'language_attributes', array( $this, 'language_attributes' ), 99 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_action( 'wp_head', array( $this, 'hreflang_tags' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
	}

	/* ------------------------------------------------------------------ */
	/* Detection                                                          */
	/* ------------------------------------------------------------------ */

	private function detect() {
		$default = MLG_Settings::default_language();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return $default;
		}
		$ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
		if ( is_admin() && ! $ajax ) {
			return $default;
		}

		// Front-end AJAX calls inherit the language of the page they came from.
		$source = $ajax
			? ( isset( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( $_SERVER['HTTP_REFERER'] ) : '' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: ( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$slug = $this->first_segment( $this->relative_path( (string) $source ) );
		$code = MLG_Settings::code_for_slug( $slug );

		if ( ! $code ) {
			return $default;
		}
		if ( $code === $default ) {
			$this->redirect_to_default = ! $ajax;
			return $default;
		}
		return $code;
	}

	/**
	 * Path of the WordPress home, e.g. "/sadat" or "" for a root install.
	 */
	public function home_path() {
		$path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		return rtrim( (string) $path, '/' );
	}

	/**
	 * Request path relative to the home path, always starting with "/".
	 */
	public function relative_path( $uri ) {
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = $this->home_path();
		if ( '' !== $home && 0 === stripos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	private function first_segment( $path ) {
		$parts = explode( '/', trim( $path, '/' ) );
		return strtolower( rawurldecode( (string) $parts[0] ) );
	}

	public function is_default( $code = null ) {
		return ( null === $code ? $this->current : $code ) === MLG_Settings::default_language();
	}

	/* ------------------------------------------------------------------ */
	/* URLs                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Add the current language slug to URLs built with home_url().
	 */
	public function filter_home_url( $url, $path, $scheme, $blog_id ) {
		if ( $this->bypass ) {
			return $url;
		}
		if ( $blog_id && is_multisite() && (int) $blog_id !== get_current_blog_id() ) {
			return $url;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $url;
		}
		if ( 'rest' === $scheme || $this->is_system_path( ltrim( (string) $path, '/' ) ) ) {
			return $url;
		}
		if ( ! apply_filters( 'mlg_filter_home_url', true, $url, $path ) ) {
			return $url;
		}
		$new = $this->convert_url( $url, $this->current );
		// "Force slash at end of home url": /ar -> /ar/.
		if ( MLG_Settings::get( 'force_slash' ) && '' === trim( (string) $path, '/' ) && false === strpos( $new, '?' ) && false === strpos( $new, '#' ) ) {
			$new = trailingslashit( $new );
		}
		return $new;
	}

	/**
	 * "Do not translate certain paths": the current page matches one of the excluded paths.
	 * Paths are relative to the site home, "*" at the end matches anything after it.
	 */
	public function is_excluded_path( $path = null ) {
		$rules = MLG_Settings::list_setting( 'exclude_paths' );
		if ( ! $rules ) {
			return false;
		}
		// Compare with a trailing slash: "/about/" (root is "/").
		$path = rtrim( '/' . trim( null === $path ? $this->neutral_path() : $path, '/' ), '/' ) . '/';
		$home = $this->home_path();
		foreach ( $rules as $rule ) {
			$rule = (string) wp_parse_url( trim( $rule ), PHP_URL_PATH );
			if ( '' !== $home && 0 === stripos( $rule, $home . '/' ) ) {
				$rule = substr( $rule, strlen( $home ) );
			}
			$rule = '/' . ltrim( $rule, '/' );
			if ( '*' === substr( $rule, -1 ) ) {
				// "/blog/*" matches /blog/ and everything below; "/blog*" also matches /blog-news/.
				if ( 0 === stripos( $path, rtrim( $rule, '*' ) ) ) {
					return true;
				}
			} elseif ( strtolower( rtrim( $rule, '/' ) . '/' ) === strtolower( $path ) ) {
				return true;
			}
		}
		return false;
	}

	public function date_format( $format ) {
		$formats = MLG_Settings::get( 'date_formats', array() );
		return ( is_array( $formats ) && ! empty( $formats[ $this->current ] ) ) ? $formats[ $this->current ] : $format;
	}

	/**
	 * Language code formatted for HTML/hreflang: "region" (en-US) or "short" (en).
	 */
	public static function format_code( $code, $format = 'region' ) {
		$code = str_replace( '_', '-', $code );
		return 'short' === $format ? strtolower( strtok( $code, '-' ) ) : $code;
	}

	/**
	 * Paths that must never get a language prefix (files, admin, REST, sitemaps ...).
	 */
	public function is_system_path( $path ) {
		$path = strtok( (string) $path, '?#' );
		if ( '' === $path || false === $path ) {
			return false;
		}
		if ( preg_match( '#^(wp-json|wp-admin|wp-content|wp-includes|wp-login\.php|wp-signup\.php|wp-activate\.php|xmlrpc\.php|wp-cron\.php|wp-comments-post\.php)(/|$)#i', $path ) ) {
			return true;
		}
		if ( preg_match( '#(sitemap[^/]*\.xml|robots\.txt)$#i', $path ) ) {
			return true;
		}
		// Files with an extension (images, pdf, css ...). Plain .html pages are still pages.
		return (bool) preg_match( '#\.(?!html?$)[a-z0-9]{2,5}$#i', $path );
	}

	/**
	 * Convert an internal URL (absolute or root-relative) to another language.
	 * External URLs are returned unchanged.
	 *
	 * @param string $url  URL.
	 * @param string $code Target language code.
	 * @return string
	 */
	public function convert_url( $url, $code ) {
		$home_ns   = preg_replace( '#^https?:#i', '', untrailingslashit( get_option( 'home' ) ) ); // "//host/sadat".
		$home_path = $this->home_path();

		if ( preg_match( '#^(https?:)?' . preg_quote( $home_ns, '#' ) . '(?=$|[/?\#])(.*)$#is', $url, $m ) ) {
			$prefix = $m[1] . $home_ns;
			$rest   = $m[2];
		} elseif ( '' !== $url && '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) && ( '' === $home_path || preg_match( '#^' . preg_quote( $home_path, '#' ) . '(?=$|[/?\#])#i', $url ) ) ) {
			$prefix = $home_path;
			$rest   = substr( $url, strlen( $home_path ) );
		} else {
			return $url;
		}

		// Remove an existing language slug.
		if ( preg_match( '#^/([^/?\#]+)(?=$|[/?\#])(.*)$#s', $rest, $mm ) && MLG_Settings::code_for_slug( strtolower( rawurldecode( $mm[1] ) ) ) ) {
			$rest = $mm[2];
		}

		if ( ! $this->is_default( $code ) ) {
			$slug = MLG_Settings::slug_for( $code );
			if ( '' === $rest ) {
				$rest = '/' . $slug;
			} elseif ( '/' === $rest[0] ) {
				$rest = '/' . $slug . $rest;
			} else {
				$rest = '/' . $slug . '/' . $rest;
			}
		}
		return $prefix . $rest;
	}

	/**
	 * Full URL of the current request.
	 */
	public function current_url() {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : wp_parse_url( get_option( 'home' ), PHP_URL_HOST );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri;
	}

	/**
	 * URL of the given (or current) page in another language.
	 */
	public function url_for_language( $code, $url = null ) {
		$url = null === $url ? $this->current_url() : $url;
		return esc_url_raw( $this->convert_url( $url, $code ) );
	}

	/**
	 * Current page path without host, home path or language slug ("/about/").
	 */
	public function neutral_path() {
		$path = $this->relative_path( $this->current_url() );
		if ( preg_match( '#^/([^/]+)(/.*)?$#', $path, $m ) && MLG_Settings::code_for_slug( strtolower( rawurldecode( $m[1] ) ) ) ) {
			$path = isset( $m[2] ) && '' !== $m[2] ? $m[2] : '/';
		}
		return $path;
	}

	/* ------------------------------------------------------------------ */
	/* Front-end integration                                              */
	/* ------------------------------------------------------------------ */

	public function filter_locale( $locale ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $locale;
		}
		return $this->current;
	}

	public function set_text_direction() {
		global $wp_locale;
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( $wp_locale && ! $this->is_default() ) {
			$wp_locale->text_direction = MLG_Settings::is_rtl( $this->current ) ? 'rtl' : 'ltr';
		}
	}

	public function language_attributes( $output ) {
		if ( is_admin() ) {
			return $output;
		}
		$lang   = self::format_code( $this->current, MLG_Settings::get( 'html_lang_format', 'region' ) );
		$output = preg_replace( '/\s*\bdir=("|\')[^"\']*\1/i', '', $output );
		if ( preg_match( '/\blang=("|\')[^"\']*\1/i', $output ) ) {
			$output = preg_replace( '/\blang=("|\')[^"\']*\1/i', 'lang="' . esc_attr( $lang ) . '"', $output );
		} else {
			$output .= ' lang="' . esc_attr( $lang ) . '"';
		}
		if ( MLG_Settings::is_rtl( $this->current ) ) {
			$output = 'dir="rtl" ' . ltrim( $output );
		}
		return trim( $output );
	}

	public function body_class( $classes ) {
		$classes[] = 'mlg-lang-' . sanitize_html_class( strtolower( $this->current ) );
		if ( MLG_Settings::is_rtl( $this->current ) ) {
			$classes[] = 'mlg-rtl';
		}
		return $classes;
	}

	public function hreflang_tags() {
		if ( is_404() || is_search() || count( MLG_Settings::languages() ) < 2 ) {
			return;
		}
		$format = MLG_Settings::get( 'hreflang_format', 'both' );
		$done   = array();
		foreach ( MLG_Settings::languages() as $code => $l ) {
			$url   = $this->url_for_language( $code );
			$codes = array();
			if ( 'short' !== $format ) {
				$codes[] = strtolower( self::format_code( $code, 'region' ) );
			}
			if ( 'region' !== $format ) {
				$codes[] = self::format_code( $code, 'short' );
			}
			foreach ( array_unique( $codes ) as $hreflang ) {
				if ( isset( $done[ $hreflang ] ) ) {
					continue; // e.g. en_US and en_GB both shorten to "en".
				}
				$done[ $hreflang ] = true;
				printf( '<link rel="alternate" hreflang="%s" href="%s" data-mlg-lang="%s" />' . "\n", esc_attr( $hreflang ), esc_url( $url ), esc_attr( $code ) );
			}
		}
		$xdefault = MLG_Settings::get( 'xdefault_lang' );
		if ( 'none' !== $xdefault ) {
			$xdefault = MLG_Settings::language( $xdefault ) ? $xdefault : MLG_Settings::default_language();
			printf( '<link rel="alternate" hreflang="x-default" href="%s" data-mlg-lang="%s" />' . "\n", esc_url( $this->url_for_language( $xdefault ) ), esc_attr( $xdefault ) );
		}
	}

	public function maybe_redirect() {
		if ( $this->redirect_to_default && ! is_customize_preview() ) {
			wp_safe_redirect( $this->url_for_language( MLG_Settings::default_language() ), 301 );
			exit;
		}
	}
}
