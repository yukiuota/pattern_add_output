<?php
/**
 * プラグイン設定(Settings API)。
 *
 * @package PatternAddOutput
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PAO_Settings {

	const OPTION = 'pao_settings';
	const GROUP  = 'pao_settings_group';
	const PAGE   = 'pao-settings';

	/**
	 * 設定のデフォルト値。
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'destination'        => 'active_theme',
			'method'             => 'filesystem',
			'namespace'          => '',
			'trash_after_export' => 0,
		);
	}

	/**
	 * 設定値を1件取得する。
	 *
	 * @param string $key 設定キー。
	 * @return mixed
	 */
	public static function get( $key ) {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );

		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * スラッグの名前空間(未設定時はテーマスラッグ)。
	 *
	 * @return string
	 */
	public static function namespace_slug() {
		$ns = (string) self::get( 'namespace' );

		if ( '' === $ns ) {
			$ns = get_stylesheet();
		}

		$ns = preg_replace( '/[^a-z0-9-]/', '-', strtolower( $ns ) );
		$ns = trim( preg_replace( '/-+/', '-', $ns ), '-' );

		return '' !== $ns ? $ns : 'theme';
	}

	/**
	 * 出力先テーマのディレクトリ。
	 *
	 * @return string
	 */
	public static function target_theme_dir() {
		if ( 'parent_theme' === self::get( 'destination' ) ) {
			return get_template_directory();
		}

		return get_stylesheet_directory();
	}

	/**
	 * 出力先テーマのスラッグ(表示用)。
	 *
	 * @return string
	 */
	public static function target_theme_slug() {
		return 'parent_theme' === self::get( 'destination' ) ? get_template() : get_stylesheet();
	}

	/**
	 * Settings API への登録。
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section( 'pao_main', __( '出力設定', 'pattern-add-output' ), '__return_false', self::PAGE );

		add_settings_field( 'destination', __( '出力先テーマ', 'pattern-add-output' ), array( __CLASS__, 'field_destination' ), self::PAGE, 'pao_main' );
		add_settings_field( 'method', __( 'デフォルトの出力方法', 'pattern-add-output' ), array( __CLASS__, 'field_method' ), self::PAGE, 'pao_main' );
		add_settings_field( 'namespace', __( 'スラッグの名前空間', 'pattern-add-output' ), array( __CLASS__, 'field_namespace' ), self::PAGE, 'pao_main' );
		add_settings_field( 'trash_after_export', __( '出力後の元投稿', 'pattern-add-output' ), array( __CLASS__, 'field_trash' ), self::PAGE, 'pao_main' );
	}

	/**
	 * 設定のサニタイズ(ホワイトリスト検証)。
	 *
	 * @param mixed $input 入力値。
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		if ( isset( $input['destination'] ) && in_array( $input['destination'], array( 'active_theme', 'parent_theme' ), true ) ) {
			$out['destination'] = $input['destination'];
		}

		// 子テーマ未使用時は parent_theme を選べない。
		if ( get_stylesheet_directory() === get_template_directory() ) {
			$out['destination'] = 'active_theme';
		}

		if ( isset( $input['method'] ) && in_array( $input['method'], array( 'filesystem', 'download' ), true ) ) {
			$out['method'] = $input['method'];
		}

		if ( isset( $input['namespace'] ) ) {
			$ns               = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $input['namespace'] ) );
			$out['namespace'] = trim( preg_replace( '/-+/', '-', $ns ), '-' );
		}

		$out['trash_after_export'] = empty( $input['trash_after_export'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * フィールド: 出力先テーマ。
	 */
	public static function field_destination() {
		$value        = self::get( 'destination' );
		$is_child     = get_stylesheet_directory() !== get_template_directory();
		$active_label = $is_child
			/* translators: %s: theme slug */
			? sprintf( __( '有効なテーマ(子テーマ: %s)', 'pattern-add-output' ), get_stylesheet() )
			/* translators: %s: theme slug */
			: sprintf( __( '有効なテーマ(%s)', 'pattern-add-output' ), get_stylesheet() );
		?>
		<fieldset>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[destination]" value="active_theme" <?php checked( 'active_theme', $value ); ?> />
				<?php echo esc_html( $active_label ); ?>
			</label>
			<?php if ( $is_child ) : ?>
				<br />
				<label>
					<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[destination]" value="parent_theme" <?php checked( 'parent_theme', $value ); ?> />
					<?php
					/* translators: %s: theme slug */
					echo esc_html( sprintf( __( '親テーマ(%s)', 'pattern-add-output' ), get_template() ) );
					?>
				</label>
				<p class="description"><?php esc_html_e( '親テーマに出力したファイルは、テーマの更新時に削除される可能性があります。', 'pattern-add-output' ); ?></p>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * フィールド: 出力方法。
	 */
	public static function field_method() {
		$value = self::get( 'method' );
		?>
		<fieldset>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[method]" value="filesystem" <?php checked( 'filesystem', $value ); ?> />
				<?php esc_html_e( 'テーマの /patterns フォルダへ書き込む', 'pattern-add-output' ); ?>
			</label>
			<br />
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[method]" value="download" <?php checked( 'download', $value ); ?> />
				<?php esc_html_e( 'PHPファイルをダウンロードする', 'pattern-add-output' ); ?>
			</label>
		</fieldset>
		<?php
	}

	/**
	 * フィールド: 名前空間。
	 */
	public static function field_namespace() {
		?>
		<input type="text" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[namespace]" value="<?php echo esc_attr( self::get( 'namespace' ) ); ?>" placeholder="<?php echo esc_attr( get_stylesheet() ); ?>" />
		<p class="description">
			<?php
			/* translators: %s: default namespace (theme slug) */
			echo esc_html( sprintf( __( 'パターンスラッグの名前空間(例: mytheme/hero の mytheme 部分)。空の場合はテーマスラッグ「%s」を使用します。半角小文字・数字・ハイフンのみ。', 'pattern-add-output' ), self::namespace_slug() ) );
			?>
		</p>
		<?php
	}

	/**
	 * フィールド: 出力後にゴミ箱へ。
	 */
	public static function field_trash() {
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[trash_after_export]" value="1" <?php checked( 1, (int) self::get( 'trash_after_export' ) ); ?> />
			<?php esc_html_e( 'ファイル出力に成功したら、元のパターン投稿をゴミ箱へ移動する', 'pattern-add-output' ); ?>
		</label>
		<p class="description"><?php esc_html_e( '出力後はインサーターに「投稿由来」と「テーマファイル由来」の両方が表示されるため、重複を避けたい場合に有効にしてください。', 'pattern-add-output' ); ?></p>
		<?php
	}
}
