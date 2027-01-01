<?php

namespace Chencongbao\Tianai;

use Chencongbao\Tianai\Risk\RiskEngine;
use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use RuntimeException;

final class Captcha
{
    private RiskEngine $risk;

    public function __construct(private Repository $cache, private array $config)
    {

        $defaults = require __DIR__.'/../config/tianai.php';
        $this->risk = new RiskEngine($cache, ($config['risk'] ?? []) + $defaults['risk']);
    }

    private function binding(Request $request): string
    {
        return hash('sha256', $request->ip()."\0".$request->userAgent());
    }

    public function generate(string $type, Request $request, string $scene = 'login'): ?array
    {
        if (! in_array($scene, $this->config['scenes'] ?? ['login'], true)) {
            return null;
        }
        try {
            return $this->issue($type, $request, $scene);
        } catch (\Exception $e) {
            $this->unavailable($e);

            return null;
        }
    }

    private function unavailable(\Exception $exception): void
    {
        // Never log request data, answers or backend connection details.
        error_log('Tianai operation unavailable: '.get_class($exception));
    }

    private function issue(string $type, Request $request, string $scene): ?array
    {
        if (! in_array($type, $this->config['types'], true)) {
            return null;
        }
        $level = $this->risk->level($request);
        if ($level === 'blocked') {
            return null;
        }
        Resources::validate(['types' => [$type]] + $this->config);
        $strict = $level === 'strict';
        $id = bin2hex(random_bytes(24));
        [$payload,$answer] = (new Renderer($this->config))->render($type, $strict);
        $this->save('challenge', $id, ['scene' => $scene, 'issued' => RiskEngine::milliseconds(), 'strict' => $strict, 'type' => $type, 'answer' => $answer, 'binding' => $this->binding($request)], $this->config['ttl']);

        return ['id' => $id, 'type' => $type] + $payload;
    }

    private function cacheKey(string $kind, string $id): string
    {
        $namespace = $this->config['cache_namespace'] ?? '';

        return "tac:{$namespace}{$kind}:{$id}";
    }

    private function save(string $kind, string $id, array $data, int $ttl): void
    {
        if (! $this->cache->put($this->cacheKey($kind, $id), $data, $ttl)) {
            throw new RuntimeException('Captcha cache unavailable');
        }
    }

    private function consume(string $kind, string $id, Request $request): ?array
    {
        if (! preg_match('/\A[a-f0-9]{48}\z/', $id)) {
            return null;
        }
        $key = $this->cacheKey($kind, $id);
        if (! $this->cache->has($key)) {
            return null;
        }
        $result = $this->cache->lock("$key:lock", 10)->get(function () use ($key, $request) {
            $value = $this->cache->get($key);
            if (! $value || $value['binding'] !== $this->binding($request) || ! $this->cache->forget($key)) {
                return null;
            }

            return $value;
        });

        return $result ?: null;
    }

    public function check(string $id, array $data, Request $request, ?\Closure $diagnostics = null): ?string
    {
        try {
            return $this->matchChallenge($id, $data, $request, $diagnostics);
        } catch (\Exception $e) {
            $this->unavailable($e);

            return null;
        }
    }

    private function matchChallenge(string $id, array $data, Request $request, ?\Closure $diagnostics): ?string
    {
        $challenge = $this->consume('challenge', $id, $request);
        $level = $this->risk->level($request);
        if (! isset($challenge['scene'],$challenge['issued'],$challenge['strict']) || $level === 'blocked' || ($level === 'strict' && ! $challenge['strict'])) {
            return null;
        }
        if (! in_array($challenge['scene'], $this->config['scenes'] ?? ['login'], true) || ! in_array($challenge['type'], $this->config['types'], true)) {
            return null;
        }
        $matched = Matcher::matches($challenge['type'], $challenge['answer'], $data, $id, $challenge['strict']);
        if (! $this->risk->accept($request, $challenge, $data, $matched, $diagnostics)) {
            return null;
        }
        $token = bin2hex(random_bytes(24));
        $this->save('proof', $token, ['scene' => $challenge['scene'], 'binding' => $challenge['binding'], 'type' => $challenge['type']], $this->config['proof_ttl']);

        return $token;
    }

    public function verify(string $token, Request $request, ?string $requiredType = null, ?string $scene = null): bool
    {
        // Existing multi-admin instances already use a dedicated server-side namespace per purpose.
        if ($scene === null && ! empty($this->config['cache_namespace'])) {
            $scene = 'login';
        }
        if (! in_array($requiredType, $this->config['types'], true) || ! in_array($scene, $this->config['scenes'] ?? ['login'], true)) {
            return false;
        }
        try {
            $proof = $this->consume('proof', $token, $request);

            return $proof !== null && ($proof['scene'] ?? null) === $scene && $proof['type'] === $requiredType;
        } catch (\Exception $e) {
            $this->unavailable($e);

            return false;
        }
    }
}
