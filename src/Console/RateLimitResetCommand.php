<?php

declare(strict_types=1);

namespace Alphavel\RateLimit\Console;

use Alphavel\Console\Command;
use Alphavel\RateLimit\Drivers\SwooleTableDriver;

/**
 * Reseta o rate limiting de uma chave específica
 * 
 * Performance: O(1) - operação direta no Swoole Table
 */
class RateLimitResetCommand extends Command
{
    protected string $signature = 'rate-limit:reset 
                                    {key : Chave a ser resetada (ex: ip:192.168.1.1)}
                                    {--all : Resetar TODAS as chaves (use com cuidado!)}';
    protected string $description = 'Reseta o rate limiting de uma chave específica';

    public function handle(SwooleTableDriver $driver): int
    {
        // Reset ALL (operação perigosa)
        if ($this->option('all')) {
            if (!$this->confirm('⚠️  Tem certeza que deseja resetar TODAS as chaves?', false)) {
                $this->info('Operação cancelada.');
                return self::SUCCESS;
            }
            
            $entries = $driver->list(false);
            $count = 0;
            
            foreach (array_keys($entries) as $key) {
                if ($driver->reset($key)) {
                    $count++;
                }
            }
            
            $this->success("✅ {$count} chaves foram resetadas.");
            return self::SUCCESS;
        }

        // Reset única chave
        $key = $this->argument('key');
        
        if (empty($key)) {
            $this->error('❌ Você deve fornecer uma chave ou usar --all');
            return self::FAILURE;
        }

        if ($driver->reset($key)) {
            $this->success("✅ Chave '{$key}' foi resetada com sucesso.");
            $this->line('');
            $this->line("A chave agora tem:");
            $this->line("  - Tentativas: 0");
            $this->line("  - Status: Ativo (não bloqueado)");
            return self::SUCCESS;
        }

        $this->error("❌ Chave '{$key}' não encontrada ou não pode ser resetada.");
        $this->line('');
        $this->comment("Dica: Use 'php alphavel rate-limit:list' para ver chaves disponíveis.");
        
        return self::FAILURE;
    }
}
