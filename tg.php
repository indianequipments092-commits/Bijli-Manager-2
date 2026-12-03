<?php
// Teleload tg.php — public Telegram post se media URL nikaalta hai.
// GET ?post=username/123  ->  {"ok":true,"media":[{"type":"video"|"photo","url":"..."}]}
// t.me ka page server-side padhke og:video / video src / photo URL nikaalta hai.
// (GitHub repo me sirf source rehta hai — chalta wahi hai jahan PHP host ho, jaise InfinityFree.)
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');

function tl_out($ok, $media, $err) {
  echo json_encode($ok ? ['ok' => true, 'media' => $media] : ['ok' => false, 'error' => $err]);
  exit;
}
function tl_fetch($url) {
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_MAXREDIRS => 3,
      CURLOPT_TIMEOUT => 20,
      CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
      CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
    ]);
    $b = curl_exec($ch);
    curl_close($ch);
    return $b === false ? '' : $b;
  }
  $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 20, 'header' => "User-Agent: Mozilla/5.0\r\nAccept: text/html\r\n"]]);
  $b = @file_get_contents($url, false, $ctx);
  return $b === false ? '' : $b;
}
function tl_abs($u) {
  $u = html_entity_decode($u, ENT_QUOTES, 'UTF-8');
  if (strpos($u, '//') === 0) return 'https:' . $u;
  return $u;
}

$post = isset($_GET['post']) ? trim($_GET['post']) : '';
if (!preg_match('#^([A-Za-z0-9_]{3,32})/(\d{1,12})$#', $post, $m)) {
  tl_out(false, [], 'Post link sahi nahi hai (username/123)');
}
$u = $m[1];
$id = $m[2];

$pages = [
  'https://t.me/s/' . $u . '/' . $id,
  'https://t.me/' . $u . '/' . $id . '?embed=1',
  'https://t.me/' . $u . '/' . $id,
];
$media = [];
$fallback = null;
foreach ($pages as $pg) {
  $html = tl_fetch($pg);
  if (!$html) continue;
  $vids = [];
  $photos = [];
  if (preg_match('#<meta[^>]+property="og:video"[^>]+content="([^"]+)"#', $html, $v)) {
    $vids[] = ['type' => 'video', 'url' => tl_abs($v[1])];
  }
  if (preg_match_all('#<video[^>]+src="([^"]+)"#', $html, $vs)) {
    foreach ($vs[1] as $s) $vids[] = ['type' => 'video', 'url' => tl_abs($s)];
  }
  if (preg_match_all("#tgme_widget_message_photo_wrap[^>]*style=\"[^\"]*background-image:url\\('([^']+)'\\)#", $html, $ps)) {
    foreach ($ps[1] as $s) $photos[] = ['type' => 'photo', 'url' => tl_abs($s)];
  }
  if (preg_match('#<meta[^>]+property="og:image"[^>]+content="([^"]+)"#', $html, $im)) {
    $photos[] = ['type' => 'photo', 'url' => tl_abs($im[1])];
  }
  if ($vids) { $media = array_merge($vids, $photos); break; }
  if ($photos && !$fallback) $fallback = $photos;
}
if (!$media) $media = $fallback ? $fallback : [];
$out = [];
$seen = [];
foreach ($media as $it) {
  $k = $it['type'] . '|' . $it['url'];
  if (isset($seen[$k])) continue;
  $seen[$k] = 1;
  $out[] = $it;
}
if (!$out) tl_out(false, [], 'Is post me media nahi mili (public post honi chahiye)');
tl_out(true, $out, '');
