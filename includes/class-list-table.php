<?php
/**
 * パターン一覧テーブル。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class PAO_List_Table extends WP_List_Table {

	const PER_PAGE = 20;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'pattern',
				'plural'   => 'patterns',
				'ajax'     => false,
			)
		);
	}

	/**
	 * カラム定義。
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'          => '<input type="checkbox" />',
			'title'       => __( 'タイトル', 'pattern-add-output' ),
			'sync'        => __( '同期', 'pattern-add-output' ),
			'categories'  => __( 'カテゴリー', 'pattern-add-output' ),
			'slug'        => __( '出力スラッグ', 'pattern-add-output' ),
			'last_export' => __( '最終出力', 'pattern-add-output' ),
		);
	}

	/**
	 * 一括操作。
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'export_files' => __( 'ファイルに出力', 'pattern-add-output' ),
			'download_zip' => __( 'ZIPでダウンロード', 'pattern-add-output' ),
		);
	}

	/**
	 * データの取得。
	 */
	public function prepare_items() {
		$paged  = max( 1, $this->get_pagenum() );
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 検索表示のみ。

		$query = new WP_Query(
			array(
				'post_type'      => 'wp_block',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => self::PER_PAGE,
				'paged'          => $paged,
				'orderby'        => 'date',
				'order'          => 'DESC',
				's'              => $search,
			)
		);

		$this->items = $query->posts;

		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => self::PER_PAGE,
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), array() );
	}

	/**
	 * チェックボックス列。
	 *
	 * @param WP_Post $item 行データ。
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="post_ids[]" value="%d" />', $item->ID );
	}

	/**
	 * タイトル列(行アクション付き)。
	 *
	 * @param WP_Post $item 行データ。
	 * @return string
	 */
	public function column_title( $item ) {
		$settings_url = PAO_Admin_Page::settings_url( $item->ID );
		$export_url   = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'pao_export',
					'post'   => $item->ID,
					'back'   => 'list',
				),
				admin_url( 'admin-post.php' )
			),
			'pao_export_' . $item->ID
		);
		$download_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'pao_download',
					'post'   => $item->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'pao_download_' . $item->ID
		);

		$title = $item->post_title ? $item->post_title : __( '(無題)', 'pattern-add-output' );

		$actions = array(
			'settings' => sprintf( '<a href="%s">%s</a>', esc_url( $settings_url ), esc_html__( '出力設定', 'pattern-add-output' ) ),
			'export'   => sprintf( '<a href="%s">%s</a>', esc_url( $export_url ), esc_html__( 'ファイルに出力', 'pattern-add-output' ) ),
			'download' => sprintf( '<a href="%s">%s</a>', esc_url( $download_url ), esc_html__( 'ダウンロード', 'pattern-add-output' ) ),
		);

		$edit_link = get_edit_post_link( $item->ID );

		if ( $edit_link ) {
			$actions['edit'] = sprintf( '<a href="%s">%s</a>', esc_url( $edit_link ), esc_html__( 'エディターで編集', 'pattern-add-output' ) );
		}

		$status = 'draft' === $item->post_status ? ' <span class="pao-status">— ' . esc_html__( '下書き', 'pattern-add-output' ) . '</span>' : '';

		return sprintf(
			'<strong><a href="%s">%s</a></strong>%s %s',
			esc_url( $settings_url ),
			esc_html( $title ),
			$status,
			$this->row_actions( $actions )
		);
	}

	/**
	 * その他の列。
	 *
	 * @param WP_Post $item        行データ。
	 * @param string  $column_name カラム名。
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'sync':
				$status = get_post_meta( $item->ID, 'wp_pattern_sync_status', true );

				return 'unsynced' === $status
					? esc_html__( '非同期', 'pattern-add-output' )
					: esc_html__( '同期', 'pattern-add-output' );

			case 'categories':
				$terms = get_the_terms( $item, 'wp_pattern_category' );

				if ( ! $terms || is_wp_error( $terms ) ) {
					return '—';
				}

				return esc_html( implode( ', ', wp_list_pluck( $terms, 'name' ) ) );

			case 'slug':
				$settings = PAO_Export_Settings::get_for_post( $item );

				if ( ! $settings['has_saved'] ) {
					return '<span class="pao-muted"><code>' . esc_html( $settings['slug'] ) . '</code> ' . esc_html__( '(未設定)', 'pattern-add-output' ) . '</span>';
				}

				return '<code>' . esc_html( $settings['slug'] ) . '</code>';

			case 'last_export':
				$last = get_post_meta( $item->ID, PAO_Export_Settings::META_LAST_EXPORT, true );

				if ( ! is_array( $last ) || empty( $last['time'] ) ) {
					return '—';
				}

				$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );

				if ( 'download' === ( isset( $last['method'] ) ? $last['method'] : '' ) ) {
					/* translators: %s: date */
					return esc_html( sprintf( __( '%s(ダウンロード)', 'pattern-add-output' ), $date ) );
				}

				$file = ! empty( $last['path'] ) ? basename( $last['path'] ) : '';

				return esc_html( $date ) . ( $file ? '<br /><code>' . esc_html( ( isset( $last['theme'] ) ? $last['theme'] : '' ) . '/patterns/' . $file ) . '</code>' : '' );

			default:
				return '';
		}
	}

	/**
	 * データが無いときの表示。
	 */
	public function no_items() {
		esc_html_e( 'パターンがまだありません。エディターでブロックを選択し「パターンを作成」すると、ここに表示されます。', 'pattern-add-output' );
	}
}
