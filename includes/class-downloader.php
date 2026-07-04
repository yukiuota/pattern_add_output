<?php
/**
 * パターンファイルのダウンロード出力(単体 / ZIP)。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PAO_Downloader {

	/**
	 * 単体ダウンロード(admin-post.php: pao_download)。
	 */
	public static function handle_download() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'この操作を行う権限がありません。', 'pattern-add-output' ) );
		}

		$post_id = isset( $_REQUEST['post'] ) ? absint( $_REQUEST['post'] ) : 0;

		check_admin_referer( 'pao_download_' . $post_id );

		self::stream_single( $post_id, PAO_Admin_Page::list_url() );
	}

	/**
	 * パターン1件をPHPファイルとしてダウンロードさせる。
	 * 成功時はストリームして exit、失敗時はエラー通知付きでリダイレクトして exit する。
	 *
	 * @param int    $post_id  パターン投稿ID。
	 * @param string $back_url 失敗時の戻り先URL。
	 */
	public static function stream_single( $post_id, $back_url ) {
		$post = get_post( $post_id );

		if ( ! $post || 'wp_block' !== $post->post_type ) {
			PAO_Admin_Page::add_flash_notice( 'error', __( '対象のパターンが見つかりません。', 'pattern-add-output' ) );
			wp_safe_redirect( add_query_arg( 'pao_notice', 'flash', $back_url ) );
			exit;
		}

		$settings  = PAO_Export_Settings::get_for_post( $post );
		$generated = PAO_Exporter::generate_file_content( $post, $settings );

		if ( is_wp_error( $generated ) ) {
			PAO_Admin_Page::add_flash_notice( 'error', $generated->get_error_message() );
			wp_safe_redirect( add_query_arg( 'pao_notice', 'flash', $back_url ) );
			exit;
		}

		update_post_meta(
			$post_id,
			PAO_Export_Settings::META_LAST_EXPORT,
			array(
				'time'   => time(),
				'path'   => '',
				'theme'  => PAO_Settings::target_theme_slug(),
				'method' => 'download',
			)
		);

		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $settings['filename'] . '.php"' );
		header( 'Content-Length: ' . strlen( $generated ) );

		echo $generated; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ファイルダウンロードの生データ。
		exit;
	}

	/**
	 * 複数パターンをZIPでダウンロードさせる(一括操作用)。
	 *
	 * @param int[]  $post_ids パターン投稿IDの配列。
	 * @param string $back_url 失敗時の戻り先URL。
	 */
	public static function stream_zip( array $post_ids, $back_url ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			PAO_Admin_Page::add_flash_notice( 'error', __( 'この環境では ZIP を作成できません(ZipArchive 拡張がありません)。1件ずつダウンロードしてください。', 'pattern-add-output' ) );
			wp_safe_redirect( add_query_arg( 'pao_notice', 'flash', $back_url ) );
			exit;
		}

		$tmp = wp_tempnam( 'pao-patterns.zip' );
		$zip = new ZipArchive();

		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			PAO_Admin_Page::add_flash_notice( 'error', __( 'ZIP ファイルの作成に失敗しました。', 'pattern-add-output' ) );
			wp_safe_redirect( add_query_arg( 'pao_notice', 'flash', $back_url ) );
			exit;
		}

		$count   = 0;
		$used    = array();
		$skipped = array();

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post || 'wp_block' !== $post->post_type ) {
				continue;
			}

			$settings  = PAO_Export_Settings::get_for_post( $post );
			$generated = PAO_Exporter::generate_file_content( $post, $settings );

			if ( is_wp_error( $generated ) ) {
				$skipped[] = $post->post_title . ': ' . $generated->get_error_message();
				continue;
			}

			$name = $settings['filename'];

			if ( isset( $used[ $name ] ) ) {
				$name .= '-' . $post_id; // ZIP 内のファイル名衝突を回避。
			}

			$used[ $name ] = true;
			$zip->addFromString( $name . '.php', $generated );
			$count++;
		}

		if ( $skipped ) {
			$zip->addFromString( 'SKIPPED.txt', implode( "\n", $skipped ) . "\n" );
		}

		$zip->close();

		if ( 0 === $count ) {
			unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- 一時ファイルの削除。
			PAO_Admin_Page::add_flash_notice( 'error', __( '出力できるパターンがありませんでした。', 'pattern-add-output' ) . ( $skipped ? ' ' . implode( ' / ', $skipped ) : '' ) );
			wp_safe_redirect( add_query_arg( 'pao_notice', 'flash', $back_url ) );
			exit;
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="patterns-' . gmdate( 'Ymd-His' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );

		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- ファイルダウンロード。
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- 一時ファイルの削除。
		exit;
	}
}
