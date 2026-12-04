<?php
/**
 * Language switchers: shortcode, floating switcher, menu item and admin-bar link.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Switcher {

	/** @var MLG_Router */
	private $router;

	public function __construct( MLG_Router $router ) {
		$this->router = $router;
		add_shortcode( 'multilingual', array( $this, 'shortcode' ) );
		add_shortcode( 'mlg_language_switcher', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'floater' ) );
		add_filter( 'wp_nav_menu_items', array( $this, 'menu_items' ), 20, 2 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
	}

	public function enqueue() {
		wp_enqueue_style( 'mlg-switcher', MLG_URL . 'assets/css/switcher.css', array(), MLG_VERSION );
		wp_add_inline_style( 'mlg-switcher', self::inline_css() );
	}

	/**
	 * CSS variables from the Language Switcher settings, plus custom CSS.
	 */
	public static function inline_css() {
		$s    = MLG_Settings::all();
		$size = array( 'small' => '12px', 'normal' => '14px', 'large' => '17px' );
		$css  = sprintf(
			'.mlg-ls{--mlg-bg:%1$s;--mlg-bg-hover:%2$s;--mlg-text:%3$s;--mlg-text-hover:%4$s;--mlg-border:%5$s;--mlg-border-width:%6$dpx;--mlg-radius:%7$dpx;--mlg-font:%8$s}',
			$s['ls_bg'],
			$s['ls_bg_hover'],
			$s['ls_text'],
			$s['ls_text_hover'],
			$s['ls_border'],
			(int) $s['ls_border_width'],
			(int) $s['ls_radius'],
			isset( $size[ $s['ls_size'] ] ) ? $size[ $s['ls_size'] ] : '14px'
		);
		return $css . "
" . wp_strip_all_tags( (string) $s['ls_custom_css'] );
	}

	private function label( array $lang, $display = null ) {
		$display = $display ? $display : MLG_Settings::get( 'display', 'native' );
		if ( 'code' === $display ) {
			return strtoupper( $lang['slug'] );
		}
		if ( 'english' === $display ) {
			return $lang['english'];
		}
		return $lang['name'];
	}

	private function link( array $lang, $display, $class = '' ) {
		return sprintf(
			'<a href="%1$s" class="%2$s" hreflang="%3$s" lang="%3$s" data-mlg-lang="%4$s" data-no-translation>%5$s</a>',
			esc_url( $this->router->url_for_language( $lang['code'] ) ),
			esc_attr( trim( 'mlg-ls-link ' . $class ) ),
			esc_attr( str_replace( '_', '-', $lang['code'] ) ),
			esc_attr( $lang['code'] ),
			esc_html( $this->label( $lang, $display ) )
		);
	}

	/**
	 * Switcher markup.
	 *
	 * @param array $args style: dropdown|list, display: native|english|code, class.
	 * @return string
	 */
	public function render( $args = array() ) {
		$args  = wp_parse_args( $args, array( 'style' => 'dropdown', 'display' => '', 'class' => '', 'preview' => false ) );
		$langs = MLG_Settings::languages();
		if ( count( $langs ) < 2 ) {
			return '';
		}
		$current = isset( $langs[ $this->router->current ] ) ? $langs[ $this->router->current ] : reset( $langs );
		$size    = sanitize_html_class( 'mlg-size-' . MLG_Settings::get( 'ls_size', 'normal' ) );

		// "Show opposite language": a single button to the other language.
		if ( MLG_Settings::get( 'ls_opposite' ) && 2 === count( $langs ) ) {
			foreach ( $langs as $l ) {
				if ( $l['code'] !== $current['code'] ) {
					return '<div class="mlg-ls mlg-ls-opposite ' . $size . ' ' . esc_attr( $args['class'] ) . '" data-no-translation>' . $this->link( $l, $args['display'] ) . '</div>';
				}
			}
		}

		if ( 'list' === $args['style'] ) {
			$html = '<ul class="mlg-ls mlg-ls-list ' . $size . ' ' . esc_attr( $args['class'] ) . '" data-no-translation>';
			foreach ( $langs as $l ) {
				$active = $l['code'] === $current['code'];
				$html  .= '<li class="' . ( $active ? 'mlg-current' : '' ) . '">' . $this->link( $l, $args['display'] ) . '</li>';
			}
			return $html . '</ul>';
		}

		// Click: native <details>. Hover: a plain element opened with CSS (:hover / :focus-within).
		$hover   = 'hover' === MLG_Settings::get( 'ls_open' );
		$tag     = $hover ? 'div' : 'details';
		$summary = $hover ? '<span class="mlg-summary" tabindex="0">' : '<summary class="mlg-summary">';
		$html    = '<' . $tag . ' class="mlg-ls mlg-ls-dropdown ' . $size . ( $hover ? ' mlg-open-hover' : '' ) . ' ' . esc_attr( $args['class'] ) . '" data-no-translation>';
		$html   .= $summary . '<span class="mlg-globe" aria-hidden="true"></span>' . esc_html( $this->label( $current, $args['display'] ) ) . ( $hover ? '</span>' : '</summary>' ) . '<ul>';
		foreach ( $langs as $l ) {
			if ( $l['code'] !== $current['code'] ) {
				$html .= '<li>' . $this->link( $l, $args['display'] ) . '</li>';
			}
		}
		return $html . '</ul></' . $tag . '>';
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'style' => 'dropdown', 'display' => '', 'class' => '' ), $atts, 'multilingual' );
		return $this->render( $atts );
	}

	public function floater() {
		if ( ! MLG_Settings::get( 'floater' ) || is_admin() ) {
			return;
		}
		$pos = sanitize_html_class( MLG_Settings::get( 'floater_position', 'bottom-right' ) );
		echo $this->render( array( 'style' => 'list' === MLG_Settings::get( 'floater_type' ) ? 'list' : 'dropdown', 'class' => 'mlg-floater mlg-pos-' . $pos ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Append a language item to the chosen menu location.
	 */
	public function menu_items( $items, $args ) {
		$location = MLG_Settings::get( 'menu_location' );
		if ( ! $location || empty( $args->theme_location ) || $args->theme_location !== $location ) {
			return $items;
		}
		$langs = MLG_Settings::languages();
		if ( count( $langs ) < 2 ) {
			return $items;
		}
		$current = $langs[ $this->router->current ];
		$sub     = '';
		foreach ( $langs as $l ) {
			if ( $l['code'] !== $current['code'] ) {
				$sub .= '<li class="menu-item mlg-menu-language">' . $this->link( $l, '' ) . '</li>';
			}
		}
		$items .= '<li class="menu-item menu-item-has-children mlg-menu-item" data-no-translation>'
			. '<a href="' . esc_url( $this->router->url_for_language( $current['code'] ) ) . '" data-mlg-lang="' . esc_attr( $current['code'] ) . '"><span class="menu-text">' . esc_html( $this->label( $current ) ) . '</span></a>'
			. '<ul class="sub-menu">' . $sub . '</ul></li>';
		return $items;
	}

	public function admin_bar( $bar ) {
		if ( is_admin() || ! current_user_can( 'manage_options' ) || ! MLG_Settings::translation_languages() ) {
			return;
		}
		$langs = MLG_Settings::translation_languages();
		$lang  = isset( $langs[ $this->router->current ] ) ? $this->router->current : key( $langs );
		$bar->add_node(
			array(
				'parent' => 'mlg-translate-site',
				'id'    => 'mlg-translate-page',
				'title' => esc_html__( 'Strings of this page (table)', 'multilingual' ),
				'href'  => admin_url( 'admin.php?page=mlg-translations&lang=' . rawurlencode( $lang ) . '&page_url=' . rawurlencode( $this->router->neutral_path() ) ),
			)
		);
		foreach ( $langs as $code => $l ) {
			$bar->add_node(
				array(
					'parent' => 'mlg-translate-site',
					'id'     => 'mlg-view-' . sanitize_key( $code ),
					/* translators: %s language name */
					'title'  => esc_html( sprintf( __( 'View in %s', 'multilingual' ), $l['english'] ) ),
					'href'   => $this->router->url_for_language( $code ),
				)
			);
		}
	}
}
