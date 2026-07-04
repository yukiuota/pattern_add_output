<?php
/**
 * パターンごとの出力設定(post meta)の読み書きと保存処理。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PAO_Export_Settings {

	const META_SLUG        = '_pao_slug';
	const META_FILENAME    = '_pao_filename';
	const META_HEADER      = '_pao_header';
	const META_LAST_EXPORT = '_pao_last_export';

	/**
	 * パターン投稿の出力設定を取得する(未保存項目はデフォルト値で補完)。
	 *
	 * @param WP_Post $post パターン投稿。
	 * @return array
	 */
	public static function get_for_post( WP_Post $post ) {
		$header = get_post_meta( $post->ID, self::META_HEADER, true );
		$header = is_array( $header ) ? $header : array();

		$slug      = (string) get_post_meta( $post->ID, self::META_SLUG, true );
		$filename  = (string) get_post_meta( $post->ID, self::META_FILENAME, true );
		$has_saved = ( '' !== $filename && '' !== $slug );

		if ( '' === $slug ) {
			$slug = self::default_slug( $post );
		}

		if ( '' === $filename ) {
			$parts    = explode( '/', $slug );
			$filename = end( $parts );
		}

		if ( isset( $header['categories'] ) ) {
			$categories = (string) $header['categories'];
		} else {
			$terms      = get_the_terms( $post, 'wp_pattern_category' );
			$categories = ( $terms && ! is_wp_error( $terms ) ) ? implode( ', ', wp_list_pluck( $terms, 'slug' ) ) : '';
		}

		return array(
			'title'          => isset( $header['title'] ) && '' !== $header['title'] ? $header['title'] : $post->post_title,
			'slug'           => $slug,
			'filename'       => $filename,
			'description'    => isset( $header['description'] ) ? $header['description'] : '',
			'categories'     => $categories,
			'keywords'       => isset( $header['keywords'] ) ? $header['keywords'] : '',
			'viewport_width' => isset( $header['viewport_width'] ) ? (int) $header['viewport_width'] : 0,
			'block_types'    => isset( $header['block_types'] ) ? $header['block_types'] : '',
			'post_types'     => isset( $header['post_types'] ) ? $header['post_types'] : '',
			'template_types' => isset( $header['template_types'] ) ? $header['template_types'] : '',
			'inserter'       => isset( $header['inserter'] ) && 'no' === $header['inserter'] ? 'no' : 'yes',
			'has_saved'      => $has_saved,
		);
	}

	/**
	 * デフォルトの出力スラッグ({名前空間}/{投稿名})。
	 *
	 * @param WP_Post $post パターン投稿。
	 * @return string
	 */
	public static function default_slug( WP_Post $post ) {
		$name = $post->post_name ? $post->post_name : sanitize_title( $post->post_title );

		// 日本語タイトル由来の post_name はパーセントエンコードされるため使わない。
		if ( '' === $name || preg_match( '/%[0-9a-f]{2}/i', $name ) ) {
			$name = 'pattern-' . $post->ID;
		}

		$name = self::sanitize_slug_part( $name );

		if ( '' === $name ) {
			$name = 'pattern-' . $post->ID;
		}

		return PAO_Settings::namespace_slug() . '/' . $name;
	}

	/**
	 * スラッグ片を [a-z0-9-] へ正規化する。
	 *
	 * @param string $value 入力値。
	 * @return string
	 */
	public static function sanitize_slug_part( $value ) {
		$value = preg_replace( '/[^a-z0-9-]+/', '-', strtolower( remove_accents( (string) $value ) ) );

		return trim( preg_replace( '/-+/', '-', $value ), '-' );
	}

	/**
	 * 出力スラッグを「名前空間/スラッグ」形式へ正規化する。不正な場合はデフォルトへ。
	 *
	 * @param string  $value 入力値。
	 * @param WP_Post $post  パターン投稿。
	 * @return string
	 */
	public static function sanitize_slug( $value, WP_Post $post ) {
		$parts = explode( '/', (string) $value, 2 );
		$ns    = self::sanitize_slug_part( isset( $parts[0] ) ? $parts[0] : '' );
		$name  = self::sanitize_slug_part( isset( $parts[1] ) ? $parts[1] : '' );

		if ( '' === $ns || '' === $name ) {
			return self::default_slug( $post );
		}

		return $ns . '/' . $name;
	}

	/**
	 * ファイル名(拡張子なし)を正規化する。空になった場合はスラッグ後半へフォールバック。
	 *
	 * @param string $value 入力値。
	 * @param string $slug  出力スラッグ。
	 * @return string
	 */
	public static function sanitize_filename( $value, $slug ) {
		$value = sanitize_file_name( (string) $value );
		$value = preg_replace( '/\.php$/i', '', $value );
		$value = self::sanitize_slug_part( $value );

		if ( '' === $value ) {
			$parts = explode( '/', $slug );
			$value = end( $parts );
		}

		return $value;
	}

	/**
	 * カンマ区切りリストを正規化する。
	 *
	 * @param string $value   入力値。
	 * @param string $pattern トークン1つに許可する文字クラス(preg 用)。
	 * @return string
	 */
	public static function sanitize_token_list( $value, $pattern = '/[^a-z0-9-]+/' ) {
		$tokens = array();

		foreach ( explode( ',', (string) $value ) as $token ) {
			$token = preg_replace( $pattern, '', strtolower( trim( $token ) ) );

			if ( '' !== $token ) {
				$tokens[] = $token;
			}
		}

		return implode( ', ', array_unique( $tokens ) );
	}

	/**
	 * 出力設定フォームの保存(admin-post.php: pao_save_settings)。
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'この操作を行う権限がありません。', 'pattern-add-output' ) );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		check_admin_referer( 'pao_save_settings_' . $post_id );

		$post = get_post( $post_id );

		if ( ! $post || 'wp_block' !== $post->post_type ) {
			wp_die( esc_html__( '対象のパターンが見つかりません。', 'pattern-add-output' ) );
		}

		$in = wp_unslash( $_POST );

		$title = sanitize_text_field( isset( $in['pao_title'] ) ? $in['pao_title'] : '' );

		if ( '' === $title ) {
			$title = $post->post_title;
		}

		$slug     = self::sanitize_slug( isset( $in['pao_slug'] ) ? $in['pao_slug'] : '', $post );
		$filename = self::sanitize_filename( isset( $in['pao_filename'] ) ? $in['pao_filename'] : '', $slug );

		$header = array(
			'title'          => $title,
			'description'    => sanitize_text_field( isset( $in['pao_description'] ) ? $in['pao_description'] : '' ),
			'categories'     => self::sanitize_token_list( isset( $in['pao_categories'] ) ? $in['pao_categories'] : '' ),
			'keywords'       => self::sanitize_keywords( isset( $in['pao_keywords'] ) ? $in['pao_keywords'] : '' ),
			'viewport_width' => absint( isset( $in['pao_viewport_width'] ) ? $in['pao_viewport_width'] : 0 ),
			'block_types'    => self::sanitize_token_list( isset( $in['pao_block_types'] ) ? $in['pao_block_types'] : '', '/[^a-z0-9\/_-]+/' ),
			'post_types'     => self::sanitize_token_list( isset( $in['pao_post_types'] ) ? $in['pao_post_types'] : '', '/[^a-z0-9_-]+/' ),
			'template_types' => self::sanitize_token_list( isset( $in['pao_template_types'] ) ? $in['pao_template_types'] : '' ),
			'inserter'       => empty( $in['pao_inserter'] ) ? 'no' : 'yes',
		);

		update_post_meta( $post_id, self::META_SLUG, $slug );
		update_post_meta( $post_id, self::META_FILENAME, $filename );
		update_post_meta( $post_id, self::META_HEADER, $header );

		$do   = isset( $in['pao_do'] ) ? $in['pao_do'] : 'save';
		$back = PAO_Admin_Page::settings_url( $post_id );

		if ( 'export' === $do ) {
			$result = PAO_Exporter::export( $post_id );
			wp_safe_redirect( PAO_Admin_Page::result_redirect_url( $result, $back, $post_id ) );
			exit;
		}

		if ( 'download' === $do ) {
			PAO_Downloader::stream_single( $post_id, $back ); // 成功時はここで exit する。
		}

		wp_safe_redirect( add_query_arg( 'pao_notice', 'saved', $back ) );
		exit;
	}

	/**
	 * キーワード(日本語可)の正規化。カンマ区切りを整形する。
	 *
	 * @param string $value 入力値。
	 * @return string
	 */
	public static function sanitize_keywords( $value ) {
		$tokens = array();

		foreach ( explode( ',', (string) $value ) as $token ) {
			$token = sanitize_text_field( trim( $token ) );

			if ( '' !== $token ) {
				$tokens[] = $token;
			}
		}

		return implode( ', ', array_unique( $tokens ) );
	}
}
