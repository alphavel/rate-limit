<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Rate Limiting Driver
    |--------------------------------------------------------------------------
    |
    | Driver padrão para rate limiting.
    | Opções: 'swoole' (recomendado)
    |
    */
    'driver' => env('RATE_LIMIT_DRIVER', 'swoole'),

    /*
    |--------------------------------------------------------------------------
    | Swoole Table Configuration
    |--------------------------------------------------------------------------
    |
    | Configuração da Swoole Table (shared memory)
    |
    */
    'swoole' => [
        'max_entries' => env('RATE_LIMIT_MAX_ENTRIES', 100000), // 100k IPs únicos
        // Memory usage: ~16 bytes/entry = 1.6MB para 100k entries
    ],

    /*
    |--------------------------------------------------------------------------
    | Global Rate Limiting (DDoS Protection)
    |--------------------------------------------------------------------------
    |
    | Rate limit global aplicado a TODAS as requests antes dos limites específicos.
    | Útil para proteção contra DDoS.
    |
    */
    'enable_global' => env('RATE_LIMIT_ENABLE_GLOBAL', false),
    'global_limit' => env('RATE_LIMIT_GLOBAL', 10000), // 10k req/s
    'global_window' => 1, // 1 segundo

    /*
    |--------------------------------------------------------------------------
    | Default Limits
    |--------------------------------------------------------------------------
    |
    | Limites padrão caso não especificado no middleware
    |
    */
    'default_limit' => env('RATE_LIMIT_DEFAULT', 1000),
    'default_window' => env('RATE_LIMIT_WINDOW', 60), // 60 segundos = 1 minuto

    /*
    |--------------------------------------------------------------------------
    | Whitelist
    |--------------------------------------------------------------------------
    |
    | IPs que nunca são limitados (ex: load balancers, monitoring, etc)
    | Suporta IPs individuais e CIDR notation (ex: 192.168.1.0/24)
    |
    */
    'whitelist' => [
        '127.0.0.1',
        '::1',
        // Adicione seus IPs confiáveis aqui
    ],

    /*
    |--------------------------------------------------------------------------
    | Blacklist
    |--------------------------------------------------------------------------
    |
    | IPs permanentemente bloqueados
    |
    */
    'blacklist' => [
        // Adicione IPs maliciosos aqui
    ],
];
