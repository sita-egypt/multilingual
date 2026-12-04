<?php
/**
 * Translate text that JavaScript adds to a page after it has loaded
 * (sliders, popups, AJAX-loaded content, cloned mobile menus ...).
 *
 * assets/js/dynamic.js watches the page for new text and asks
 * admin-ajax.php?action=mlg_dynamic for translations.
 *
 *  - Visitors only read translations (no nonce, so cached pages keep working).
 *  - New strings are only added to the list for administrators (with a nonce),
 *    so anonymous requests can never fill the table.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Dynamic {

	const MAX_STRINGS = 100;

	/** @var MLG_Router */
	private $router;

	/** @var MLG_Translator */
	private $translator;

	public function __construct( MLG_Router $router, MLG_Translator $translator ) {
		$this->router     = $router;
		$this->translator = $translator;
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		add_action( 'wp_ajax_mlg_dynamic', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_mlg_dynamic', array( $this, 'ajax' ) );
	}

	public function enqueue() {
		if ( ! MLG_Settings::get( 'dynamic_strings' ) || ! $this->translator->should_translate() ) {
			return;
		}
		$can     = current_user_can( MLG_Editor::CAP );
		$config  = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'lang'    => $this->router->current,
			'preview' => MLG_Editor::is_preview(),
			'exclude' => array_values( MLG_Settings::exclude_classes() ),
			'nonce'   => $can ? wp_create_nonce( 'mlg_dynamic' ) : '',
		);
		wp_enqueue_script( 'mlg-dynamic', MLG_URL . 'assets/js/dynamic.js', array(), MLG_VERSION, true );
		wp_add_inline_script( 'mlg-dynamic', 'window.mlgDynamic = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public function ajax() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only for visitors; writes check the nonce below.
		$lang    = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$strings = isset( $_POST['strings'] ) && is_array( $_POST['strings'] ) ? array_slice( wp_unslash( $_POST['strings'] ), 0, self::MAX_STRINGS ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$admin   = current_user_can( MLG_Editor::CAP ) && isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'mlg_dynamic' );
		$preview = $admin && ! empty( $_POST['preview'] );
		// phpcs:enable

		$langs = MLG_Settings::translation_languages();
		if ( ! isset( $langs[ $lang ] ) && ! ( $preview && MLG_Settings::default_language() === $lang ) ) {
			wp_send_json_error( array( 'message' => 'Unknown language.' ), 400 );
		}

		// Client text => lookup key.
		$keys = array();
		foreach ( $strings as $i => $raw ) {
			if ( ! is_string( $raw ) || strlen( $raw ) > 2000 ) {
				continue;
			}
			$key = $this->translator->normalize( $raw );
			if ( null !== $key ) {
				$keys[ $i ] = $key;
			}
		}
		$unique = array_values( array_unique( $keys ) );

		// Only administrators add new strings, and never text that is already a translation
		// (themes clone translated menus, so translated text often comes back as "new").
		$collect = $admin && MLG_Settings::get( 'collect_strings' ) || $preview;
		if ( $collect && $unique ) {
			$unique_new = $this->without_translations( $unique );
			$path       = $url ? $this->path_of( $url ) : '';
			MLG_DB::lookup( $unique_new, $lang, true, $path );
		}

		$items = array();
		if ( $preview ) {
			$all = $unique ? MLG_DB::lookup_all( $unique, array_keys( $langs ), false ) : array();
			$ids = $this->existing( $unique );
			foreach ( $keys as $i => $key ) {
				if ( ! isset( $ids[ $key ] ) ) {
					continue; // Not in the list (e.g. an existing translation).
				}
				$items[ $i ] = array(
					'h'    => MLG_DB::hash( $key ),
					'o'    => $key,
					'type' => 'text',
					't'    => isset( $all[ $key ]['t'] ) ? (object) $all[ $key ]['t'] : new stdClass(),
					's'    => isset( $all[ $key ]['s'] ) ? (object) $all[ $key ]['s'] : new stdClass(),
				);
			}
		} elseif ( $unique ) {
			$result = MLG_DB::lookup( $unique, $lang, false );
			foreach ( $keys as $i => $key ) {
				if ( isset( $result['translations'][ $key ] ) ) {
					$items[ $i ] = array( 't' => $result['translations'][ $key ] );
				}
			}
		}
		wp_send_json_success( array( 'items' => (object) $items ) );
	}

	/**
	 * Drop texts that are already a translation in any language.
	 */
	private function without_translations( array $texts ) {
		global $wpdb;
		$found = array();
		foreach ( array_chunk( $texts, 100 ) as $chunk ) {
			$ph    = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$found = array_merge( $found, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT translated FROM ' . MLG_DB::translations_table() . " WHERE translated IN ({$ph})", $chunk ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}
		return array_values( array_diff( $texts, $found ) );
	}

	/**
	 * Which texts are in the strings list: text => true.
	 */
	private function existing( array $texts ) {
		global $wpdb;
		$by_hash = array();
		foreach ( $texts as $t ) {
			$by_hash[ MLG_DB::hash( $t ) ] = $t;
		}
		$out = array();
		foreach ( array_chunk( array_keys( $by_hash ), 300 ) as $chunk ) {
			$ph = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT hash FROM ' . MLG_DB::strings_table() . " WHERE hash IN ({$ph})", $chunk ) ) as $h ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
				$out[ $by_hash[ $h ] ] = true;
			}
		}
		return $out;
	}

	/**
	 * Language-neutral path of a page URL.
	 */
	private function path_of( $url ) {
		$path = $this->router->relative_path( $url );
		if ( preg_match( '#^/([^/]+)(/.*)?$#', $path, $m ) && MLG_Settings::code_for_slug( strtolower( rawurldecode( $m[1] ) ) ) ) {
			$path = isset( $m[2] ) && '' !== $m[2] ? $m[2] : '/';
		}
		return $path;
	}
}
