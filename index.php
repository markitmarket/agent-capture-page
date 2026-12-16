<?php
// Capture-only test page for Render. Same booking page as ../site/index.php, plus:
// - every request is also written as one JSON line to stdout (Render keeps stdout logs; the free disk is wiped on restart)
// - token-protected read endpoints: /__capture/requests, /__capture/signed (404 unless ?token= matches READ_TOKEN)
// - token-protected clear: POST /__capture/clear (wipes the files and records a cleared-at time so stdout pulls skip older lines)
// Books nothing, stores nothing else. No secrets are in this file; the token comes from the READ_TOKEN environment variable.
declare(strict_types=1);
$dir = getenv('CAPTURE_LOG_DIR') ?: '/tmp/capture-logs';
if (!is_dir($dir)) { mkdir($dir, 0775, true); }
$headers = function_exists('getallheaders') ? getallheaders() : [];
foreach ($_SERVER as $k => $v) { // fallback: rebuild headers from $_SERVER if getallheaders missed any
    if (str_starts_with($k, 'HTTP_')) {
        $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5))), ' '));
        $found = false;
        foreach ($headers as $hk => $hv) { if (strcasecmp((string) $hk, $name) === 0) { $found = true; break; } }
        if (!$found) { $headers[$name] = $v; }
    }
}
if (isset($_SERVER['CONTENT_TYPE']) && !isset($headers['Content-Type'])) { $headers['Content-Type'] = $_SERVER['CONTENT_TYPE']; }
$body = (string) file_get_contents('php://input');
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$clearedFile = $dir . '/cleared_at.txt';

// Internal endpoints (not logged as visitor traffic)
if (str_starts_with($path, '/__capture/')) {
    $token = (string) (getenv('READ_TOKEN') ?: '');
    $given = (string) ($_GET['token'] ?? ($_SERVER['HTTP_X_CAPTURE_TOKEN'] ?? ''));
    if ($token === '' || !hash_equals($token, $given)) { http_response_code(404); echo 'Not found'; exit; }
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');
    if ($path === '/__capture/clear' && $method === 'POST') {
        file_put_contents($dir . '/requests.jsonl', '');
        file_put_contents($dir . '/signed.jsonl', '');
        file_put_contents($clearedFile, (string) time());
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'cleared_at_unix' => time()]);
        exit;
    }
    if ($path === '/__capture/requests' || $path === '/__capture/signed') {
        $f = $dir . ($path === '/__capture/signed' ? '/signed.jsonl' : '/requests.jsonl');
        header('Content-Type: application/x-ndjson');
        header('X-Capture-Cleared-At: ' . (is_file($clearedFile) ? trim((string) file_get_contents($clearedFile)) : '0'));
        if (is_file($f)) { readfile($f); }
        exit;
    }
    if ($path === '/__capture/status') {
        header('Content-Type: application/json');
        $count = fn(string $f) => is_file($f) ? count(array_filter(array_map('trim', file($f) ?: []))) : 0;
        echo json_encode(['ok' => true, 'requests' => $count($dir . '/requests.jsonl'), 'signed' => $count($dir . '/signed.jsonl'), 'cleared_at_unix' => is_file($clearedFile) ? (int) trim((string) file_get_contents($clearedFile)) : 0]);
        exit;
    }
    http_response_code(404); echo 'Not found'; exit;
}

$entry = [
    'time_utc' => gmdate('c'),
    'time_unix' => time(),
    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '',
    'method' => $method,
    'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'https_proto' => $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '',
    'headers' => $headers,
    'body' => substr($body, 0, 20000),
];
$lower = array_change_key_case($headers, CASE_LOWER);
$signed = isset($lower['signature']) || isset($lower['signature-input']) || isset($lower['signature-agent']);
$line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
file_put_contents($dir . '/requests.jsonl', $line, FILE_APPEND | LOCK_EX);
if ($signed) { file_put_contents($dir . '/signed.jsonl', $line, FILE_APPEND | LOCK_EX); }
// stdout copy, one line, prefixed so the pull script can find it in Render's logs
$out = fopen('php://stdout', 'w');
if ($out) { fwrite($out, 'CAPTURE_REQ ' . rtrim($line) . "\n"); if ($signed) { fwrite($out, 'CAPTURE_SIGNED ' . rtrim($line) . "\n"); } fclose($out); }

header('X-Robots-Tag: noindex');
// CORS: lets the GitHub Pages mirror (and any page) call this service with fetch and read the reply.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: *');
header('Access-Control-Max-Age: 600');
if ($method === 'OPTIONS') { http_response_code(204); exit; }
// Beacon image for the static mirror: logs the request (above) and returns a 1x1 transparent PNG.
if ($path === '/logo.png' || $path === '/pixel.gif') {
    header('Content-Type: image/png');
    header('Cache-Control: no-store, max-age=0');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    exit;
}
if ($path === '/api/book' && $method === 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'message' => 'Test booking received. Nothing was booked.']);
    exit;
}
if ($path === '/book' && $method === 'POST') {
    echo '<!doctype html><meta charset="utf-8"><title>Booked (test)</title><h1>Booking received (test)</h1><p>Nothing was actually booked. Thank you.</p>';
    exit;
}
if ($path === '/robots.txt') { header('Content-Type: text/plain'); echo "User-agent: *\nDisallow: /__capture/\n"; exit; }
if ($path !== '/' && $path !== '/index.php') { http_response_code(404); echo 'Not found'; exit; }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Book an appointment - Sample Studio (test page)</title>
<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:0 1rem}label{display:block;margin:.8rem 0 .2rem}input,select,button{font-size:1rem;padding:.5rem;width:100%;box-sizing:border-box}button{margin-top:1rem;cursor:pointer}#msg{margin-top:1rem;font-weight:bold}</style></head>
<body>
<h1>Sample Studio: book an appointment</h1>
<p>This is a test page. No real booking is made.</p>
<form id="f" method="post" action="/book">
<label for="name">Name</label><input id="name" name="name" required autocomplete="name">
<label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email">
<label for="service">Service</label><select id="service" name="service"><option>30-minute consultation</option><option>60-minute session</option></select>
<label for="date">Date</label><select id="date" name="date"><?php for ($i = 1; $i <= 5; $i++) { $d = date('Y-m-d', strtotime("+$i day")); echo "<option value=\"$d\">" . date('D, M j', strtotime($d)) . '</option>'; } ?></select>
<label for="time">Time</label><select id="time" name="time"><option>9:00 AM</option><option>11:00 AM</option><option>1:00 PM</option><option selected>3:00 PM</option><option>5:00 PM</option></select>
<button type="submit">Book this appointment</button>
</form>
<div id="msg" role="status"></div>
<script>
document.getElementById('f').addEventListener('submit', async function (e) {
  e.preventDefault();
  var data = Object.fromEntries(new FormData(e.target).entries());
  var r = await fetch('/api/book', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(data)});
  var j = await r.json();
  document.getElementById('msg').textContent = j.message + ' (' + data.name + ', ' + data.date + ' ' + data.time + ')';
});
<\/script>
</body></html>
