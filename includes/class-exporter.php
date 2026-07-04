<?php
/**
 * パターンファイルの生成とテーマ /patterns への書き込み。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PAO_Exporter {

	/**
	 * 単体出力(admin-post.php: pao_export)。一覧の行アクションおよび上書き確認から呼ばれる。
	 */
	public static function handle_single_export() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'この操作を行う権限がありません。', 'pattern-add-output' ) );
		}

		$post_id = isset( $_REQUEST['post'] ) ? absint( $_REQUEST['post'] ) : 0;

		check_admin_referer( 'pao_export_' . $post_id );

		$overwrite = ! empty( $_REQUEST['overwrite'] );
		$back      = isset( $_REQUEST['back'] ) && 'settings' === $_REQUEST['back']
			? PAO_Admin_Page::settings_url( $post_id )
			: PAO_Admin_Page::list_url();

		$result = self::export( $post_id, $overwrite );

		wp_safe_redirect( PAO_Admin_Page::result_redirect_url( $result, $back, $post_id ) );
		exit;
	}

	/**
	 * パターン投稿1件をテーマの /patterns へ書き出す。
	 *
	 * @param int  $post_id         パターン投稿ID。
	 * @param bool $force_overwrite 同名ファイルの上書きを許可するか。
	 * @return array|WP_Error 成功時: { path, file, warnings }。
	 */
	public static function export( $post_id, $force_overwrite = false ) {
		$post = get_post( $post_id );

		if ( ! $post || 'wp_block' !== $post->post_type ) {
			return new WP_Error( 'invalid_post', __( '対象のパターンが見つかりません。', 'pattern-add-output' ) );
		}

		$settings  = PAO_Export_Settings::get_for_post( $post );
		$generated = self::generate_file_content( $post, $settings );

		if ( is_wp_error( $generated ) ) {
			return $generated;
		}

		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return new WP_Error( 'file_mods_disabled', __( 'この環境ではファイルの変更が無効化されています(DISALLOW_FILE_MODS)。「ダウンロード」で出力してください。', 'pattern-add-output' ) );
		}

		$filename = $settings['filename'];

		if ( ! preg_match( '/^[a-z0-9-]+$/', $filename ) ) {
			return new WP_Error( 'invalid_filename', __( 'ファイル名が不正です。半角小文字・数字・ハイフンのみ使用できます。', 'pattern-add-output' ) );
		}

		$theme_dir  = PAO_Settings::target_theme_dir();
		$real_theme = realpath( $theme_dir );

		if ( ! $real_theme ) {
			return new WP_Error( 'theme_missing', __( '出力先テーマのディレクトリが見つかりません。', 'pattern-add-output' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( 'direct' !== get_filesystem_method( array(), $theme_dir ) ) {
			return new WP_Error( 'fs_credentials', __( 'この環境ではファイルシステムへ直接書き込みできません(FTP等の資格情報が必要です)。「ダウンロード」で出力してください。', 'pattern-add-output' ) );
		}

		if ( ! WP_Filesystem() ) {
			return new WP_Error( 'fs_init', __( 'ファイルシステムの初期化に失敗しました。', 'pattern-add-output' ) );
		}

		global $wp_filesystem;

		$patterns_dir = $real_theme . '/patterns';

		if ( ! $wp_filesystem->is_dir( $patterns_dir ) && ! $wp_filesystem->mkdir( $patterns_dir, FS_CHMOD_DIR ) ) {
			return new WP_Error( 'mkdir_failed', __( 'テーマ内に /patterns フォルダを作成できませんでした。書き込み権限を確認するか、「ダウンロード」で出力してください。', 'pattern-add-output' ) );
		}

		// パストラバーサル防止: /patterns がテーマ配下に解決されることを確認する。
		$real_patterns = realpath( $patterns_dir );

		if ( ! $real_patterns || 0 !== strpos( $real_patterns, $real_theme . DIRECTORY_SEPARATOR ) ) {
			return new WP_Error( 'invalid_path', __( '出力先パスの検証に失敗しました。', 'pattern-add-output' ) );
		}

		$path = $real_patterns . '/' . $filename . '.php';

		if ( $wp_filesystem->exists( $path ) && ! $force_overwrite && ! self::owns_file( $post_id, $path ) ) {
			return new WP_Error(
				'exists',
				/* translators: %s: file name */
				sprintf( __( '同名のファイル「%s」が既に存在します。上書きする場合は確認のうえ再実行してください。', 'pattern-add-output' ), $filename . '.php' ),
				array(
					'post_id' => $post_id,
					'file'    => $filename . '.php',
				)
			);
		}

		if ( ! $wp_filesystem->put_contents( $path, $generated, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'write_failed', __( 'ファイルの書き込みに失敗しました。書き込み権限を確認するか、「ダウンロード」で出力してください。', 'pattern-add-output' ) );
		}

		update_post_meta(
			$post_id,
			PAO_Export_Settings::META_LAST_EXPORT,
			array(
				'time'   => time(),
				'path'   => $path,
				'theme'  => PAO_Settings::target_theme_slug(),
				'method' => 'filesystem',
			)
		);

		$warnings = self::collect_warnings( $post, $settings, $post_id );

		if ( PAO_Settings::get( 'trash_after_export' ) ) {
			wp_trash_post( $post_id );
			$warnings[] = __( '設定に従い、元のパターン投稿をゴミ箱へ移動しました。', 'pattern-add-output' );
		}

		return array(
			'path'     => $path,
			'file'     => $filename . '.php',
			'warnings' => $warnings,
		);
	}

	/**
	 * パターンファイルの内容を生成する。
	 *
	 * @param WP_Post $post     パターン投稿。
	 * @param array   $settings PAO_Export_Settings::get_for_post() の結果。
	 * @return string|WP_Error
	 */
	public static function generate_file_content( WP_Post $post, array $settings ) {
		$content = $post->post_content;

		if ( '' === trim( $content ) ) {
			return new WP_Error( 'empty_content', __( 'パターンの内容が空のため出力できません。', 'pattern-add-output' ) );
		}

		// 出力ファイルはPHPとして実行されるため、PHP開始タグを含む内容は拒否する。
		if ( false !== strpos( $content, '<?' ) ) {
			return new WP_Error( 'php_tag', __( 'パターンの内容に PHP 開始タグ(<?)が含まれているため出力できません。', 'pattern-add-output' ) );
		}

		if ( ! preg_match( '/^[a-z0-9-]+\/[a-z0-9-]+$/', $settings['slug'] ) ) {
			return new WP_Error( 'invalid_slug', __( 'スラッグが不正です。「名前空間/スラッグ」形式(半角小文字・数字・ハイフン)で指定してください。', 'pattern-add-output' ) );
		}

		$fields = array(
			'Title'          => $settings['title'],
			'Slug'           => $settings['slug'],
			'Description'    => $settings['description'],
			'Categories'     => $settings['categories'],
			'Keywords'       => $settings['keywords'],
			'Viewport Width' => $settings['viewport_width'] > 0 ? (string) $settings['viewport_width'] : '',
			'Block Types'    => $settings['block_types'],
			'Post Types'     => $settings['post_types'],
			'Template Types' => $settings['template_types'],
		);

		$header = "<?php\n/**\n";

		foreach ( $fields as $key => $value ) {
			$value = self::sanitize_header_value( $value );

			if ( '' !== $value ) {
				$header .= ' * ' . $key . ': ' . $value . "\n";
			}
		}

		if ( 'no' === $settings['inserter'] ) {
			$header .= " * Inserter: no\n";
		}

		$header .= " */\n?>\n";

		// 改行コードを LF に統一し、末尾は改行1つに正規化する。
		$content = str_replace( array( "\r\n", "\r" ), "\n", $content );

		return $header . rtrim( $content, "\n" ) . "\n";
	}

	/**
	 * ヘッダー値のサニタイズ(コメント破壊・複数行化の防止)。
	 *
	 * @param string $value ヘッダー値。
	 * @return string
	 */
	private static function sanitize_header_value( $value ) {
		$value = str_replace( '*/', '', (string) $value );
		$value = preg_replace( '/[\r\n\t]+/', ' ', $value );

		return trim( $value );
	}

	/**
	 * 既存ファイルが「このパターン投稿から出力されたもの」かどうか。
	 * 前回の出力先と一致する場合は確認なしで上書き(再出力)を許可する。
	 *
	 * @param int    $post_id パターン投稿ID。
	 * @param string $path    出力先パス。
	 * @return bool
	 */
	public static function owns_file( $post_id, $path ) {
		$last = get_post_meta( $post_id, PAO_Export_Settings::META_LAST_EXPORT, true );

		return is_array( $last ) && isset( $last['path'] ) && $last['path'] === $path;
	}

	/**
	 * 出力時の注意事項を収集する(警告のみで出力は妨げない)。
	 *
	 * @param WP_Post $post     パターン投稿。
	 * @param array   $settings 出力設定。
	 * @param int     $post_id  パターン投稿ID。
	 * @return string[]
	 */
	private static function collect_warnings( WP_Post $post, array $settings, $post_id ) {
		$warnings = array();
		$content  = $post->post_content;

		$registry = WP_Block_Patterns_Registry::get_instance();

		if ( $registry->is_registered( $settings['slug'] ) ) {
			$last = get_post_meta( $post_id, PAO_Export_Settings::META_LAST_EXPORT, true );

			// 初回出力なのに登録済み = 他のテーマ/プラグインとスラッグが衝突している可能性。
			if ( ! is_array( $last ) || empty( $last['path'] ) ) {
				/* translators: %s: pattern slug */
				$warnings[] = sprintf( __( 'スラッグ「%s」は既に他のパターンとして登録されています。意図しない上書き登録にならないか確認してください。', 'pattern-add-output' ), $settings['slug'] );
			}
		}

		if ( false !== strpos( $content, '/wp-content/uploads/' ) ) {
			$warnings[] = __( 'パターン内にメディアライブラリ(uploads)のURLが含まれています。テーマ配布時はリンク切れになるため、必要に応じて画像をテーマ内に移して書き換えてください。', 'pattern-add-output' );
		}

		$home    = untrailingslashit( home_url() );
		$uploads = wp_get_upload_dir();
		// uploads の URL は上の警告で拾うため、サイトURLの判定からは除外する。
		$without_uploads = ! empty( $uploads['baseurl'] ) ? str_replace( $uploads['baseurl'], '', $content ) : $content;

		if ( '' !== $home && false !== strpos( $without_uploads, $home ) ) {
			$warnings[] = __( 'パターン内にこのサイトのURLが含まれています。別環境で使う場合はリンク先を確認してください。', 'pattern-add-output' );
		}

		return $warnings;
	}
}
