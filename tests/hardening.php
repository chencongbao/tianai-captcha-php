<?php

use Chencongbao\Tianai\Captcha;
use Chencongbao\Tianai\Controller;
use Chencongbao\Tianai\Matcher;
use Chencongbao\Tianai\RequestGuard;
use Chencongbao\Tianai\Resources;
use Chencongbao\Tianai\Risk\TrackAnalyzer;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

$cfg = require __DIR__.'/../config/tianai.php';
$cfg['scenes'] = ['login', 'reset'];
$store = new class extends ArrayStore
{
    public bool $timeout = false;

    public function lock($name, $seconds = 0, $owner = null)
    {
        if ($this->timeout) {
            throw new LockTimeoutException;
        }

        return parent::lock($name, $seconds, $owner);
    }
};
$repo = new Repository($store);
$service = new Captcha($repo, $cfg);
$r = Request::create('/');
expectTrue($service->generate('SLIDER', $r, 'unknown') === null, 'unknown scene');
$make = function (string $scene, int $dx) use ($service, $repo, $r) {
    $id = $service->generate('SLIDER', $r, $scene)['id'];
    $key = "tac:challenge:$id";
    $entry = $repo->get($key);
    $entry['answer'] = [$dx];
    $repo->put($key, $entry, 90);
    Carbon::setTestNow(Carbon::now()->addSecond());

    return $service->check($id, drag($dx), $r);
};
$proof = $make('reset', 112);
expectTrue(is_string($proof) && ! $service->verify($proof, $r, 'SLIDER', 'login'), 'scene isolation');
$proof = $make('login', 148);
expectTrue(! $service->verify($proof, $r, 'SLIDER') && ! $service->verify($proof, $r, null, 'login'), 'missing purpose/type');
expectTrue($service->verify($proof, $r, 'SLIDER', 'login') && ! $service->verify($proof, $r, 'SLIDER', 'login'), 'single use');
$proof = $make('login', 184);
$id = $service->generate('SLIDER', $r)['id'];
$store->timeout = true;
expectTrue(! $service->check($id, drag(120), $r) && ! $service->verify($proof, $r, 'SLIDER', 'login'), 'lock fail closed');
$store->timeout = false;
$http = new Controller;
foreach ([413 => str_repeat(' ', RequestGuard::MAX_BYTES + 1), 415 => '{}'] as $status => $body) {
    $req = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => $status === 413 ? 'application/json' : 'text/plain'], $body);
    expectTrue($http->generate($req, $service)->getStatusCode() === $status && $http->check($req, $service)->getStatusCode() === $status, 'body guard');
}
$req = Request::create('/?type=SLIDER&scene=reset', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
$out = $http->generate($req, $service)->getData(true);
expectTrue($out['code'] === 200 && $repo->get('tac:challenge:'.$out['data']['id'])['scene'] === 'reset', 'scene route');
foreach ([['types' => ['ICON'], 'enhanced_font' => '/missing/font.ttf'], ['backgrounds' => [__FILE__]], ['alphabet' => 'aaaaaa']] as $bad) {
    try {
        Resources::validate($bad + $cfg);
        throw new RuntimeException('invalid assets accepted');
    } catch (InvalidArgumentException) {
    }
}
$clicks = ['startTime' => 0, 'stopTime' => 800];
foreach ([50, 150, 250] as $i => $x) {
    $clicks['trackList'][] = ['x' => $x + 25, 'y' => 45, 't' => $i * 300, 'type' => 'click'];
}
$centers = [[50, 45], [150, 45], [250, 45]];
expectTrue(Matcher::matches('MEANING', $centers, $clicks, ''), 'visible label edge');
$clicks['trackList'][1]['x'] = 194;
expectTrue(! Matcher::matches('MEANING', $centers, $clicks, ''), 'outside label');
$stroke = ['startTime' => 0, 'stopTime' => 1500];
foreach (range(0, 20) as $i) {
    $stroke['trackList'][] = ['x' => ($i % 2 ? 240 : 60), 'y' => 80, 't' => 70 * $i, 'type' => 'move'];
}
foreach (['SCRATCH', 'DRAW', 'RISE'] as $kind) {
    $signals = TrackAnalyzer::analyze($kind, $stroke, 2000)['signals'];
    expectTrue(! array_intersect(['detour', 'straight', 'uniform_speed'], $signals), 'stroke profile');
}
Carbon::setTestNow();
echo "Hardening OK\n";

// A full-size original SDK trace still fits the standalone request budget.
$points = [];
for ($i = 0; $i < 4096; $i++) {
    $points[] = ['type' => 'move', 'x' => 120, 'y' => 210, 't' => $i * 8];
}
$raw = json_encode(['data' => ['trackList' => $points]], JSON_THROW_ON_ERROR);
$req = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw);
expectTrue(strlen($raw) > 131072 && RequestGuard::reject($req) === null, 'original SDK request budget');
$points[] = $points[0];
expectTrue(! Matcher::matches('SLIDER', [120], ['trackList' => $points, 'startTime' => 0, 'stopTime' => 33000], ''), 'excess events');
unset($points,$raw);

// Real lock contention must not award a proof or count a false replay.
$cache2 = new Repository(new ArrayStore);
$guarded = new Captcha($cache2, $cfg);
$question = $guarded->generate('SLIDER', $r);
$entry = $cache2->get('tac:challenge:'.$question['id']);
$track = drag($entry['answer'][0]);
$entry['issued'] -= 1000;
$cache2->put('tac:challenge:'.$question['id'], $entry, 90);
$fp = TrackAnalyzer::analyze('SLIDER', $track, 1000)['fingerprint'];
$riskKey = 'tac:risk:'.hash('sha256', $r->ip());
$lock = $cache2->lock($riskKey.':track:SLIDER:'.$fp.':lock',5);
expectTrue($lock->get(),'hold fingerprint lock');
try {
    expectTrue(! $guarded->check($question['id'],$track,$r) && ! $cache2->has($riskKey),'lock busy must not penalize');
} finally {
    $lock->release();
    Carbon::setTestNow();
}
echo "Request size and contention OK\n";
