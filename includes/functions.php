<?php
/**
 * Public template functions.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current language code (e.g. "ar", "en_US").
 */
function mlg_current_language() {
	return MLG_Plugin::instance()->router->current;
}

/**
 * Default (original) language code.
 */
function mlg_default_language() {
	return MLG_Settings::default_language();
}

/**
 * Configured languages.
 *
 * @return array code => [ code, name, english, slug, rtl, mt ]
 */
function mlg_get_languages() {
	return MLG_Settings::languages();
}

/**
 * URL of the current (or given) page in another language.
 */
function mlg_url_for_language( $code, $url = null ) {
	return MLG_Plugin::instance()->router->url_for_language( $code, $url );
}

/**
 * Echo a language switcher.
 *
 * @param array $args style: dropdown|list, display: native|english|code.
 */
function mlg_language_switcher( $args = array() ) {
	echo MLG_Plugin::instance()->switcher->render( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Translate a string into the current (or given) language using the translation table.
 */
function mlg_translate( $text, $lang = null ) {
	$lang = $lang ? $lang : mlg_current_language();
	return MLG_Plugin::instance()->translator->translate_string( $text, $lang );
}
