<?php
/* =====================================================================
   ANISOL API & JSON DATA (Vercel Fix Included)
   ===================================================================== */
@ini_set('max_execution_time', 120);
@ini_set('memory_limit', '256M');

/* ============ CORS HEADERS (For External Access) ============ */
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// Handle preflight OPTIONS request
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ============ SECURITY HARDENING & VERCEL REDIRECT FIX ============ */
$__host = $_SERVER['HTTP_HOST'] ?? '';
$__isLocal = (
    strpos($__host, 'localhost') !== false ||
    strpos($__host, '127.') === 0 ||
    strpos($__host, '192.168.') === 0 ||
    strpos($__host, '10.') === 0 ||
    strpos($__host, ':') !== false
);

// Vercel proxy check for HTTPS
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

// Force HTTPS (Redirect loop fixed for Vercel)
if (!$__isLocal && !$is_https) {
    $__redirect = 'https://' . $__host . ($_SERVER['REQUEST_URI'] ?? '/');
    header('Location: ' . $__redirect, true, 301);
    exit;
}

/* ============ CONFIG & PATHS ============ */
$SITE_NAME = 'Anisol';
$SITE_TAGLINE = 'Watch Anime Online Free in HD';
$SITE_URL = 'https://anisol.ct.ws';
$SITE_DESC = 'Watch anime online free in HD on Anisol. Hindi dubbed, English subbed, Tamil, Telugu, Japanese anime series and movies. No ads, fast streaming, mobile friendly.';

$API = "https://blakiteapi.xyz/api/getAllAnime.php";
$EMBED = "https://blakiteapi.xyz";

// SITE DIRECTORY MEIN KOI FOLDER NAHI BANEGA - SAB SYSTEM TEMP MEIN JAYEGA (Vercel me /tmp use hota hai)
$TEMP_DIR = sys_get_temp_dir();
$DATA_CACHE_FILE = $TEMP_DIR . '/anisol_data_cache.json'; 
$TTL = 43200; // 12 hours

/* ============ GZIP COMPRESSION ============ */
$act = $_GET['action'] ?? 'ui';
if ($act !== 'proxy' && !headers_sent() && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
    @ob_start('ob_gzhandler');
}

/* ============ HTTP HELPER ============ */
function cGet($url, $t = 30, $ref = null) {
    $ch = curl_init();
    $h = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
        'Accept: application/json, text/plain, */*',
    ];
    if ($ref) {
        $h[] = "Referer: $ref";
        $p = parse_url($ref);
        if ($p) $h[] = 'Origin: ' . $p['scheme'] . '://' . $p['host'];
    }
    curl_setopt_array($ch, [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $t, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_HTTPHEADER => $h
    ]);
    if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTP')) {
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    }
    $b = curl_exec($ch);
    $c = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($c === 200 && $b) ? $b : null;
}

function jEnc($d) {
    $r = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
    return $r ?: json_encode(['error' => 'encode fail']);
}

function item($id, $src, $cat) {
    $t = $src['TMDB_DATA'] ?? [];
    $im = $src['IMAGES'] ?? [];
    $story = $t['synopsis'] ?? ($src['synopsis'] ?? '');
    if (!is_string($story)) $story = '';

    $seasons = []; $totalEps = 0; $lastS = 0; $lastEps = 0;
    if (!empty($src['seasons']) && is_array($src['seasons'])) {
        foreach ($src['seasons'] as $num => $sd) {
            $eps = is_array($sd) ? (int)($sd['totalEpisodes'] ?? 0) : 0;
            $numStr = (string)$num;
            $n = (int) preg_replace('/\D/', '', $numStr);
            if ($n === 0 && is_numeric($numStr)) $n = (int)$numStr;
            $seasons[] = [
                'number' => $numStr, 'episodes' => $eps,
                'status' => is_array($sd) ? ($sd['status'] ?? '') : '',
                'sortKey' => $n
            ];
            $totalEps += $eps;
            if ($n > $lastS) { $lastS = $n; $lastEps = $eps; }
        }
        usort($seasons, fn($a, $b) => $a['sortKey'] - $b['sortKey']);
    }

    $type = $src['type'] ?? '';
    $isMovie = strtolower($cat) === 'movies' || strtolower($type) === 'movie' || empty($seasons);

    $createdAt = $src['createdAt'] ?? '';
    $updatedAt = $src['updatedAt'] ?? '';
    $latestTs = max($createdAt ? strtotime($createdAt) : 0, $updatedAt ? strtotime($updatedAt) : 0);
    $ageHours = $latestTs ? round((time() - $latestTs) / 3600) : 999999;

    $realTmdbId = $src['tmdbId'] ?? $src['originalTmdbId'] ?? $id;

    return [
        'id' => (string)$id,
        'tmdbId' => (string)$realTmdbId,
        'title' => $src['title'] ?? 'Untitled',
        'poster' => $im['poster'] ?? '',
        'backdrop' => $im['backdrop'] ?? '',
        'year' => !empty($t['releaseDate']) ? substr($t['releaseDate'], 0, 4) : '',
        'rating' => $t['rating'] ?? '',
        'language' => $src['language'] ?? '',
        'type' => $type,
        'status' => $src['status'] ?? '',
        'storyline' => mb_substr($story, 0, 500),
        'genres' => $t['genres'] ?? [],
        'seasons' => $seasons,
        'totalEpisodes' => $totalEps,
        'lastSeason' => $lastS,
        'lastEpisodes' => $lastEps,
        'isMovie' => $isMovie,
        'category' => $cat,
        'createdAt' => $createdAt,
        'updatedAt' => $updatedAt,
        'latestTs' => $latestTs,
        'ageHours' => $ageHours,
        'isNew' => $ageHours <= 72,
        'trailer' => $t['trailer'] ?? ''
    ];
}

function loadData() {
    global $API, $DATA_CACHE_FILE, $TTL;
    if (file_exists($DATA_CACHE_FILE) && (time() - filemtime($DATA_CACHE_FILE)) < $TTL) {
        return file_get_contents($DATA_CACHE_FILE);
    }
    $raw = null;
    for ($i = 0; $i < 3; $i++) {
        $raw = cGet($API, 40);
        if ($raw) break;
        if ($i < 2) sleep($i + 1);
    }
    if (!$raw) {
        if (file_exists($DATA_CACHE_FILE)) return file_get_contents($DATA_CACHE_FILE);
        return null;
    }
    @file_put_contents($DATA_CACHE_FILE, $raw);
    return $raw;
}

/* ============ PROXY (Video Stream) ============ */
if ($act === 'proxy') {
    $url = $_GET['url'] ?? '';
    if (!$url) { http_response_code(403); exit('forbidden'); }
    if (!preg_match('#^https?://#i', $url)) { http_response_code(403); exit('forbidden'); }
    $phost = parse_url($url, PHP_URL_HOST);
    if (!$phost || !preg_match('/(^|\.)rumble\.(cloud|com)$/i', $phost)) {
        http_response_code(403); exit('forbidden');
    }

    while (ob_get_level()) ob_end_clean();

    $sendH = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
        'Referer: https://blakiteapi.xyz/',
        'Origin: https://blakiteapi.xyz',
    ];
    if (!empty($_SERVER['HTTP_RANGE'])) $sendH[] = 'Range: ' . $_SERVER['HTTP_RANGE'];

    header('Access-Control-Allow-Origin: *');
    header('Accept-Ranges: bytes');

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => $sendH,
        CURLOPT_HEADERFUNCTION => function($ch, $h) {
            $len = strlen($h);
            $t = trim($h);
            if ($t === '' || stripos($t, 'HTTP/') === 0) return $len;
            $parts = explode(':', $t, 2);
            if (count($parts) === 2) {
                $n = strtolower(trim($parts[0]));
                $v = trim($parts[1]);
                if (in_array($n, ['content-type','content-length','content-range','accept-ranges'])) {
                    header($parts[0] . ': ' . $v);
                }
            }
            return $len;
        },
        CURLOPT_WRITEFUNCTION => function($ch, $data) {
            echo $data;
            flush();
            return strlen($data);
        },
    ]);
    if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTP')) {
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    }
    curl_exec($ch);
    curl_close($ch);
    exit;
}

/* ============ JSON API ACTIONS ============ */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($act === 'ping') { echo jEnc(['ok' => true]); exit; }

if ($act === 'clear') {
    $CLEAR_SECRET = 'anisol_clear_9f3k2m8x';
    $key = $_GET['key'] ?? '';
    if (!hash_equals($CLEAR_SECRET, $key)) {
        http_response_code(403);
        echo jEnc(['ok' => false, 'error' => 'forbidden']);
        exit;
    }
    if (file_exists($DATA_CACHE_FILE)) @unlink($DATA_CACHE_FILE);
    if (is_dir($TEMP_DIR)) {
        foreach (glob($TEMP_DIR . '/anisol_stream_*') as $f) {
            if (is_file($f)) @unlink($f);
        }
    }
    echo jEnc(['ok' => true]); exit;
}

if ($act === 'stream') {
    $tmdbId   = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['tmdbId'] ?? '');
    $uniqueId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['uniqueId'] ?? '');
    $isMovie  = empty($uniqueId);

    if (!$tmdbId) { echo jEnc(['ok'=>false, 'error'=>'no tmdbId']); exit; }

    $cacheKey = $TEMP_DIR . '/anisol_stream_' . md5($tmdbId . '_' . ($uniqueId ?: 'movie')) . '.json';
    if (file_exists($cacheKey) && (time() - filemtime($cacheKey)) < 3600) {
        $cached = file_get_contents($cacheKey);
        $cj = json_decode($cached, true);
        if ($cj && !empty($cj['ok']) && !empty($cj['streams'])) {
            echo $cached; exit;
        }
        @unlink($cacheKey);
    }

    $variants = array_values(array_unique(array_filter([
        $tmdbId, ltrim($tmdbId, '0'),
        str_pad(ltrim($tmdbId, '0'), 6, '0', STR_PAD_LEFT),
        str_pad(ltrim($tmdbId, '0'), 7, '0', STR_PAD_LEFT),
        str_pad(ltrim($tmdbId, '0'), 10, '0', STR_PAD_LEFT),
    ])));

    $uidVariants = $isMovie ? [null] : [$uniqueId];
    $apiData = null; $usedTmdb = $tmdbId; $usedUid = $uniqueId; $lastRaw = '';

    foreach ($variants as $v) {
        foreach ($uidVariants as $u) {
            $apiUrl = $u
                ? "$EMBED/api/get.php?id=" . urlencode($u) . "&tmdbId=" . urlencode($v)
                : "$EMBED/api/get.php?tmdbId=" . urlencode($v);
            $raw = cGet($apiUrl, 12, "$EMBED/");
            $lastRaw = $raw ?: $lastRaw;
            if (!$raw) continue;
            $j = json_decode($raw, true);
            if ($j && !empty($j['data']['dataId'])) {
                $apiData = $j['data'];
                $usedTmdb = $v;
                $usedUid = $u;
                break 2;
            }
        }
    }

    if (!$apiData) {
        if ($lastRaw) @error_log('[Anisol stream] no data tmdbId=' . $tmdbId . ' raw=' . substr($lastRaw, 0, 300));
        echo jEnc(['ok' => false, 'error' => 'Stream not found']);
        exit;
    }

    $dataId = $apiData['dataId'];
    $format = strtoupper($apiData['format'] ?? 'M3U8');
    $baseDURL = "https://hugh.cdn.rumble.cloud/video/";
    $codeMap = ['240p'=>'oaa','360p'=>'baa','480p'=>'caa','720p'=>'gaa','1080p'=>'haa'];
    $streams = [];

    if ($format === 'M3U8') {
        $ranges = [];
        if (!empty($apiData['ranges'])) {
            foreach (explode("\n", $apiData['ranges']) as $line) {
                $line = trim($line);
                if (preg_match('/(\d+\s*-\s*\d+)\s*\((\d+)\s*p\)/i', $line, $m)) {
                    $ranges[(int)$m[2].'p'] = preg_replace('/\s+/', '', $m[1]);
                }
            }
        }
        foreach ($codeMap as $label => $code) {
            if (!isset($ranges[$label])) continue;
            $rng = urlencode($ranges[$label]);
            $url = "{$baseDURL}{$dataId}.{$code}.tar?r_file=chunklist.m3u8&r_type=application%2Fvnd.apple.mpegurl&r_range={$rng}";
            $streams[] = ['quality'=>$label, 'url'=>$url, 'type'=>'hls'];
        }
    }

    if ($format === 'MP4' || empty($streams)) {
        $qid = (int)($apiData['qid'] ?? 0);
        $count = $qid > 0 ? min($qid, 5) : 4;
        $codes = array_slice($codeMap, 0, $count, true);
        foreach ($codes as $label => $code) {
            $url = "{$baseDURL}{$dataId}.{$code}.mp4";
            $streams[] = ['quality'=>$label, 'url'=>$url, 'type'=>'mp4'];
        }
    }

    if (empty($streams)) { echo jEnc(['ok'=>false, 'error'=>'No streams']); exit; }

    usort($streams, fn($a,$b) => (int)$a['quality'] - (int)$b['quality']);
    $default = $apiData['quality'] ?? null;
    if (!$default || !in_array($default, array_column($streams, 'quality'))) {
        $default = $streams[count($streams)-1]['quality'];
    }

    $out = jEnc([
        'ok' => true, 'title' => $apiData['animeTitle'] ?? '', 'format' => $format,
        'streams' => $streams, 'default' => $default, 'poster' => $apiData['poster'] ?? '',
        'usedTmdb' => $usedTmdb, 'usedUid' => $usedUid, 'dataId' => $dataId,
    ]);
    @file_put_contents($cacheKey, $out);
    echo $out; exit;
}

if ($act === 'search') {
    $q = trim($_GET['q'] ?? '');
    if (strlen($q) < 2) { echo jEnc(['ok'=>true, 'items'=>[], 'total'=>0]); exit; }

    $raw = loadData();
    if (!$raw) { echo jEnc(['ok'=>false, 'error'=>'API fail']); exit; }
    $data = json_decode($raw, true);
    if (!$data || !isset($data['data'])) { echo jEnc(['ok'=>false, 'error'=>'parse fail']); exit; }

    $ql = strtolower($q); $results = [];
    foreach ($data['data'] as $cat => $items) {
        if (!is_array($items)) continue;
        foreach ($items as $id => $src) {
            if (!is_array($src)) continue;
            $title = strtolower($src['title'] ?? '');
            $syn = strtolower($src['TMDB_DATA']['synopsis'] ?? ($src['synopsis'] ?? ''));
            if (strpos($title, $ql) !== false || strpos($syn, $ql) !== false) {
                $results[] = item($id, $src, $cat);
            }
        }
    }
    usort($results, fn($a, $b) => $b['latestTs'] - $a['latestTs']);
    $lim = max(10, min(100, (int)($_GET['limit'] ?? 60)));

    echo jEnc(['ok' => true, 'total' => count($results), 'shown' => min($lim, count($results)), 'items' => array_slice($results, 0, $lim)]);
    exit;
}

$raw = loadData();
if (!$raw) { echo jEnc(['error' => 'API fail']); exit; }
$data = json_decode($raw, true);
if (!$data || !isset($data['data'])) { echo jEnc(['error' => 'parse fail']); exit; }

$allItems = [];
foreach ($data['data'] as $c => $items) {
    if (!is_array($items)) continue;
    foreach ($items as $id => $src) {
        if (is_array($src)) $allItems[] = item($id, $src, $c);
    }
}

if ($act === 'list') {
    $off = max(0, (int)($_GET['offset'] ?? 0));
    $lim = max(10, min(200, (int)($_GET['limit'] ?? 60)));
    $cat = $_GET['cat'] ?? '';

    $filtered = $allItems;
    if ($cat) $filtered = array_values(array_filter($filtered, fn($x) => strtolower($x['category']) === strtolower($cat)));

    $total = count($filtered);
    $slice = array_slice($filtered, $off, $lim);

    echo jEnc(['ok' => true, 'total' => $total, 'shown' => count($slice), 'offset' => $off, 'more' => ($off + count($slice)) < $total, 'items' => $slice]);
    exit;
}

if ($act === 'featured') {
    usort($allItems, fn($a, $b) => $b['latestTs'] - $a['latestTs']);
    $slides = [];
    foreach ($allItems as $it) {
        if ($it['backdrop'] && count($slides) < 8) $slides[] = $it;
    }
    if (count($slides) < 5) {
        $ids = array_column($slides, 'id');
        foreach ($allItems as $it) {
            if ($it['poster'] && !in_array($it['id'], $ids) && count($slides) < 8) {
                $slides[] = $it; $ids[] = $it['id'];
            }
        }
    }
    echo jEnc(['ok' => true, 'slides' => $slides]);
    exit;
}

if ($act === 'recent') {
    $recent = array_values(array_filter($allItems, fn($x) => $x['isNew']));
    usort($recent, fn($a, $b) => $b['latestTs'] - $a['latestTs']);
    echo jEnc(['ok' => true, 'total' => count($recent), 'items' => array_slice($recent, 0, max(5, min(50, (int)($_GET['limit'] ?? 20))))]);
    exit;
}

if ($act === 'get') {
    $id = $_GET['id'] ?? '';
    if (!$id) { echo jEnc(['error' => 'no id']); exit; }
    foreach ($allItems as $it) {
        if ($it['id'] === $id) { echo jEnc(['ok' => true, 'item' => $it]); exit; }
    }
    echo jEnc(['error' => 'not found']);
    exit;
}

if ($act === 'counts') {
    $counts = [];
    foreach ($data['data'] as $c => $items) $counts[$c] = is_array($items) ? count($items) : 0;
    echo jEnc(['ok' => true, 'counts' => $counts, 'recent' => count(array_filter($allItems, fn($x) => $x['isNew']))]);
    exit;
}

if ($act !== 'ui') {
    http_response_code(404);
    echo jEnc(['ok' => false, 'error' => 'Unknown action: ' . $act]);
    exit;
}

/* ============ DEFAULT: FULL JSON DUMP ============ */
$counts = [];
foreach ($data['data'] as $c => $items) $counts[$c] = is_array($items) ? count($items) : 0;

$limit = isset($_GET['limit']) ? max(1, min(2000, (int)$_GET['limit'])) : null;
$offset = max(0, (int)($_GET['offset'] ?? 0));
$outItems = $limit ? array_slice($allItems, $offset, $limit) : $allItems;

echo jEnc([
    'ok' => true,
    'site' => $SITE_NAME,
    'tagline' => $SITE_TAGLINE,
    'url' => $SITE_URL,
    'description' => $SITE_DESC,
    'total' => count($allItems),
    'shown' => count($outItems),
    'offset' => $offset,
    'counts' => $counts,
    'items' => $outItems
]);
exit;
