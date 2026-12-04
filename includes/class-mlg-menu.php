<?php
/**
 * "Language Switcher" box on Appearance → Menus.
 *
 * Adds menu items that are stored as custom links with a special URL and
 * turned into real language links when the menu is displayed:
 *
 *   #mlg-opposite      the other language (default ⇄ first translation language)
 *   #mlg-current       the language being viewed (use it as a parent item)
 *   #mlg-lang-{code}   a fixed language
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Menu {

	const PREFIX = '#mlg-';

	/** @var MLG_Router */
	private $router;

	/** @var MLG_Switcher */
	private $switcher;

	public function __construct( MLG_Router $router, MLG_Switcher $switcher ) {
		$this->router   = $router;
		$this->switcher = $switcher;
		add_action( 'admin_head-nav-menus.php', array( $this, 'add_meta_box' ) );
		add_filter( 'wp_setup_nav_menu_item', array( $this, 'type_label' ) );
		add_filter( 'wp_nav_menu_objects', array( $this, 'menu_objects' ), 5 );
		add_filter( 'nav_menu_link_attributes', array( $this, 'link_attributes' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ */
	/* Admin: Appearance → Menus                                           */
	/* ------------------------------------------------------------------ */

	public function add_meta_box() {
		add_meta_box( 'mlg-language-switcher', __( 'Language Switcher (MultiLingual)', 'multilingual' ), array( $this, 'render_meta_box' ), 'nav-menus', 'side', 'default' );
	}

	/**
	 * Items offered in the box: url => label.
	 */
	private function items() {
		$items = array(
			self::PREFIX . 'opposite' => __( 'Opposite Language', 'multilingual' ),
			self::PREFIX . 'current'  => __( 'Current Language', 'multilingual' ),
		);
		foreach ( MLG_Settings::languages() as $code => $l ) {
			$items[ self::PREFIX . 'lang-' . $code ] = $l['english'];
		}
		return $items;
	}

	public function render_meta_box() {
		global $_nav_menu_placeholder;
		$_nav_menu_placeholder = ( 0 > $_nav_menu_placeholder ) ? (int) $_nav_menu_placeholder - 1 : -1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		?>
		<div id="posttype-mlg-switcher" class="posttypediv">
			<div id="tabs-panel-mlg-switcher" class="tabs-panel tabs-panel-active">
				<ul id="mlg-switcher-checklist" class="categorychecklist form-no-clear">
					<?php
					foreach ( $this->items() as $url => $label ) :
						$id = $_nav_menu_placeholder--; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						?>
						<li>
							<label class="menu-item-title">
								<input type="checkbox" class="menu-item-checkbox" name="menu-item[<?php echo (int) $id; ?>][menu-item-object-id]" value="<?php echo (int) $id; ?>"> <?php echo esc_html( $label ); ?>
							</label>
							<input type="hidden" class="menu-item-type" name="menu-item[<?php echo (int) $id; ?>][menu-item-type]" value="custom">
							<input type="hidden" class="menu-item-title" name="menu-item[<?php echo (int) $id; ?>][menu-item-title]" value="<?php echo esc_attr( $label ); ?>">
							<input type="hidden" class="menu-item-url" name="menu-item[<?php echo (int) $id; ?>][menu-item-url]" value="<?php echo esc_attr( $url ); ?>">
							<input type="hidden" class="menu-item-classes" name="menu-item[<?php echo (int) $id; ?>][menu-item-classes]" value="mlg-menu-switcher">
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<p class="description" style="margin:8px 0"><?php esc_html_e( 'Names follow the "Language names" setting. Add "Current Language" with the languages as its sub-items for a dropdown.', 'multilingual' ); ?></p>
			<p class="button-controls wp-clearfix" data-items-type="posttype-mlg-switcher">
				<span class="list-controls hide-if-no-js">
					<input type="checkbox" id="mlg-switcher-select-all" class="select-all">
					<label for="mlg-switcher-select-all"><?php esc_html_e( 'Select All', 'multilingual' ); ?></label>
				</span>
				<span class="add-to-menu">
					<input type="submit" class="button submit-add-to-menu right" value="<?php esc_attr_e( 'Add to Menu', 'multilingual' ); ?>" name="add-post-type-menu-item" id="submit-posttype-mlg-switcher">
					<span class="spinner"></span>
				</span>
			</p>
		</div>
		<?php
	}

	/**
	 * Parse a switcher URL: [ 'opposite' | 'current' | 'lang', code|null ] or null.
	 */
	private function parse( $url ) {
		$url = (string) $url;
		if ( 0 !== strpos( $url, self::PREFIX ) ) {
			return null;
		}
		$what = substr( $url, strlen( self::PREFIX ) );
		if ( 'opposite' === $what || 'current' === $what ) {
			return array( $what, null );
		}
		if ( 0 === strpos( $what, 'lang-' ) ) {
			return array( 'lang', substr( $what, 5 ) );
		}
		return null;
	}

	/**
	 * Show "Language Switcher" as the item type in the menu editor.
	 */
	public function type_label( $item ) {
		if ( isset( $item->url ) && $this->parse( $item->url ) ) {
			$item->type_label = __( 'Language Switcher', 'multilingual' );
		}
		return $item;
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Turn switcher items into language links (and drop items that do not apply).
	 */
	public function menu_objects( $items ) {
		if ( is_admin() ) {
			return $items;
		}
		$langs   = MLG_Settings::languages();
		$current = $this->router->current;
		$default = MLG_Settings::default_language();
		$parents = array(); // item id => parsed type.
		foreach ( $items as $item ) {
			$p = $this->parse( $item->url );
			if ( $p ) {
				$parents[ $item->ID ] = $p[0];
			}
		}
		$out = array();
		foreach ( $items as $item ) {
			$p = $this->parse( $item->url );
			if ( ! $p ) {
				$out[] = $item;
				continue;
			}
			if ( 'current' === $p[0] ) {
				$code = $current;
			} elseif ( 'opposite' === $p[0] ) {
				$code = $current === $default ? key( MLG_Settings::translation_languages() ) : $default;
			} else {
				$code = $p[1];
			}
			if ( ! $code || ! isset( $langs[ $code ] ) ) {
				continue;
			}
			// Under a "Current Language" parent the current language is not repeated.
			if ( 'lang' === $p[0] && $code === $current && isset( $parents[ (int) $item->menu_item_parent ] ) && 'current' === $parents[ (int) $item->menu_item_parent ] ) {
				continue;
			}
			$item->url          = $this->router->url_for_language( $code );
			$item->title        = $this->switcher->label( $langs[ $code ] );
			$item->mlg_lang     = $code;
			$item->classes      = array_merge( (array) $item->classes, array( 'mlg-menu-item', 'mlg-lang-' . sanitize_html_class( $code ) ) );
			$item->current      = $code === $current && 'opposite' !== $p[0];
			if ( $item->current ) {
				$item->classes[] = 'current-language-menu-item';
			}
			$out[] = $item;
		}
		return $out;
	}

	public function link_attributes( $atts, $item ) {
		if ( ! empty( $item->mlg_lang ) ) {
			$hreflang                   = str_replace( '_', '-', $item->mlg_lang );
			$atts['hreflang']           = $hreflang;
			$atts['lang']               = $hreflang;
			$atts['data-mlg-lang']      = $item->mlg_lang; // The translator leaves these links alone.
			$atts['data-no-translation'] = '1';
		}
		return $atts;
	}
}
