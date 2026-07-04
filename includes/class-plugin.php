<?php
/**
 * フックの登録を担うローダー。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PAO_Plugin {

	/**
	 * 依存クラスを読み込み、フックを登録する。
	 */
	public static function init() {
		require_once PAO_PLUGIN_DIR . 'includes/class-settings.php';
		require_once PAO_PLUGIN_DIR . 'includes/class-export-settings.php';
		require_once PAO_PLUGIN_DIR . 'includes/class-exporter.php';
		require_once PAO_PLUGIN_DIR . 'includes/class-downloader.php';
		require_once PAO_PLUGIN_DIR . 'includes/class-admin-page.php';

		add_action( 'admin_menu', array( 'PAO_Admin_Page', 'register_menu' ) );
		add_action( 'admin_init', array( 'PAO_Settings', 'register' ) );
		add_action( 'admin_enqueue_scripts', array( 'PAO_Admin_Page', 'enqueue_assets' ) );
		add_action( 'admin_notices', array( 'PAO_Admin_Page', 'render_notices' ) );

		add_action( 'admin_post_pao_save_settings', array( 'PAO_Export_Settings', 'handle_save' ) );
		add_action( 'admin_post_pao_export', array( 'PAO_Exporter', 'handle_single_export' ) );
		add_action( 'admin_post_pao_download', array( 'PAO_Downloader', 'handle_download' ) );
	}
}
