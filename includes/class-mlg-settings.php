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
			'floater'          => 1,
			'floater_position' => 'bottom-right',
			'display'          => 'native', // native | english | code.
			'menu_location'    => '',
			'collect_strings'  => 1,
			'exclude_classes'  => '',
			'mt_provider'      => 'none', // none | google | deepl.
			'mt_key'           => '',
			'auto_translate'   => 0,
			'delete_on_uninstall' => 0,
		);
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
		$custom = preg_split( '/[\s,]+/', (string) self::get( 'exclude_classes', '' ), -1, PREG_SPLIT_NO_EMPTY );
		$custom = array_map( function ( $c ) {
			return ltrim( $c, '.' );
		}, $custom );
		return array_unique( array_merge( array( 'notranslate', 'mlg-no-translate', 'translation-block-skip' ), $custom ) );
	}
}
