<?php
/**
 * Admin screens: Settings and Translations editor, CSV import/export.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Admin {

	const CAP = 'manage_options';

	/** @var MLG_Router */
	private $router;

	/** @var MLG_Settings_Page */
	public $settings_page;

	public function __construct( MLG_Router $router ) {
		$this->router        = $router;
		$this->settings_page = new MLG_Settings_Page( $router );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_mlg_save_translations', array( $this, 'save_translations' ) );
		add_action( 'admin_post_mlg_export', array( $this, 'export_csv' ) );
		add_action( 'admin_post_mlg_import', array( $this, 'import_csv' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MLG_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		add_menu_page( __( 'MultiLingual', 'multilingual' ), __( 'MultiLingual', 'multilingual' ), self::CAP, 'mlg-translations', array( $this, 'page_translations' ), 'dashicons-translation', 81 );
		add_submenu_page( 'mlg-translations', __( 'Translations', 'multilingual' ), __( 'Translations', 'multilingual' ), self::CAP, 'mlg-translations', array( $this, 'page_translations' ) );
		add_submenu_page( 'mlg-translations', __( 'Settings', 'multilingual' ), __( 'Settings', 'multilingual' ), self::CAP, 'mlg-settings', array( $this->settings_page, 'render' ) );
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=mlg-settings' ) ) . '">' . esc_html__( 'Settings', 'multilingual' ) . '</a>' );
		return $links;
	}

	public function assets( $hook ) {
		if ( false === strpos( $hook, 'mlg-' ) ) {
			return;
		}
		wp_enqueue_style( 'mlg-admin', MLG_URL . 'assets/css/admin.css', array(), MLG_VERSION );
		if ( false !== strpos( $hook, 'mlg-settings' ) ) {
			wp_enqueue_style( 'mlg-switcher', MLG_URL . 'assets/css/switcher.css', array(), MLG_VERSION );
			wp_add_inline_style( 'mlg-switcher', MLG_Switcher::inline_css() );
		}
		wp_enqueue_script( 'mlg-admin', MLG_URL . 'assets/js/admin.js', array(), MLG_VERSION, true );
	}

	public function notices() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		if ( defined( 'TRP_PLUGIN_VERSION' ) || class_exists( 'TRP_Translate_Press' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'MultiLingual: TranslatePress is also active. Two translation plugins can conflict (language URLs, locale, switchers). Deactivate TranslatePress once you have moved your translations.', 'multilingual' ) . '</p></div>';
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, 'mlg-' ) && isset( $_GET['mlg_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = sanitize_text_field( wp_unslash( $_GET['mlg_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$err = ! empty( $_GET['mlg_err'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $err ? 'error' : 'success', esc_html( $msg ) );
		}
	}

	private function redirect_back( $url, $msg, $error = false ) {
		$url = add_query_arg( array( 'mlg_msg' => rawurlencode( $msg ), 'mlg_err' => $error ? 1 : false ), $url );
		wp_safe_redirect( $url );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Translations editor                                                */
	/* ------------------------------------------------------------------ */

	private function filters() {
		$langs = MLG_Settings::translation_languages();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$lang   = isset( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : '';
		$lang   = isset( $langs[ $lang ] ) ? $lang : (string) key( $langs );
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$url    = isset( $_GET['page_url'] ) ? sanitize_text_field( wp_unslash( $_GET['page_url'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		// phpcs:enable
		return compact( 'lang', 'status', 'search', 'url', 'paged' );
	}

	public function page_translations() {
		$langs = MLG_Settings::translation_languages();
		echo '<div class="wrap mlg-wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Translations', 'multilingual' ) . '</h1> ';
		if ( MLG_Settings::translation_languages() ) {
			echo '<a class="page-title-action" href="' . esc_url( MLG_Editor::editor_url() ) . '">' . esc_html__( 'Open visual editor', 'multilingual' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';

		if ( ! $langs ) {
			echo '<p>' . wp_kses_post( sprintf( __( 'Add a second language in <a href="%s">Settings</a> first.', 'multilingual' ), esc_url( admin_url( 'admin.php?page=mlg-settings' ) ) ) ) . '</p></div>';
			return;
		}

		$f        = $this->filters();
		$per_page = 30;
		$hashes   = null;
		if ( '' !== $f['url'] ) {
			$hashes = get_transient( 'mlg_page_' . md5( $f['url'] ) );
			$hashes = is_array( $hashes ) ? $hashes : array();
		}
		$result = MLG_DB::query(
			array(
				'lang'     => $f['lang'],
				'search'   => $f['search'],
				'status'   => $f['status'],
				'hashes'   => $hashes,
				'per_page' => $per_page,
				'page'     => $f['paged'],
			)
		);
		$stats  = MLG_DB::stats( $f['lang'] );
		$pages  = max( 1, (int) ceil( $result['total'] / $per_page ) );
		$base   = admin_url( 'admin.php?page=mlg-translations' );
		$rtl    = MLG_Settings::is_rtl( $f['lang'] );
		$view   = $this->router->convert_url( home_url( '' === $f['url'] ? '/' : $f['url'] ), $f['lang'] );
		?>
		<form method="get" class="mlg-filters">
			<input type="hidden" name="page" value="mlg-translations">
			<select name="lang">
				<?php foreach ( $langs as $code => $l ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $f['lang'], $code ); ?>><?php echo esc_html( $l['english'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="status">
				<option value="all" <?php selected( $f['status'], 'all' ); ?>><?php esc_html_e( 'All strings', 'multilingual' ); ?></option>
				<option value="untranslated" <?php selected( $f['status'], 'untranslated' ); ?>><?php esc_html_e( 'Untranslated', 'multilingual' ); ?></option>
				<option value="translated" <?php selected( $f['status'], 'translated' ); ?>><?php esc_html_e( 'Translated', 'multilingual' ); ?></option>
				<option value="machine" <?php selected( $f['status'], 'machine' ); ?>><?php esc_html_e( 'Machine translated', 'multilingual' ); ?></option>
			</select>
			<input type="search" name="s" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search text…', 'multilingual' ); ?>">
			<input type="text" name="page_url" value="<?php echo esc_attr( $f['url'] ); ?>" placeholder="<?php esc_attr_e( 'Page path, e.g. /about-us/', 'multilingual' ); ?>">
			<?php submit_button( __( 'Filter', 'multilingual' ), 'secondary', '', false ); ?>
			<span class="mlg-stats"><?php echo esc_html( sprintf( /* translators: 1: translated, 2: total */ __( '%1$d of %2$d strings translated', 'multilingual' ), $stats['translated'], $stats['total'] ) ); ?></span>
		</form>

		<?php if ( '' !== $f['url'] ) : ?>
			<p class="mlg-page-note">
				<?php echo esc_html( sprintf( __( 'Showing the strings of %s.', 'multilingual' ), $f['url'] ) ); ?>
				<a href="<?php echo esc_url( $view ); ?>" target="_blank"><?php esc_html_e( 'View page', 'multilingual' ); ?></a> ·
				<a href="<?php echo esc_url( add_query_arg( array( 'lang' => $f['lang'] ), $base ) ); ?>"><?php esc_html_e( 'Show all strings', 'multilingual' ); ?></a>
			</p>
			<?php if ( ! $hashes ) : ?>
				<p class="description"><?php esc_html_e( 'No strings recorded for this page yet. Open the page in a translated language while logged in as an administrator, then come back.', 'multilingual' ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Texts are added here when a page is viewed in a translated language. Tip: open any page on the site and use "Translate Page" in the admin bar.', 'multilingual' ); ?></p>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mlg_save_translations">
			<input type="hidden" name="lang" value="<?php echo esc_attr( $f['lang'] ); ?>">
			<input type="hidden" name="return" value="<?php echo esc_attr( add_query_arg( array_filter( array( 'lang' => $f['lang'], 'status' => $f['status'], 's' => $f['search'], 'page_url' => $f['url'], 'paged' => $f['paged'] ) ), $base ) ); ?>">
			<?php wp_nonce_field( 'mlg_save_translations' ); ?>

			<table class="widefat striped mlg-strings">
				<thead><tr>
					<th class="check-column"><input type="checkbox" class="mlg-check-all"></th>
					<th style="width:45%"><?php echo esc_html( MLG_Settings::language( MLG_Settings::default_language() )['english'] ); ?></th>
					<th><?php echo esc_html( $langs[ $f['lang'] ]['english'] ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $result['rows'] ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No strings found.', 'multilingual' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<tr class="<?php echo null === $row->translated ? 'mlg-untranslated' : ''; ?>">
						<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $row->id; ?>"></th>
						<td><div class="mlg-original"><?php echo esc_html( $row->original ); ?></div>
							<?php if ( $row->url ) : ?><div class="mlg-meta"><?php echo esc_html( $row->url ); ?></div><?php endif; ?></td>
						<td>
							<textarea name="tr[<?php echo (int) $row->id; ?>]" rows="<?php echo esc_attr( min( 6, max( 1, (int) ceil( mb_strlen( $row->original ) / 60 ) ) ) ); ?>" <?php echo $rtl ? 'dir="rtl"' : ''; ?>><?php echo esc_textarea( (string) $row->translated ); ?></textarea>
							<input type="hidden" name="prev[<?php echo (int) $row->id; ?>]" value="<?php echo esc_attr( md5( (string) $row->translated ) ); ?>">
							<?php if ( (int) $row->status === MLG_DB::STATUS_MACHINE ) : ?><span class="mlg-badge"><?php esc_html_e( 'machine', 'multilingual' ); ?></span><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<div class="mlg-actions">
				<?php submit_button( __( 'Save translations', 'multilingual' ), 'primary', 'do_save', false ); ?>
				<?php if ( MLG_Machine::is_configured() ) : ?>
					<?php submit_button( __( 'Machine-translate selected', 'multilingual' ), 'secondary', 'do_machine', false ); ?>
				<?php endif; ?>
				<?php submit_button( __( 'Delete selected strings', 'multilingual' ), 'delete', 'do_delete', false, array( 'data-confirm' => __( 'Delete the selected strings and all their translations?', 'multilingual' ) ) ); ?>
				<?php if ( $pages > 1 ) : ?>
					<span class="mlg-pagination">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%' ),
									'format'  => '',
									'current' => $f['paged'],
									'total'   => $pages,
								)
							)
						);
						?>
					</span>
				<?php endif; ?>
			</div>
		</form>

		<h2><?php esc_html_e( 'Import / export', 'multilingual' ); ?></h2>
		<div class="mlg-io" id="mlg-io">
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mlg_export&lang=' . rawurlencode( $f['lang'] ) ), 'mlg_export' ) ); ?>"><?php echo esc_html( sprintf( __( 'Export %s (CSV)', 'multilingual' ), $langs[ $f['lang'] ]['english'] ) ); ?></a>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mlg_import">
				<input type="hidden" name="lang" value="<?php echo esc_attr( $f['lang'] ); ?>">
				<?php wp_nonce_field( 'mlg_import' ); ?>
				<input type="file" name="csv" accept=".csv,text/csv" required>
				<?php submit_button( sprintf( __( 'Import into %s', 'multilingual' ), $langs[ $f['lang'] ]['english'] ), 'secondary', '', false ); ?>
			</form>
			<p class="description"><?php esc_html_e( 'CSV columns: original, translation (UTF-8, first row is a header).', 'multilingual' ); ?></p>
		</div>
		</div>
		<?php
	}

	public function save_translations() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'multilingual' ) );
		}
		check_admin_referer( 'mlg_save_translations' );
		$in     = wp_unslash( $_POST );
		$lang   = sanitize_text_field( isset( $in['lang'] ) ? $in['lang'] : '' );
		$return = wp_validate_redirect( isset( $in['return'] ) ? $in['return'] : '', admin_url( 'admin.php?page=mlg-translations' ) );
		if ( ! MLG_Settings::language( $lang ) || MLG_Settings::default_language() === $lang ) {
			$this->redirect_back( $return, __( 'Unknown language.', 'multilingual' ), true );
		}
		$ids = array_map( 'intval', (array) ( isset( $in['ids'] ) ? $in['ids'] : array() ) );

		if ( isset( $in['do_delete'] ) ) {
			MLG_DB::delete_strings( $ids );
			$this->redirect_back( $return, sprintf( __( '%d strings deleted.', 'multilingual' ), count( $ids ) ) );
		}

		if ( isset( $in['do_machine'] ) ) {
			global $wpdb;
			if ( ! $ids ) {
				$this->redirect_back( $return, __( 'Select the strings to translate first.', 'multilingual' ), true );
			}
			// Only untranslated or machine-translated rows: human translations are never overwritten.
			$originals = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT s.original FROM ' . MLG_DB::strings_table() . ' s LEFT JOIN ' . MLG_DB::translations_table() . ' tr ON tr.string_id = s.id AND tr.lang = %s WHERE s.id IN (' . implode( ',', $ids ) . ') AND ( tr.string_id IS NULL OR tr.status = %d )', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$lang,
					MLG_DB::STATUS_MACHINE
				)
			);
			if ( ! $originals ) {
				$this->redirect_back( $return, __( 'The selected strings already have human translations.', 'multilingual' ), true );
			}
			$result = MLG_Machine::translate_and_store( $originals, $lang );
			if ( is_wp_error( $result ) ) {
				$this->redirect_back( $return, $result->get_error_message(), true );
			}
			$this->redirect_back( $return, sprintf( __( '%d strings machine-translated.', 'multilingual' ), count( $result ) ) );
		}

		$saved = 0;
		$prev  = (array) ( isset( $in['prev'] ) ? $in['prev'] : array() );
		foreach ( (array) ( isset( $in['tr'] ) ? $in['tr'] : array() ) as $id => $text ) {
			$text = trim( (string) $text );
			if ( isset( $prev[ $id ] ) && md5( $text ) === $prev[ $id ] ) {
				continue; // Unchanged.
			}
			MLG_DB::save_translation( (int) $id, $lang, wp_kses_post( $text ), MLG_DB::STATUS_HUMAN );
			++$saved;
		}
		$this->redirect_back( $return, sprintf( __( '%d translations saved.', 'multilingual' ), $saved ) );
	}

	/* ------------------------------------------------------------------ */
	/* CSV                                                                */
	/* ------------------------------------------------------------------ */

	public function export_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'multilingual' ) );
		}
		check_admin_referer( 'mlg_export' );
		$lang = isset( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : '';
		if ( ! MLG_Settings::language( $lang ) ) {
			wp_die( esc_html__( 'Unknown language.', 'multilingual' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=multilingual-' . sanitize_file_name( $lang ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, array( 'original', 'translation' ) );
		$page = 1;
		do {
			$res = MLG_DB::query( array( 'lang' => $lang, 'per_page' => 500, 'page' => $page ) );
			foreach ( $res['rows'] as $row ) {
				fputcsv( $out, array( $row->original, (string) $row->translated ) );
			}
			++$page;
		} while ( count( $res['rows'] ) === 500 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function import_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'multilingual' ) );
		}
		check_admin_referer( 'mlg_import' );
		$lang   = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$return = admin_url( 'admin.php?page=mlg-translations&lang=' . rawurlencode( $lang ) );
		if ( ! MLG_Settings::language( $lang ) || empty( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->redirect_back( $return, __( 'Please choose a CSV file.', 'multilingual' ), true );
		}
		$fh = fopen( $_FILES['csv']['tmp_name'], 'r' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			$this->redirect_back( $return, __( 'Could not read the file.', 'multilingual' ), true );
		}
		$translator = MLG_Plugin::instance()->translator;
		$count      = 0;
		$first      = true;
		while ( ( $row = fgetcsv( $fh ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			if ( $first ) {
				$first = false;
				$row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] );
				if ( 'original' === strtolower( trim( $row[0] ) ) ) {
					continue;
				}
			}
			if ( count( $row ) < 2 ) {
				continue;
			}
			$original = $translator->normalize( $row[0] );
			$text     = trim( (string) $row[1] );
			if ( null === $original || '' === $text ) {
				continue;
			}
			MLG_DB::save_translation_for_original( $original, $lang, wp_kses_post( $text ), MLG_DB::STATUS_HUMAN );
			++$count;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$this->redirect_back( $return, sprintf( __( '%d translations imported.', 'multilingual' ), $count ) );
	}
}
