<?php

namespace Alphavel\RateLimit\Drivers;

use Swoole\Table;

class SwooleTableDriver implements DriverInterface
{
    private static ?Table $table = null;
    private static ?Table $globalTable = null;
    private static bool $initialized = false;

    /**
     * Inicializa Swoole Tables (DEVE ser chamado antes do server->start())
     *
     * @param int $maxEntries Número máximo de chaves únicas (IPs, users, etc)
     * @return void
     */
    public static function init(int $maxEntries = 100000): void
    {
        if (self::$initialized) {
            return; // Já inicializado
        }

        // Tabela principal: armazena contadores por chave (IP/User/Endpoint)
        self::$table = new Table($maxEntries);
        self::$table->column('attempts', Table::TYPE_INT);      // Contador de requests
        self::$table->column('reset_at', Table::TYPE_INT);      // Timestamp de reset
        self::$table->column('blocked_until', Table::TYPE_INT); // Timestamp de bloqueio
        self::$table->create();

        // Tabela global: contadores globais (proteção DDoS)
        self::$globalTable = new Table(100);
        self::$globalTable->column('count', Table::TYPE_INT);
        self::$globalTable->column('reset_at', Table::TYPE_INT);
        self::$globalTable->create();

        self::$initialized = true;

        echo "[RateLimit] Swoole Table initialized: {$maxEntries} entries, " 
             . number_format(self::$table->memorySize / 1024 / 1024, 2) . " MB\n";
    }

    /**
     * Verifica se tabela foi inicializada
     */
    private function ensureInitialized(): void
    {
        if (!self::$initialized) {
            throw new \RuntimeException(
                'SwooleTableDriver not initialized. Call SwooleTableDriver::init() before server->start()'
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function check(string $key, int $limit, int $window): array
    {
        $this->ensureInitialized();

        $now = time();

        // Verifica se está bloqueado temporariamente
        $data = self::$table->get($key);

        if ($data && isset($data['blocked_until']) && $data['blocked_until'] > $now) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset_at' => $data['blocked_until'],
                'retry_after' => $data['blocked_until'] - $now,
                'reason' => 'temporarily_blocked'
            ];
        }

        // Primeira request ou janela expirada
        if (!$data || $data['reset_at'] <= $now) {
            self::$table->set($key, [
                'attempts' => 1,
                'reset_at' => $now + $window,
                'blocked_until' => 0
            ]);

            return [
                'allowed' => true,
                'remaining' => $limit - 1,
                'reset_at' => $now + $window,
                'retry_after' => 0
            ];
        }

        // Verifica limite
        if ($data['attempts'] >= $limit) {
            // Bloqueia temporariamente se exceder muito o limite
            $excess = $data['attempts'] - $limit;

            if ($excess > $limit * 0.5) { // Excedeu 50% do limite
                $blockTime = min($window * 2, 300); // Máximo 5 minutos
                self::$table->set($key, [
                    'attempts' => $data['attempts'],
                    'reset_at' => $data['reset_at'],
                    'blocked_until' => $now + $blockTime
                ]);

                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'reset_at' => $data['reset_at'],
                    'retry_after' => $data['reset_at'] - $now,
                    'reason' => 'rate_limit_exceeded_blocked'
                ];
            }

            return [
                'allowed' => false,
                'remaining' => 0,
                'reset_at' => $data['reset_at'],
                'retry_after' => $data['reset_at'] - $now,
                'reason' => 'rate_limit_exceeded'
            ];
        }

        // Incrementa contador (operação atômica)
        self::$table->incr($key, 'attempts', 1);

        return [
            'allowed' => true,
            'remaining' => $limit - ($data['attempts'] + 1),
            'reset_at' => $data['reset_at'],
            'retry_after' => 0
        ];
    }

    /**
     * Verifica rate limit global (proteção DDoS)
     *
     * @param int $limit Requests por janela
     * @param int $window Janela em segundos
     * @return array
     */
    public function checkGlobal(int $limit, int $window): array
    {
        $this->ensureInitialized();

        $key = 'global';
        $now = time();

        $data = self::$globalTable->get($key);

        if (!$data || $data['reset_at'] <= $now) {
            self::$globalTable->set($key, [
                'count' => 1,
                'reset_at' => $now + $window
            ]);

            return [
                'allowed' => true,
                'remaining' => $limit - 1,
                'reset_at' => $now + $window
            ];
        }

        if ($data['count'] >= $limit) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset_at' => $data['reset_at'],
                'retry_after' => $data['reset_at'] - $now,
                'reason' => 'global_rate_limit_exceeded'
            ];
        }

        self::$globalTable->incr($key, 'count', 1);

        return [
            'allowed' => true,
            'remaining' => $limit - ($data['count'] + 1),
            'reset_at' => $data['reset_at']
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function reset(string $key): void
    {
        $this->ensureInitialized();
        self::$table->del($key);
    }

    /**
     * {@inheritdoc}
     */
    public function block(string $key, int $duration): void
    {
        $this->ensureInitialized();

        $now = time();
        self::$table->set($key, [
            'attempts' => 0,
            'reset_at' => $now + $duration,
            'blocked_until' => $now + $duration
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function stats(): array
    {
        $this->ensureInitialized();

        $stats = [
            'total_entries' => 0,
            'blocked' => 0,
            'active' => 0,
            'memory_usage' => self::$table->memorySize,
            'memory_usage_mb' => round(self::$table->memorySize / 1024 / 1024, 2)
        ];

        $now = time();

        foreach (self::$table as $key => $data) {
            $stats['total_entries']++;

            if (isset($data['blocked_until']) && $data['blocked_until'] > $now) {
                $stats['blocked']++;
            } elseif ($data['reset_at'] > $now) {
                $stats['active']++;
            }
        }

        return $stats;
    }

    /**
     * Lista todas as chaves ativas
     *
     * @return array
     */
    public function list(): array
    {
        $this->ensureInitialized();

        $entries = [];
        $now = time();

        foreach (self::$table as $key => $data) {
            if ($data['reset_at'] > $now) {
                $entries[$key] = [
                    'attempts' => $data['attempts'],
                    'reset_at' => $data['reset_at'],
                    'reset_in' => $data['reset_at'] - $now,
                    'blocked' => isset($data['blocked_until']) && $data['blocked_until'] > $now
                ];
            }
        }

        return $entries;
    }
}
