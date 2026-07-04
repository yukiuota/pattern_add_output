<?php
/**
 * Plugin Name:       Pattern Add Output
 * Description:       管理画面で作成したパターン(wp_block)を、テーマの /patterns フォルダ用PHPファイルとして出力します。
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            uota
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pattern-add-output
 * Domain Path:       /languages
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PAO_VERSION', '0.1.0' );
define( 'PAO_PLUGIN_FILE', __FILE__ );
define( 'PAO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PAO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// 管理画面専用プラグイン。フロントエンドでは何も読み込まない。
if ( is_admin() ) {
	require_once PAO_PLUGIN_DIR . 'includes/class-plugin.php';
	add_action( 'plugins_loaded', array( 'PAO_Plugin', 'init' ) );
}
