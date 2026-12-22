<?php

namespace App\Console\Commands;

use App\Services\SeoAuditService;
use Illuminate\Console\Command;

class SeoAudit extends Command
{
    protected $signature = 'site:seo-audit';

    protected $description = 'Scan every public page and refresh the SEO checklist scores';

    public function handle(SeoAuditService $service): int
    {
        $count = $service->auditAll(fn ($n) => $n % 50 === 0 && $this->line("… {$n} pages"));
        $this->info("Scanned {$count} pages.");

        return self::SUCCESS;
    }
}
