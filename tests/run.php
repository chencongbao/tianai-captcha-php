<?php

use Chencongbao\Tianai\Captcha;
use Chencongbao\Tianai\Matcher;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

$loader = require $argv[1] ?? __DIR__.'/../vendor/autoload.php';
require __DIR__.'/local-source.php';
function expectTrue(bool $value, string $label): void
{
    if (! $value) {
        throw new RuntimeException($label);
    }
}
$config = require __DIR__.'/../config/tianai.php';
$cache = new Repository(new ArrayStore);
$captcha = new Captcha($cache, $config);
$request = Request::create('/');
$other = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '192.0.2.1']);
expectTrue($captcha->generate('UNKNOWN', $request) === null, 'type');
foreach ($config['types'] as $type) {
    $payload = $captcha->generate($type, $request);
    $id = $payload['id'];
    $answer = $cache->get("tac:challenge:$id")['answer'];
    $data = ['startTime' => 1000, 'stopTime' => 1500];
    if ($type === 'POW') {
        $nonces = [];
        for ($i = 1; $i <= $answer[2]; $i++) {
            $salt = substr(hash('sha256', $id.$i), 0, $answer[1]);
            $target = substr(hash('sha256', $id.$i.'d'), 0, $answer[0]);
            $n = 0;
            while (! str_starts_with(hash('sha256', $salt.$n), $target)) {
                $n++;
            }
            $nonces[] = $n;
        }
        $data['data'] = implode('-', $nonces);
    } else {
        $image = base64_decode(explode(',', $payload['backgroundImage'])[1], true);
        expectTrue(array_slice(getimagesizefromstring($image), 0, 2) === [600, 360], 'image');
        if ($type === 'WORD_IMAGE_CLICK') {
            foreach ($answer as $i => [$x,$y]) {
                $data['trackList'][] = ['x' => $x, 'y' => $y, 'type' => 'click', 't' => $i * 200];
            }
        } else {
            $data = drag($answer[0]);
        }
    }
    $bad = $data;
    if ($type === 'POW') {
        $bad['data'] = '-';
    } else {
        $bad['trackList'][array_key_last($bad['trackList'])]['x'] += 50;
    }
    expectTrue(! Matcher::matches($type, $answer, $bad, $id), 'wrong answer');
    expectTrue(! $captcha->verify($id, $request, $type, 'login'), 'challenge cannot authorize');
    expectTrue(! $captcha->check($id, $data, $other), 'binding');
    Carbon::setTestNow(Carbon::now()->addSecond());
    $proof = $captcha->check($id, $data, $request);
    expectTrue(is_string($proof) && $proof !== $id, 'valid '.$type);
    expectTrue(! $captcha->check($id, $data, $request), 'replay');
    $foreign = new Captcha($cache, ['cache_namespace' => 'foreign:'] + $config);
    expectTrue(! $foreign->verify($proof, $request, $type, 'login'), 'foreign proof rejected without consuming original');
    expectTrue(! $captcha->verify($proof, $other, $type, 'login'), 'proof binding');
    expectTrue($captcha->verify($proof, $request, $type, 'login'), 'proof');
    expectTrue(! $captcha->verify($proof, $request), 'proof replay');
    echo "$type OK\n";
}
$id = $captcha->generate('SLIDER', $request)['id'];
$captcha->check($id, [], $request);
expectTrue(! $cache->has("tac:challenge:$id"), 'failed challenge consumed');
$id = $captcha->generate('SLIDER', $request)['id'];
Carbon::setTestNow(Carbon::now()->addMinutes(5));
expectTrue(! $cache->has("tac:challenge:$id"), 'expiry');

function drag(int $distance): array
{
    $tracks = [];
    foreach ([0, 0.04, 0.15, 0.34, 0.6, 0.82, 0.94, 1, 1] as $i => $fraction) {
        $tracks[] = ['type' => $i === 0 ? 'down' : ($i === 8 ? 'up' : 'move'), 'x' => (int) round($fraction * $distance), 'y' => 20 + $i % 3, 't' => [0, 40, 72, 121, 163, 210, 267, 345, 400][$i]];
    }

    return ['startTime' => 1000, 'stopTime' => 1400, 'trackList' => $tracks];
}

require __DIR__.'/risk.php';
require __DIR__.'/hardening.php';
