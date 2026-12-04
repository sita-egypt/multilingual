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

	public function __construct( MLG_Router $router ) {
		$this->router = $router;
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_mlg_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_mlg_save_translations', array( $this, 'save_translations' ) );
		add_action( 'admin_post_mlg_export', array( $this, 'export_csv' ) );
		add_action( 'admin_post_mlg_import', array( $this, 'import_csv' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MLG_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		add_menu_page( __( 'MultiLingual', 'multilingual' ), __( 'MultiLingual', 'multilingual' ), self::CAP, 'mlg-translations', array( $this, 'page_translations' ), 'dashicons-translation', 81 );
		add_submenu_page( 'mlg-translations', __( 'Translations', 'multilingual' ), __( 'Translations', 'multilingual' ), self::CAP, 'mlg-translations', array( $this, 'page_translations' ) );
		add_submenu_page( 'mlg-translations', __( 'Settings', 'multilingual' ), __( 'Settings', 'multilingual' ), self::CAP, 'mlg-settings', array( $this, 'page_settings' ) );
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
	/* Settings                                                           */
	/* ------------------------------------------------------------------ */

	public function page_settings() {
		$s         = MLG_Settings::all();
		$langs     = MLG_Settings::languages();
		$catalog   = MLG_Languages::catalog();
		$locations = get_registered_nav_menus();
		?>
		<div class="wrap mlg-wrap">
			<h1><?php esc_html_e( 'MultiLingual Settings', 'multilingual' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mlg_save_settings">
				<?php wp_nonce_field( 'mlg_save_settings' ); ?>

				<h2><?php esc_html_e( 'Languages', 'multilingual' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The default language is the language your content is written in. Every other language gets its own URL prefix, e.g. /ar/about-us/.', 'multilingual' ); ?></p>
				<table class="widefat mlg-languages">
					<thead><tr>
						<th class="mlg-col-drag"></th>
						<th><?php esc_html_e( 'Default', 'multilingual' ); ?></th>
						<th><?php esc_html_e( 'Language', 'multilingual' ); ?></th>
						<th><?php esc_html_e( 'Display name', 'multilingual' ); ?></th>
						<th><?php esc_html_e( 'URL slug', 'multilingual' ); ?></th>
						<th><?php esc_html_e( 'Right-to-left', 'multilingual' ); ?></th>
						<th><?php esc_html_e( 'Remove', 'multilingual' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $langs as $code => $l ) : ?>
						<tr>
							<td class="mlg-col-drag"><span class="mlg-move" data-dir="up" title="<?php esc_attr_e( 'Move up', 'multilingual' ); ?>">▲</span><span class="mlg-move" data-dir="down" title="<?php esc_attr_e( 'Move down', 'multilingual' ); ?>">▼</span></td>
							<td><input type="radio" name="default_language" value="<?php echo esc_attr( $code ); ?>" <?php checked( $code, $s['default_language'] ); ?>></td>
							<td><strong><?php echo esc_html( $l['english'] ); ?></strong><br><code><?php echo esc_html( $code ); ?></code>
								<input type="hidden" name="languages[<?php echo esc_attr( $code ); ?>][code]" value="<?php echo esc_attr( $code ); ?>"></td>
							<td><input type="text" name="languages[<?php echo esc_attr( $code ); ?>][name]" value="<?php echo esc_attr( $l['name'] ); ?>"></td>
							<td><input type="text" class="small-text" name="languages[<?php echo esc_attr( $code ); ?>][slug]" value="<?php echo esc_attr( $l['slug'] ); ?>"></td>
							<td><input type="checkbox" name="languages[<?php echo esc_attr( $code ); ?>][rtl]" value="1" <?php checked( $l['rtl'] ); ?>></td>
							<td><?php if ( $code !== $s['default_language'] ) : ?><input type="checkbox" name="languages[<?php echo esc_attr( $code ); ?>][remove]" value="1"><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="mlg-add-language">
					<label><?php esc_html_e( 'Add language:', 'multilingual' ); ?>
						<select name="add_language">
							<option value=""><?php esc_html_e( '— choose —', 'multilingual' ); ?></option>
							<?php foreach ( $catalog as $code => $c ) : ?>
								<?php if ( ! isset( $langs[ $code ] ) ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $c['name'] . ' — ' . $c['native'] ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'or custom locale code:', 'multilingual' ); ?> <input type="text" class="small-text" name="add_custom" placeholder="sq"></label>
				</p>

				<h2><?php esc_html_e( 'Language switcher', 'multilingual' ); ?></h2>
				<table class="form-table">
					<tr><th><?php esc_html_e( 'Floating switcher', 'multilingual' ); ?></th>
						<td><label><input type="checkbox" name="floater" value="1" <?php checked( $s['floater'] ); ?>> <?php esc_html_e( 'Show a floating language switcher on every page', 'multilingual' ); ?></label>
							<select name="floater_position">
								<?php foreach ( array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' ) as $p ) : ?>
									<option value="<?php echo esc_attr( $p ); ?>" <?php selected( $s['floater_position'], $p ); ?>><?php echo esc_html( $p ); ?></option>
								<?php endforeach; ?>
							</select></td></tr>
					<tr><th><?php esc_html_e( 'Show languages as', 'multilingual' ); ?></th>
						<td><select name="display">
							<option value="native" <?php selected( $s['display'], 'native' ); ?>><?php esc_html_e( 'Display name (e.g. العربية)', 'multilingual' ); ?></option>
							<option value="english" <?php selected( $s['display'], 'english' ); ?>><?php esc_html_e( 'English name (e.g. Arabic)', 'multilingual' ); ?></option>
							<option value="code" <?php selected( $s['display'], 'code' ); ?>><?php esc_html_e( 'Short code (e.g. AR)', 'multilingual' ); ?></option>
						</select></td></tr>
					<tr><th><?php esc_html_e( 'Add to menu', 'multilingual' ); ?></th>
						<td><select name="menu_location">
							<option value=""><?php esc_html_e( '— none —', 'multilingual' ); ?></option>
							<?php foreach ( $locations as $loc => $label ) : ?>
								<option value="<?php echo esc_attr( $loc ); ?>" <?php selected( $s['menu_location'], $loc ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo wp_kses_post( __( 'Or place <code>[multilingual]</code> (dropdown) / <code>[multilingual style="list"]</code> anywhere, or call <code>mlg_language_switcher()</code> in a template.', 'multilingual' ) ); ?></p></td></tr>
				</table>

				<h2><?php esc_html_e( 'Translation', 'multilingual' ); ?></h2>
				<table class="form-table">
					<tr><th><?php esc_html_e( 'Collect strings', 'multilingual' ); ?></th>
						<td><label><input type="checkbox" name="collect_strings" value="1" <?php checked( $s['collect_strings'] ); ?>> <?php esc_html_e( 'Add new texts to the translation list when a translated page is viewed', 'multilingual' ); ?></label></td></tr>
					<tr><th><?php esc_html_e( 'Never translate', 'multilingual' ); ?></th>
						<td><input type="text" class="regular-text" name="exclude_classes" value="<?php echo esc_attr( $s['exclude_classes'] ); ?>" placeholder="brand-name, price">
							<p class="description"><?php echo wp_kses_post( __( 'CSS class names, comma separated. Elements with the class <code>notranslate</code> or the attribute <code>data-no-translation</code> are always skipped.', 'multilingual' ) ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Machine translation', 'multilingual' ); ?></th>
						<td><select name="mt_provider">
							<option value="none" <?php selected( $s['mt_provider'], 'none' ); ?>><?php esc_html_e( 'Off', 'multilingual' ); ?></option>
							<option value="google" <?php selected( $s['mt_provider'], 'google' ); ?>>Google Cloud Translation</option>
							<option value="deepl" <?php selected( $s['mt_provider'], 'deepl' ); ?>>DeepL</option>
						</select>
						<input type="password" class="regular-text" name="mt_key" value="<?php echo esc_attr( $s['mt_key'] ); ?>" placeholder="<?php esc_attr_e( 'API key', 'multilingual' ); ?>" autocomplete="off"></td></tr>
					<tr><th><?php esc_html_e( 'Automatic translation', 'multilingual' ); ?></th>
						<td><label><input type="checkbox" name="auto_translate" value="1" <?php checked( $s['auto_translate'] ); ?>> <?php esc_html_e( 'Machine-translate missing texts automatically when a page is viewed', 'multilingual' ); ?></label>
							<p class="description"><?php esc_html_e( 'Machine translations are saved and can be corrected in the Translations screen. Your own edits are never overwritten.', 'multilingual' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Uninstall', 'multilingual' ); ?></th>
						<td><label><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> <?php esc_html_e( 'Delete all translations and settings when the plugin is deleted', 'multilingual' ); ?></label></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public function save_settings() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'multilingual' ) );
		}
		check_admin_referer( 'mlg_save_settings' );
		$in  = wp_unslash( $_POST );
		$old = MLG_Settings::all();

		$languages = array();
		$slugs     = array();
		foreach ( (array) ( isset( $in['languages'] ) ? $in['languages'] : array() ) as $code => $row ) {
			$code = $this->sanitize_code( $code );
			if ( ! $code || ! empty( $row['remove'] ) ) {
				continue;
			}
			$base = MLG_Languages::get( $code );
			$slug = sanitize_title( isset( $row['slug'] ) ? $row['slug'] : '' );
			$slug = '' !== $slug ? $slug : $base['slug'];
			while ( in_array( $slug, $slugs, true ) ) {
				$slug .= '-2';
			}
			$slugs[]            = $slug;
			$languages[ $code ] = array(
				'name' => sanitize_text_field( isset( $row['name'] ) ? $row['name'] : $base['native'] ),
				'slug' => $slug,
				'rtl'  => empty( $row['rtl'] ) ? 0 : 1,
			);
		}
		foreach ( array( isset( $in['add_language'] ) ? $in['add_language'] : '', isset( $in['add_custom'] ) ? $in['add_custom'] : '' ) as $add ) {
			$add = $this->sanitize_code( $add );
			if ( $add && ! isset( $languages[ $add ] ) ) {
				$base = MLG_Languages::get( $add );
				$slug = $base['slug'];
				while ( in_array( $slug, $slugs, true ) ) {
					$slug .= '-2';
				}
				$slugs[]           = $slug;
				$languages[ $add ] = array( 'name' => $base['native'], 'slug' => $slug, 'rtl' => $base['rtl'] );
			}
		}

		$default = $this->sanitize_code( isset( $in['default_language'] ) ? $in['default_language'] : '' );
		if ( ! $default || ! isset( $languages[ $default ] ) ) {
			$default = $old['default_language'];
		}

		$settings = array(
			'default_language'    => $default,
			'languages'           => $languages,
			'floater'             => empty( $in['floater'] ) ? 0 : 1,
			'floater_position'    => in_array( isset( $in['floater_position'] ) ? $in['floater_position'] : '', array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' ), true ) ? $in['floater_position'] : 'bottom-right',
			'display'             => in_array( isset( $in['display'] ) ? $in['display'] : '', array( 'native', 'english', 'code' ), true ) ? $in['display'] : 'native',
			'menu_location'       => sanitize_key( isset( $in['menu_location'] ) ? $in['menu_location'] : '' ),
			'collect_strings'     => empty( $in['collect_strings'] ) ? 0 : 1,
			'exclude_classes'     => sanitize_text_field( isset( $in['exclude_classes'] ) ? $in['exclude_classes'] : '' ),
			'mt_provider'         => in_array( isset( $in['mt_provider'] ) ? $in['mt_provider'] : '', array( 'none', 'google', 'deepl' ), true ) ? $in['mt_provider'] : 'none',
			'mt_key'              => sanitize_text_field( isset( $in['mt_key'] ) ? $in['mt_key'] : '' ),
			'auto_translate'      => empty( $in['auto_translate'] ) ? 0 : 1,
			'delete_on_uninstall' => empty( $in['delete_on_uninstall'] ) ? 0 : 1,
		);
		update_option( MLG_Settings::OPTION, $settings );
		MLG_Settings::flush();

		$this->redirect_back( admin_url( 'admin.php?page=mlg-settings' ), __( 'Settings saved.', 'multilingual' ) );
	}

	private function sanitize_code( $code ) {
		$code = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $code );
		return substr( $code, 0, 20 );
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
		echo '<div class="wrap mlg-wrap"><h1>' . esc_html__( 'Translations', 'multilingual' ) . '</h1>';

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
		<div class="mlg-io">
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
