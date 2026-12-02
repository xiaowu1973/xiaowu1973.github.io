<?php
/**
 * TVBox 接口编辑器 —— PHP 自托管后端（单文件）
 *
 * 适配 https://bjq.catvod.site/TVBox 前端（配置编辑器 / 猫影视 JSON 编辑器）。
 * 无需数据库、无需框架；依赖：PHP 7.4+、openssl、json；打包下载另需 zip 扩展，抓取优先用 curl（没有则用 allow_url_fopen）。
 *
 * 部署方式：把本文件与 index.html、config.js、assets/ 一起丢进任意 PHP 主机即可。
 * 前后端分离（例如前端放 GitHub Pages）时，把 config.js 里的 TVBOX_API_BASE 指到本文件完整地址。
 *
 * 路由：index.php?action=encrypt 这类形式；也兼容 PATH_INFO（/TVBox接口编辑器.php/encrypt）。
 *
 * 免责声明：仅供自用学习；请勿用于传播违规内容。
 */

// ======================= 配置 =======================

/** 默认 AES 密钥（与原站一致；"解密端无需配置 pk" 即用此密钥） */
const DEFAULT_AES_KEY = '1234567890123456';

/** 是否允许抓取内网 / 保留地址（公网部署请保持 false，避免被当作 SSRF 跳板） */
const ALLOW_PRIVATE_FETCH = false;

/** 单次抓取超时（秒） */
const FETCH_TIMEOUT = 30;

/** 打包下载：单个资源最大字节数、总字节数上限 */
const PACK_MAX_FILE = 100 * 1024 * 1024;
const PACK_MAX_TOTAL = 512 * 1024 * 1024;

/** 抓取时使用的 UA */
const FETCH_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

/**
 * 站点文案配置（与原站 /api/site-config 一致，base64 存放，避免转义问题）。
 * 想改标题、页脚、按钮可见性，直接改这段 JSON 后重新 base64 即可。
 */
const SITE_CONFIG_B64 = 'eyJ0aXRsZSI6IlRWQm94IOaOpeWPo+e8lui+keWZqCIsInN1YnRpdGxlIjoi5YWz5rOo5YWs5LyX5Y+344CM6IKl54yr5o2h5ryP44CNIiwiY2FjaGVTZWFyY2hNYXhSZXN1bHRzIjoyLCJjYWNoZU9wdGlvbnMiOnsibWF4U2VhcmNoUmVzdWx0cyI6MiwibWF4S2V5d29yZExlbmd0aCI6NjQsIm1heEVudHJpZXMiOjUwMCwibWF4RGF5cyI6MzAsImludGVyZmFjZUNhY2hlVHRsSG91cnMiOjIsInZhbGlkYXRpb25DYWNoZVR0bEhvdXJzIjoyfSwiaW50ZXJmYWNlU291cmNlcyI6W10sImJvdHRvbUNvbnRlbnQiOiLCqSAyMDI0LTIwMjYg6IKl54yr5bel5YW3566xIEFsbCBSaWdodHMgUmVzZXJ2ZWQ8YnI+PGEgaHJlZj1cImh0dHBzOi8vbXAud2VpeGluLnFxLmNvbS9zLzE1dG1RejM5VTFoSElSV3E4TERjZFFcIiB0YXJnZXQ9XCJfYmxhbmtcIiByZWw9XCJub29wZW5lclwiPuaIkeimgeWPjemmiDwvYT4iLCJ0b29sYmFyQnV0dG9ucyI6W3siaWQiOiJ2aXN1YWwiLCJsYWJlbCI6IuWPr+inhiIsImNvbG9yIjoiI2ZmMDAwMCIsInZpc2libGUiOnRydWV9LHsiaWQiOiJzb3VyY2UiLCJsYWJlbCI6Iua6kOeggSIsImNvbG9yIjoiI2FmYjEzNSIsInZpc2libGUiOnRydWV9LHsiaWQiOiJtdWx0aVJlcG8iLCJsYWJlbCI6IuWKoOi9veWkmuS7kyIsImNvbG9yIjoiIzJiNmJhNiIsInZpc2libGUiOmZhbHNlfSx7ImlkIjoibWFrZU11bHRpUmVwbyIsImxhYmVsIjoi5Yi25L2c5aSa5LuT5o6l5Y+jIiwiY29sb3IiOiIjN2MzYWVkIiwidmlzaWJsZSI6ZmFsc2V9LHsiaWQiOiJjYWNoZVNlYXJjaCIsImxhYmVsIjoi5pCc57Si5Y6G5Y+y5o6l5Y+jIiwiY29sb3IiOiIjNWY2MzY4IiwidmlzaWJsZSI6ZmFsc2V9LHsiaWQiOiJjb3B5IiwibGFiZWwiOiLlpI3liLYiLCJjb2xvciI6IiMzNDhjYjIiLCJ2aXNpYmxlIjp0cnVlfSx7ImlkIjoiY2xlYXIiLCJsYWJlbCI6Iua4heepuiIsImNvbG9yIjoiIzVmNjM2OCIsInZpc2libGUiOnRydWV9LHsiaWQiOiJzYXZlIiwibGFiZWwiOiLkv53lrZgiLCJjb2xvciI6IiMzNGE4NTMiLCJ2aXNpYmxlIjp0cnVlfSx7ImlkIjoiY29uZmlnVG9JbWFnZSIsImxhYmVsIjoi6YWN572u6L2s5Zu+54mHIiwiY29sb3IiOiIjZjlhYjAwIiwidmlzaWJsZSI6dHJ1ZX0seyJpZCI6ImltYWdlRXh0cmFjdCIsImxhYmVsIjoi5Zu+54mH6L2s5Luj56CBIiwiY29sb3IiOiIjMmI2YmE2IiwidmlzaWJsZSI6dHJ1ZX0seyJpZCI6ImRlY3J5cHRVcGxvYWQiLCJsYWJlbCI6IuS4iuS8oOWKoOWvhuaWh+S7tiIsImNvbG9yIjoiI2E0NzdhYyIsInZpc2libGUiOnRydWV9LHsiaWQiOiJkb3dubG9hZEpzb24iLCJsYWJlbCI6IuS4i+i9vWpzb24iLCJjb2xvciI6IiM1ZjYzNjgiLCJ2aXNpYmxlIjp0cnVlfSx7ImlkIjoiZG93bmxvYWRKYXIiLCJsYWJlbCI6IuS4i+i9vWphciIsImNvbG9yIjoiIzVmNjM2OCIsInZpc2libGUiOnRydWV9LHsiaWQiOiJkb3dubG9hZExvY2FsUGFjayIsImxhYmVsIjoi5LiL6L295pys5Zyw5YyFIiwiY29sb3IiOiIjNWY2MzY4IiwidmlzaWJsZSI6dHJ1ZX0seyJpZCI6InZhbGlkYXRlU2l0ZXMiLCJsYWJlbCI6IuajgOa1i+aOpeWPoyIsImNvbG9yIjoiIzBkOTQ4OCIsInZpc2libGUiOmZhbHNlfSx7ImlkIjoidXBsb2FkQ29uZmlnIiwibGFiZWwiOiLkuIrkvKDphY3nva4iLCJjb2xvciI6IiMwZWE1ZTkiLCJ2aXNpYmxlIjpmYWxzZX0seyJpZCI6ImRlY3J5cHRUb29sIiwibGFiZWwiOiLop6Plr4blt6XlhbciLCJjb2xvciI6IiM1ZjYzNjgiLCJ2aXNpYmxlIjpmYWxzZSwidXJsIjoiaHR0cHM6Ly9qbS5uMTMuY2x1Yi8ifV0sImRlY3J5cHRBcGlPcHRpb25zIjp7InJld3JpdGVGaXJzdFNpdGVOYW1lIjpmYWxzZSwiZmlyc3RTaXRlRGlzcGxheU5hbWUiOiIiLCJzdHJpcEptTG9nbyI6ZmFsc2V9fQ==';

// ======================= 基础工具 =======================

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/** 输出 JSON */
function json_out($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 输出失败 */
function json_fail($msg, $status = 200)
{
    json_out(['ok' => false, 'msg' => $msg, 'error' => $msg], $status);
}

/** 读取 JSON 请求体 */
function request_body()
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $body = [];
        return $body;
    }
    $parsed = json_decode($raw, true);
    $body = is_array($parsed) ? $parsed : [];
    return $body;
}

/** 解析路由：返回 [action, params] */
function resolve_route()
{
    $raw = '';
    $rawParams = null;

    // 关键：从「未解码」的 QUERY_STRING 里取 action，避免把多仓 URL 里的 & 二次解码拆坏
    // 前端形如：TVBox接口编辑器.php?action=/multi-repo?url=https%3A%2F%2F...
    $qs = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
    if ($qs !== '' && preg_match('/(?:^|&)(?:action|route)=([^&]*)/', $qs, $m)) {
        $raw = $m[1];
    } elseif (!empty($_SERVER['PATH_INFO'])) {
        $raw = (string) $_SERVER['PATH_INFO'];
    } elseif (!empty($_SERVER['ORIG_PATH_INFO'])) {
        $raw = (string) $_SERVER['ORIG_PATH_INFO'];
    } else {
        // 兼容把 /api/xxx 重写到本文件（.htaccess / nginx）
        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if ($script !== '' && strpos($uri, $script) === 0) {
            $raw = substr($uri, strlen($script));
        } elseif (preg_match('~/api/(.+)$~', $uri, $mm)) {
            $raw = $mm[1];
        }
    }

    $params = [];

    // 拆出尾随查询参数：".../multi-repo?url=xxx"
    $pos = strpos($raw, '?');
    if ($pos !== false) {
        $rawParams = substr($raw, $pos + 1);
        $raw = substr($raw, 0, $pos);
    }

    if ($rawParams !== null) {
        // 这里的 $rawParams 仍是「一次编码」的原始串，parse_str 会正确解码一次
        parse_str($rawParams, $params);
        $raw = rawurldecode($raw);
    } else {
        $raw = rawurldecode($raw);
    }

    return [trim($raw, '/'), $params];
}

/** 取参数：先看解析出的 params，再看查询串，再看 JSON body */
function input_param($params, $name, $default = null)
{
    if (isset($params[$name])) {
        return $params[$name];
    }
    if (isset($_GET[$name])) {
        return $_GET[$name];
    }
    $body = request_body();
    if (isset($body[$name])) {
        return $body[$name];
    }
    return $default;
}

// ======================= 加解密 =======================

/** 字符长度（mbstring 可选，缺失时退回按 UTF-8 字符数粗算） */
function mb_strlen_safe($s)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    $n = preg_match_all('/./us', $s, $m);
    return $n === false ? strlen($s) : $n;
}

/** 由密码派生 16 字节密钥：右侧补 '0' 到 16 位（与原站 AES.ECB 约定一致） */
function key_from_pwd($pwd)
{
    $pwd = (string) $pwd;
    if ($pwd === '') {
        return DEFAULT_AES_KEY;
    }
    return substr(str_pad($pwd, 16, '0', STR_PAD_RIGHT), 0, 16);
}

/** AES-128-ECB / PKCS7 加密，返回小写 hex */
function aes_encrypt_hex($plain, $key)
{
    $out = openssl_encrypt($plain, 'aes-128-ecb', $key, OPENSSL_RAW_DATA);
    return $out === false ? null : bin2hex($out);
}

/** AES-128-ECB / PKCS7 解密，输入 hex；失败返回 null */
function aes_decrypt_hex($hex, $key)
{
    $hex = trim((string) $hex);
    if ($hex === '' || strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
        return null;
    }
    $raw = hex2bin($hex);
    if ($raw === false || $raw === '' || strlen($raw) % 16 !== 0) {
        return null;
    }
    $out = @openssl_decrypt($raw, 'aes-128-ecb', $key, OPENSSL_RAW_DATA);
    if ($out === false) {
        return null;
    }
    return $out;
}

/** 判断文本是否像十六进制密文 */
function looks_like_cipher($text)
{
    $text = trim((string) $text);
    if ($text === '' || strlen($text) % 2 !== 0) {
        return false;
    }
    return (bool) preg_match('/^[0-9a-fA-F]+$/', $text);
}

/**
 * 解一段内容（与原站 /api/decrypt* 的行为保持一致）：
 *  - 本身就是合法 JSON（对象/数组）→ 视为明文，原样返回
 *  - 否则当作 hex 密文解密，失败即报错
 */
function decrypt_content($content, $key)
{
    $text = trim((string) $content);
    if ($text === '') {
        return ['ok' => false, 'plain' => null, 'encrypted' => false];
    }

    // 明文：能解析成 JSON 对象/数组
    if (json_decode_lenient($text) !== null) {
        return ['ok' => true, 'plain' => $text, 'encrypted' => false];
    }

    // 密文
    $plain = looks_like_cipher($text) ? aes_decrypt_hex($text, $key) : null;
    if ($plain === null) {
        return ['ok' => false, 'plain' => null, 'encrypted' => true];
    }
    return ['ok' => true, 'plain' => $plain, 'encrypted' => true];
}

/** 从 "http://x.json;pk;密码" 中拆出地址与密码 */
function split_pk($url)
{
    $url = trim((string) $url);
    $needle = ';pk;';
    $pos = strrpos($url, $needle);
    if ($pos === false) {
        return [$url, null];
    }
    $clean = substr($url, 0, $pos);
    $pwd = substr($url, $pos + strlen($needle));
    return [$clean, $pwd];
}

/** 判断文本是否为 JSON */
function looks_like_json($text)
{
    $text = trim((string) $text);
    if ($text === '') {
        return false;
    }
    $first = $text[0];
    if ($first !== '{' && $first !== '[') {
        return false;
    }
    json_decode($text);
    return json_last_error() === JSON_ERROR_NONE;
}

/**
 * 宽松解析 JSON：有些接口会在正常 JSON 后面追加广告 HTML / 注释，
 * 这里先直接解析，失败则截取第一个完整的 JSON 值再解析。
 */
function json_decode_lenient($text)
{
    $text = (string) $text;
    // 去 BOM
    if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
        $text = substr($text, 3);
    }
    $text = trim($text);
    if ($text === '') {
        return null;
    }

    $direct = json_decode($text, true);
    if (is_array($direct)) {
        return $direct;
    }

    $len = strlen($text);
    $start = -1;
    for ($i = 0; $i < $len; $i++) {
        if ($text[$i] === '{' || $text[$i] === '[') {
            $start = $i;
            break;
        }
    }
    if ($start < 0) {
        return null;
    }

    $depth = 0;
    $inString = false;
    $escaped = false;
    for ($i = $start; $i < $len; $i++) {
        $ch = $text[$i];
        if ($inString) {
            if ($escaped) {
                $escaped = false;
            } elseif ($ch === '\\') {
                $escaped = true;
            } elseif ($ch === '"') {
                $inString = false;
            }
            continue;
        }
        if ($ch === '"') {
            $inString = true;
        } elseif ($ch === '{' || $ch === '[') {
            $depth++;
        } elseif ($ch === '}' || $ch === ']') {
            $depth--;
            if ($depth === 0) {
                $slice = substr($text, $start, $i - $start + 1);
                $parsed = json_decode($slice, true);
                return is_array($parsed) ? $parsed : null;
            }
        }
    }
    return null;
}

// ======================= HTTP 抓取 =======================

/** 简单 SSRF 防护 */
function assert_public_url($url)
{
    $parts = parse_url($url);
    if (!$parts || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower($parts['scheme'] ?? '');
    if ($scheme !== 'http' && $scheme !== 'https') {
        return false;
    }
    if (ALLOW_PRIVATE_FETCH) {
        return true;
    }
    $host = $parts['host'];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips = [$host];
    } else {
        $ips = gethostbynamel($host);
        if (!$ips) {
            return false;
        }
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

/**
 * GET 抓取：返回 ['ok'=>bool, 'body'=>string, 'status'=>int, 'type'=>string, 'error'=>string]
 */
function http_get($url, $maxBytes = PACK_MAX_FILE)
{
    $url = trim((string) $url);
    if ($url === '' || !preg_match('~^https?://~i', $url)) {
        return ['ok' => false, 'body' => '', 'status' => 0, 'type' => '', 'error' => '地址必须以 http(s):// 开头'];
    }
    if (!assert_public_url($url)) {
        return ['ok' => false, 'body' => '', 'status' => 0, 'type' => '', 'error' => '地址不可访问（内网/保留地址或无法解析）'];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => FETCH_TIMEOUT,
            CURLOPT_USERAGENT => FETCH_UA,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_BUFFERSIZE => 65536,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $downTotal, $downNow) use ($maxBytes) {
                return ($downNow > $maxBytes) ? 1 : 0;
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'body' => '', 'status' => $status, 'type' => $ctype, 'error' => $err ?: '请求失败'];
        }
        if ($status >= 400) {
            return ['ok' => false, 'body' => (string) $body, 'status' => $status, 'type' => $ctype, 'error' => 'HTTP ' . $status];
        }
        return ['ok' => true, 'body' => (string) $body, 'status' => $status, 'type' => $ctype, 'error' => ''];
    }

    // 没有 curl 时用 stream
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => 'User-Agent: ' . FETCH_UA . "\r\nAccept: */*\r\n",
            'timeout' => FETCH_TIMEOUT,
            'follow_location' => 1,
            'max_redirects' => 5,
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $body = @file_get_contents($url, false, $ctx, 0, $maxBytes);
    if ($body === false) {
        return ['ok' => false, 'body' => '', 'status' => 0, 'type' => '', 'error' => '抓取失败（服务器可能禁用了 allow_url_fopen）'];
    }
    $status = 200;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            }
        }
    }
    return ['ok' => $status < 400, 'body' => $body, 'status' => $status, 'type' => '', 'error' => $status >= 400 ? 'HTTP ' . $status : ''];
}

// ======================= 接口实现 =======================

/** /api/site-config */
function action_site_config()
{
    $json = base64_decode(SITE_CONFIG_B64);
    $data = json_decode($json, true);
    if (!is_array($data)) {
        $data = ['title' => 'TVBox 接口编辑器', 'subtitle' => '', 'bottomContent' => ''];
    }
    json_out($data);
}

/** /api/encrypt —— {content, mode:default|custom, pwd} */
function action_encrypt()
{
    $body = request_body();
    $content = isset($body['content']) ? (string) $body['content'] : '';
    $mode = isset($body['mode']) ? (string) $body['mode'] : 'default';
    $pwd = isset($body['pwd']) ? (string) $body['pwd'] : '';

    if ($content === '') {
        json_fail('内容为空');
    }
    if ($mode === 'custom') {
        if ($pwd === '') {
            json_fail('请填写加密密码');
        }
        if (mb_strlen_safe($pwd) > 16) {
            json_fail('密码长度不能超过 16 位');
        }
        if (preg_match('/[\x{4e00}-\x{9fa5}]/u', $pwd)) {
            json_fail('密码请勿使用中文');
        }
    }
    $key = ($mode === 'custom') ? key_from_pwd($pwd) : DEFAULT_AES_KEY;
    $hex = aes_encrypt_hex($content, $key);
    if ($hex === null) {
        json_fail('加密失败（请确认已启用 openssl 扩展）', 500);
    }
    json_out(['ok' => true, 'data' => $hex]);
}

/** /api/decrypt —— {url: "http://xx.json;pk;密码"} */
function action_decrypt()
{
    $body = request_body();
    $url = isset($body['url']) ? trim((string) $body['url']) : '';
    if ($url === '') {
        json_fail('请输入接口地址', 400);
    }
    if (preg_match('~^(clan|file)://~i', $url)) {
        json_fail('本地接口地址(clan://、file://)无需解密，可直接填入 TVBox 使用', 400);
    }

    [$cleanUrl, $pwd] = split_pk($url);
    $key = ($pwd !== null && $pwd !== '') ? key_from_pwd($pwd) : DEFAULT_AES_KEY;

    $resp = http_get($cleanUrl);
    if (!$resp['ok']) {
        json_fail('请求失败：' . ($resp['error'] ?: '无法访问该地址'), 400);
    }

    $decoded = decrypt_content($resp['body'], $key);
    if (!$decoded['ok']) {
        json_fail('解密失败或格式不支持', 400);
    }
    $plain = $decoded['plain'];
    if (trim($plain) === '') {
        json_fail('接口内容为空', 400);
    }
    json_out([
        'ok' => true,
        'type' => 'json',
        'data' => $plain,
    ]);
}

/** /api/decrypt/upload —— {content} */
function action_decrypt_upload()
{
    $body = request_body();
    $content = isset($body['content']) ? trim((string) $body['content']) : '';
    if ($content === '') {
        json_fail('请先粘贴内容', 400);
    }
    [$content, $pwd] = split_pk($content);
    $key = ($pwd !== null && $pwd !== '') ? key_from_pwd($pwd) : DEFAULT_AES_KEY;

    $decoded = decrypt_content($content, $key);
    if (!$decoded['ok']) {
        json_fail('解密失败或格式不支持', 400);
    }
    json_out([
        'ok' => true,
        'type' => 'json',
        'data' => $decoded['plain'],
    ]);
}

/** 去掉 dataURL 前缀并 base64 解码 */
function decode_base64_payload($value)
{
    $value = trim((string) $value);
    if (strpos($value, 'base64,') !== false) {
        $value = substr($value, strpos($value, 'base64,') + 7);
    }
    $value = preg_replace('/\s+/', '', $value);
    $bin = base64_decode($value, true);
    return $bin === false ? null : $bin;
}

/** /api/image/embed —— {imageBase64, content, encrypt} → PNG 附件 */
function action_image_embed()
{
    $body = request_body();
    $img = decode_base64_payload($body['imageBase64'] ?? '');
    $content = isset($body['content']) ? (string) $body['content'] : '';
    $encrypt = !empty($body['encrypt']);

    if ($img === null || strlen($img) === 0) {
        json_fail('请选择图片文件', 400);
    }
    if ($content === '') {
        json_fail('配置为空或过短', 400);
    }
    if (strlen($content) > 2 * 1024 * 1024) {
        json_fail('配置过大（超过 2MB），请精简后再生成', 400);
    }

    if ($encrypt) {
        $hex = aes_encrypt_hex($content, DEFAULT_AES_KEY);
        if ($hex === null) {
            json_fail('生成失败（请确认已启用 openssl 扩展）', 500);
        }
        $payload = base64_encode($hex);
    } else {
        $payload = base64_encode($content);
    }

    // 8 位随机标记 + "**" + base64(负载)：与原站图片格式一致
    $marker = '';
    $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    for ($i = 0; $i < 8; $i++) {
        $marker .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    $out = $img . $marker . '**' . $payload;

    http_response_code(200);
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="tvbox_config.png"');
    header('Content-Length: ' . strlen($out));
    echo $out;
    exit;
}

/** /api/image/extract —— {imageBase64} */
function action_image_extract()
{
    $body = request_body();
    $img = decode_base64_payload($body['imageBase64'] ?? '');
    if ($img === null || strlen($img) === 0) {
        json_fail('请选择一张图片', 400);
    }

    $pos = strrpos($img, 'IEND');
    if ($pos === false) {
        json_fail('未在图片中找到配置数据', 400);
    }
    $tail = substr($img, $pos + 8);
    $sep = strpos($tail, '**');
    if ($sep === false) {
        json_fail('未在图片中找到配置数据', 400);
    }
    $b64 = trim(substr($tail, $sep + 2));
    $data = base64_decode($b64, true);
    if ($data === false || $data === '') {
        json_fail('提取或解密失败', 400);
    }

    if (looks_like_cipher($data)) {
        $plain = aes_decrypt_hex($data, DEFAULT_AES_KEY);
        if ($plain === null) {
            json_fail('解密失败', 400);
        }
        $data = $plain;
    }

    json_out([
        'ok' => true,
        'type' => looks_like_json($data) ? 'json' : 'text',
        'data' => $data,
    ]);
}

/** /api/multi-repo?url=... */
function action_multi_repo($params)
{
    $url = (string) input_param($params, 'url', '');
    if ($url === '') {
        json_fail('请输入多仓地址');
    }
    if (preg_match('~^(clan|file)://~i', $url)) {
        json_fail('本地接口地址(clan://)不支持远程拉取，请直接填入首页使用');
    }
    if (!preg_match('~^https?://~i', $url)) {
        json_fail('多仓地址必须以 http(s):// 开头');
    }

    $resp = http_get($url);
    if (!$resp['ok']) {
        json_fail('请求失败：' . ($resp['error'] ?: '无法访问该地址'));
    }
    $text = trim($resp['body']);
    if ($text === '' || $text[0] === '<') {
        json_fail('接口返回了页面而非数据，请确认多仓地址是否正确');
    }

    $json = json_decode_lenient($text);
    if (!is_array($json)) {
        json_fail('返回内容不是 JSON，请确认多仓地址是否正确');
    }

    $listType = 'multiRepo';
    $list = [];
    if (isset($json['urls']) && is_array($json['urls'])) {
        $list = $json['urls'];
    } elseif (isset($json['storeHouse']) && is_array($json['storeHouse'])) {
        $list = $json['storeHouse'];
        $listType = 'multiWarehouse';
    } elseif (isset($json['sites']) || isset($json['parses'])) {
        json_fail('这是个单仓配置，不是多仓接口');
    } else {
        json_fail('未识别到多仓格式（需要 urls 或 storeHouse）');
    }

    $items = [];
    foreach ($list as $item) {
        if (is_string($item)) {
            $items[] = ['name' => '', 'url' => $item];
        } elseif (is_array($item)) {
            $items[] = [
                'name' => isset($item['name']) ? (string) $item['name'] : '',
                'url' => isset($item['url']) ? (string) $item['url'] : '',
            ];
        }
    }

    json_out([
        'ok' => true,
        'items' => $items,
        'listType' => $listType,
        'rawText' => $text,
    ]);
}

/** /api/cache/search —— 自托管版没有共享缓存库，返回空结果 */
function action_cache_search()
{
    json_out(['ok' => true, 'items' => [], 'total' => 0]);
}

/** /api/cache/search/extra */
function action_cache_search_extra()
{
    json_out(['ok' => true, 'extraContents' => []]);
}

/** 从配置里找出所有本地资源地址（jar / zip / spider / ext） */
function collect_resource_urls($config)
{
    $urls = [];
    $add = function ($v) use (&$urls) {
        if (!is_string($v)) {
            return;
        }
        $v = trim($v);
        if ($v === '' || !preg_match('~^https?://~i', $v)) {
            return;
        }
        // 支持 "url;md5;校验值" 形式
        $clean = preg_split('/;(?=md5;|pk;)/i', $v)[0];
        $urls[$clean] = true;
    };

    if (isset($config['spider'])) {
        $add($config['spider']);
    }
    foreach (['sites', 'parses', 'lives', 'walls'] as $group) {
        if (!isset($config[$group]) || !is_array($config[$group])) {
            continue;
        }
        foreach ($config[$group] as $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach (['jar', 'spider', 'ext'] as $k) {
                if (!isset($item[$k])) {
                    continue;
                }
                if (is_string($item[$k])) {
                    $add($item[$k]);
                } elseif (is_array($item[$k])) {
                    foreach ($item[$k] as $sub) {
                        if (is_string($sub)) {
                            $add($sub);
                        }
                    }
                }
            }
        }
    }
    return array_keys($urls);
}

/** 解析请求中的配置：{config: {...}} 或 {rawSource: "..."} */
function resolve_config_from_body()
{
    $body = request_body();
    if (isset($body['config']) && is_array($body['config'])) {
        return $body['config'];
    }
    if (isset($body['rawSource']) && is_string($body['rawSource'])) {
        $cfg = json_decode($body['rawSource'], true);
        if (is_array($cfg)) {
            return $cfg;
        }
    }
    return null;
}

/** /api/local-pack/analyze */
function action_local_pack_analyze()
{
    $config = resolve_config_from_body();
    if ($config === null) {
        json_fail('配置无效');
    }
    $urls = collect_resource_urls($config);
    $items = [];
    foreach ($urls as $u) {
        $items[] = ['url' => $u, 'name' => basename(parse_url($u, PHP_URL_PATH) ?: $u)];
    }
    json_out(['ok' => true, 'count' => count($items), 'urls' => $items]);
}

/** /api/local-pack —— 打包下载配置引用的资源 */
function action_local_pack()
{
    $config = resolve_config_from_body();
    if ($config === null) {
        json_fail('配置无效');
    }
    if (!class_exists('ZipArchive')) {
        json_fail('服务器缺少 zip 扩展，无法打包下载');
    }

    $urls = collect_resource_urls($config);
    $tmp = tempnam(sys_get_temp_dir(), 'tvbox_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        json_fail('打包失败（临时文件不可写）');
    }

    $readme = "TVBox 本地资源包\n"
        . "=================\n"
        . "本压缩包由 TVBox 接口编辑器（PHP 自托管版）生成。\n"
        . "时间：" . date('Y-m-d H:i:s') . "\n"
        . "资源数量：" . count($urls) . "\n\n"
        . "用法：把本包内的文件放到可访问的目录，再把配置里的 jar / spider 地址改成对应地址即可。\n";
    $zip->addFromString('使用说明.txt', $readme);

    $total = 0;
    $used = [];
    foreach ($urls as $i => $u) {
        if ($total > PACK_MAX_TOTAL) {
            break;
        }
        $resp = http_get($u);
        if (!$resp['ok'] || $resp['body'] === '') {
            $zip->addFromString(sprintf('下载失败/%02d_%s.txt', $i + 1, basename(parse_url($u, PHP_URL_PATH) ?: 'file')), "地址：$u\n失败原因：" . ($resp['error'] ?: '未知') . "\n");
            continue;
        }
        $total += strlen($resp['body']);
        $name = basename(parse_url($u, PHP_URL_PATH) ?: '');
        if ($name === '' || $name === '/' || strpos($name, '.') === false) {
            $name = 'resource_' . ($i + 1);
        }
        $base = $name;
        $n = 1;
        while (isset($used[$name])) {
            $name = pathinfo($base, PATHINFO_FILENAME) . '_' . (++$n) . '.' . pathinfo($base, PATHINFO_EXTENSION);
        }
        $used[$name] = true;
        $zip->addFromString($name, $resp['body']);
    }
    $zip->close();

    $size = filesize($tmp);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="tvbox_local_pack.zip"');
    header('Content-Length: ' . $size);
    header('Cache-Control: no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/** /api/decrypt/spider-jar —— 自托管版暂不做 jar 级分析 */
function action_decrypt_spider_jar()
{
    json_fail('PHP 版暂不支持 jar 分析，请直接在配置中保留原 jar 地址');
}

/** /api/dc —— 后台接口 */
function action_dc()
{
    json_fail('后台功能未启用');
}

// ======================= 分发 =======================

function dispatch()
{
    [$action, $params] = resolve_route();

    // 兼容 /api/encrypt 这类前缀
    $action = preg_replace('~^api/~i', '', $action);
    $action = strtolower($action);

    switch ($action) {
        case '':
        case 'index':
            header('Content-Type: text/plain; charset=utf-8');
            echo "TVBox 接口编辑器 PHP 后端运行正常。\n";
            echo "接口前缀：" . ($_SERVER['SCRIPT_NAME'] ?? '') . "?action=\n";
            echo "前端页面：index.html\n";
            return;

        case 'site-config':
            action_site_config();
            return;
        case 'encrypt':
            action_encrypt();
            return;
        case 'decrypt':
            action_decrypt();
            return;
        case 'decrypt/upload':
            action_decrypt_upload();
            return;
        case 'image/embed':
            action_image_embed();
            return;
        case 'image/extract':
            action_image_extract();
            return;
        case 'multi-repo':
            action_multi_repo($params);
            return;
        case 'cache/search':
            action_cache_search();
            return;
        case 'cache/search/extra':
            action_cache_search_extra();
            return;
        case 'local-pack/analyze':
            action_local_pack_analyze();
            return;
        case 'local-pack':
            action_local_pack();
            return;
        case 'decrypt/spider-jar':
            action_decrypt_spider_jar();
            return;
        case 'dc':
            action_dc();
            return;
        default:
            json_fail('未知接口：' . $action, 404);
    }
}

if (!function_exists('openssl_encrypt')) {
    json_fail('服务器未启用 openssl 扩展，无法加解密', 500);
}

dispatch();
