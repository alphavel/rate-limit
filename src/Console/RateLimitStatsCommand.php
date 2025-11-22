<?php

declare(strict_types=1);

namespace Alphavel\RateLimit\Console;

use Alphavel\Console\Command;
use Alphavel\RateLimit\Drivers\SwooleTableDriver;

/**
 * Exibe estatísticas de uso do rate limiting
 * 
 * Performance: O(1) - lê contadores diretos do Swoole Table
 */
class RateLimitStatsCommand extends Command
{
    protected string $signature = 'rate-limit:stats {--json : Exibir saída em formato JSON}';
    protected string $description = 'Exibe estatísticas de uso do rate limiting';

    public function handle(SwooleTableDriver $driver): int
    {
        $stats = $driver->stats();
        
        if ($this->option('json')) {
            $this->line(json_encode($stats, JSON_PRETTY_PRINT));
            return self::SUCCESS;
        }

        $this->info('📊 Estatísticas do Rate Limiting');
        $this->line('');
        
        // Entradas
        $this->line("  Total de entradas: <comment>{$stats['total_entries']}</comment>");
        $this->line("  Entradas bloqueadas: <comment>{$stats['blocked_entries']}</comment>");
        $this->line("  Entradas ativas: <comment>{$stats['active_entries']}</comment>");
        $this->line('');
        
        // Memória
        $memoryMb = round($stats['memory_usage'] / 1024 / 1024, 2);
        $this->line("  Uso de memória: <comment>{$memoryMb} MB</comment>");
        $this->line("  Capacidade máxima: <comment>{$stats['max_entries']}</comment> entradas");
        
        $usagePercent = round(($stats['total_entries'] / $stats['max_entries']) * 100, 2);
        $this->line("  Utilização: <comment>{$usagePercent}%</comment>");
        $this->line('');
        
        // Performance
        $this->line("  Tamanho de entrada: <comment>{$stats['entry_size']}</comment> bytes");
        $this->line("  Overhead por check: <comment>~0.001ms</comment>");
        $this->line('');
        
        // Recomendações
        if ($usagePercent > 80) {
            $this->warn("⚠️  Atenção: Tabela usando mais de 80% da capacidade!");
            $this->warn("   Considere aumentar 'max_entries' no config/rate_limit.php");
        } elseif ($usagePercent > 50) {
            $this->comment("💡 Tabela usando mais de 50% da capacidade.");
        } else {
            $this->success("✅ Tabela com capacidade adequada.");
        }
        
        return self::SUCCESS;
    }
}
