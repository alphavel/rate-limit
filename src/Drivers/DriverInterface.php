<?php

namespace Alphavel\RateLimit\Drivers;

interface DriverInterface
{
    /**
     * Verifica se request é permitido e incrementa contador
     *
     * @param string $key Chave única (ex: ip:192.168.1.1)
     * @param int $limit Máximo de requests permitidos
     * @param int $window Janela de tempo em segundos
     * @return array ['allowed' => bool, 'remaining' => int, 'reset_at' => int, 'retry_after' => int]
     */
    public function check(string $key, int $limit, int $window): array;

    /**
     * Reseta contador para uma chave
     *
     * @param string $key
     * @return void
     */
    public function reset(string $key): void;

    /**
     * Bloqueia uma chave por determinado tempo
     *
     * @param string $key
     * @param int $duration Duração em segundos
     * @return void
     */
    public function block(string $key, int $duration): void;

    /**
     * Obtém estatísticas do rate limiter
     *
     * @return array
     */
    public function stats(): array;
}
