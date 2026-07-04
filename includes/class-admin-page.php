<?php
/**
 * 管理画面(メニュー・一覧・出力設定フォーム・通知)。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PAO_Admin_Page {

	const PAGE_SLUG = 'pattern-add-output';

	/**
	 * add_submenu_page() の戻り値(スクリーンID)。
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * メニュー登録。
	 */
	public static function register_menu() {
		self::$hook = add_submenu_page(
			'themes.php',
			__( 'パターン出力', 'pattern-add-output' ),
			__( 'パターン出力', 'pattern-add-output' ),
			'edit_theme_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);

		if ( self::$hook ) {
			add_action( 'load-' . self::$hook, array( __CLASS__, 'handle_load' ) );
		}
	}

	/**
	 * 一覧画面のURL。
	 *
	 * @return string
	 */
	public static function list_url() {
		return add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'themes.php' ) );
	}

	/**
	 * 出力設定フォームのURL。
	 *
	 * @param int $post_id パターン投稿ID。
	 * @return string
	 */
	public static function settings_url( $post_id ) {
		return add_query_arg(
			array(
				'page'   => self::PAGE_SLUG,
				'action' => 'settings',
				'post'   => absint( $post_id ),
			),
			admin_url( 'themes.php' )
		);
	}

	/**
	 * CSSの読み込み(このページのみ)。
	 *
	 * @param string $hook_suffix 現在のページのフックサフィックス。
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( $hook_suffix === self::$hook ) {
			wp_enqueue_style( 'pao-admin', PAO_PLUGIN_URL . 'assets/admin.css', array(), PAO_VERSION );
		}
	}

	/**
	 * ページ表示前の処理(一括操作のハンドリング)。
	 */
	public static function handle_load() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 直後に check_admin_referer で検証。

		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( ! in_array( $action, array( 'export_files', 'download_zip' ), true ) ) {
			return;
		}

		check_admin_referer( 'bulk-patterns' );

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'この操作を行う権限がありません。', 'pattern-add-output' ) );
		}

		$ids = isset( $_REQUEST['post_ids'] ) ? array_map( 'absint', (array) $_REQUEST['post_ids'] ) : array();
		$ids = array_filter( $ids );

		if ( ! $ids ) {
			self::add_flash_notice( 'error', __( 'パターンが選択されていません。', 'pattern-add-output' ) );
			wp_safe_redirect( add_query_arg( 'pao_notice', 'flash', self::list_url() ) );
			exit;
		}

		if ( 'download_zip' === $action ) {
			PAO_Downloader::stream_zip( $ids, self::list_url() ); // ここで exit する。
		}

		self::bulk_export_files( $ids );
	}

	/**
	 * 一括「ファイルに出力」の実行。
	 *
	 * @param int[] $ids パターン投稿IDの配列。
	 */
	private static function bulk_export_files( array $ids ) {
		$ok   = 0;
		$skip = 0;
		$fail = 0;

		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post || 'wp_block' !== $post->post_type ) {
				continue;
			}

			$title    = $post->post_title ? $post->post_title : '#' . $post_id;
			$settings = PAO_Export_Settings::get_for_post( $post );

			if ( ! $settings['has_saved'] ) {
				$skip++;
				/* translators: %s: pattern title */
				self::add_flash_notice( 'warning', sprintf( __( '「%s」: 出力設定が未保存のためスキップしました。', 'pattern-add-output' ), $title ) );
				continue;
			}

			$result = PAO_Exporter::export( $post_id );

			if ( is_wp_error( $result ) ) {
				if ( 'exists' === $result->get_error_code() ) {
					$skip++;
					/* translators: 1: pattern title, 2: error message */
					self::add_flash_notice( 'warning', sprintf( __( '「%1$s」: %2$s(一括操作では上書きしません。個別に出力してください)', 'pattern-add-output' ), $title, $result->get_error_message() ) );
				} else {
					$fail++;
					self::add_flash_notice( 'error', sprintf( '「%s」: %s', $title, $result->get_error_message() ) );
				}
				continue;
			}

			$ok++;

			foreach ( $result['warnings'] as $warning ) {
				self::add_flash_notice( 'warning', sprintf( '「%s」: %s', $title, $warning ) );
			}
		}

		$url = add_query_arg(
			array(
				'pao_notice' => 'bulk',
				'pao_ok'     => $ok,
				'pao_skip'   => $skip,
				'pao_fail'   => $fail,
			),
			self::list_url()
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * 出力結果からリダイレクト先URLを組み立てる(単体出力用)。
	 *
	 * @param array|WP_Error $result  PAO_Exporter::export() の結果。
	 * @param string         $back    戻り先URL。
	 * @param int            $post_id パターン投稿ID。
	 * @return string
	 */
	public static function result_redirect_url( $result, $back, $post_id ) {
		if ( is_wp_error( $result ) ) {
			if ( 'exists' === $result->get_error_code() ) {
				return add_query_arg(
					array(
						'pao_notice' => 'exists',
						'pao_post'   => absint( $post_id ),
					),
					$back
				);
			}

			self::add_flash_notice( 'error', $result->get_error_message() );

			return add_query_arg( 'pao_notice', 'flash', $back );
		}

		foreach ( $result['warnings'] as $warning ) {
			self::add_flash_notice( 'warning', $warning );
		}

		return add_query_arg(
			array(
				'pao_notice' => 'exported',
				'pao_file'   => rawurlencode( $result['file'] ),
			),
			$back
		);
	}

	/**
	 * リダイレクトをまたいで表示する通知を積む。
	 *
	 * @param string $type success | warning | error | info。
	 * @param string $text 通知本文。
	 */
	public static function add_flash_notice( $type, $text ) {
		$key     = 'pao_flash_' . get_current_user_id();
		$notices = get_transient( $key );
		$notices = is_array( $notices ) ? $notices : array();

		$notices[] = array(
			'type' => $type,
			'text' => $text,
		);

		set_transient( $key, $notices, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * admin notice の表示。
	 */
	public static function render_notices() {
		$screen = get_current_screen();

		if ( ! $screen || $screen->id !== self::$hook ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- 通知の表示のみ(状態変更なし)。
		if ( isset( $_GET['settings-updated'] ) ) {
			self::print_notice( 'success', __( '設定を保存しました。', 'pattern-add-output' ) );
		}

		$notice = isset( $_GET['pao_notice'] ) ? sanitize_key( wp_unslash( $_GET['pao_notice'] ) ) : '';

		if ( 'saved' === $notice ) {
			self::print_notice( 'success', __( '出力設定を保存しました。', 'pattern-add-output' ) );
		}

		if ( 'exported' === $notice ) {
			$file = isset( $_GET['pao_file'] ) ? sanitize_file_name( wp_unslash( $_GET['pao_file'] ) ) : '';
			self::print_notice(
				'success',
				sprintf(
					/* translators: 1: file path, 2: theme slug */
					__( 'パターンファイル「%1$s」をテーマ「%2$s」の /patterns に出力しました。', 'pattern-add-output' ),
					$file,
					PAO_Settings::target_theme_slug()
				)
			);
		}

		if ( 'exists' === $notice ) {
			self::print_overwrite_confirm();
		}

		if ( 'bulk' === $notice ) {
			$ok   = isset( $_GET['pao_ok'] ) ? absint( $_GET['pao_ok'] ) : 0;
			$skip = isset( $_GET['pao_skip'] ) ? absint( $_GET['pao_skip'] ) : 0;
			$fail = isset( $_GET['pao_fail'] ) ? absint( $_GET['pao_fail'] ) : 0;
			$type = $fail > 0 ? 'error' : ( $skip > 0 ? 'warning' : 'success' );

			self::print_notice(
				$type,
				sprintf(
					/* translators: 1: success count, 2: skipped count, 3: failed count */
					__( '一括出力: 成功 %1$d 件 / スキップ %2$d 件 / 失敗 %3$d 件', 'pattern-add-output' ),
					$ok,
					$skip,
					$fail
				)
			);
		}
		// phpcs:enable

		// フラッシュ通知(詳細メッセージ)を出力して破棄する。
		$key     = 'pao_flash_' . get_current_user_id();
		$notices = get_transient( $key );

		if ( is_array( $notices ) ) {
			delete_transient( $key );

			foreach ( $notices as $item ) {
				if ( isset( $item['type'], $item['text'] ) ) {
					self::print_notice( $item['type'], $item['text'] );
				}
			}
		}
	}

	/**
	 * 上書き確認の通知(確認ボタン付き)。
	 */
	private static function print_overwrite_confirm() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- 表示のみ。実行リンク側に nonce を付与する。
		$post_id = isset( $_GET['pao_post'] ) ? absint( $_GET['pao_post'] ) : 0;
		$context = isset( $_GET['action'] ) && 'settings' === $_GET['action'] ? 'settings' : 'list';
		// phpcs:enable

		$post = get_post( $post_id );

		if ( ! $post || 'wp_block' !== $post->post_type ) {
			return;
		}

		$settings = PAO_Export_Settings::get_for_post( $post );

		$confirm_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'    => 'pao_export',
					'post'      => $post_id,
					'overwrite' => 1,
					'back'      => $context,
				),
				admin_url( 'admin-post.php' )
			),
			'pao_export_' . $post_id
		);
		?>
		<div class="notice notice-warning">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: file name, 2: pattern title */
						__( '同名のファイル「%1$s」が既に存在するため、「%2$s」の出力を中断しました。上書きしてよい場合のみ実行してください。', 'pattern-add-output' ),
						$settings['filename'] . '.php',
						$post->post_title
					)
				);
				?>
			</p>
			<p>
				<a href="<?php echo esc_url( $confirm_url ); ?>" class="button button-primary"><?php esc_html_e( '上書きして出力する', 'pattern-add-output' ); ?></a>
				<a href="<?php echo esc_url( self::settings_url( $post_id ) ); ?>" class="button"><?php esc_html_e( 'ファイル名を変更する', 'pattern-add-output' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * 通知1件の出力。
	 *
	 * @param string $type success | warning | error | info。
	 * @param string $text 通知本文。
	 */
	private static function print_notice( $type, $text ) {
		$classes = array(
			'success' => 'notice notice-success is-dismissible',
			'warning' => 'notice notice-warning',
			'error'   => 'notice notice-error',
			'info'    => 'notice notice-info',
		);
		$class   = isset( $classes[ $type ] ) ? $classes[ $type ] : $classes['info'];

		printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $text ) );
	}

	/**
	 * ページ本体の表示。
	 */
	public static function render_page() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'このページを表示する権限がありません。', 'pattern-add-output' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- 表示の分岐のみ。
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'list';
		$action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		// phpcs:enable
		?>
		<div class="wrap pao-wrap">
			<h1><?php esc_html_e( 'パターン出力', 'pattern-add-output' ); ?></h1>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: theme slug */
						__( 'エディターで作成したパターンを、テーマ「%s」の /patterns フォルダ用PHPファイルとして出力します。', 'pattern-add-output' ),
						PAO_Settings::target_theme_slug()
					)
				);
				?>
			</p>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( self::list_url() ); ?>" class="nav-tab <?php echo 'settings' === $tab ? '' : 'nav-tab-active'; ?>"><?php esc_html_e( 'パターン一覧', 'pattern-add-output' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', self::list_url() ) ); ?>" class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( '設定', 'pattern-add-output' ); ?></a>
			</nav>

			<?php
			if ( 'settings' === $tab ) {
				self::render_settings_tab();
			} elseif ( 'settings' === $action && $post_id ) {
				self::render_export_form( $post_id );
			} else {
				self::render_list();
			}
			?>
		</div>
		<?php
	}

	/**
	 * パターン一覧の表示。
	 */
	private static function render_list() {
		require_once PAO_PLUGIN_DIR . 'includes/class-list-table.php';

		$table = new PAO_List_Table();
		$table->prepare_items();
		?>
		<form method="post">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
			<?php
			$table->search_box( __( 'パターンを検索', 'pattern-add-output' ), 'pao-search' );
			$table->display();
			?>
		</form>
		<?php
	}

	/**
	 * プラグイン設定タブの表示。
	 */
	private static function render_settings_tab() {
		?>
		<form method="post" action="options.php">
			<?php
			settings_fields( PAO_Settings::GROUP );
			do_settings_sections( PAO_Settings::PAGE );
			submit_button( __( '設定を保存', 'pattern-add-output' ) );
			?>
		</form>
		<?php
	}

	/**
	 * 出力設定フォーム(F-2)の表示。
	 *
	 * @param int $post_id パターン投稿ID。
	 */
	private static function render_export_form( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'wp_block' !== $post->post_type ) {
			self::print_notice( 'error', __( '対象のパターンが見つかりません。', 'pattern-add-output' ) );

			return;
		}

		$s              = PAO_Export_Settings::get_for_post( $post );
		$preview        = PAO_Exporter::generate_file_content( $post, $s );
		$default_method = PAO_Settings::get( 'method' );
		?>
		<h2>
			<?php
			/* translators: %s: pattern title */
			echo esc_html( sprintf( __( '「%s」の出力設定', 'pattern-add-output' ), $post->post_title ) );
			?>
		</h2>
		<p><a href="<?php echo esc_url( self::list_url() ); ?>">&larr; <?php esc_html_e( 'パターン一覧に戻る', 'pattern-add-output' ); ?></a></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pao_save_settings" />
			<input type="hidden" name="post_id" value="<?php echo esc_attr( $post->ID ); ?>" />
			<?php wp_nonce_field( 'pao_save_settings_' . $post->ID ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pao_title"><?php esc_html_e( 'タイトル', 'pattern-add-output' ); ?> <span class="pao-required">*</span></label></th>
					<td>
						<input type="text" id="pao_title" name="pao_title" class="regular-text" value="<?php echo esc_attr( $s['title'] ); ?>" required />
						<p class="description"><?php esc_html_e( 'パターンヘッダーの Title。インサーターに表示される名前です。', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_slug"><?php esc_html_e( 'スラッグ', 'pattern-add-output' ); ?> <span class="pao-required">*</span></label></th>
					<td>
						<input type="text" id="pao_slug" name="pao_slug" class="regular-text code" value="<?php echo esc_attr( $s['slug'] ); ?>" pattern="[a-z0-9\-]+/[a-z0-9\-]+" required />
						<p class="description"><?php esc_html_e( '「名前空間/スラッグ」形式(半角小文字・数字・ハイフン)。例: mytheme/hero-section', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_filename"><?php esc_html_e( 'ファイル名', 'pattern-add-output' ); ?> <span class="pao-required">*</span></label></th>
					<td>
						<input type="text" id="pao_filename" name="pao_filename" class="regular-text code" value="<?php echo esc_attr( $s['filename'] ); ?>" pattern="[a-z0-9\-]+" required />
						<code>.php</code>
						<p class="description"><?php esc_html_e( '/patterns フォルダに置くファイル名(拡張子は自動で付与されます)。', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_description"><?php esc_html_e( '説明', 'pattern-add-output' ); ?></label></th>
					<td><input type="text" id="pao_description" name="pao_description" class="large-text" value="<?php echo esc_attr( $s['description'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_categories"><?php esc_html_e( 'カテゴリー', 'pattern-add-output' ); ?></label></th>
					<td>
						<input type="text" id="pao_categories" name="pao_categories" class="regular-text code" value="<?php echo esc_attr( $s['categories'] ); ?>" />
						<p class="description"><?php esc_html_e( 'カンマ区切りのカテゴリースラッグ。例: featured, banner', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_keywords"><?php esc_html_e( 'キーワード', 'pattern-add-output' ); ?></label></th>
					<td>
						<input type="text" id="pao_keywords" name="pao_keywords" class="regular-text" value="<?php echo esc_attr( $s['keywords'] ); ?>" />
						<p class="description"><?php esc_html_e( 'インサーター検索用のカンマ区切りキーワード。', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_viewport_width"><?php esc_html_e( 'ビューポート幅', 'pattern-add-output' ); ?></label></th>
					<td>
						<input type="number" id="pao_viewport_width" name="pao_viewport_width" class="small-text" min="0" step="1" value="<?php echo esc_attr( $s['viewport_width'] > 0 ? $s['viewport_width'] : '' ); ?>" /> px
						<p class="description"><?php esc_html_e( 'インサーターのプレビュー幅。空の場合は出力しません。', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_block_types"><?php esc_html_e( 'ブロックタイプ', 'pattern-add-output' ); ?></label></th>
					<td>
						<input type="text" id="pao_block_types" name="pao_block_types" class="regular-text code" value="<?php echo esc_attr( $s['block_types'] ); ?>" />
						<p class="description"><?php esc_html_e( 'カンマ区切り。例: core/post-content', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_post_types"><?php esc_html_e( '投稿タイプ', 'pattern-add-output' ); ?></label></th>
					<td>
						<input type="text" id="pao_post_types" name="pao_post_types" class="regular-text code" value="<?php echo esc_attr( $s['post_types'] ); ?>" />
						<p class="description"><?php esc_html_e( 'カンマ区切り。例: page, post', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pao_template_types"><?php esc_html_e( 'テンプレートタイプ', 'pattern-add-output' ); ?></label></th>
					<td>
						<input type="text" id="pao_template_types" name="pao_template_types" class="regular-text code" value="<?php echo esc_attr( $s['template_types'] ); ?>" />
						<p class="description"><?php esc_html_e( 'カンマ区切り。例: 404, home', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'インサーター', 'pattern-add-output' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="pao_inserter" value="1" <?php checked( 'yes', $s['inserter'] ); ?> />
							<?php esc_html_e( 'インサーターに表示する', 'pattern-add-output' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'オフにすると「Inserter: no」が出力され、テンプレートからの参照専用になります。', 'pattern-add-output' ); ?></p>
					</td>
				</tr>
			</table>

			<h3><?php esc_html_e( '出力プレビュー', 'pattern-add-output' ); ?></h3>
			<?php if ( is_wp_error( $preview ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $preview->get_error_message() ); ?></p></div>
			<?php else : ?>
				<p class="description"><?php esc_html_e( '現在保存されている設定で生成されるファイルの内容です(フォームの変更は保存後に反映されます)。', 'pattern-add-output' ); ?></p>
				<textarea class="large-text code pao-preview" rows="14" readonly><?php echo esc_textarea( $preview ); ?></textarea>
			<?php endif; ?>

			<p class="submit">
				<button type="submit" name="pao_do" value="save" class="button"><?php esc_html_e( '保存', 'pattern-add-output' ); ?></button>
				<button type="submit" name="pao_do" value="export" class="button <?php echo 'download' === $default_method ? '' : 'button-primary'; ?>"><?php esc_html_e( '保存してファイルに出力', 'pattern-add-output' ); ?></button>
				<button type="submit" name="pao_do" value="download" class="button <?php echo 'download' === $default_method ? 'button-primary' : ''; ?>"><?php esc_html_e( '保存してダウンロード', 'pattern-add-output' ); ?></button>
			</p>
		</form>
		<?php
	}
}
