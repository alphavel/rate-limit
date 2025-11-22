<?php

namespace Alphavel\RateLimit\Middleware;

use Alphavel\Framework\Request;
use Alphavel\Framework\Response;
use Alphavel\RateLimit\Drivers\SwooleTableDriver;
use Closure;

class RateLimitMiddleware
{
    private SwooleTableDriver $driver;
    private array $whitelist;
    private array $blacklist;

    public function __construct(SwooleTableDriver $driver, array $config = [])
    {
        $this->driver = $driver;
        $this->whitelist = $config['whitelist'] ?? [];
        $this->blacklist = $config['blacklist'] ?? [];
    }

    /**
     * Handle rate limiting
     *
     * Syntax: rate_limit:limit,window,level
     *
     * Examples:
     * - rate_limit:1000,60,ip        → 1000 req/min por IP
     * - rate_limit:100,60,user       → 100 req/min por usuário autenticado
     * - rate_limit:10,60,endpoint    → 10 req/min neste endpoint específico
     * - rate_limit:10000,1,global    → 10k req/s global (proteção DDoS)
     *
     * @param Request $request
     * @param Closure $next
     * @param string $limit Número de requests permitidos
     * @param string $window Janela de tempo em segundos
     * @param string $level Nível de rate limiting (ip, user, endpoint, global)
     * @return Response
     */
    public function handle(
        Request $request,
        Closure $next,
        string $limit = '1000',
        string $window = '60',
        string $level = 'ip'
    ): Response {
        $limit = (int) $limit;
        $window = (int) $window;

        // Fast path: Whitelist check (evita overhead do rate limiting)
        if ($this->isWhitelisted($request)) {
            return $next($request);
        }

        // Fast path: Blacklist check (bloqueia imediatamente)
        if ($this->isBlacklisted($request)) {
            return $this->buildErrorResponse(
                'Your IP has been blocked.',
                ['allowed' => false, 'remaining' => 0, 'reset_at' => time() + 86400, 'retry_after' => 86400],
                403
            );
        }

        // Global rate limit (proteção DDoS) - executado primeiro
        if ($level === 'global') {
            $result = $this->driver->checkGlobal($limit, $window);

            if (!$result['allowed']) {
                return $this->buildErrorResponse(
                    'Global rate limit exceeded. Server is under heavy load.',
                    $result,
                    503 // Service Unavailable
                );
            }

            // Se global passou, continua para próximo middleware
            return $next($request);
        }

        // Specific rate limit
        $key = $this->resolveKey($request, $level);
        $result = $this->driver->check($key, $limit, $window);

        if (!$result['allowed']) {
            return $this->buildErrorResponse(
                $this->buildMessage($level, $limit, $window),
                $result,
                429 // Too Many Requests
            );
        }

        // Request permitido - prossegue
        $response = $next($request);

        // Adiciona headers informativos (apenas se resposta for bem-sucedida)
        if ($response->getStatusCode() < 400) {
            return $this->addHeaders($response, $result, $limit);
        }

        return $response;
    }

    /**
     * Resolve chave baseado no nível
     * 
     * Performance: O(1) - simples concatenação de strings
     */
    private function resolveKey(Request $request, string $level): string
    {
        // Fast path com match (PHP 8.1+)
        return match ($level) {
            'ip' => 'ip:' . $request->ip(),
            'user' => 'user:' . ($request->user()?->id ?? $request->ip()),
            'api_key' => 'key:' . ($request->header('X-API-Key') ?? $request->ip()),
            'endpoint' => 'ep:' . $request->ip() . ':' . $request->path(),
            'session' => 'sess:' . ($request->session()?->getId() ?? $request->ip()),
            default => 'ip:' . $request->ip()
        };
    }

    /**
     * Verifica se IP está na whitelist
     * 
     * Performance: O(n) onde n = tamanho da whitelist (geralmente < 10)
     * Otimização: Array de IPs exatos é verificado primeiro (O(1))
     */
    private function isWhitelisted(Request $request): bool
    {
        if (empty($this->whitelist)) {
            return false; // Fast path: sem whitelist
        }

        $ip = $request->ip();

        // Fast path: IPs exatos (mais comum)
        foreach ($this->whitelist as $whitelistedIp) {
            if (!str_contains($whitelistedIp, '/')) {
                // IP exato
                if ($ip === $whitelistedIp) {
                    return true;
                }
            }
        }

        // Slow path: CIDR notation (menos comum)
        foreach ($this->whitelist as $whitelistedIp) {
            if (str_contains($whitelistedIp, '/')) {
                if ($this->ipInCidr($ip, $whitelistedIp)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Verifica se IP está na blacklist
     * 
     * Performance: O(1) usando in_array (PHP otimiza internamente)
     */
    private function isBlacklisted(Request $request): bool
    {
        if (empty($this->blacklist)) {
            return false; // Fast path
        }

        return in_array($request->ip(), $this->blacklist, true);
    }

    /**
     * Verifica se IP está em range CIDR
     * 
     * Performance: O(1) - operações bitwise
     */
    private function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $mask] = explode('/', $cidr);

        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        
        if ($ipLong === false || $subnetLong === false) {
            return false;
        }

        $maskLong = -1 << (32 - (int) $mask);

        return ($ipLong & $maskLong) === ($subnetLong & $maskLong);
    }

    /**
     * Constrói mensagem de erro
     * 
     * Performance: O(1) - match statement pré-computado
     */
    private function buildMessage(string $level, int $limit, int $window): string
    {
        $unit = match ($window) {
            1 => 'second',
            60 => 'minute',
            3600 => 'hour',
            86400 => 'day',
            default => "{$window} seconds"
        };

        return match ($level) {
            'ip' => "Rate limit of {$limit} requests per {$unit} exceeded for your IP.",
            'user' => "Rate limit of {$limit} requests per {$unit} exceeded for your account.",
            'api_key' => "API key rate limit of {$limit} requests per {$unit} exceeded.",
            'endpoint' => "This endpoint allows maximum {$limit} requests per {$unit}.",
            default => "Rate limit of {$limit} requests per {$unit} exceeded."
        };
    }

    /**
     * Constrói resposta de erro
     * 
     * Performance: O(1) - array simples + JSON encode nativo
     */
    private function buildErrorResponse(string $message, array $result, int $status): Response
    {
        $body = [
            'error' => 'rate_limit_exceeded',
            'message' => $message,
            'retry_after' => $result['retry_after'] ?? 0,
            'reset_at' => $result['reset_at'] ?? time()
        ];

        if (isset($result['reason'])) {
            $body['reason'] = $result['reason'];
        }

        $response = Response::make()->json($body, $status);

        // Headers obrigatórios para 429
        $response->header('Retry-After', (string) ($result['retry_after'] ?? 60));
        $response->header('X-RateLimit-Limit', (string) ($result['limit'] ?? 0));
        $response->header('X-RateLimit-Remaining', '0');
        $response->header('X-RateLimit-Reset', (string) ($result['reset_at'] ?? time()));

        return $response;
    }

    /**
     * Adiciona headers de rate limit na resposta
     * 
     * Performance: O(1) - apenas adiciona headers
     */
    private function addHeaders(Response $response, array $result, int $limit): Response
    {
        return $response
            ->header('X-RateLimit-Limit', (string) $limit)
            ->header('X-RateLimit-Remaining', (string) max(0, $result['remaining']))
            ->header('X-RateLimit-Reset', (string) $result['reset_at']);
    }
}
