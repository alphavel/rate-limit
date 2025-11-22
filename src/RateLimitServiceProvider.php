<?php

namespace Alphavel\RateLimit;

use Alphavel\Framework\ServiceProvider;
use Alphavel\RateLimit\Drivers\SwooleTableDriver;
use Alphavel\RateLimit\Middleware\RateLimitMiddleware;

class RateLimitServiceProvider extends ServiceProvider
{
    /**
     * Register services
     * 
     * Performance: O(1) - apenas registra singletons
     */
    public function register(): void
    {
        // Merge config (não sobreescreve user config)
        $this->mergeConfigFrom(
            __DIR__ . '/../config/rate_limit.php',
            'rate_limit'
        );

        // Register driver como singleton (instância única compartilhada)
        $this->app->singleton(SwooleTableDriver::class, function ($app) {
            return new SwooleTableDriver();
        });

        // Register middleware como singleton (com config)
        $this->app->singleton(RateLimitMiddleware::class, function ($app) {
            $config = $app->make('config')->get('rate_limit', []);
            
            return new RateLimitMiddleware(
                $app->make(SwooleTableDriver::class),
                $config
            );
        });
    }

    /**
     * Bootstrap services
     * 
     * Performance: O(1) - executa apenas no boot
     */
    public function boot(): void
    {
        // Publish config (apenas em CLI)
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/rate_limit.php' => $this->app->configPath('rate_limit.php'),
            ], 'rate-limit-config');
            
            // Register console commands
            $this->commands([
                Console\RateLimitStatsCommand::class,
                Console\RateLimitListCommand::class,
                Console\RateLimitResetCommand::class,
                Console\RateLimitBlockCommand::class,
            ]);
        }

        // Register middleware alias no router
        $router = $this->app->make('router');
        
        if (method_exists($router, 'aliasMiddleware')) {
            $router->aliasMiddleware('rate_limit', RateLimitMiddleware::class);
        }

        // ⚠️ CRÍTICO: Inicializa Swoole Table no boot
        // Isso é executado ANTES de $server->start() no Swoole
        // Performance: O(1) - apenas cria shared memory
        if (php_sapi_name() === 'cli' && extension_loaded('swoole')) {
            $maxEntries = $this->app->make('config')->get('rate_limit.swoole.max_entries', 100000);
            
            // Só inicializa se não foi inicializado manualmente
            // Permite usuário ter controle no bootstrap/server.php
            try {
                SwooleTableDriver::init($maxEntries);
            } catch (\RuntimeException $e) {
                // Já foi inicializado manualmente - OK
            }
        }
    }

    /**
     * Get the services provided by the provider
     * 
     * Isso permite lazy loading do provider
     */
    public function provides(): array
    {
        return [
            SwooleTableDriver::class,
            RateLimitMiddleware::class,
        ];
    }
}
