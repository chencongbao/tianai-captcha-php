<?php

use Chencongbao\Tianai\Captcha;
use Chencongbao\Tianai\Risk\TrackAnalyzer;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;

$config['risk']['step_up_after'] = 2;
$config['risk']['block_after'] = 4;
$cache = new Repository(new ArrayStore);
$captcha = new Captcha($cache, $config);
function fixture(Captcha $captcha, Repository $cache, $request, int $answer = 160): string
{
    $id = $captcha->generate('SLIDER', $request)['id'];
    $key = "tac:challenge:$id";
    $challenge = $cache->get($key);
    $challenge['answer'] = [$answer];
    $cache->put($key, $challenge, 90);
    Carbon::setTestNow(Carbon::now()->addSecond());

    return $id;
}
$uniform = drag(160);
foreach ($uniform['trackList'] as $i => $p) {
    $uniform['trackList'][$i] = array_replace($p, ['t' => $i * 50, 'x' => min($i, 7) * 20, 'y' => 0]);
}
$report = TrackAnalyzer::analyze('SLIDER', $uniform, 500);
expectTrue($report['score'] >= 70 && in_array('uniform_acceleration', $report['signals']), 'uniform');
expectTrue(TrackAnalyzer::analyze('SLIDER', drag(160), 0)['score'] === 100, 'server clock');
$burst = ['startTime' => 0, 'stopTime' => 500, 'trackList' => []];
foreach ([0, 1, 2] as $i) {
    $burst['trackList'][] = ['x' => 100 * $i, 'y' => 100, 't' => $i, 'type' => 'click'];
}
expectTrue(TrackAnalyzer::analyze('WORD_IMAGE_CLICK', $burst, 700)['score'] >= 70, 'burst');
$id = fixture($captcha, $cache, $request, 140);
expectTrue(! $captcha->check($id, $uniform, $request), 'reject regular motion');
$id = fixture($captcha, $cache, $request);
expectTrue((bool) $captcha->check($id, drag(160), $request), 'ordinary');
$pending = fixture($captcha, $cache, $request);
$id = fixture($captcha, $cache, $request);
$translated = drag(160);
foreach ($translated['trackList'] as $i => $point) {
    $translated['trackList'][$i]['x'] += 133;
}
expectTrue(! $captcha->check($id, $translated, $request), 'translated replay');
expectTrue(! $captcha->check($pending, drag(160), $request), 'stale level');
expectTrue($captcha->generate('POW', $request)['data']['POW'][2] === 4, 'strict');
expectTrue($captcha->generate('POW', $other)['data']['POW'][2] === 2, 'ip isolation');
$id = fixture($captcha, $cache, $request);
expectTrue(! $captcha->check($id, drag(164), $request), 'strict tolerance');
expectTrue(! $captcha->generate('SLIDER', $request), 'block');
Carbon::setTestNow(Carbon::now()->addSeconds(91));
expectTrue($captcha->generate('POW', $request)['data']['POW'][2] === 2, 'unblock');
Carbon::setTestNow(Carbon::now()->addSeconds(301));
$id = fixture($captcha, $cache, $request);
expectTrue((bool) $captcha->check($id, drag(160), $request), 'fingerprint expiry');
foreach (['observe', 'off'] as $mode) {
    $config['risk']['mode'] = $mode;
    $captcha = new Captcha($cache, $config);
    $id = fixture($captcha, $cache, $request, 140);
    expectTrue((bool) $captcha->check($id,$uniform,$request), $mode);
    $id = fixture($captcha,$cache,$request);
    expectTrue(! $captcha->check($id,[],$request),'base rules '.$mode);
}
Carbon::setTestNow();
echo "Risk OK\n";
