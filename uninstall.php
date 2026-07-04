<?php
/**
 * アンインストール時のクリーンアップ。
 * 出力済みのパターンファイルはテーマの成果物であるため削除しない。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'pao_settings' );

foreach ( array( '_pao_slug', '_pao_filename', '_pao_header', '_pao_last_export' ) as $meta_key ) {
	delete_post_meta_by_key( $meta_key );
}
