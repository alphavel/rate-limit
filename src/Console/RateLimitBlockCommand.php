<?php

declare(strict_types=1);

namespace Alphavel\RateLimit\Console;

use Alphavel\Console\Command;
use Alphavel\RateLimit\Drivers\SwooleTableDriver;

/**
 * Bloqueia uma chave específica por um período determinado
 * 
 * Performance: O(1) - operação direta no Swoole Table
 */
class RateLimitBlockCommand extends Command
{
    protected string $signature = 'rate-limit:block 
                                    {key : Chave a ser bloqueada (ex: ip:192.168.1.1)}
                                    {--duration=3600 : Duração do bloqueio em segundos (padrão: 1 hora)}
                                    {--reason= : Motivo do bloqueio (opcional)}';
    protected string $description = 'Bloqueia uma chave específica por um período determinado';

    public function handle(SwooleTableDriver $driver): int
    {
        $key = $this->argument('key');
        $duration = (int) $this->option('duration');
        $reason = $this->option('reason');
        
        if (empty($key)) {
            $this->error('❌ Você deve fornecer uma chave para bloquear.');
            return self::FAILURE;
        }

        if ($duration <= 0) {
            $this->error('❌ A duração deve ser maior que 0 segundos.');
            return self::FAILURE;
        }

        // Confirmar bloqueio
        $durationFormatted = $this->formatDuration($duration);
        $this->warn("⚠️  Você está prestes a bloquear a chave: {$key}");
        $this->warn("   Duração: {$durationFormatted}");
        
        if ($reason) {
            $this->warn("   Motivo: {$reason}");
        }
        
        if (!$this->confirm('Confirmar bloqueio?', true)) {
            $this->info('Operação cancelada.');
            return self::SUCCESS;
        }

        // Executar bloqueio
        if ($driver->block($key, $duration)) {
            $unblockAt = date('Y-m-d H:i:s', time() + $duration);
            
            $this->success("✅ Chave '{$key}' foi bloqueada com sucesso.");
            $this->line('');
            $this->line("Detalhes do bloqueio:");
            $this->line("  - Duração: {$durationFormatted}");
            $this->line("  - Desbloqueio em: {$unblockAt}");
            
            if ($reason) {
                $this->line("  - Motivo: {$reason}");
            }
            
            $this->line('');
            $this->comment("Para desbloquear antes do tempo, use:");
            $this->comment("  php alphavel rate-limit:reset {$key}");
            
            return self::SUCCESS;
        }

        $this->error("❌ Não foi possível bloquear a chave '{$key}'.");
        return self::FAILURE;
    }

    /**
     * Formata duração em segundos para formato legível
     * 
     * @param int $seconds
     * @return string
     */
    private function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return "{$seconds} segundo" . ($seconds !== 1 ? 's' : '');
        }

        if ($seconds < 3600) {
            $minutes = round($seconds / 60);
            return "{$minutes} minuto" . ($minutes !== 1 ? 's' : '');
        }

        if ($seconds < 86400) {
            $hours = round($seconds / 3600, 1);
            return "{$hours} hora" . ($hours !== 1.0 ? 's' : '');
        }

        $days = round($seconds / 86400, 1);
        return "{$days} dia" . ($days !== 1.0 ? 's' : '');
    }
}
