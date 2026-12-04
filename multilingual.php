<?php
/**
 * Plugin Name:       MultiLingual
 * Description:       Translate your whole WordPress site (any theme or page builder) into multiple languages. Language URLs (/ar/, /fr/ ...), a translation editor, a language switcher, hreflang tags, RTL support and optional machine translation (Google / DeepL).
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            MultiLingual
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       multilingual
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'MLG_VERSION', '1.0.0' );
define( 'MLG_DB_VERSION', '2' );
define( 'MLG_FILE', __FILE__ );
define( 'MLG_DIR', plugin_dir_path( __FILE__ ) );
define( 'MLG_URL', plugin_dir_url( __FILE__ ) );

require_once MLG_DIR . 'includes/class-mlg-languages.php';
require_once MLG_DIR . 'includes/class-mlg-settings.php';
require_once MLG_DIR . 'includes/class-mlg-db.php';
require_once MLG_DIR . 'includes/class-mlg-blocks.php';
require_once MLG_DIR . 'includes/class-mlg-router.php';
require_once MLG_DIR . 'includes/class-mlg-machine.php';
require_once MLG_DIR . 'includes/class-mlg-translator.php';
require_once MLG_DIR . 'includes/class-mlg-switcher.php';
require_once MLG_DIR . 'includes/class-mlg-menu.php';
require_once MLG_DIR . 'includes/class-mlg-editor.php';
require_once MLG_DIR . 'includes/class-mlg-dynamic.php';
require_once MLG_DIR . 'includes/functions.php';

if ( is_admin() ) {
	require_once MLG_DIR . 'admin/class-mlg-settings-page.php';
	require_once MLG_DIR . 'admin/class-mlg-admin.php';
}

/**
 * Main plugin container.
 */
final class MLG_Plugin {

	/** @var MLG_Plugin */
	private static $instance;

	/** @var MLG_Router */
	public $router;

	/** @var MLG_Translator */
	public $translator;

	/** @var MLG_Switcher */
	public $switcher;

	/** @var MLG_Editor */
	public $editor;

	/** @var MLG_Menu */
	public $menu;

	/** @var MLG_Dynamic */
	public $dynamic;

	/** @var MLG_Admin|null */
	public $admin;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// The router runs immediately (at plugin load) so the language is known
		// before WordPress parses the request.
		$this->router     = new MLG_Router();
		$this->translator = new MLG_Translator( $this->router );
		$this->switcher   = new MLG_Switcher( $this->router );
		$this->editor     = new MLG_Editor( $this->router );
		$this->menu       = new MLG_Menu( $this->router, $this->switcher );
		$this->dynamic    = new MLG_Dynamic( $this->router, $this->translator );

		if ( is_admin() ) {
			$this->admin = new MLG_Admin( $this->router );
		}

		add_action( 'plugins_loaded', array( 'MLG_DB', 'maybe_install' ) );
		add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'multilingual', false, dirname( plugin_basename( MLG_FILE ) ) . '/languages' );
	}
}

register_activation_hook( __FILE__, array( 'MLG_DB', 'install' ) );

MLG_Plugin::instance();
