<?php
/**
 * Settings storage and accessors.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Settings {

	const OPTION = 'mlg_settings';

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		$locale = get_option( 'WPLANG' );
		$locale = $locale ? $locale : 'en_US';
		$lang   = MLG_Languages::get( $locale );

		return array(
			'default_language' => $locale,
			'languages'        => array(
				$locale => array(
					'name' => $lang['native'],
					'slug' => $lang['slug'],
					'rtl'  => $lang['rtl'],
				),
			),
			// General.
			'display'             => 'native', // native | english | code.
			'force_custom_links'  => 1,
			// Language switcher.
			'floater'             => 1,
			'floater_position'    => 'bottom-right',
			'floater_type'        => 'dropdown', // dropdown | list.
			'menu_location'       => '',
			'ls_open'             => 'click', // click | hover.
			'ls_opposite'         => 0,
			'ls_size'             => 'normal', // small | normal | large.
			'ls_bg'               => '#ffffff',
			'ls_bg_hover'         => '#f2f4f7',
			'ls_text'             => '#143852',
			'ls_text_hover'       => '#1d2327',
			'ls_border'           => '#d0d7de',
			'ls_border_width'     => 1,
			'ls_radius'           => 6,
			'ls_custom_css'       => '',
			// Automatic translation.
			'auto_translate'      => 0,
			'mt_provider'         => 'none', // none | google | deepl.
			'mt_key'              => '',
			'mt_block_crawlers'   => 1,
			'mt_char_limit'       => 1000000,
			'mt_exclude_strings'  => '',
			'mt_exclude_classes'  => '',
			// Advanced.
			'collect_strings'     => 1,
			'dynamic_strings'     => 1,
			'exclude_classes'     => '',
			'exclude_paths'       => '',
			'translate_numbers'   => 0,
			'xdefault_lang'       => $locale,
			'html_lang_format'    => 'region', // region (en-US) | short (en).
			'hreflang_format'     => 'both', // both | region | short.
			'date_formats'        => array(),
			'force_slash'         => 0,
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * Keys saved by each settings tab (a tab only overwrites its own keys).
	 */
	public static function tab_keys( $tab ) {
		$map = array(
			'general'    => array( 'default_language', 'languages', 'display', 'force_custom_links' ),
			'switcher'   => array( 'floater', 'floater_position', 'floater_type', 'menu_location', 'ls_open', 'ls_opposite', 'ls_size', 'ls_bg', 'ls_bg_hover', 'ls_text', 'ls_text_hover', 'ls_border', 'ls_border_width', 'ls_radius', 'ls_custom_css' ),
			'automatic'  => array( 'auto_translate', 'mt_provider', 'mt_key', 'mt_block_crawlers', 'mt_char_limit', 'mt_exclude_strings', 'mt_exclude_classes' ),
			'advanced'   => array( 'collect_strings', 'dynamic_strings', 'exclude_classes', 'exclude_paths', 'translate_numbers', 'xdefault_lang', 'html_lang_format', 'hreflang_format', 'date_formats', 'force_slash', 'delete_on_uninstall' ),
		);
		return isset( $map[ $tab ] ) ? $map[ $tab ] : array();
	}

	/**
	 * A setting stored as a comma/newline separated list.
	 *
	 * @return string[]
	 */
	public static function list_setting( $key ) {
		$items = preg_split( '/[\r\n,]+/', (string) self::get( $key, '' ), -1, PREG_SPLIT_NO_EMPTY );
		$items = array_map(
			function ( $c ) {
				return ltrim( trim( $c ), '.' );
			},
			$items
		);
		return array_values( array_filter( $items, 'strlen' ) );
	}

	/**
	 * All settings merged with defaults.
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved = get_option( self::OPTION, array() );
			$saved = is_array( $saved ) ? $saved : array();
			self::$cache = array_merge( self::defaults(), $saved );
			if ( empty( self::$cache['languages'] ) || ! is_array( self::$cache['languages'] ) ) {
				self::$cache['languages'] = self::defaults()['languages'];
			}
			// The default language must always be part of the list.
			$def = self::$cache['default_language'];
			if ( ! isset( self::$cache['languages'][ $def ] ) ) {
				$l = MLG_Languages::get( $def );
				self::$cache['languages'] = array( $def => array( 'name' => $l['native'], 'slug' => $l['slug'], 'rtl' => $l['rtl'] ) ) + self::$cache['languages'];
			}
		}
		return self::$cache;
	}

	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	public static function flush() {
		self::$cache = null;
	}

	public static function default_language() {
		return self::get( 'default_language' );
	}

	/**
	 * Configured languages: code => [ code, name, slug, rtl, mt, english ].
	 */
	public static function languages() {
		$out = array();
		foreach ( self::get( 'languages', array() ) as $code => $cfg ) {
			$base         = MLG_Languages::get( $code );
			$out[ $code ] = array(
				'code'    => $code,
				'name'    => ! empty( $cfg['name'] ) ? $cfg['name'] : $base['native'],
				'english' => $base['name'],
				'slug'    => ! empty( $cfg['slug'] ) ? $cfg['slug'] : $base['slug'],
				'rtl'     => ! empty( $cfg['rtl'] ) ? 1 : 0,
				'mt'      => $base['mt'],
			);
		}
		return $out;
	}

	public static function language( $code ) {
		$langs = self::languages();
		return isset( $langs[ $code ] ) ? $langs[ $code ] : null;
	}

	public static function slug_for( $code ) {
		$l = self::language( $code );
		return $l ? $l['slug'] : '';
	}

	public static function code_for_slug( $slug ) {
		if ( '' === $slug || null === $slug ) {
			return null;
		}
		foreach ( self::languages() as $code => $l ) {
			if ( strtolower( $l['slug'] ) === strtolower( $slug ) ) {
				return $code;
			}
		}
		return null;
	}

	public static function is_rtl( $code ) {
		$l = self::language( $code );
		return $l ? (bool) $l['rtl'] : false;
	}

	/**
	 * Languages other than the default one.
	 */
	public static function translation_languages() {
		$langs = self::languages();
		unset( $langs[ self::default_language() ] );
		return $langs;
	}

	/**
	 * Class names whose content must never be translated.
	 */
	public static function exclude_classes() {
		return array_unique( array_merge( array( 'notranslate', 'mlg-no-translate', 'translation-block-skip' ), self::list_setting( 'exclude_classes' ) ) );
	}
}
