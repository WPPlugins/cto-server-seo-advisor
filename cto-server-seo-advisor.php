<?php
/**
 * Plugin Name:       CTO-Server SEO Advisor
 * Description:       CTO-Server SEOアドバイザー（CTO-Server SEO Advisor）。投稿一覧に Search Console 指標（表示回数・クリック数・CTR・平均掲載順位）と設定した計測期間の前期間との変化を表示します。v0.3.0 以降はプラグイン内で Google アカウントに1回同意するだけで Search Console から直接取得できます（外部サービス不要）。データ JSON を読む方式も併用できます。
 * Version:           0.8.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            AI Agent
 * License:           GPL-2.0-or-later
 * Text Domain:       cto-server-seo-advisor
 *
 * History:
 *   - 2026-12-05: v0.1.0 新規作成 (AI Agent)
 *     起点: 宣俊さん発話「投稿一覧のリストで、表示数、クリック数、CTR、各記事の
 *           `フォーカスフレーズ` での掲載順位や、それぞれの1週間前との変化とかもわかると良いですね。」
 *     設計: JSON を postmeta へ同期してから列表示・ソート（JSON 直読みでは WP_Query のソートが効かないため）
 *   - 2026-12-05: v0.2.0 (AI Agent)
 *     起点: 宣俊さん発話「`次の一行` という表現は日本語的に理解しづらいので、`ネクストアクション` あたりが良い」
 *           「フォーカスフレーズを一覧に表示させてしまうと一投稿が縦長になるので、この2つは編集画面で見れる様に」
 *           「機能的には一覧でも見れるように残しておきつつ、普段は非表示にするのが運用しやすい」
 *     変更: ①ラベル「次の1行」→「ネクストアクション」
 *           ②フォーカスフレーズ／ネクストアクションは default_hidden_columns で既定非表示（表示設定で復帰可）
 *           ③SEO4列を title 直後、focus/next を末尾へ移動＋列幅を詰めて縦長を解消
 *           ④投稿編集画面に「SEO指標」メタボックスを追加（読み取り専用）
 *   - 2026-12-05: v0.3.0 (AI Agent)
 *     起点: 宣俊さん選択肢1採用「サイト内 OAuth（我々が OAuth クライアントを1つ用意・ユーザーは同意1回）」
 *     変更: ①設定画面「設定 > SEO Position Columns」を新設（OAuth クライアントID/シークレット・プロパティ・接続状態）
 *           ②OAuth 2.0 認可コードフロー（offline アクセス＝リフレッシュトークン）を実装
 *           ③Search Console Search Analytics API への直接問い合わせを実装（page×query と page 単独の2系統）
 *           ④取得結果を postmeta へ同期（JSON 経路と同一キー＝列・メタボックスは共通で動く）
 *           ⑤日次 cron（seopc_daily_sync）で自動更新。手動「今すぐ同期」も用意
 *           ⑥JSON 経路は自社4サイト用の互換として残す（OAuth 未設定時のみ作動）
 *     設計判断:
 *       - クライアントシークレットは「配布物に埋め込まない」。設定画面で入力・保存（option, autoload=no）。
 *         Google の Web アプリ型クライアントはリダイレクトURIの完全一致検証を行うため、
 *         配布版では「各サイトの管理画面に表示されるリダイレクトURI」をクライアント側へ登録する必要がある。
 *         この旨を設定画面に明示し、手順を画面内で完結させる。
 *       - 取得は read-only スコープ（webmasters.readonly）。データは当該サイトの DB のみに保存される。
 *       - 実行時に LLM も外部 AI も呼ばない（原価ゼロ）。
 *   - 2026-12-07: v0.6.1 (AI Agent)
 *     起点: 宣俊さん選択肢1採用「Plugin Name を英語併記にしてスラッグ seo-advisor を確実取得」
 *     変更: ①`sanitize_title()` 実測で日本語が残り `seo-advisor-seo` になることを確認したため、
 *             Plugin Name を ASCII のみの `SEO Advisor` へ変更（日本語名「SEOアドバイザー」は Description・readme・管理画面で維持）
 *           ②readme H1 を `=== SEO Advisor ===`、Stable tag を 0.6.1 へ更新
 *   - 2026-12-07: v0.6.2 (AI Agent)
 *     起点: 宣俊さん発話「多分『語』に違和感があるんだと思います。日本語表現としてあまりメジャーじゃない気がします。
 *           『ワードずれ』・『別のワードで表示』・『フォーカスワードで表示なし』・『ワードの不一致』なら違和感ないです。
 *           『ワードずれ』にしましょうか。」
 *     変更: ネクストアクションの文言を「語」から「ワード」へ統一（「ワードずれ」「このワードは0回」
 *           「フォーカスワードを見直し」「本文の見出しにワードを追加」）。ロジック・データ・列幅は変更なし
 *   - 2026-12-07: v0.6.3 (AI Agent)
 *     起点: 宣俊さん発話「『設定⇒SEOアドバイザー』が既にありました。ここで期間指定や列幅を設定出来るようにしてほしいです」
 *           「（設定画面の）内部向けの説明文が一般ユーザー向けではないので削除して下さい。」
 *     変更: ①設定画面に「計測期間」（7/28/90日）と「一覧の列幅」（200〜800px）を追加（register_setting・サニタイズ付き）
 *           ②期間算出を seopc_period_days() で可変化（end=今日-3日 は据え置き、start/前期間を日数から算出）
 *           ③一覧列の CSS 幅を seopc_next_col_width() で可変化（列幅・text max-width とも設定値から算出）
 *           ④メタボックス見出しを「直近N日」へ可変化
 *           ⑤一般ユーザー向けでない内部向け説明文を設定画面（しくみ）と readme から削除
 *           ⑥Description・readme の固定文言「1週間前との変化」を「設定した計測期間の前期間との変化」へ修正
 *           ⑦0.6.3 の changelog 重複を解消
 *   - 2026-12-13: v0.7.0 (AI Agent)
 *     起点: WordPress.org レビュー指摘「プラグイン名・スラッグが一般的すぎる」
 *     変更: ①プラグイン名を「CTO-Server SEO Advisor」、スラッグを `cto-server-seo-advisor` へ変更
 *           ②データ保存先を `wp_upload_dir()` 配下 `cto-server-seo-advisor/` へ変更
 *   - 2026-12-15: v0.8.0 (AI Agent)
 *     起点: WordPress.org レビュー指摘 2 件
 *           「WP_CONTENT_DIR 直書き（cto-server-seo-advisor.php:87）」／
 *           「seopc_oauth_callback() に nonce / state 検証が無い」
 *     変更: ①データ JSON のパスを `wp_upload_dir()` のみで決定（WP_CONTENT_DIR の直接参照を撤去）
 *           ②OAuth 開始時に使い捨て state と nonce を発行し、コールバックで両方を検証
 *           ③`SEOPC_VERSION` 定数が 0.6.4 のまま放置されていたためヘッダと一致させた
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SEOPC_VERSION', '0.8.0');
define('SEOPC_META_PREFIX', '_seopc_');
define('SEOPC_OPT_CRED', 'seopc_oauth_cred');
define('SEOPC_OPT_TOKEN', 'seopc_oauth_token');
define('SEOPC_OPT_PROPERTY', 'seopc_gsc_property');
define('SEOPC_SCOPE', 'https://www.googleapis.com/auth/webmasters.readonly');
define('SEOPC_CRON_HOOK', 'seopc_daily_sync');
define('SEOPC_OPT_RELAY', 'seopc_relay_base');
define('SEOPC_RELAY_DEFAULT', 'https://kaneshige.org/gsc-oauth');
define('SEOPC_OPT_PERIOD', 'seopc_period_days');
define('SEOPC_OPT_COLWIDTH', 'seopc_next_col_width');
define('SEOPC_PERIOD_DEFAULT', 7);
define('SEOPC_COLWIDTH_DEFAULT', 260);

/**
 * データ JSON のパス（旧経路。自社運用の互換用）。
 */
function seopc_data_file()
{
    // 保存先は wp_upload_dir() だけで決める（マルチサイトでも現在のサイトの uploads を指す）。
    // WP_CONTENT_DIR を直接参照すると別サイトの uploads を拾いうるため使わない。
    $u    = wp_upload_dir();
    $base = (!empty($u['basedir'])) ? (string) $u['basedir'] : '';
    if ($base === '') {
        return '';
    }

    // 旧経路（自社運用の互換用）が実在すればそちらを優先する。
    $legacy = trailingslashit($base) . 'seo-position/seo_position.json';
    if (is_readable($legacy)) {
        return $legacy;
    }

    // 既定は同じ uploads 配下（プラグイン slug 名のフォルダ）。
    return trailingslashit($base) . 'cto-server-seo-advisor/seo_position.json';
}

/* =========================================================================
 * 設定（OAuth クライアント情報・GSC プロパティ）
 * ========================================================================= */

/**
 * OAuth クライアント情報を取得する。
 *
 * @return array{client_id:string,client_secret:string}
 */
function seopc_get_cred()
{
    $c = get_option(SEOPC_OPT_CRED, array());
    if (!is_array($c)) {
        $c = array();
    }
    return array(
        'client_id'     => isset($c['client_id']) ? (string) $c['client_id'] : '',
        'client_secret' => isset($c['client_secret']) ? (string) $c['client_secret'] : '',
    );
}

/**
 * Google 側に登録するリダイレクトURI（このサイト固有）。
 */
function seopc_redirect_uri()
{
    return admin_url('admin-post.php?action=seopc_oauth_callback');
}

/**
 * リダイレクト中継のベースURL。配布版はこの1本を全ユーザーで共有する。
 */
function seopc_relay_base()
{
    $b = (string) get_option(SEOPC_OPT_RELAY, '');
    if ($b === '') {
        $b = SEOPC_RELAY_DEFAULT;
    }
    return untrailingslashit($b);
}

/**
 * 中継への POST（/exchange, /refresh 共通）。
 *
 * @param string $route
 * @param array  $params
 * @return array|WP_Error
 */
function seopc_relay_post($route, $params)
{
    $res = wp_remote_post(seopc_relay_base() . $route, array(
        'timeout' => 30,
        'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
        'body'    => $params,
    ));
    if (is_wp_error($res)) {
        return $res;
    }
    $code = (int) wp_remote_retrieve_response_code($res);
    $body = json_decode(wp_remote_retrieve_body($res), true);
    if ($code !== 200 || !is_array($body) || empty($body['ok'])) {
        $err = is_array($body) && isset($body['error']) ? (string) $body['error'] : ('HTTP ' . $code);
        if (is_array($body) && isset($body['detail']) && $body['detail'] !== '') {
            $err .= ' (' . (string) $body['detail'] . ')';
        }
        return new WP_Error('seopc_relay', $err);
    }
    return $body;
}

/**
 * GSC プロパティ（未設定なら home_url）。
 */
function seopc_property()
{
    $p = (string) get_option(SEOPC_OPT_PROPERTY, '');
    if ($p !== '') {
        return $p;
    }
    return untrailingslashit(home_url('/')) . '/';
}

/**
 * 保有している Search Console プロパティ一覧を取得する。
 *
 * 403（権限不足）はプロパティ識別子の不一致を意味することが多いため、
 * 保有一覧からこのサイトのホストに一致するプロパティを解決して使う。
 *
 * @return array|WP_Error [ ['siteUrl' => string, 'permissionLevel' => string], ... ]
 */
function seopc_gsc_sites_list()
{
    $token = seopc_access_token();
    if (is_wp_error($token)) {
        return $token;
    }
    $res = wp_remote_get('https://searchconsole.googleapis.com/webmasters/v3/sites', array(
        'timeout' => 30,
        'headers' => array('Authorization' => 'Bearer ' . $token),
    ));
    if (is_wp_error($res)) {
        return $res;
    }
    $code = (int) wp_remote_retrieve_response_code($res);
    $json = json_decode(wp_remote_retrieve_body($res), true);
    if ($code !== 200) {
        $m = is_array($json) && isset($json['error']['message'])
            ? (string) $json['error']['message']
            : ('HTTP ' . $code);
        return new WP_Error('seopc_gsc_sites', $m);
    }
    $out = array();
    if (is_array($json) && isset($json['siteEntry']) && is_array($json['siteEntry'])) {
        foreach ($json['siteEntry'] as $e) {
            if (!is_array($e) || empty($e['siteUrl'])) {
                continue;
            }
            $lvl = isset($e['permissionLevel']) ? (string) $e['permissionLevel'] : '';
            if ($lvl === 'siteUnverifiedUser') {
                continue;
            }
            $out[] = array(
                'siteUrl'         => (string) $e['siteUrl'],
                'permissionLevel' => $lvl,
            );
        }
    }
    return $out;
}

/**
 * ホスト名から www. 接頭辞を取り除く（正規表現を使わない実装）。
 *
 * @param string $h
 * @return string
 */
function seopc_strip_www($h)
{
    $h = strtolower((string) $h);
    if (substr($h, 0, 4) === 'www.') {
        return substr($h, 4);
    }
    return $h;
}

/**
 * このサイトのホストに一致するプロパティを保有一覧から解決する。
 *
 * GSC のプロパティは http:// で登録されたものも実在するため、scheme を固定せず
 * 「正規化して完全一致 → ホスト一致（https 優先）→ sc-domain」の順に選ぶ。
 * これにより http サイト・https サイト・ドメインプロパティのいずれでも動く。
 *
 * @return string 解決できたプロパティ。解決できなければ空文字。
 */
function seopc_property_resolve()
{
    $sites = seopc_gsc_sites_list();
    if (is_wp_error($sites) || !is_array($sites) || !$sites) {
        return '';
    }
    $home = untrailingslashit(home_url('/')) . '/';
    $host = seopc_strip_www(wp_parse_url($home, PHP_URL_HOST));
    if ($host === '') {
        return '';
    }

    // 1) 正規化して完全一致（scheme・www・末尾スラッシュ差を吸収）
    foreach ($sites as $s) {
        if (seopc_norm_url($s['siteUrl']) === seopc_norm_url($home)) {
            return $s['siteUrl'];
        }
    }

    // 2) ホスト一致（https を優先）
    $hit = array();
    foreach ($sites as $s) {
        $u = (string) $s['siteUrl'];
        if (seopc_strip_www(wp_parse_url($u, PHP_URL_HOST)) === $host) {
            $hit[] = $u;
        }
    }
    if ($hit) {
        foreach ($hit as $u) {
            if (stripos($u, 'https://') === 0) {
                return $u;
            }
        }
        return $hit[0];
    }

    // 3) ドメインプロパティ（sc-domain:example.com）
    foreach ($sites as $s) {
        $u = (string) $s['siteUrl'];
        if (stripos($u, 'sc-domain:') === 0) {
            if (seopc_strip_www(substr($u, 10)) === $host) {
                return $u;
            }
        }
    }
    return '';
}

/**
 * 保存済みトークン。
 */
/**
 * 計測期間（日数）。7 / 28 / 90 のいずれか。既定 7。
 */
function seopc_period_days()
{
    $n = (int) get_option(SEOPC_OPT_PERIOD, SEOPC_PERIOD_DEFAULT);
    return in_array($n, array(7, 28, 90), true) ? $n : SEOPC_PERIOD_DEFAULT;
}

/**
 * 一覧のネクストアクション列の幅（px）。200〜800 に丸める。既定 260。
 */
function seopc_next_col_width()
{
    $w = (int) get_option(SEOPC_OPT_COLWIDTH, SEOPC_COLWIDTH_DEFAULT);
    if ($w < 200) {
        $w = 200;
    }
    if ($w > 800) {
        $w = 800;
    }
    return $w;
}

function seopc_get_token()
{
    $t = get_option(SEOPC_OPT_TOKEN, array());
    return is_array($t) ? $t : array();
}

/**
 * 有効なアクセストークンを返す（期限切れならリフレッシュ）。
 *
 * @return string|WP_Error
 */
function seopc_access_token()
{
    $t = seopc_get_token();
    if (empty($t['access_token'])) {
        return new WP_Error('seopc_no_token', 'Google 未接続です。設定画面から接続してください。');
    }
    $exp = isset($t['expires_at']) ? (int) $t['expires_at'] : 0;
    if ($exp > time() + 60) {
        return (string) $t['access_token'];
    }
    if (empty($t['refresh_token'])) {
        return new WP_Error('seopc_no_refresh', 'アクセストークンの有効期限が切れ、リフレッシュトークンもありません。再接続してください。');
    }

    // client_secret を顧客サイトに置かないため、リフレッシュも中継を経由する。
    $r = seopc_relay_post('/refresh', array('refresh_token' => (string) $t['refresh_token']));
    if (is_wp_error($r)) {
        return $r;
    }
    $t['access_token'] = (string) $r['access_token'];
    $t['expires_at']   = time() + (int) (isset($r['expires_in']) ? $r['expires_in'] : 3600);
    if (!empty($r['refresh_token'])) {
        $t['refresh_token'] = (string) $r['refresh_token'];
    }
    update_option(SEOPC_OPT_TOKEN, $t, false);
    return $t['access_token'];
}

/* =========================================================================
 * OAuth 認可コードフロー
 * ========================================================================= */

/**
 * 中継エンドポイントのホストを wp_safe_redirect の許可ホストへ追加する。
 *
 * @param string[] $hosts 許可ホスト一覧。
 * @return string[]
 */
function seopc_allow_relay_redirect_host($hosts)
{
    $host = wp_parse_url(seopc_relay_base(), PHP_URL_HOST);
    if (is_string($host) && $host !== '') {
        $hosts[] = $host;
    }
    return $hosts;
}

add_action('admin_post_seopc_oauth_start', 'seopc_oauth_start');
function seopc_oauth_start()
{
    if (!current_user_can('manage_options')) {
        wp_die('権限がありません。');
    }
    check_admin_referer('seopc_oauth_start');

    // このサイトの管理者が開始したフローであることを戻りで確認するため、
    // 使い捨て state（10分有効・一度だけ使える）と nonce を発行する。
    $state = bin2hex(random_bytes(16));
    set_transient('seopc_oauth_state_' . get_current_user_id(), $state, 600);
    $return = add_query_arg(array(
        'action'       => 'seopc_oauth_callback',
        '_seopc_nonce' => wp_create_nonce('seopc_oauth_cb'),
        '_seopc_state' => $state,
    ), admin_url('admin-post.php'));

    // 中継が Google の state を発行・サーバ保存し、Google 同意を経て上の return URL へ戻す。
    // return は中継側の許可ホスト制で検証される（open redirect 防止）。
    $url = seopc_relay_base() . '/start?' . http_build_query(array(
        'site'   => untrailingslashit(home_url('/')),
        'return' => $return,
    ), '', '&', PHP_QUERY_RFC3986);
    // 中継エンドポイントは外部ホストのため、許可ホストを明示したうえで wp_safe_redirect を使う。
    add_filter('allowed_redirect_hosts', 'seopc_allow_relay_redirect_host');
    wp_safe_redirect($url);
    exit;
}

add_action('admin_post_seopc_oauth_callback', 'seopc_oauth_callback');
function seopc_oauth_callback()
{
    if (!current_user_can('manage_options')) {
        wp_die('権限がありません。');
    }

    // このコールバックが「このサイトの管理者が開始した OAuth フロー」に由来することを、
    // nonce と使い捨て state の両方で検証する（nonce 単独に依存しない）。
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 下で wp_verify_nonce() により検証する。
    $nonce = isset($_GET['_seopc_nonce']) ? sanitize_text_field(wp_unslash($_GET['_seopc_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'seopc_oauth_cb')) {
        wp_safe_redirect(add_query_arg('seopc_msg', 'state', seopc_settings_url()));
        exit;
    }
    $state_key = 'seopc_oauth_state_' . get_current_user_id();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 直前の wp_verify_nonce() で検証済み。
    $state_in = isset($_GET['_seopc_state']) ? sanitize_text_field(wp_unslash($_GET['_seopc_state'])) : '';
    $state_sv = get_transient($state_key);
    delete_transient($state_key);
    if (!is_string($state_sv) || $state_sv === '' || $state_in === '' || !hash_equals($state_sv, $state_in)) {
        wp_safe_redirect(add_query_arg('seopc_msg', 'state', seopc_settings_url()));
        exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 上の wp_verify_nonce() で検証済み。
    $relay = isset($_GET['seopc_relay']) ? sanitize_text_field(wp_unslash($_GET['seopc_relay'])) : '';

    if ($relay === 'error') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示用の読み取り専用パラメータ（状態変更なし）。
        $e = isset($_GET['error']) ? sanitize_text_field(wp_unslash($_GET['error'])) : 'unknown';
        update_option('seopc_last_error', 'OAuth: ' . $e, false);
        wp_safe_redirect(add_query_arg('seopc_msg', 'denied', seopc_settings_url()));
        exit;
    }
    if ($relay !== 'ok') {
        wp_safe_redirect(add_query_arg('seopc_msg', 'state', seopc_settings_url()));
        exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示用の読み取り専用パラメータ（状態変更なし）。
    $rc = isset($_GET['relay_code']) ? sanitize_text_field(wp_unslash($_GET['relay_code'])) : '';
    if (!preg_match('/^[0-9a-f]{64}$/', $rc)) {
        wp_safe_redirect(add_query_arg('seopc_msg', 'nocode', seopc_settings_url()));
        exit;
    }

    // relay_code を中継でトークンに引き換える（ワンタイム・TTL300秒）。
    // client_secret は中継サーバのみが保持し、このサイトには存在しない。
    $r = seopc_relay_post('/exchange', array('relay_code' => $rc));
    if (is_wp_error($r)) {
        update_option('seopc_last_error', 'OAuth relay: ' . $r->get_error_message(), false);
        wp_safe_redirect(add_query_arg('seopc_msg', 'tokenerr', seopc_settings_url()));
        exit;
    }

    $token = array(
        'access_token'  => (string) $r['access_token'],
        'refresh_token' => isset($r['refresh_token']) ? (string) $r['refresh_token'] : '',
        'expires_at'    => time() + (int) (isset($r['expires_in']) ? $r['expires_in'] : 3600),
        'scope'         => isset($r['scope']) ? (string) $r['scope'] : '',
        'connected_at'  => current_time('mysql'),
    );
    update_option(SEOPC_OPT_TOKEN, $token, false);
    update_option('seopc_last_error', '', false);

    // 接続直後に1回同期しておく（同意しただけで指標が出る状態にする）
    $sync = seopc_sync_from_api();
    if (is_wp_error($sync)) {
        update_option('seopc_last_error', $sync->get_error_message(), false);
    }

    wp_safe_redirect(add_query_arg('seopc_msg', 'connected', seopc_settings_url()));
    exit;
}

/* =========================================================================
 * Search Console API 取得＋postmeta 同期
 * ========================================================================= */

/**
 * Search Analytics クエリ。
 *
 * @param string $property
 * @param string $start
 * @param string $end
 * @param array  $dims
 * @return array|WP_Error  rows 配列
 */
function seopc_gsc_query($property, $start, $end, $dims)
{
    static $resolving = false;
    $token = seopc_access_token();
    if (is_wp_error($token)) {
        return $token;
    }
    $url  = 'https://searchconsole.googleapis.com/webmasters/v3/sites/' . rawurlencode($property) . '/searchAnalytics/query';
    $body = array(
        'startDate'  => $start,
        'endDate'    => $end,
        'dimensions' => $dims,
        'rowLimit'   => 25000,
    );
    $res = wp_remote_post($url, array(
        'timeout' => 60,
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
        ),
        'body'    => wp_json_encode($body),
    ));
    if (is_wp_error($res)) {
        return $res;
    }
    $code = (int) wp_remote_retrieve_response_code($res);
    $raw  = wp_remote_retrieve_body($res);
    $json = json_decode($raw, true);
    if ($code !== 200) {
        // 403 = プロパティ識別子の不一致。保有一覧から解決して保存し、1回だけ再試行する。
        if ($code === 403 && !$resolving) {
            $resolving = true;
            $alt = seopc_property_resolve();
            if ($alt !== '' && $alt !== $property) {
                update_option(SEOPC_OPT_PROPERTY, $alt, false);
                $retry = seopc_gsc_query($alt, $start, $end, $dims);
                $resolving = false;
                return $retry;
            }
            $resolving = false;
        }
        $m = is_array($json) && isset($json['error']['message']) ? (string) $json['error']['message'] : ('HTTP ' . $code);
        return new WP_Error('seopc_gsc', $m . '（プロパティ: ' . $property . '）');
    }
    if (!is_array($json)) {
        return array();
    }
    return isset($json['rows']) && is_array($json['rows']) ? $json['rows'] : array();
}

/**
 * URL 正規化（スキーム・www・クエリ・末尾スラッシュ差を吸収）。
 */
function seopc_norm_url($u)
{
    $u = (string) $u;
    if ($u === '') {
        return '';
    }
    $u = preg_replace('#^https?://#i', '', $u);
    $u = preg_replace('#^www\.#i', '', $u);
    $parts = preg_split('/[?#]/', $u);
    $u = $parts[0];
    if (substr($u, -1) !== '/') {
        $u .= '/';
    }
    return strtolower($u);
}

/**
 * ネクストアクション（ルールベース v2・LLM 非依存）。
 *
 * 実測（2026-12-05 / 4サイト536件）に基づき、v1 の「流入なし」1文言を
 * 区分A（ワードのずれ）と区分B（表示実績ゼロ）へ分離したもの。
 */
function seopc_next_action($imp, $clicks, $ctr, $pos, $d_imp, $page_imp, $alt_kw)
{
    if ((int) $imp === 0) {
        if ($page_imp === null) {
            return '未計測：ページ単独データが無い（次回収集待ち）';
        }
        if ((int) $page_imp > 0) {
            if ($alt_kw !== '') {
                return sprintf('ワードずれ：ページは%d回表示・このワードは0回 → 「%s」へ変更', (int) $page_imp, $alt_kw);
            }
            return sprintf('ワードずれ：ページは%d回表示・このワードは0回 → フォーカスワードを見直し', (int) $page_imp);
        }
        return '未露出：GSC表示ゼロ → インデックス登録を確認（site:検索）';
    }
    if ($d_imp !== null && (int) $d_imp <= -0.3 * max((int) $imp - (int) $d_imp, 1)) {
        return sprintf('表示が急減：前週比 %+d → 順位下落の原因を確認', (int) $d_imp);
    }
    if ($pos === null) {
        return '順位データなし：クエリを設定して計測を開始';
    }
    if ($pos >= 11 && $pos <= 20 && $imp >= 100) {
        return sprintf('あと一歩：%d位 → 本文の見出しにワードを追加', (int) round($pos));
    }
    if ($pos >= 4 && $pos <= 10 && $ctr < 2.0) {
        return sprintf('%d位だがCTR %.2f%% → タイトル/説明文で改善', (int) round($pos), (float) $ctr);
    }
    if ($pos >= 1 && $pos <= 3 && $ctr < 5.0) {
        return sprintf('%d位だがCTR %.2f%% → タイトルの訴求を強化', (int) round($pos), (float) $ctr);
    }
    return sprintf('維持：表示%d・%d位（変動小）', (int) $imp, (int) round($pos));
}

/**
 * Search Console から取得して postmeta へ同期する（配布版の本経路）。
 *
 * @return int|WP_Error 同期した記事数
 */
function seopc_sync_from_api()
{
    $property = seopc_property();
    if ($property === '') {
        return new WP_Error('seopc_no_prop', 'GSC プロパティが未設定です。');
    }

    $tz    = wp_timezone();
    $today = new DateTime('now', $tz);
    $days  = seopc_period_days();
    $end   = (clone $today)->modify('-3 days');
    $start = (clone $end)->modify('-' . ($days - 1) . ' days');
    $p_end   = (clone $start)->modify('-1 day');
    $p_start = (clone $p_end)->modify('-' . ($days - 1) . ' days');

    $cur  = seopc_gsc_query($property, $start->format('Y-m-d'), $end->format('Y-m-d'), array('page', 'query'));
    if (is_wp_error($cur)) {
        return $cur;
    }
    $prev = seopc_gsc_query($property, $p_start->format('Y-m-d'), $p_end->format('Y-m-d'), array('page', 'query'));
    if (is_wp_error($prev)) {
        $prev = array();
    }
    $ptot = seopc_gsc_query($property, $start->format('Y-m-d'), $end->format('Y-m-d'), array('page'));
    $page_measurable = !is_wp_error($ptot);
    if (is_wp_error($ptot)) {
        $ptot = array();
    }

    // page 単位に集計
    $agg = static function ($rows) {
        $m = array();
        foreach ($rows as $r) {
            if (!isset($r['keys'][0])) {
                continue;
            }
            $k = seopc_norm_url($r['keys'][0]);
            if (!isset($m[$k])) {
                $m[$k] = array('imp' => 0, 'clicks' => 0, 'pos_num' => 0.0, 'pos_w' => 0.0, 'rows' => array());
            }
            $imp = isset($r['impressions']) ? (int) $r['impressions'] : 0;
            $m[$k]['imp']     += $imp;
            $m[$k]['clicks']  += isset($r['clicks']) ? (int) $r['clicks'] : 0;
            $m[$k]['pos_num'] += (isset($r['position']) ? (float) $r['position'] : 0.0) * max($imp, 1);
            $m[$k]['pos_w']   += max($imp, 1);
            $m[$k]['rows'][]   = $r;
        }
        foreach ($m as $k => $a) {
            $m[$k]['position'] = $a['pos_w'] > 0 ? ($a['pos_num'] / $a['pos_w']) : null;
            $m[$k]['ctr']      = $a['imp'] > 0 ? ($a['clicks'] / $a['imp'] * 100.0) : 0.0;
        }
        return $m;
    };

    $cur_p  = $agg($cur);
    $prev_p = $agg($prev);

    $page_imp_map = array();
    foreach ($ptot as $t) {
        if (!isset($t['keys'][0])) {
            continue;
        }
        $k = seopc_norm_url($t['keys'][0]);
        $page_imp_map[$k] = isset($t['impressions']) ? (int) $t['impressions'] : 0;
    }

    $ids = get_posts(array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ));

    $n = 0;
    foreach ($ids as $pid) {
        $url = get_permalink($pid);
        if (!$url) {
            continue;
        }
        $k = seopc_norm_url($url);
        $c = isset($cur_p[$k]) ? $cur_p[$k] : null;
        $v = isset($prev_p[$k]) ? $prev_p[$k] : null;

        $imp     = $c ? (int) $c['imp'] : 0;
        $clicks  = $c ? (int) $c['clicks'] : 0;
        $ctr     = $c ? (float) $c['ctr'] : 0.0;
        $p_imp   = $v ? (int) $v['imp'] : 0;
        $p_clicks = $v ? (int) $v['clicks'] : 0;
        $p_ctr   = $v ? (float) $v['ctr'] : 0.0;

        $rows_cur = $c ? $c['rows'] : array();

        // 実効フォーカスフレーズ: 手動設定が無ければ GSC の表示最大ワード
        $manual = (string) get_post_meta($pid, SEOPC_META_PREFIX . 'focus_kw_manual', true);
        $kw   = '';
        $src  = '';
        if ($manual !== '') {
            $kw  = $manual;
            $src = 'manual';
        } elseif (!empty($rows_cur)) {
            $best = null;
            $best_imp = -1;
            foreach ($rows_cur as $r) {
                $qi = isset($r['impressions']) ? (int) $r['impressions'] : 0;
                if ($qi > $best_imp) {
                    $best_imp = $qi;
                    $best = isset($r['keys'][1]) ? (string) $r['keys'][1] : '';
                }
            }
            if ($best !== null && $best !== '') {
                $kw  = $best;
                $src = 'auto_gsc';
            }
        }

        // 当該ワードの順位（current / previous）
        $pos = null;
        $p_pos = null;
        foreach ($rows_cur as $r) {
            if (isset($r['keys'][1]) && $kw !== '' && strcasecmp(trim((string) $r['keys'][1]), trim($kw)) === 0) {
                $pos = isset($r['position']) ? (float) $r['position'] : null;
                break;
            }
        }
        if ($v) {
            foreach ($v['rows'] as $r) {
                if (isset($r['keys'][1]) && $kw !== '' && strcasecmp(trim((string) $r['keys'][1]), trim($kw)) === 0) {
                    $p_pos = isset($r['position']) ? (float) $r['position'] : null;
                    break;
                }
            }
        }

        $d_pos = ($pos !== null && $p_pos !== null) ? round($pos - $p_pos, 1) : null;

        // 区分A 用の代替ワード（当該ページで最も表示されているワードのうち、現フォーカスワード以外）
        $alt_kw = '';
        $best_imp = 0;
        foreach ($rows_cur as $r) {
            $qi = isset($r['impressions']) ? (int) $r['impressions'] : 0;
            $q  = isset($r['keys'][1]) ? (string) $r['keys'][1] : '';
            if ($q !== '' && strcasecmp(trim($q), trim($kw)) !== 0 && $qi > $best_imp) {
                $best_imp = $qi;
                $alt_kw   = $q;
            }
        }

        $page_imp = $page_measurable ? (isset($page_imp_map[$k]) ? (int) $page_imp_map[$k] : 0) : null;

        update_post_meta($pid, SEOPC_META_PREFIX . 'impressions', $imp);
        update_post_meta($pid, SEOPC_META_PREFIX . 'clicks', $clicks);
        update_post_meta($pid, SEOPC_META_PREFIX . 'ctr', round($ctr, 2));
        update_post_meta($pid, SEOPC_META_PREFIX . 'position', $pos === null ? '' : round($pos, 1));
        update_post_meta($pid, SEOPC_META_PREFIX . 'd_impressions', $imp - $p_imp);
        update_post_meta($pid, SEOPC_META_PREFIX . 'd_clicks', $clicks - $p_clicks);
        update_post_meta($pid, SEOPC_META_PREFIX . 'd_ctr', round($ctr - $p_ctr, 2));
        update_post_meta($pid, SEOPC_META_PREFIX . 'd_position', $d_pos === null ? '' : $d_pos);
        update_post_meta($pid, SEOPC_META_PREFIX . 'focus_kw', sanitize_text_field($kw));
        update_post_meta($pid, SEOPC_META_PREFIX . 'focus_src', sanitize_key($src));
        update_post_meta($pid, SEOPC_META_PREFIX . 'next_line', sanitize_text_field(
            seopc_next_action($imp, $clicks, $ctr, $pos, $v ? ($imp - $p_imp) : null, $page_imp, $alt_kw)
        ));
        $n++;
    }

    update_option('seopc_generated_at', current_time('mysql'), false);
    update_option('seopc_post_count', $n, false);
    update_option('seopc_source', 'oauth', false);
    update_option('seopc_current_period', $start->format('Y-m-d') . '..' . $end->format('Y-m-d'), false);
    update_option('seopc_previous_period', $p_start->format('Y-m-d') . '..' . $p_end->format('Y-m-d'), false);
    update_option('seopc_last_error', '', false);
    return $n;
}

/* =========================================================================
 * 日次 cron
 * ========================================================================= */

register_activation_hook(__FILE__, function () {
    if (!wp_next_scheduled(SEOPC_CRON_HOOK)) {
        wp_schedule_event(time() + 300, 'daily', SEOPC_CRON_HOOK);
    }
});
register_deactivation_hook(__FILE__, function () {
    $ts = wp_next_scheduled(SEOPC_CRON_HOOK);
    if ($ts) {
        wp_unschedule_event($ts, SEOPC_CRON_HOOK);
    }
});

/* 接続済みなら cron の取りこぼしを毎リクエストで補修する（有効化時点で未接続だった場合の保険）。 */
add_action('init', function () {
    if (!seopc_get_token()) {
        return;
    }
    if (!wp_next_scheduled(SEOPC_CRON_HOOK)) {
        wp_schedule_event(time() + 300, 'daily', SEOPC_CRON_HOOK);
    }
});

add_action(SEOPC_CRON_HOOK, function () {
    if (!seopc_get_token()) {
        return; // 未接続なら何もしない（JSON 経路に任せる）
    }
    $r = seopc_sync_from_api();
    if (is_wp_error($r)) {
        update_option('seopc_last_error', 'daily sync: ' . $r->get_error_message(), false);
    }
});

/* =========================================================================
 * 設定画面（設定 > CTO-Server SEOアドバイザー）
 * ========================================================================= */

function seopc_settings_url()
{
    return admin_url('options-general.php?page=cto-server-seo-advisor');
}

add_action('admin_menu', function () {
    add_options_page('CTO-Server SEOアドバイザー', 'CTO-Server SEOアドバイザー', 'manage_options', 'cto-server-seo-advisor', 'seopc_render_settings');
});

add_action('admin_init', function () {
    register_setting('seopc_settings', SEOPC_OPT_RELAY, array(
        'type'              => 'string',
        'sanitize_callback' => function ($v) {
            $u = esc_url_raw(trim((string) $v));
            return $u === '' ? SEOPC_RELAY_DEFAULT : untrailingslashit($u);
        },
        'default'           => SEOPC_RELAY_DEFAULT,
    ));
    register_setting('seopc_settings', SEOPC_OPT_PROPERTY, array(
        'type'              => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => '',
    ));
    register_setting('seopc_settings', SEOPC_OPT_PERIOD, array(
        'type'              => 'integer',
        'sanitize_callback' => function ($v) {
            $n = (int) $v;
            return in_array($n, array(7, 28, 90), true) ? $n : SEOPC_PERIOD_DEFAULT;
        },
        'default'           => SEOPC_PERIOD_DEFAULT,
    ));
    register_setting('seopc_settings', SEOPC_OPT_COLWIDTH, array(
        'type'              => 'integer',
        'sanitize_callback' => function ($v) {
            $w = (int) $v;
            if ($w < 200) {
                $w = 200;
            }
            if ($w > 800) {
                $w = 800;
            }
            return $w;
        },
        'default'           => SEOPC_COLWIDTH_DEFAULT,
    ));
});

/**
 * 「今すぐ同期」処理。
 */
add_action('admin_post_seopc_sync_now', function () {
    if (!current_user_can('manage_options')) {
        wp_die('権限がありません。');
    }
    check_admin_referer('seopc_sync_now');
    $r = seopc_sync_from_api();
    if (is_wp_error($r)) {
        update_option('seopc_last_error', $r->get_error_message(), false);
        wp_safe_redirect(add_query_arg('seopc_msg', 'syncerr', seopc_settings_url()));
        exit;
    }
    wp_safe_redirect(add_query_arg('seopc_msg', 'synced', seopc_settings_url()));
    exit;
});

/**
 * 「接続解除」処理。
 */
add_action('admin_post_seopc_disconnect', function () {
    if (!current_user_can('manage_options')) {
        wp_die('権限がありません。');
    }
    check_admin_referer('seopc_disconnect');
    delete_option(SEOPC_OPT_TOKEN);
    wp_safe_redirect(add_query_arg('seopc_msg', 'disconnected', seopc_settings_url()));
    exit;
});

function seopc_render_settings()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $cred  = seopc_get_cred();
    $tok   = seopc_get_token();
    $prop  = seopc_property();
    $gen   = (string) get_option('seopc_generated_at', '');
    $err   = (string) get_option('seopc_last_error', '');
    $cnt   = (int) get_option('seopc_post_count', 0);
    $src   = (string) get_option('seopc_source', '');
    $cur   = (string) get_option('seopc_current_period', '');
    $prev  = (string) get_option('seopc_previous_period', '');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示用の読み取り専用パラメータ（状態変更なし）。
    $msg   = isset($_GET['seopc_msg']) ? sanitize_text_field(wp_unslash($_GET['seopc_msg'])) : '';

    $notices = array(
        'connected'    => array('success', 'Google と接続し、Search Console の指標を取得しました。'),
        'synced'       => array('success', '同期が完了しました。'),
        'disconnected' => array('info', '接続を解除しました（保存済みトークンを削除）。'),
        'nocred'       => array('error', 'OAuth クライアントID／シークレットが未設定です。先に入力して保存してください。'),
        'state'        => array('error', '認可状態の検証に失敗しました（state 不一致）。もう一度お試しください。'),
        'denied'       => array('error', 'Google 側で同意がキャンセルされました。'),
        'nocode'       => array('error', '認可コードを受け取れませんでした。'),
        'tokenerr'     => array('error', 'トークン取得に失敗しました。クライアントID／シークレットとリダイレクトURIを確認してください。'),
        'syncerr'      => array('error', '同期に失敗しました。下のエラー内容を確認してください。'),
    );

    echo '<div class="wrap"><h1>CTO-Server SEOアドバイザー</h1>';

    if ($msg !== '' && isset($notices[$msg])) {
        echo '<div class="notice notice-' . esc_attr($notices[$msg][0]) . ' is-dismissible"><p>'
            . esc_html($notices[$msg][1]) . '</p></div>';
    }

    // 接続状態
    echo '<h2>接続状態</h2><table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row">Google 接続</th><td>';
    if (!empty($tok['access_token'])) {
        echo '<strong style="color:#1a7f37">接続済み</strong>';
        if (!empty($tok['connected_at'])) {
            echo ' <span class="description">（' . esc_html($tok['connected_at']) . ' に接続）</span>';
        }
        if (empty($tok['refresh_token'])) {
            echo '<br><span style="color:#c62828">リフレッシュトークンがありません。期限切れ後に自動更新できません。再接続してください。</span>';
        }
    } else {
        echo '<strong style="color:#c62828">未接続</strong> <span class="description">（「Google と接続」を押してください）</span>';
    }
    echo '</td></tr>';

    echo '<tr><th scope="row">対象プロパティ</th><td><code>' . esc_html($prop) . '</code>';
    echo '<br><span class="description">Search Console に登録されているプロパティと完全に一致させてください（例: <code>https://example.com/</code> または <code>sc-domain:example.com</code>）。</span></td></tr>';

    echo '<tr><th scope="row">最終同期</th><td>';
    echo $gen !== '' ? esc_html($gen) : '<span class="description">未実行</span>';
    if ($cnt > 0) {
        echo ' <span class="description">（' . (int) $cnt . ' 件 / 経路: ' . esc_html($src !== '' ? $src : 'json') . '）</span>';
    }
    if ($cur !== '') {
        echo '<br><span class="description">当期: ' . esc_html($cur) . ' ／ 前期: ' . esc_html($prev) . '</span>';
    }
    echo '</td></tr>';

    if ($err !== '') {
        echo '<tr><th scope="row">直近のエラー</th><td><span style="color:#c62828">' . esc_html($err) . '</span></td></tr>';
    }
    echo '</tbody></table>';

    // OAuth 設定
    echo '<h2>接続設定</h2>';
    echo '<p>「Google と接続」を押すと、リダイレクト中継を経由して Google の同意画面が開きます。'
        . 'クライアントID／シークレットの入力は不要です（秘密情報はこのサイトに保存されません）。'
        . '取得したデータはこのサイトの投稿メタ情報として保存され、外部へ送信しません。</p>';

    echo '<form method="post" action="options.php">';
    settings_fields('seopc_settings');
    echo '<table class="form-table" role="presentation"><tbody>';
    echo '<tr><th scope="row"><label for="seopc_relay">中継エンドポイント</label></th><td>';
    echo '<input type="text" id="seopc_relay" class="regular-text" name="' . esc_attr(SEOPC_OPT_RELAY) . '" value="' . esc_attr(seopc_relay_base()) . '">';
    echo '<br><span class="description">通常は変更不要です（既定: <code>' . esc_html(SEOPC_RELAY_DEFAULT) . '</code>）。</span>';
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="seopc_prop">GSC プロパティ</label></th><td>';
    echo '<input type="text" id="seopc_prop" class="regular-text" name="' . esc_attr(SEOPC_OPT_PROPERTY) . '" value="' . esc_attr(get_option(SEOPC_OPT_PROPERTY, '')) . '" placeholder="' . esc_attr(untrailingslashit(home_url('/')) . '/') . '">';
    echo '<br><span class="description">空欄なら <code>' . esc_html(untrailingslashit(home_url('/')) . '/') . '</code> を使います。</span>';
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="seopc_period">計測期間</label></th><td>';
    echo '<select id="seopc_period" name="' . esc_attr(SEOPC_OPT_PERIOD) . '">';
    foreach (array(7 => '直近1週間（7日）', 28 => '直近4週間（28日）', 90 => '直近3か月（90日）') as $d => $label) {
        echo '<option value="' . (int) $d . '"' . selected(seopc_period_days(), $d, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';
    echo '<br><span class="description">保存後に「今すぐ同期」を押すと、新しい期間で取り直します（次回の自動更新でも反映されます）。</span>';
    echo '</td></tr>';
    echo '<tr><th scope="row"><label for="seopc_colwidth">一覧の列幅</label></th><td>';
    echo '<input type="number" id="seopc_colwidth" class="small-text" min="200" max="800" step="10" name="' . esc_attr(SEOPC_OPT_COLWIDTH) . '" value="' . (int) seopc_next_col_width() . '"> px';
    echo '<br><span class="description">投稿一覧の「ネクストアクション」列の幅です（200〜800px）。広げると省略されにくくなります。</span>';
    echo '</td></tr>';
    echo '</tbody></table>';
    submit_button('設定を保存');
    echo '</form>';

    // 操作
    echo '<h2>操作</h2><p>';
    $start_url = wp_nonce_url(admin_url('admin-post.php?action=seopc_oauth_start'), 'seopc_oauth_start');
    echo '<a href="' . esc_url($start_url) . '" class="button button-primary">Google と接続</a> ';

    $sync_url = wp_nonce_url(admin_url('admin-post.php?action=seopc_sync_now'), 'seopc_sync_now');
    echo '<a href="' . esc_url($sync_url) . '" class="button">今すぐ同期</a> ';

    if (!empty($tok['access_token'])) {
        $dis_url = wp_nonce_url(admin_url('admin-post.php?action=seopc_disconnect'), 'seopc_disconnect');
        echo '<a href="' . esc_url($dis_url) . '" class="button" onclick="return confirm(\'接続を解除します。よろしいですか？\');">接続解除</a>';
    }
    echo '</p>';

    echo '<h2>しくみ</h2><ul style="list-style:disc;margin-left:20px">';
    echo '<li>このプラグインは Search Console の<strong>読み取り専用</strong>スコープ（webmasters.readonly）だけを要求します。書き込み権限は取りません。</li>';
    echo '<li>取得したデータはこのサイトの投稿メタ情報として保存され、外部へ送信しません。</li>';
    echo '<li>指標は毎日 1 回（WordPress の cron）自動更新されます。</li>';
    echo '</ul>';

    echo '</div>';
}

/* =========================================================================
 * 旧経路: JSON 同期（自社4サイト運用の互換）
 * ========================================================================= */

/**
 * JSON を postmeta へ同期する（mtime が変わったときだけ実行）。
 *
 * @return int|false 同期した記事数 / 実行しなかった場合は false
 */
function seopc_sync()
{
    $file = seopc_data_file();
    if (!is_readable($file)) {
        // JSON 経路は任意機能（省略可能）。ファイル不在は異常ではないためエラーを記録しない。
        return false;
    }

    $mtime = (int) filemtime($file);
    if ($mtime === (int) get_option('seopc_synced_mtime', 0)) {
        return false;
    }

    $raw  = file_get_contents($file);
    $json = json_decode($raw, true);
    if (!is_array($json) || empty($json['posts']) || !is_array($json['posts'])) {
        update_option('seopc_last_error', 'invalid json', false);
        return false;
    }

    // 誤配置防止: JSON の site ホストと WP の home ホストを比較（スキーム差は許容）
    $host_json = wp_parse_url((string) ($json['site'] ?? ''), PHP_URL_HOST);
    $host_home = wp_parse_url(home_url('/'), PHP_URL_HOST);
    if ($host_json && $host_home && strcasecmp($host_json, $host_home) !== 0) {
        update_option('seopc_last_error', 'host mismatch: json=' . $host_json . ' wp=' . $host_home, false);
        return false;
    }
    update_option('seopc_last_error', '', false);

    $n = 0;
    foreach ($json['posts'] as $p) {
        $id = isset($p['id']) ? (int) $p['id'] : 0;
        if ($id <= 0) {
            continue;
        }
        $pos  = (isset($p['position']) && $p['position'] !== null) ? (float) $p['position'] : '';
        $dpos = (isset($p['d_position']) && $p['d_position'] !== null) ? (float) $p['d_position'] : '';

        update_post_meta($id, SEOPC_META_PREFIX . 'impressions', (int) ($p['impressions'] ?? 0));
        update_post_meta($id, SEOPC_META_PREFIX . 'clicks', (int) ($p['clicks'] ?? 0));
        update_post_meta($id, SEOPC_META_PREFIX . 'ctr', (float) ($p['ctr'] ?? 0));
        update_post_meta($id, SEOPC_META_PREFIX . 'position', $pos);
        update_post_meta($id, SEOPC_META_PREFIX . 'd_impressions', (int) ($p['d_impressions'] ?? 0));
        update_post_meta($id, SEOPC_META_PREFIX . 'd_clicks', (int) ($p['d_clicks'] ?? 0));
        update_post_meta($id, SEOPC_META_PREFIX . 'd_ctr', (float) ($p['d_ctr'] ?? 0));
        update_post_meta($id, SEOPC_META_PREFIX . 'd_position', $dpos);
        update_post_meta($id, SEOPC_META_PREFIX . 'focus_kw', sanitize_text_field((string) ($p['focus_kw'] ?? '')));
        update_post_meta($id, SEOPC_META_PREFIX . 'focus_src', sanitize_key((string) ($p['focus_src'] ?? '')));
        update_post_meta($id, SEOPC_META_PREFIX . 'next_line', sanitize_text_field((string) ($p['next_line'] ?? '')));
        $n++;
    }

    update_option('seopc_synced_mtime', $mtime, false);
    update_option('seopc_generated_at', sanitize_text_field((string) ($json['generated_at'] ?? '')), false);
    update_option('seopc_post_count', $n, false);
    update_option('seopc_source', 'json', false);
    return $n;
}
add_action('admin_init', function () {
    // JSON 経路が用意されている場合のみ同期する（新規インストールでは何もしない）。
    if (is_readable(seopc_data_file())) {
        seopc_sync();
    }
});

/**
 * 手動同期（管理画面のクエリ ?seopc_sync=1）。JSON 経路の再読込。
 */
add_action('admin_init', function () {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_GET['seopc_sync'])) {
        // 状態を変更する操作のため nonce を検証する（不一致なら静かに何もしない）。
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, 'seopc_sync_query')) {
            return;
        }
        delete_option('seopc_synced_mtime');
        $n = seopc_sync();
        add_action('admin_notices', function () use ($n) {
            $msg = ($n === false) ? '同期しませんでした（データ未生成またはJSON不正）' : ('SEO指標を ' . (int) $n . ' 件同期しました');
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($msg) . '</p></div>';
        });
    }
});

/**
 * 変化量の HTML を返す（一覧用）。
 *
 * @param mixed  $delta            差分（null/'' はデータなし）
 * @param string $kind             'num' | 'pt' | 'pos'
 * @param bool   $lower_is_better  順位のように「マイナスが改善」のとき true
 */
function seopc_delta_html($delta, $kind = 'num', $lower_is_better = false)
{
    if ($delta === '' || $delta === null) {
        return '<span class="seopc-flat">&mdash;</span>';
    }
    $d = (float) $delta;
    if (abs($d) < 0.05) {
        return '<span class="seopc-flat">&plusmn;0</span>';
    }
    $good  = $lower_is_better ? ($d < 0) : ($d > 0);
    $cls   = $good ? 'seopc-up' : 'seopc-down';
    $arrow = ($d > 0) ? '&uarr;' : '&darr;';
    $a     = abs($d);
    if ($kind === 'pt') {
        $txt = number_format($a, 2) . 'pt';
    } elseif ($kind === 'pos') {
        $txt = number_format($a, 1);
    } else {
        $txt = number_format($a);
    }
    return '<span class="' . $cls . '">' . $arrow . $txt . '</span>';
}

/**
 * 変化量のテキストを返す（編集画面のメタボックス用）。
 *
 * @param mixed  $delta
 * @param string $kind             'num' | 'pt' | 'pos'
 * @param bool   $lower_is_better
 * @return array{text:string,state:string}  state は 'up'(改善) / 'down'(悪化) / 'flat'
 */
function seopc_delta_text($delta, $kind = 'num', $lower_is_better = false)
{
    if ($delta === '' || $delta === null) {
        return array('text' => '—', 'state' => 'flat');
    }
    $d = (float) $delta;
    if (abs($d) < 0.05) {
        return array('text' => '±0', 'state' => 'flat');
    }
    $good  = $lower_is_better ? ($d < 0) : ($d > 0);
    $arrow = ($d > 0) ? '↑' : '↓';
    $a     = abs($d);
    if ($kind === 'pt') {
        $txt = number_format($a, 2) . 'pt';
    } elseif ($kind === 'pos') {
        $txt = number_format($a, 1);
    } else {
        $txt = number_format($a);
    }
    return array('text' => $arrow . $txt, 'state' => $good ? 'up' : 'down');
}

/**
 * 列を追加する。
 *   - SEO4列（表示回数・クリック・CTR・掲載順位）はタイトル直後
 *   - フォーカスフレーズ／ネクストアクションは末尾（既定非表示）
 */
add_filter('manage_posts_columns', function ($columns) {
    $out = array();
    foreach ($columns as $key => $label) {
        $out[$key] = $label;
        if ($key === 'title') {
            $out['seopc_impressions'] = '表示回数';
            $out['seopc_clicks']      = 'クリック';
            $out['seopc_ctr']         = 'CTR';
            $out['seopc_position']    = '掲載順位';
        }
    }
    // 既定では隠すが、「表示設定」から出せるよう列定義は残す（末尾に配置）
    $out['seopc_focus_kw']  = 'フォーカスフレーズ';
    $out['seopc_next_line'] = 'ネクストアクション';
    return $out;
});

/**
 * フォーカスフレーズ／ネクストアクションを既定で非表示にする。
 * （ユーザーが「表示設定」で明示的にONにした場合はその設定が優先される）
 */
add_filter('default_hidden_columns', function ($hidden, $screen) {
    if (!$screen || $screen->id !== 'edit-post') {
        return $hidden;
    }
    foreach (array('seopc_focus_kw', 'seopc_next_line') as $col) {
        if (!in_array($col, $hidden, true)) {
            $hidden[] = $col;
        }
    }
    return $hidden;
}, 10, 2);

/**
 * 列の中身を描画する。
 */
add_action('manage_posts_custom_column', function ($column, $post_id) {
    switch ($column) {
        case 'seopc_impressions':
            $v = (int) get_post_meta($post_id, SEOPC_META_PREFIX . 'impressions', true);
            $d = get_post_meta($post_id, SEOPC_META_PREFIX . 'd_impressions', true);
            echo esc_html(number_format_i18n($v));
            echo ' ' . seopc_delta_html($d, 'num', false); // phpcs:ignore WordPress.Security.EscapeOutput
            break;

        case 'seopc_clicks':
            $v = (int) get_post_meta($post_id, SEOPC_META_PREFIX . 'clicks', true);
            $d = get_post_meta($post_id, SEOPC_META_PREFIX . 'd_clicks', true);
            echo esc_html(number_format_i18n($v));
            echo ' ' . seopc_delta_html($d, 'num', false); // phpcs:ignore WordPress.Security.EscapeOutput
            break;

        case 'seopc_ctr':
            $v = (float) get_post_meta($post_id, SEOPC_META_PREFIX . 'ctr', true);
            $d = get_post_meta($post_id, SEOPC_META_PREFIX . 'd_ctr', true);
            echo esc_html(number_format($v, 2) . '%');
            echo ' ' . seopc_delta_html($d, 'pt', false); // phpcs:ignore WordPress.Security.EscapeOutput
            break;

        case 'seopc_position':
            $raw = get_post_meta($post_id, SEOPC_META_PREFIX . 'position', true);
            if ($raw === '' || $raw === null) {
                echo '<span class="seopc-flat">&mdash;</span>';
            } else {
                echo esc_html(number_format((float) $raw, 1) . '位');
                $d = get_post_meta($post_id, SEOPC_META_PREFIX . 'd_position', true);
                echo ' ' . seopc_delta_html($d, 'pos', true); // phpcs:ignore WordPress.Security.EscapeOutput
            }
            break;

        case 'seopc_focus_kw':
            $kw  = (string) get_post_meta($post_id, SEOPC_META_PREFIX . 'focus_kw', true);
            $src = (string) get_post_meta($post_id, SEOPC_META_PREFIX . 'focus_src', true);
            if ($kw === '') {
                echo '<span class="seopc-flat">（未設定）</span>';
                break;
            }
            echo esc_html($kw);
            if ($src === 'manual') {
                echo '<span class="seopc-badge manual">手動</span>';
            } elseif ($src !== '') {
                echo '<span class="seopc-badge auto">自動</span>';
            }
            break;

        case 'seopc_next_line':
            $line = (string) get_post_meta($post_id, SEOPC_META_PREFIX . 'next_line', true);
            if ($line === '') {
                echo '<span class="seopc-flat">&mdash;</span>';
                break;
            }
            echo '<span class="seopc-next" title="' . esc_attr($line) . '">' . esc_html($line) . '</span>';
            break;
    }
}, 10, 2);

/**
 * ソート可能列として登録する。
 */
add_filter('manage_edit-post_sortable_columns', function ($cols) {
    $cols['seopc_impressions'] = SEOPC_META_PREFIX . 'impressions';
    $cols['seopc_clicks']      = SEOPC_META_PREFIX . 'clicks';
    $cols['seopc_ctr']         = SEOPC_META_PREFIX . 'ctr';
    $cols['seopc_position']    = SEOPC_META_PREFIX . 'position';
    return $cols;
});

/**
 * 指標列でのソートを実装する（LEFT JOIN で指標なし記事も残す）。
 */
add_filter('posts_clauses', function ($clauses, $q) {
    global $wpdb;

    if (!is_admin() || !$q->is_main_query()) {
        return $clauses;
    }

    $ob  = $q->get('orderby');
    $map = array(
        SEOPC_META_PREFIX . 'impressions' => 'seopc_imp',
        SEOPC_META_PREFIX . 'clicks'      => 'seopc_clk',
        SEOPC_META_PREFIX . 'ctr'         => 'seopc_ctr',
        SEOPC_META_PREFIX . 'position'    => 'seopc_pos',
    );
    if (!is_string($ob) || !isset($map[$ob])) {
        return $clauses;
    }

    $alias = $map[$ob];
    $dir   = (strtoupper((string) $q->get('order')) === 'ASC') ? 'ASC' : 'DESC';

    $clauses['join'] .= $wpdb->prepare(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $alias は固定の別名配列 $map の値のみ。meta_key の値は %s で渡す。
        " LEFT JOIN {$wpdb->postmeta} {$alias} ON ({$wpdb->posts}.ID = {$alias}.post_id AND {$alias}.meta_key = %s) ",
        $ob
    );
    // 空文字は NULL 扱いになるよう NULLIF を使う（未計測が先頭/末尾に固まるのを防ぐ）
    $clauses['orderby'] = "CAST(NULLIF({$alias}.meta_value,'') AS DECIMAL(10,3)) {$dir}, {$wpdb->posts}.post_date DESC";
    return $clauses;
}, 10, 2);

/**
 * 管理画面の見た目（一覧）。
 */
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook === 'edit.php') {
        $next_w = seopc_next_col_width();
        $text_w = max(50, $next_w - 10);
        wp_register_style('seopc-admin-list', false, array(), SEOPC_VERSION);
        wp_enqueue_style('seopc-admin-list');
        wp_add_inline_style('seopc-admin-list',
            '.column-seopc_impressions,.column-seopc_clicks,.column-seopc_ctr,.column-seopc_position{width:104px}'
            . '.column-seopc_focus_kw{width:180px}'
            . '.column-seopc_next_line{width:' . (int) $next_w . 'px}'
            . '.seopc-up{color:#1a7f37;font-weight:600;white-space:nowrap}'
            . '.seopc-down{color:#c62828;font-weight:600;white-space:nowrap}'
            . '.seopc-flat{color:#888;white-space:nowrap}'
            . '.seopc-badge{display:inline-block;font-size:10px;line-height:1.6;padding:0 5px;border-radius:8px;background:#eef0fb;color:#22306b;margin-left:4px;vertical-align:middle}'
            . '.seopc-badge.auto{background:#e8f5e9;color:#1b5e20}'
            . '.seopc-next{color:#333;display:block;max-width:' . (int) $text_w . 'px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
        );
        return;
    }
    if ($hook === 'post.php' || $hook === 'post-new.php') {
        wp_register_style('seopc-admin-metabox', false, array(), SEOPC_VERSION);
        wp_enqueue_style('seopc-admin-metabox');
        wp_add_inline_style('seopc-admin-metabox',
            '.seopc-mb table{width:100%;border-collapse:collapse}'
            . '.seopc-mb th{text-align:left;font-weight:600;color:#50575e;padding:4px 0;width:42%}'
            . '.seopc-mb td{padding:4px 0}'
            . '.seopc-mb .seopc-mb-next{margin-top:8px;padding:8px 10px;background:#eef2ff;border-left:4px solid #3b5bdb;border-radius:3px;line-height:1.6}'
            . '.seopc-mb .seopc-mb-gen{margin-top:8px;color:#777;font-size:11px}'
            . '.seopc-mb .seopc-mb-none{color:#888}'
        );
    }
});

/**
 * 投稿編集画面の「SEO指標」メタボックス。
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'seopc_metrics',
        'SEO指標（Search Console / 直近' . (int) seopc_period_days() . '日）',
        'seopc_render_metabox',
        'post',
        'side',
        'high'
    );
});

/**
 * メタボックスの中身を描画する（読み取り専用。値は同期処理が更新）。
 *
 * @param WP_Post $post
 */
function seopc_render_metabox($post)
{
    $id = (int) $post->ID;

    $kw   = (string) get_post_meta($id, SEOPC_META_PREFIX . 'focus_kw', true);
    $src  = (string) get_post_meta($id, SEOPC_META_PREFIX . 'focus_src', true);
    $line = (string) get_post_meta($id, SEOPC_META_PREFIX . 'next_line', true);

    $imp  = (int) get_post_meta($id, SEOPC_META_PREFIX . 'impressions', true);
    $clk  = (int) get_post_meta($id, SEOPC_META_PREFIX . 'clicks', true);
    $ctr  = (float) get_post_meta($id, SEOPC_META_PREFIX . 'ctr', true);
    $pos  = get_post_meta($id, SEOPC_META_PREFIX . 'position', true);

    $d_imp = get_post_meta($id, SEOPC_META_PREFIX . 'd_impressions', true);
    $d_clk = get_post_meta($id, SEOPC_META_PREFIX . 'd_clicks', true);
    $d_ctr = get_post_meta($id, SEOPC_META_PREFIX . 'd_ctr', true);
    $d_pos = get_post_meta($id, SEOPC_META_PREFIX . 'd_position', true);

    $gen = (string) get_option('seopc_generated_at', '');

    $color = array('up' => '#1a7f37', 'down' => '#c62828', 'flat' => '#888');
    $badge = static function ($delta, $kind, $lower) use ($color) {
        $r = seopc_delta_text($delta, $kind, $lower);
        return '<span style="color:' . $color[$r['state']] . ';font-weight:600;white-space:nowrap">' . esc_html($r['text']) . '</span>';
    };


    echo '<div class="seopc-mb">';

    echo '<table><tbody>';
    echo '<tr><th>フォーカスフレーズ</th><td>';
    if ($kw === '') {
        echo '<span class="seopc-mb-none">（未設定）</span>';
    } else {
        echo esc_html($kw);
        if ($src === 'manual') {
            echo ' <span style="font-size:10px;background:#eef0fb;color:#22306b;padding:0 5px;border-radius:8px">手動</span>';
        } elseif ($src !== '') {
            echo ' <span style="font-size:10px;background:#e8f5e9;color:#1b5e20;padding:0 5px;border-radius:8px">自動</span>';
        }
    }
    echo '</td></tr>';

    echo '<tr><th>掲載順位</th><td>';
    if ($pos === '' || $pos === null) {
        echo '<span class="seopc-mb-none">—</span>';
    } else {
        echo esc_html(number_format((float) $pos, 1) . '位') . ' ' . $badge($d_pos, 'pos', true); // phpcs:ignore WordPress.Security.EscapeOutput
    }
    echo '</td></tr>';

    echo '<tr><th>表示回数</th><td>' . esc_html(number_format_i18n($imp)) . ' ' . $badge($d_imp, 'num', false) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
    echo '<tr><th>クリック数</th><td>' . esc_html(number_format_i18n($clk)) . ' ' . $badge($d_clk, 'num', false) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
    echo '<tr><th>CTR</th><td>' . esc_html(number_format($ctr, 2) . '%') . ' ' . $badge($d_ctr, 'pt', false) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
    echo '</tbody></table>';

    echo '<div class="seopc-mb-next"><strong>ネクストアクション</strong><br>';
    if ($line === '') {
        echo '<span class="seopc-mb-none">（判定なし：GSCに表示実績が無い記事）</span>';
    } else {
        echo esc_html($line);
    }
    echo '</div>';

    if ($gen !== '') {
        echo '<div class="seopc-mb-gen">データ生成: ' . esc_html($gen) . '</div>';
    }

    echo '</div>';
}

/**
 * データ最終生成時刻を一覧上部に表示する（鮮度が分かるように）。
 */
add_action('admin_notices', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->id !== 'edit-post') {
        return;
    }
    $gen = (string) get_option('seopc_generated_at', '');
    $err = (string) get_option('seopc_last_error', '');
    if ($gen === '' && $err === '') {
        return;
    }
    if ($err !== '') {
        echo '<div class="notice notice-warning"><p>SEO指標: ' . esc_html($err) . '</p></div>';
        return;
    }
    echo '<div class="notice notice-info is-dismissible"><p>SEO指標のデータ生成時刻: <strong>' . esc_html($gen) . '</strong></p></div>';
});
