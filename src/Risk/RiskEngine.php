<?php

namespace Chencongbao\Tianai\Risk;

use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;

final class RiskEngine
{
    public function __construct(private Repository $cache, private array $settings)
    {
        if (! in_array($settings['mode'], ['enforce', 'observe', 'off'], true)) {
            throw new \InvalidArgumentException('Invalid captcha risk mode');
        }
        foreach (['reject_score', 'strict_score', 'window', 'step_up_after', 'block_after', 'block_seconds', 'replay_ttl'] as $name) {
            if (! is_int($settings[$name]) || $settings[$name] < 1) {
                throw new \InvalidArgumentException("Invalid captcha risk setting: $name");
            }
        }
        if ($settings['strict_score'] > $settings['reject_score'] || $settings['reject_score'] > 100 || $settings['step_up_after'] >= $settings['block_after']) {
            throw new \InvalidArgumentException('Invalid captcha risk thresholds');
        }
    }

    public static function milliseconds(): int
    {
        return Carbon::now()->getTimestampMs();
    }

    private function key(Request $request): string
    {
        return 'tac:risk:'.($this->settings['namespace'] ?? '').hash('sha256', (string) $request->ip());
    }

    public function level(Request $request): string
    {
        if ($this->settings['mode'] !== 'enforce') {
            return 'normal';
        }
        $key = $this->key($request);
        if ($this->cache->has($key.':block')) {
            return 'blocked';
        }

        return $this->cache->get($key, 0) >= $this->settings['step_up_after'] ? 'strict' : 'normal';
    }

    /** Called only for a matching client after atomic challenge consumption. */
    public function accept(Request $request, array $challenge, array $data, bool $matched, ?\Closure $diagnostics = null): bool
    {
        $mode = $this->settings['mode'];
        if ($mode === 'off') {
            return $matched;
        }
        $key = $this->key($request);
        $score = 0;
        $signals = [];
        $repeated = false;
        if (! $matched) {
            $signals[] = 'mismatch';
        } elseif ($challenge['type'] !== 'POW') {
            $result = TrackAnalyzer::analyze($challenge['type'], $data, self::milliseconds() - $challenge['issued']);
            $score = $result['score'];
            $signals = $result['signals'];
            $fingerprint = $key.':track:'.$challenge['type'].':'.$result['fingerprint'];
            // Serialize the first use even on cache drivers without atomic add().
            $fresh = $this->cache->lock($fingerprint.':lock', 5)->block(1, function () use ($fingerprint) {
                if ($this->cache->has($fingerprint)) {
                    return false;
                }
                if (! $this->cache->put($fingerprint, 1, $this->settings['replay_ttl'])) {
                    throw new RuntimeException('Cannot save captcha fingerprint');
                }

                return true;
            });
            if (! $fresh) {
                $repeated = true;
                $signals[] = 'repeat';
                $score = 100;
            }
        }
        $limit = $challenge['strict'] ? $this->settings['strict_score'] : $this->settings['reject_score'];
        $reject = ! $matched || $repeated || $score >= $limit;
        if ($reject && $mode === 'enforce') {
            $this->recordFailure($key, $repeated ? 2 : 1);
        }
        if ($this->settings['log'] && ($signals || $reject)) {
            logger()->info('tianai.risk', ['type' => $challenge['type'], 'mode' => $mode, 'strict' => $challenge['strict'], 'score' => $score, 'signals' => $signals, 'reject' => $reject]);
        }

        if ($diagnostics) {
            $diagnostics(['matched' => $matched, 'score' => $matched && $challenge['type'] !== 'POW' ? $score : null, 'signals' => $signals]);
        }

        return $matched && ($mode === 'observe' || ! $reject);
    }

    private function recordFailure(string $key, int $weight): void
    {
        $this->cache->lock($key.':lock', 5)->block(2, function () use ($key, $weight) {
            $count = $this->cache->get($key, 0) + $weight;
            if ($count >= $this->settings['block_after']) {
                if (! $this->cache->put($key.':block', 1, $this->settings['block_seconds'])) {
                    throw new RuntimeException('Cannot save captcha block');
                }
                $this->cache->forget($key);
            } elseif (! $this->cache->put($key, $count, $this->settings['window'])) {
                throw new RuntimeException('Cannot save captcha failures');
            }
        });
    }
}
