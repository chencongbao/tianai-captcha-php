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

    public function generate(string $type, Request $request): ?array
    {
        if (! in_array($type, $this->config['types'], true)) {
            return null;
        }
        $level = $this->risk->level($request);
        if ($level === 'blocked') {
            return null;
        }
        $strict = $level === 'strict';
        $id = bin2hex(random_bytes(24));
        [$payload,$answer] = (new Renderer($this->config))->render($type, $strict);
        $this->save('challenge', $id, ['issued' => RiskEngine::milliseconds(), 'strict' => $strict, 'type' => $type, 'answer' => $answer, 'binding' => $this->binding($request)], $this->config['ttl']);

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
        $challenge = $this->consume('challenge', $id, $request);
        $level = $this->risk->level($request);
        if (! isset($challenge['issued'],$challenge['strict']) || $level === 'blocked' || ($level === 'strict' && ! $challenge['strict'])) {
            return null;
        }
        $matched = Matcher::matches($challenge['type'], $challenge['answer'], $data, $id, $challenge['strict']);
        if (! $this->risk->accept($request, $challenge, $data, $matched, $diagnostics)) {
            return null;
        }
        $token = bin2hex(random_bytes(24));
        $this->save('proof', $token, ['binding' => $challenge['binding'], 'type' => $challenge['type']], $this->config['proof_ttl']);

        return $token;
    }

    public function verify(string $token, Request $request, ?string $requiredType = null): bool
    {
        $proof = $this->consume('proof', $token, $request);

        return $proof !== null && ($requiredType === null || $proof['type'] === $requiredType);
    }
}
