<?php
/**
 * Tabbed settings screen: General, Language Switcher, Automatic Translation,
 * Translate Site and Advanced. Each tab saves only its own settings.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Settings_Page {

	const CAP = 'manage_options';

	/** @var MLG_Router */
	private $router;

	public function __construct( MLG_Router $router ) {
		$this->router = $router;
		add_action( 'admin_post_mlg_save_settings', array( $this, 'save' ) );
		add_action( 'wp_ajax_mlg_test_mt', array( $this, 'ajax_test_mt' ) );
	}

	private function tabs() {
		return array(
			'general'   => __( 'General', 'multilingual' ),
			'switcher'  => __( 'Language Switcher', 'multilingual' ),
			'automatic' => __( 'Automatic Translation', 'multilingual' ),
			'translate' => __( 'Translate Site', 'multilingual' ),
			'advanced'  => __( 'Advanced', 'multilingual' ),
		);
	}

	private function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $this->tabs()[ $tab ] ) ? $tab : 'general';
	}

	/* ------------------------------------------------------------------ */
	/* Render                                                             */
	/* ------------------------------------------------------------------ */

	public function render() {
		$tab = $this->current_tab();
		$s   = MLG_Settings::all();
		?>
		<div class="wrap mlg-wrap mlg-settings">
			<h1 class="mlg-title"><span class="dashicons dashicons-translation"></span> <?php esc_html_e( 'MultiLingual', 'multilingual' ); ?></h1>
			<nav class="nav-tab-wrapper mlg-nav-tabs">
				<?php foreach ( $this->tabs() as $key => $label ) : ?>
					<?php
					$href = 'translate' === $key && MLG_Settings::translation_languages()
						? MLG_Editor::editor_url()
						: admin_url( 'admin.php?page=mlg-settings&tab=' . $key );
					?>
					<a href="<?php echo esc_url( $href ); ?>" class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?> <?php echo 'translate' === $key ? 'mlg-tab-translate' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'translate' === $tab ) : ?>
				<?php $this->tab_translate(); ?>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mlg-card">
					<input type="hidden" name="action" value="mlg_save_settings">
					<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
					<?php wp_nonce_field( 'mlg_save_settings' ); ?>
					<?php call_user_func( array( $this, 'tab_' . $tab ), $s ); ?>
					<?php submit_button( __( 'Save Changes', 'multilingual' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private function yes_no( $name, $value, $label, $desc = '' ) {
		?>
		<tr>
			<th scope="row"><label for="mlg-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select name="<?php echo esc_attr( $name ); ?>" id="mlg-<?php echo esc_attr( $name ); ?>">
					<option value="0" <?php selected( ! $value ); ?>><?php esc_html_e( 'No', 'multilingual' ); ?></option>
					<option value="1" <?php selected( (bool) $value ); ?>><?php esc_html_e( 'Yes', 'multilingual' ); ?></option>
				</select>
				<?php if ( $desc ) : ?><p class="description"><?php echo wp_kses_post( $desc ); ?></p><?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/* ---- General ---- */

	private function tab_general( $s ) {
		$langs   = MLG_Settings::languages();
		$catalog = MLG_Languages::catalog();
		?>
		<h2><?php esc_html_e( 'Website Languages', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Default Language', 'multilingual' ); ?></th>
				<td>
					<select name="default_language">
						<?php foreach ( $langs as $code => $l ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['default_language'], $code ); ?>><?php echo esc_html( $l['english'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Select the language your content is written in.', 'multilingual' ); ?></p>
					<p class="description mlg-warning"><?php esc_html_e( 'Warning: changing the default language makes existing translations apply to the wrong language.', 'multilingual' ); ?></p>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'All Languages', 'multilingual' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Select the languages you wish to make your website available in. Drag order with the arrows; the first languages appear first in the switchers.', 'multilingual' ); ?></p>
		<table class="widefat mlg-languages">
			<thead><tr>
				<th class="mlg-col-drag"></th>
				<th><?php esc_html_e( 'Language', 'multilingual' ); ?></th>
				<th><?php esc_html_e( 'Code', 'multilingual' ); ?></th>
				<th><?php esc_html_e( 'Display name', 'multilingual' ); ?></th>
				<th><?php esc_html_e( 'Slug', 'multilingual' ); ?></th>
				<th><?php esc_html_e( 'Right-to-left', 'multilingual' ); ?></th>
				<th><?php esc_html_e( 'Remove', 'multilingual' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $langs as $code => $l ) : ?>
				<?php $is_default = $code === $s['default_language']; ?>
				<tr>
					<td class="mlg-col-drag"><span class="mlg-move" data-dir="up" title="<?php esc_attr_e( 'Move up', 'multilingual' ); ?>">▲</span><span class="mlg-move" data-dir="down" title="<?php esc_attr_e( 'Move down', 'multilingual' ); ?>">▼</span></td>
					<td><strong><?php echo esc_html( ( $is_default ? __( 'Default: ', 'multilingual' ) : '' ) . $l['english'] ); ?></strong>
						<input type="hidden" name="languages[<?php echo esc_attr( $code ); ?>][code]" value="<?php echo esc_attr( $code ); ?>"></td>
					<td><code><?php echo esc_html( $code ); ?></code></td>
					<td><input type="text" name="languages[<?php echo esc_attr( $code ); ?>][name]" value="<?php echo esc_attr( $l['name'] ); ?>"></td>
					<td><input type="text" class="small-text" name="languages[<?php echo esc_attr( $code ); ?>][slug]" value="<?php echo esc_attr( $l['slug'] ); ?>"></td>
					<td><input type="checkbox" name="languages[<?php echo esc_attr( $code ); ?>][rtl]" value="1" <?php checked( $l['rtl'] ); ?>></td>
					<td><?php if ( ! $is_default ) : ?><input type="checkbox" name="languages[<?php echo esc_attr( $code ); ?>][remove]" value="1" class="mlg-remove-lang"><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="mlg-add-language">
			<label><?php esc_html_e( 'Add language:', 'multilingual' ); ?>
				<select name="add_language">
					<option value=""><?php esc_html_e( '— Select language —', 'multilingual' ); ?></option>
					<?php foreach ( $catalog as $code => $c ) : ?>
						<?php if ( ! isset( $langs[ $code ] ) ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $c['name'] . ' — ' . $c['native'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'Custom language code:', 'multilingual' ); ?> <input type="text" class="small-text" name="add_custom" placeholder="sq"></label>
			<span class="description"><?php esc_html_e( 'Unlimited languages. Custom codes get their name and slug from the code; edit them after adding.', 'multilingual' ); ?></span>
		</p>

		<h2><?php esc_html_e( 'Language Settings', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="mlg-display"><?php esc_html_e( 'Language names', 'multilingual' ); ?></label></th>
				<td>
					<select name="display" id="mlg-display">
						<option value="native" <?php selected( $s['display'], 'native' ); ?>><?php esc_html_e( 'Native names (العربية, Français)', 'multilingual' ); ?></option>
						<option value="english" <?php selected( $s['display'], 'english' ); ?>><?php esc_html_e( 'English names (Arabic, French)', 'multilingual' ); ?></option>
						<option value="code" <?php selected( $s['display'], 'code' ); ?>><?php esc_html_e( 'Short codes (AR, FR)', 'multilingual' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'How languages are named in the language switchers.', 'multilingual' ); ?></p>
				</td>
			</tr>
			<?php $this->yes_no( 'force_custom_links', $s['force_custom_links'], __( 'Force language in custom links', 'multilingual' ), __( 'Select Yes to make hard-coded internal links (in content, buttons, widgets) keep the currently selected language.', 'multilingual' ) ); ?>
		</table>

		<h2><?php esc_html_e( 'Language Switcher', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Shortcode', 'multilingual' ); ?></th>
				<td><code>[multilingual]</code> <code>[multilingual style="list"]</code><p class="description"><?php esc_html_e( 'Use the shortcode on any page or widget.', 'multilingual' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Menu item', 'multilingual' ); ?></th>
				<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=mlg-settings&tab=switcher' ) ); ?>"><?php esc_html_e( 'Choose a menu location in the Language Switcher tab.', 'multilingual' ); ?></a></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Floating language selection', 'multilingual' ); ?></th>
				<td><?php echo $s['floater'] ? esc_html__( 'On', 'multilingual' ) : esc_html__( 'Off', 'multilingual' ); ?> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=mlg-settings&tab=switcher' ) ); ?>"><?php esc_html_e( 'Configure', 'multilingual' ); ?></a></td></tr>
		</table>
		<?php
	}

	/* ---- Language switcher ---- */

	private function tab_switcher( $s ) {
		$locations = get_registered_nav_menus();
		$colors    = array(
			'ls_bg'         => __( 'Background', 'multilingual' ),
			'ls_bg_hover'   => __( 'Background (hover)', 'multilingual' ),
			'ls_text'       => __( 'Text', 'multilingual' ),
			'ls_text_hover' => __( 'Text (hover)', 'multilingual' ),
			'ls_border'     => __( 'Border', 'multilingual' ),
		);
		?>
		<div class="mlg-switcher-layout">
			<div>
				<h2><?php esc_html_e( 'Floating language switcher', 'multilingual' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php $this->yes_no( 'floater', $s['floater'], __( 'Enable floating switcher', 'multilingual' ), __( 'Add a floating language switcher that follows the visitor on every page.', 'multilingual' ) ); ?>
					<tr><th scope="row"><label for="mlg-floater_type"><?php esc_html_e( 'Type', 'multilingual' ); ?></label></th>
						<td><select name="floater_type" id="mlg-floater_type" data-preview>
							<option value="dropdown" <?php selected( $s['floater_type'], 'dropdown' ); ?>><?php esc_html_e( 'Dropdown', 'multilingual' ); ?></option>
							<option value="list" <?php selected( $s['floater_type'], 'list' ); ?>><?php esc_html_e( 'Side by side', 'multilingual' ); ?></option>
						</select></td></tr>
					<tr><th scope="row"><label for="mlg-floater_position"><?php esc_html_e( 'Position', 'multilingual' ); ?></label></th>
						<td><select name="floater_position" id="mlg-floater_position">
							<?php foreach ( array( 'bottom-right' => __( 'Bottom right', 'multilingual' ), 'bottom-left' => __( 'Bottom left', 'multilingual' ), 'top-right' => __( 'Top right', 'multilingual' ), 'top-left' => __( 'Top left', 'multilingual' ) ) as $v => $label ) : ?>
								<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $s['floater_position'], $v ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td></tr>
				</table>

				<h2><?php esc_html_e( 'Menu & shortcode switcher', 'multilingual' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="mlg-menu_location"><?php esc_html_e( 'Add to menu', 'multilingual' ); ?></label></th>
						<td><select name="menu_location" id="mlg-menu_location">
							<option value=""><?php esc_html_e( '— none —', 'multilingual' ); ?></option>
							<?php foreach ( $locations as $loc => $label ) : ?>
								<option value="<?php echo esc_attr( $loc ); ?>" <?php selected( $s['menu_location'], $loc ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Adds the languages as a sub-menu at the end of the selected menu.', 'multilingual' ); ?></p></td></tr>
					<tr><th scope="row"><label for="mlg-ls_open"><?php esc_html_e( 'Open the dropdown', 'multilingual' ); ?></label></th>
						<td><select name="ls_open" id="mlg-ls_open" data-preview>
							<option value="click" <?php selected( $s['ls_open'], 'click' ); ?>><?php esc_html_e( 'On click', 'multilingual' ); ?></option>
							<option value="hover" <?php selected( $s['ls_open'], 'hover' ); ?>><?php esc_html_e( 'On hover', 'multilingual' ); ?></option>
						</select></td></tr>
					<?php $this->yes_no( 'ls_opposite', $s['ls_opposite'], __( 'Show opposite language', 'multilingual' ), __( 'Turns the switcher into a single button showing the other language. Only works when there are exactly two languages.', 'multilingual' ) ); ?>
				</table>

				<h2><?php esc_html_e( 'Appearance', 'multilingual' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="mlg-ls_size"><?php esc_html_e( 'Size', 'multilingual' ); ?></label></th>
						<td><select name="ls_size" id="mlg-ls_size" data-preview>
							<option value="small" <?php selected( $s['ls_size'], 'small' ); ?>><?php esc_html_e( 'Small', 'multilingual' ); ?></option>
							<option value="normal" <?php selected( $s['ls_size'], 'normal' ); ?>><?php esc_html_e( 'Normal', 'multilingual' ); ?></option>
							<option value="large" <?php selected( $s['ls_size'], 'large' ); ?>><?php esc_html_e( 'Large', 'multilingual' ); ?></option>
						</select></td></tr>
					<?php foreach ( $colors as $key => $label ) : ?>
						<tr><th scope="row"><label for="mlg-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td><input type="color" name="<?php echo esc_attr( $key ); ?>" id="mlg-<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>" data-preview></td></tr>
					<?php endforeach; ?>
					<tr><th scope="row"><label for="mlg-ls_border_width"><?php esc_html_e( 'Border width', 'multilingual' ); ?></label></th>
						<td><input type="number" min="0" max="10" class="small-text" name="ls_border_width" id="mlg-ls_border_width" value="<?php echo esc_attr( $s['ls_border_width'] ); ?>" data-preview> px</td></tr>
					<tr><th scope="row"><label for="mlg-ls_radius"><?php esc_html_e( 'Border radius', 'multilingual' ); ?></label></th>
						<td><input type="number" min="0" max="40" class="small-text" name="ls_radius" id="mlg-ls_radius" value="<?php echo esc_attr( $s['ls_radius'] ); ?>" data-preview> px</td></tr>
					<tr><th scope="row"><label for="mlg-ls_custom_css"><?php esc_html_e( 'Custom CSS', 'multilingual' ); ?></label></th>
						<td><textarea name="ls_custom_css" id="mlg-ls_custom_css" rows="5" class="large-text code" placeholder=".mlg-ls { font-weight: 600; }"><?php echo esc_textarea( $s['ls_custom_css'] ); ?></textarea></td></tr>
				</table>
			</div>
			<div class="mlg-switcher-preview">
				<h2><?php esc_html_e( 'Preview', 'multilingual' ); ?></h2>
				<div class="mlg-preview-box" id="mlg-ls-preview">
					<?php echo MLG_Plugin::instance()->switcher->render( array( 'style' => 'list' === $s['floater_type'] ? 'list' : 'dropdown', 'preview' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<p class="description"><?php esc_html_e( 'Colors, size and border update live. Save to apply on the site.', 'multilingual' ); ?></p>
			</div>
		</div>
		<?php
	}

	/* ---- Automatic translation ---- */

	private function tab_automatic( $s ) {
		$usage = MLG_Machine::usage_today();
		?>
		<h2><?php esc_html_e( 'Automatic Translation', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php $this->yes_no( 'auto_translate', $s['auto_translate'], __( 'Enable Automatic Translation', 'multilingual' ), __( 'Machine-translate texts the first time a page is viewed in a translated language. You can correct every translation in the editor; your own edits are never overwritten.', 'multilingual' ) ); ?>
			<tr><th scope="row"><label for="mlg-mt_provider"><?php esc_html_e( 'Translation engine', 'multilingual' ); ?></label></th>
				<td><select name="mt_provider" id="mlg-mt_provider">
					<option value="none" <?php selected( $s['mt_provider'], 'none' ); ?>><?php esc_html_e( '— None —', 'multilingual' ); ?></option>
					<option value="google" <?php selected( $s['mt_provider'], 'google' ); ?>>Google Cloud Translation</option>
					<option value="deepl" <?php selected( $s['mt_provider'], 'deepl' ); ?>>DeepL (Free / Pro)</option>
				</select>
				<p class="description"><?php esc_html_e( 'Usage of the engine is billed by Google or DeepL to your own account.', 'multilingual' ); ?></p></td></tr>
			<tr><th scope="row"><label for="mlg-mt_key"><?php esc_html_e( 'API key', 'multilingual' ); ?></label></th>
				<td><input type="password" class="regular-text" name="mt_key" id="mlg-mt_key" value="<?php echo esc_attr( $s['mt_key'] ); ?>" autocomplete="off">
					<button type="button" class="button" id="mlg-test-mt" data-nonce="<?php echo esc_attr( wp_create_nonce( 'mlg_test_mt' ) ); ?>"><?php esc_html_e( 'Test API credentials', 'multilingual' ); ?></button>
					<span id="mlg-test-mt-result" class="mlg-inline-result"></span>
					<p class="description"><?php esc_html_e( 'Save first, then test. DeepL Free keys end with ":fx".', 'multilingual' ); ?></p></td></tr>
		</table>

		<h2><?php esc_html_e( 'Automatic Translation Settings', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php $this->yes_no( 'mt_block_crawlers', $s['mt_block_crawlers'], __( 'Block crawlers', 'multilingual' ), __( 'Search engine bots and scripts never trigger automatic translations (they still see existing translations).', 'multilingual' ) ); ?>
			<tr><th scope="row"><label for="mlg-mt_char_limit"><?php esc_html_e( 'Limit machine translation / characters per day', 'multilingual' ); ?></label></th>
				<td><input type="number" min="0" step="1000" name="mt_char_limit" id="mlg-mt_char_limit" value="<?php echo esc_attr( $s['mt_char_limit'] ); ?>"> <?php esc_html_e( 'characters per day (0 = no limit)', 'multilingual' ); ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Translated today: %s characters.', 'multilingual' ), number_format_i18n( $usage ) ) ); ?></p></td></tr>
			<tr><th scope="row"><label for="mlg-mt_exclude_strings"><?php esc_html_e( 'Exclude strings from automatic translation', 'multilingual' ); ?></label></th>
				<td><textarea name="mt_exclude_strings" id="mlg-mt_exclude_strings" rows="4" class="large-text" placeholder="<?php esc_attr_e( "Brand name\nProduct name", 'multilingual' ); ?>"><?php echo esc_textarea( $s['mt_exclude_strings'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One per line. These words are kept as they are; the rest of the sentence is still translated.', 'multilingual' ); ?></p></td></tr>
			<tr><th scope="row"><label for="mlg-mt_exclude_classes"><?php esc_html_e( 'Exclude selectors only from automatic translation', 'multilingual' ); ?></label></th>
				<td><textarea name="mt_exclude_classes" id="mlg-mt_exclude_classes" rows="3" class="large-text code" placeholder="product-name"><?php echo esc_textarea( $s['mt_exclude_classes'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'CSS class names, one per line. Texts inside these elements are never machine-translated but can still be translated manually.', 'multilingual' ); ?></p></td></tr>
		</table>
		<?php
	}

	/* ---- Translate site ---- */

	private function tab_translate() {
		?>
		<div class="mlg-card mlg-translate-card">
			<h2><?php esc_html_e( 'Translate your website', 'multilingual' ); ?></h2>
			<?php if ( MLG_Settings::translation_languages() ) : ?>
				<p><?php esc_html_e( 'Open the visual editor, browse your site and click any text to translate it.', 'multilingual' ); ?></p>
				<p><a class="button button-primary button-hero" href="<?php echo esc_url( MLG_Editor::editor_url() ); ?>"><?php esc_html_e( 'Translate Site', 'multilingual' ); ?></a>
					<a class="button button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=mlg-translations' ) ); ?>"><?php esc_html_e( 'Strings table', 'multilingual' ); ?></a></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Add at least one translation language in the General tab first.', 'multilingual' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---- Advanced ---- */

	private function tab_advanced( $s ) {
		$langs = MLG_Settings::languages();
		?>
		<h2><?php esc_html_e( 'Exclude', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="mlg-exclude_classes"><?php esc_html_e( 'Exclude selectors from translation', 'multilingual' ); ?></label></th>
				<td><textarea name="exclude_classes" id="mlg-exclude_classes" rows="3" class="large-text code" placeholder="brand-name"><?php echo esc_textarea( $s['exclude_classes'] ); ?></textarea>
					<p class="description"><?php echo wp_kses_post( __( 'CSS class names, one per line. Nothing inside these elements is translated. <code>notranslate</code> and <code>data-no-translation</code> always work.', 'multilingual' ) ); ?></p></td></tr>
			<tr><th scope="row"><label for="mlg-exclude_paths"><?php esc_html_e( 'Do not translate certain paths', 'multilingual' ); ?></label></th>
				<td><textarea name="exclude_paths" id="mlg-exclude_paths" rows="3" class="large-text code" placeholder="/checkout/&#10;/blog/*"><?php echo esc_textarea( $s['exclude_paths'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One path per line. Pages on these paths are shown in the original language. A * at the end matches every page below it.', 'multilingual' ); ?></p></td></tr>
		</table>

		<h2><?php esc_html_e( 'Miscellaneous options', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php $this->yes_no( 'collect_strings', $s['collect_strings'], __( 'Collect strings automatically', 'multilingual' ), __( 'Add new texts to the strings list when a translated page is viewed. For visitors this only happens on plain page addresses (no ?query, no search or 404 page), so their own input is never added. The visual editor always collects.', 'multilingual' ) ); ?>
			<?php $this->yes_no( 'dynamic_strings', $s['dynamic_strings'], __( 'Translate text added by JavaScript', 'multilingual' ), __( 'Also translate text that scripts add after the page has loaded (sliders, popups, AJAX content). New texts are added to the strings list only while an administrator browses the site.', 'multilingual' ) ); ?>
			<?php $this->yes_no( 'translate_numbers', $s['translate_numbers'], __( 'Translate numbers and numerals', 'multilingual' ), __( 'Enable translation of texts that contain only numbers (e.g. phone numbers).', 'multilingual' ) ); ?>
			<tr><th scope="row"><label for="mlg-xdefault_lang"><?php esc_html_e( 'Enable the hreflang x-default tag for language', 'multilingual' ); ?></label></th>
				<td><select name="xdefault_lang" id="mlg-xdefault_lang">
					<option value="none" <?php selected( $s['xdefault_lang'], 'none' ); ?>><?php esc_html_e( 'Disabled', 'multilingual' ); ?></option>
					<?php foreach ( $langs as $code => $l ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['xdefault_lang'], $code ); ?>><?php echo esc_html( $l['english'] ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'HTML lang attribute format', 'multilingual' ); ?></th>
				<td><label><input type="radio" name="html_lang_format" value="region" <?php checked( $s['html_lang_format'], 'region' ); ?>> <?php esc_html_e( 'With region (en-US)', 'multilingual' ); ?></label><br>
					<label><input type="radio" name="html_lang_format" value="short" <?php checked( $s['html_lang_format'], 'short' ); ?>> <?php esc_html_e( 'Language only (en)', 'multilingual' ); ?></label></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'hreflang tags', 'multilingual' ); ?></th>
				<td><label><input type="radio" name="hreflang_format" value="both" <?php checked( $s['hreflang_format'], 'both' ); ?>> <?php esc_html_e( 'Both region and language (en-us + en)', 'multilingual' ); ?></label><br>
					<label><input type="radio" name="hreflang_format" value="region" <?php checked( $s['hreflang_format'], 'region' ); ?>> <?php esc_html_e( 'Region only (en-us)', 'multilingual' ); ?></label><br>
					<label><input type="radio" name="hreflang_format" value="short" <?php checked( $s['hreflang_format'], 'short' ); ?>> <?php esc_html_e( 'Language only (en)', 'multilingual' ); ?></label></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Date format', 'multilingual' ); ?></th>
				<td>
					<?php foreach ( MLG_Settings::translation_languages() as $code => $l ) : ?>
						<p><label><span class="mlg-date-label"><?php echo esc_html( $l['english'] ); ?></span>
							<input type="text" name="date_formats[<?php echo esc_attr( $code ); ?>]" value="<?php echo esc_attr( isset( $s['date_formats'][ $code ] ) ? $s['date_formats'][ $code ] : '' ); ?>" placeholder="<?php echo esc_attr( get_option( 'date_format' ) ); ?>"></label></p>
					<?php endforeach; ?>
					<p class="description"><?php echo wp_kses_post( __( 'Date format per translated language. Leave empty to use the WordPress setting. <a href="https://wordpress.org/documentation/article/customize-date-and-time-format/" target="_blank">Format reference</a>', 'multilingual' ) ); ?></p>
				</td></tr>
			<?php $this->yes_no( 'force_slash', $s['force_slash'], __( 'Force slash at end of home URL', 'multilingual' ), __( 'Adds a slash at the end of the translated home URL (/ar/ instead of /ar).', 'multilingual' ) ); ?>
		</table>

		<h2><?php esc_html_e( 'Import & Export', 'multilingual' ); ?></h2>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=mlg-translations#mlg-io' ) ); ?>"><?php esc_html_e( 'Export or import translations as CSV in the Translations screen.', 'multilingual' ); ?></a></p>

		<h2><?php esc_html_e( 'Uninstall', 'multilingual' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php $this->yes_no( 'delete_on_uninstall', $s['delete_on_uninstall'], __( 'Delete data on uninstall', 'multilingual' ), __( 'Delete all translations and settings when the plugin is deleted.', 'multilingual' ) ); ?>
		</table>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Save                                                               */
	/* ------------------------------------------------------------------ */

	public function save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'multilingual' ) );
		}
		check_admin_referer( 'mlg_save_settings' );
		$in   = wp_unslash( $_POST );
		$tab  = isset( $in['tab'] ) ? sanitize_key( $in['tab'] ) : '';
		$keys = MLG_Settings::tab_keys( $tab );
		if ( ! $keys ) {
			wp_die( esc_html__( 'Unknown settings tab.', 'multilingual' ) );
		}

		$stored = get_option( MLG_Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$clean  = 'general' === $tab ? $this->sanitize_general( $in ) : $this->sanitize_keys( $keys, $in );
		update_option( MLG_Settings::OPTION, array_merge( MLG_Settings::all(), $stored, $clean ) );
		MLG_Settings::flush();

		wp_safe_redirect( add_query_arg( array( 'mlg_msg' => rawurlencode( __( 'Settings saved.', 'multilingual' ) ) ), admin_url( 'admin.php?page=mlg-settings&tab=' . $tab ) ) );
		exit;
	}

	private function sanitize_general( array $in ) {
		$old       = MLG_Settings::all();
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
				'name' => sanitize_text_field( isset( $row['name'] ) && '' !== $row['name'] ? $row['name'] : $base['native'] ),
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
			$default = isset( $languages[ $old['default_language'] ] ) ? $old['default_language'] : (string) key( $languages );
		}
		if ( ! $languages ) {
			$languages = $old['languages'];
		}
		return array(
			'default_language'   => $default,
			'languages'          => $languages,
			'display'            => $this->choice( $in, 'display', array( 'native', 'english', 'code' ), 'native' ),
			'force_custom_links' => empty( $in['force_custom_links'] ) ? 0 : 1,
		);
	}

	private function sanitize_keys( array $keys, array $in ) {
		$d   = MLG_Settings::defaults();
		$out = array();
		foreach ( $keys as $key ) {
			$v = isset( $in[ $key ] ) ? $in[ $key ] : null;
			switch ( $key ) {
				case 'floater_position':
					$out[ $key ] = $this->choice( $in, $key, array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' ), $d[ $key ] );
					break;
				case 'floater_type':
					$out[ $key ] = $this->choice( $in, $key, array( 'dropdown', 'list' ), $d[ $key ] );
					break;
				case 'ls_open':
					$out[ $key ] = $this->choice( $in, $key, array( 'click', 'hover' ), $d[ $key ] );
					break;
				case 'ls_size':
					$out[ $key ] = $this->choice( $in, $key, array( 'small', 'normal', 'large' ), $d[ $key ] );
					break;
				case 'mt_provider':
					$out[ $key ] = $this->choice( $in, $key, array( 'none', 'google', 'deepl' ), $d[ $key ] );
					break;
				case 'html_lang_format':
					$out[ $key ] = $this->choice( $in, $key, array( 'region', 'short' ), $d[ $key ] );
					break;
				case 'hreflang_format':
					$out[ $key ] = $this->choice( $in, $key, array( 'both', 'region', 'short' ), $d[ $key ] );
					break;
				case 'xdefault_lang':
					$v           = $this->sanitize_code( (string) $v );
					$out[ $key ] = ( 'none' === $v || MLG_Settings::language( $v ) ) ? $v : MLG_Settings::default_language();
					break;
				case 'menu_location':
					$out[ $key ] = sanitize_key( (string) $v );
					break;
				case 'ls_bg':
				case 'ls_bg_hover':
				case 'ls_text':
				case 'ls_text_hover':
				case 'ls_border':
					$color       = sanitize_hex_color( (string) $v );
					$out[ $key ] = $color ? $color : $d[ $key ];
					break;
				case 'ls_border_width':
					$out[ $key ] = min( 10, max( 0, (int) $v ) );
					break;
				case 'ls_radius':
					$out[ $key ] = min( 40, max( 0, (int) $v ) );
					break;
				case 'mt_char_limit':
					$out[ $key ] = max( 0, (int) $v );
					break;
				case 'ls_custom_css':
					$out[ $key ] = wp_strip_all_tags( (string) $v );
					break;
				case 'mt_key':
					$out[ $key ] = sanitize_text_field( (string) $v );
					break;
				case 'mt_exclude_strings':
				case 'mt_exclude_classes':
				case 'exclude_classes':
				case 'exclude_paths':
					$out[ $key ] = sanitize_textarea_field( (string) $v );
					break;
				case 'date_formats':
					$formats = array();
					foreach ( (array) $v as $code => $format ) {
						$code = $this->sanitize_code( $code );
						if ( $code && MLG_Settings::language( $code ) && '' !== trim( (string) $format ) ) {
							$formats[ $code ] = sanitize_text_field( $format );
						}
					}
					$out[ $key ] = $formats;
					break;
				default: // Yes/no options.
					$out[ $key ] = empty( $v ) ? 0 : 1;
			}
		}
		return $out;
	}

	private function choice( array $in, $key, array $allowed, $default ) {
		return isset( $in[ $key ] ) && in_array( $in[ $key ], $allowed, true ) ? $in[ $key ] : $default;
	}

	private function sanitize_code( $code ) {
		return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $code ), 0, 20 );
	}

	/**
	 * "Test API credentials".
	 */
	public function ajax_test_mt() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'mlg_test_mt', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'multilingual' ) ), 403 );
		}
		if ( ! MLG_Machine::is_configured() ) {
			wp_send_json_error( array( 'message' => __( 'Choose an engine, enter the API key and save first.', 'multilingual' ) ) );
		}
		$result = MLG_Machine::test();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => __( 'The API key works.', 'multilingual' ) ) );
	}
}
