<?php

use Chencongbao\Tianai\Captcha;
use Chencongbao\Tianai\Enhanced;
use Chencongbao\Tianai\RequestGuard;
use Chencongbao\Tianai\Risk\RiskEngine;
use Chencongbao\Tianai\Risk\TrackAnalyzer;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1' ||
    $_SERVER['HTTP_HOST'] !== '127.0.0.1:18462' ||
    ($_SERVER['HTTP_ORIGIN'] ?? 'http://127.0.0.1:18462') !== 'http://127.0.0.1:18462') {
    http_response_code(403);
    exit;
}
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/') {
    readfile(__DIR__.'/lab.html');
    exit;
}
if ($path === '/enhanced.js') {
    header('Content-Type: application/javascript');
    readfile(dirname(__DIR__, 2).'/resources/enhanced.js');
    exit;
}
$assets = ['/tac/js/tac.min.js' => 'application/javascript', '/tac/css/tac.css' => 'text/css', '/tac/images/dun.jpeg' => 'image/jpeg'];
if (isset($assets[$path])) {
    header('Content-Type: '.$assets[$path]);
    readfile(getenv('TAC_LAB_DIR').$path);
    exit;
}
if (! in_array($path, ['/gen', '/check'], true) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(404);
    exit;
}
header('Content-Type: application/json');
$root = dirname(__DIR__, 2);
$loader = require $root.'/../../../vendor/autoload.php';
require __DIR__.'/../local-source.php';
$config = require $root.'/config/tianai.php';
$config['types'] = array_merge($config['types'], Enhanced::TYPES);
$config['enhanced_font'] = '/System/Library/Fonts/Supplemental/Arial Unicode.ttf';
$cache = new Repository(new FileStore(new Filesystem, getenv('TAC_LAB_DIR').'/cache'));
$request = Request::capture();
if ($error = RequestGuard::reject($request)) {
    $error->send();
    exit;
}
$risk = new RiskEngine($cache, $config['risk']);
$captcha = new Captcha($cache, $config);
if ($path === '/gen') {
    $payload = $captcha->generate((string) $request->query('type'), $request);
    echo json_encode(['code' => $payload ? 200 : 4001, 'data' => $payload, 'level' => $risk->level($request)]);
    exit;
}
$body = $request->json()->all();
$id = $body['id'] ?? '';
$data = $body['data'] ?? [];
if (! is_string($id) || ! preg_match('/\A[a-f0-9]{48}\z/', $id) || ! is_array($data)) {
    echo '{"code":4001}';
    exit;
}
$challenge = $cache->get("tac:challenge:$id");
$report = null;
$token = $captcha->check($id, $data, $request, function (array $result) use (&$report) {
    $report = $result;
});
$level = $risk->level($request);
$meta = ['level' => $level, 'report' => $report, 'duration' => null, 'points' => []];
if ($challenge && $report) {
    $type = $challenge['type'];
    $meta['limit'] = $config['risk'][$challenge['strict'] ? 'strict_score' : 'reject_score'];
    $meta['strict'] = $challenge['strict'];
    if (is_int($data['startTime'] ?? null) && is_int($data['stopTime'] ?? null)) {
        $meta['duration'] = $data['stopTime'] - $data['startTime'];
    }
    if ($type === 'POW') {
        $meta['tasks'] = $challenge['answer'][2];
    } else {
        $points = $data['trackList'] ?? [];
        if (is_array($points) && array_is_list($points) && count($points) <= 4096) {
            foreach ($points as $p) {
                if (! is_int($p['x'] ?? null) || ! is_int($p['y'] ?? null) || ! is_int($p['t'] ?? null)) {
                    break;
                }
                if (in_array($type, Enhanced::CLICKS, true) && ($p['type'] ?? null) !== 'click') {
                    continue;
                }
                $meta['points'][] = [$p['x'], $p['y'], $p['t']];
            }
            // A wrong answer skips scoring in the normal flow. Show a separate diagnostic only.
            if (! $report['matched'] && count($meta['points']) >= 3 && is_int($meta['duration'])) {
                $data['trackList'] = array_map(fn ($p) => ['x' => $p[0], 'y' => $p[1], 't' => $p[2], 'type' => 'click'], $meta['points']);
                $preview = TrackAnalyzer::analyze($type, $data, RiskEngine::milliseconds() - $challenge['issued']);
                $meta['report']['score'] = $preview['score'];
                $meta['report']['signals'] = $preview['signals'];
            }
        }
    }
}
if ($token) {
    if (! $captcha->verify($token, $request, $challenge['type'], 'login')) {
        $token = null;
    }
}
echo json_encode(['code' => $token ? 200 : 4001, 'data' => $token ? ['id' => 'local-test'] : null, 'lab' => $meta]);
