=== Pattern Add Output ===
Contributors: uota
Tags: block patterns, patterns, theme, export
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

管理画面で作成したパターンを、テーマの /patterns フォルダ用PHPファイルとして出力します。

== Description ==

エディターの「パターンを作成」で作ったパターン(wp_block 投稿)を一覧化し、所定のヘッダーコメント付きPHPファイルとしてテーマの /patterns フォルダへ書き出す開発支援プラグインです。

* パターンごとに Title / Slug / Categories / Keywords / Viewport Width / Block Types / Post Types / Template Types / Inserter を設定してヘッダーに反映
* WP_Filesystem 経由でテーマへ直接書き込み。書き込めない環境ではPHPファイルのダウンロードにフォールバック
* 一括出力・ZIP一括ダウンロードに対応
* 出力先は有効テーマ(子テーマ)または親テーマを選択可能

`edit_theme_options` 権限を持つユーザーのみ利用できます。DISALLOW_FILE_MODS が有効な環境ではダウンロード出力のみ利用できます。

== Changelog ==

= 0.1.0 =
* 初版
