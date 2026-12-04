<?php
/**
 * Visual translation editor.
 *
 *  - Editor screen:  {home}/?mlg-editor=1&url={page}   (sidebar + live page in an iframe)
 *  - Preview mode:   {page}?mlg-preview={nonce}         (page with clickable string markers)
 *
 * Preview mode is only enabled for users who can manage options and carry a
 * valid nonce, and its responses are never cached.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Editor {

	const CAP = 'manage_options';

	/** @var bool */
	private static $preview = false;

	/** @var MLG_Router */
	private $router;

	public function __construct( MLG_Router $router ) {
		$this->router = $router;
		add_action( 'init', array( $this, 'init_preview' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_render_editor' ), 0 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 80 );
		add_action( 'wp_ajax_mlg_editor_save', array( $this, 'ajax_save' ) );
		add_action( 'wp_ajax_mlg_editor_search', array( $this, 'ajax_search' ) );
		add_action( 'wp_ajax_mlg_editor_machine', array( $this, 'ajax_machine' ) );
	}

	public static function is_preview() {
		return self::$preview;
	}

	/**
	 * Decide once, early, whether this request is an editor preview.
	 */
	public function init_preview() {
		if ( is_admin() || empty( $_GET['mlg-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_GET['mlg-preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( self::CAP ) || ! wp_verify_nonce( $nonce, 'mlg_preview' ) ) {
			return;
		}
		self::$preview = true;
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'show_admin_bar', '__return_false' );

		// "View website as: logged out".
		if ( isset( $_GET['mlg-view-as'] ) && 'guest' === $_GET['mlg-view-as'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Remove editor parameters from a URL.
	 */
	public static function clean_url( $url ) {
		return remove_query_arg( array( 'mlg-preview', 'mlg-view-as', 'mlg-editor' ), $url );
	}

	/**
	 * URL of the editor for a page.
	 */
	public static function editor_url( $page_url = '' ) {
		$page_url = $page_url ? self::clean_url( $page_url ) : trailingslashit( get_option( 'home' ) );
		return trailingslashit( get_option( 'home' ) ) . '?mlg-editor=1&url=' . rawurlencode( $page_url );
	}

	public function admin_bar( $bar ) {
		if ( ! current_user_can( self::CAP ) || self::$preview ) {
			return;
		}
		$url = is_admin() ? '' : $this->router->current_url();
		$bar->add_node(
			array(
				'id'    => 'mlg-translate-site',
				'title' => '<span class="ab-icon dashicons dashicons-translation" style="margin-top:2px"></span>' . esc_html__( 'MultiLingual Editor', 'multilingual' ),
				'href'  => self::editor_url( $url ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Editor screen                                                       */
	/* ------------------------------------------------------------------ */

	public function maybe_render_editor() {
		if ( empty( $_GET['mlg-editor'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to translate this site.', 'multilingual' ), 403 );
		}
		nocache_headers();

		$home = trailingslashit( get_option( 'home' ) );
		$url  = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : $home; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url  = wp_validate_redirect( self::clean_url( $url ), $home );

		$langs = array();
		foreach ( MLG_Settings::languages() as $code => $l ) {
			$langs[] = array(
				'code'    => $code,
				'name'    => $l['name'],
				'english' => $l['english'],
				'rtl'     => (bool) $l['rtl'],
				'default' => MLG_Settings::default_language() === $code,
			);
		}
		$config = array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'mlg_editor' ),
			'previewNonce' => wp_create_nonce( 'mlg_preview' ),
			'url'          => $url,
			'languages'    => $langs,
			'default'      => MLG_Settings::default_language(),
			'machine'      => MLG_Machine::is_configured(),
			'stringsUrl'   => admin_url( 'admin.php?page=mlg-translations' ),
			'settingsUrl'  => admin_url( 'admin.php?page=mlg-settings' ),
			'i18n'         => array(
				'unsaved'      => __( 'You have unsaved changes. Discard them?', 'multilingual' ),
				'saved'        => __( 'Saved', 'multilingual' ),
				'saving'       => __( 'Saving…', 'multilingual' ),
				'error'        => __( 'Something went wrong. Please try again.', 'multilingual' ),
				'selectString' => __( 'Select a string to translate…', 'multilingual' ),
				'noStrings'    => __( 'No strings found.', 'multilingual' ),
				'loading'      => __( 'Loading…', 'multilingual' ),
				'loadMore'     => __( 'Load more', 'multilingual' ),
				'translated'   => __( 'Translated', 'multilingual' ),
				'machine'      => __( 'Machine translation', 'multilingual' ),
				'notTranslated' => __( 'Not translated', 'multilingual' ),
				'to'           => __( 'To %s', 'multilingual' ),
				'types'        => array(
					'text'        => __( 'Text', 'multilingual' ),
					'title'       => __( 'Page title', 'multilingual' ),
					'option'      => __( 'Dropdown option', 'multilingual' ),
					'meta'        => __( 'SEO / meta', 'multilingual' ),
					'alt'         => __( 'Image alt text', 'multilingual' ),
					'title_attr'  => __( 'Tooltip (title)', 'multilingual' ),
					'placeholder' => __( 'Placeholder', 'multilingual' ),
					'aria-label'  => __( 'Accessibility label', 'multilingual' ),
					'value'       => __( 'Button text', 'multilingual' ),
				),
				'groups'       => array(
					'text'  => __( 'Texts', 'multilingual' ),
					'attr'  => __( 'Images & attributes', 'multilingual' ),
					'meta'  => __( 'SEO & page title', 'multilingual' ),
				),
			),
		);

		include MLG_DIR . 'admin/editor-page.php';
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	private function check() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'mlg_editor', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the editor.', 'multilingual' ) ), 403 );
		}
	}

	/**
	 * Save the translations of one string in one or more languages.
	 */
	public function ajax_save() {
		$this->check();
		$original = isset( $_POST['original'] ) ? (string) wp_unslash( $_POST['original'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$items    = isset( $_POST['translations'] ) && is_array( $_POST['translations'] ) ? wp_unslash( $_POST['translations'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === trim( $original ) || strlen( $original ) > 10000 ) {
			wp_send_json_error( array( 'message' => __( 'Missing original string.', 'multilingual' ) ), 400 );
		}
		$id    = MLG_DB::string_id( $original, true );
		$langs = MLG_Settings::translation_languages();
		foreach ( $items as $lang => $text ) {
			if ( isset( $langs[ $lang ] ) ) {
				MLG_DB::save_translation( $id, $lang, wp_kses_post( trim( (string) $text ) ), MLG_DB::STATUS_HUMAN );
			}
		}
		$all = MLG_DB::translations_for_ids( array( $id ) );
		wp_send_json_success(
			array(
				'h' => MLG_DB::hash( $original ),
				't' => isset( $all[ $id ]['t'] ) ? $all[ $id ]['t'] : new stdClass(),
				's' => isset( $all[ $id ]['s'] ) ? $all[ $id ]['s'] : new stdClass(),
			)
		);
	}

	/**
	 * Search all strings of the site (String Translation tab).
	 */
	public function ajax_search() {
		$this->check();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in check().
		$langs  = MLG_Settings::translation_languages();
		$lang   = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$lang   = isset( $langs[ $lang ] ) ? $lang : (string) key( $langs );
		$status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : 'all';
		$search = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$paged  = isset( $_POST['paged'] ) ? max( 1, (int) $_POST['paged'] ) : 1;
		// phpcs:enable
		$res  = MLG_DB::query( array( 'lang' => $lang, 'search' => $search, 'status' => $status, 'per_page' => 50, 'page' => $paged ) );
		$all  = MLG_DB::translations_for_ids( wp_list_pluck( $res['rows'], 'id' ) );
		$rows = array();
		foreach ( $res['rows'] as $row ) {
			$rows[] = array(
				'h'    => MLG_DB::hash( $row->original ),
				'o'    => $row->original,
				'url'  => $row->url,
				'type' => 'text',
				't'    => isset( $all[ (int) $row->id ]['t'] ) ? $all[ (int) $row->id ]['t'] : new stdClass(),
				's'    => isset( $all[ (int) $row->id ]['s'] ) ? $all[ (int) $row->id ]['s'] : new stdClass(),
			);
		}
		wp_send_json_success( array( 'rows' => $rows, 'total' => $res['total'], 'paged' => $paged ) );
	}

	/**
	 * Machine-translate one string (suggestion, not saved).
	 */
	public function ajax_machine() {
		$this->check();
		$original = isset( $_POST['original'] ) ? (string) wp_unslash( $_POST['original'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$lang     = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$result   = MLG_Machine::translate( array( $original ), $lang );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'text' => isset( $result[ $original ] ) ? $result[ $original ] : '' ) );
	}
}
