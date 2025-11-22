<?php

declare(strict_types=1);

namespace Alphavel\RateLimit\Console;

use Alphavel\Console\Command;
use Alphavel\RateLimit\Drivers\SwooleTableDriver;

/**
 * Lista todas as chaves com rate limiting ativo
 * 
 * Performance: O(n) onde n = número de entradas na tabela
 * Com --blocked: O(n) filtrando apenas bloqueadas
 */
class RateLimitListCommand extends Command
{
    protected string $signature = 'rate-limit:list 
                                    {--blocked : Exibir apenas chaves bloqueadas}
                                    {--limit=50 : Número máximo de entradas a exibir}
                                    {--json : Exibir saída em formato JSON}';
    protected string $description = 'Lista todas as chaves com rate limiting ativo';

    public function handle(SwooleTableDriver $driver): int
    {
        $blockedOnly = $this->option('blocked');
        $limit = (int) $this->option('limit');
        
        $entries = $driver->list($blockedOnly);
        
        if (empty($entries)) {
            if ($blockedOnly) {
                $this->info('✅ Nenhuma chave bloqueada no momento.');
            } else {
                $this->info('ℹ️  Nenhuma entrada de rate limiting ativa.');
            }
            return self::SUCCESS;
        }

        // JSON output
        if ($this->option('json')) {
            $output = array_slice($entries, 0, $limit);
            $this->line(json_encode($output, JSON_PRETTY_PRINT));
            return self::SUCCESS;
        }

        // Cabeçalho
        $title = $blockedOnly ? 'Chaves Bloqueadas' : 'Rate Limiting Ativo';
        $this->info("📋 {$title}");
        $this->line('');
        
        // Tabela de entradas
        $count = 0;
        foreach ($entries as $key => $data) {
            if ($count >= $limit) {
                break;
            }
            
            $count++;
            
            // Cor baseada em status
            $color = $data['blocked'] ? 'error' : 'comment';
            $status = $data['blocked'] ? '🔴 BLOQUEADO' : '🟢 ATIVO';
            
            $this->line("  <{$color}>{$key}</>");
            $this->line("    Status: {$status}");
            $this->line("    Tentativas: {$data['attempts']}");
            $this->line("    Última tentativa: " . date('Y-m-d H:i:s', $data['last_attempt']));
            
            if ($data['blocked']) {
                $unblockAt = date('Y-m-d H:i:s', $data['block_until']);
                $secondsLeft = $data['block_until'] - time();
                $this->line("    Desbloqueio: {$unblockAt} ({$secondsLeft}s restantes)");
            }
            
            $this->line('');
        }
        
        // Sumário
        $total = count($entries);
        if ($total > $limit) {
            $remaining = $total - $limit;
            $this->comment("Exibindo {$limit} de {$total} entradas. ({$remaining} não exibidas)");
            $this->comment("Use --limit=N para exibir mais entradas.");
        } else {
            $this->comment("Total: {$total} " . ($blockedOnly ? 'bloqueadas' : 'entradas'));
        }
        
        return self::SUCCESS;
    }
}
