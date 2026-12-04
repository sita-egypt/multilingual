<?php
/**
 * Built-in language catalog.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Languages {

	/**
	 * Locale code => [ english name, native name, default URL slug, rtl, machine-translation code ].
	 *
	 * @return array
	 */
	public static function catalog() {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}
		$raw  = array(
			'en_US' => array( 'English (US)', 'English', 'en', 0, 'en' ),
			'en_GB' => array( 'English (UK)', 'English (UK)', 'en-gb', 0, 'en' ),
			'ar'    => array( 'Arabic', 'العربية', 'ar', 1, 'ar' ),
			'fr_FR' => array( 'French', 'Français', 'fr', 0, 'fr' ),
			'de_DE' => array( 'German', 'Deutsch', 'de', 0, 'de' ),
			'es_ES' => array( 'Spanish', 'Español', 'es', 0, 'es' ),
			'it_IT' => array( 'Italian', 'Italiano', 'it', 0, 'it' ),
			'pt_PT' => array( 'Portuguese', 'Português', 'pt', 0, 'pt' ),
			'pt_BR' => array( 'Portuguese (Brazil)', 'Português do Brasil', 'pt-br', 0, 'pt' ),
			'nl_NL' => array( 'Dutch', 'Nederlands', 'nl', 0, 'nl' ),
			'ru_RU' => array( 'Russian', 'Русский', 'ru', 0, 'ru' ),
			'uk'    => array( 'Ukrainian', 'Українська', 'uk', 0, 'uk' ),
			'pl_PL' => array( 'Polish', 'Polski', 'pl', 0, 'pl' ),
			'tr_TR' => array( 'Turkish', 'Türkçe', 'tr', 0, 'tr' ),
			'el'    => array( 'Greek', 'Ελληνικά', 'el', 0, 'el' ),
			'he_IL' => array( 'Hebrew', 'עברית', 'he', 1, 'he' ),
			'fa_IR' => array( 'Persian', 'فارسی', 'fa', 1, 'fa' ),
			'ur'    => array( 'Urdu', 'اردو', 'ur', 1, 'ur' ),
			'hi_IN' => array( 'Hindi', 'हिन्दी', 'hi', 0, 'hi' ),
			'bn_BD' => array( 'Bengali', 'বাংলা', 'bn', 0, 'bn' ),
			'zh_CN' => array( 'Chinese (Simplified)', '简体中文', 'zh', 0, 'zh-CN' ),
			'zh_TW' => array( 'Chinese (Traditional)', '繁體中文', 'zh-tw', 0, 'zh-TW' ),
			'ja'    => array( 'Japanese', '日本語', 'ja', 0, 'ja' ),
			'ko_KR' => array( 'Korean', '한국어', 'ko', 0, 'ko' ),
			'id_ID' => array( 'Indonesian', 'Bahasa Indonesia', 'id', 0, 'id' ),
			'ms_MY' => array( 'Malay', 'Bahasa Melayu', 'ms', 0, 'ms' ),
			'th'    => array( 'Thai', 'ไทย', 'th', 0, 'th' ),
			'vi'    => array( 'Vietnamese', 'Tiếng Việt', 'vi', 0, 'vi' ),
			'sv_SE' => array( 'Swedish', 'Svenska', 'sv', 0, 'sv' ),
			'da_DK' => array( 'Danish', 'Dansk', 'da', 0, 'da' ),
			'nb_NO' => array( 'Norwegian', 'Norsk bokmål', 'no', 0, 'no' ),
			'fi'    => array( 'Finnish', 'Suomi', 'fi', 0, 'fi' ),
			'cs_CZ' => array( 'Czech', 'Čeština', 'cs', 0, 'cs' ),
			'ro_RO' => array( 'Romanian', 'Română', 'ro', 0, 'ro' ),
			'hu_HU' => array( 'Hungarian', 'Magyar', 'hu', 0, 'hu' ),
			'bg_BG' => array( 'Bulgarian', 'Български', 'bg', 0, 'bg' ),
			'sr_RS' => array( 'Serbian', 'Српски', 'sr', 0, 'sr' ),
			'hr'    => array( 'Croatian', 'Hrvatski', 'hr', 0, 'hr' ),
			'sw'    => array( 'Swahili', 'Kiswahili', 'sw', 0, 'sw' ),
			'am'    => array( 'Amharic', 'አማርኛ', 'am', 0, 'am' ),
		);
		$list = array();
		foreach ( $raw as $code => $r ) {
			$list[ $code ] = array(
				'code'   => $code,
				'name'   => $r[0],
				'native' => $r[1],
				'slug'   => $r[2],
				'rtl'    => (int) $r[3],
				'mt'     => $r[4],
			);
		}
		return apply_filters( 'mlg_language_catalog', $list );
	}

	/**
	 * Language definition for a code, falling back to a generic entry for custom codes.
	 *
	 * @param string $code Locale code.
	 * @return array
	 */
	public static function get( $code ) {
		$catalog = self::catalog();
		if ( isset( $catalog[ $code ] ) ) {
			return $catalog[ $code ];
		}
		$short = strtolower( substr( $code, 0, 2 ) );
		return array(
			'code'   => $code,
			'name'   => $code,
			'native' => $code,
			'slug'   => strtolower( str_replace( '_', '-', $code ) ),
			'rtl'    => in_array( $short, array( 'ar', 'he', 'fa', 'ur', 'ps', 'yi', 'dv', 'ku' ), true ) ? 1 : 0,
			'mt'     => $short,
		);
	}
}
