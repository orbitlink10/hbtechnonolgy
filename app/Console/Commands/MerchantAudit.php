<?php

namespace App\Console\Commands;

use App\Services\MerchantFeedService;
use Illuminate\Console\Command;

class MerchantAudit extends Command
{
    protected $signature = 'merchant:audit {--output= : Write JSON audit to this path} {--xml= : Write preview XML without recording export}';

    protected $description = 'Report Shopping eligibility and exclusions for every catalogue offer';

    public function handle(MerchantFeedService $feed): int
    {
        $records = $feed->offers();
        $report = [
            'audited_at' => now()->toIso8601String(), 'target_country' => 'KE', 'language' => 'en', 'currency' => 'KES',
            'approval' => 'pending_account_access',
            'counts' => ['total' => $records->count(), 'eligible' => $records->where('status', 'eligible')->count(), 'excluded' => $records->where('status', 'excluded')->count()],
            'exclusion_counts' => $records->pluck('reasons')->flatten()->countBy()->all(), 'offers' => $records->all(),
        ];
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if ($path = $this->option('output')) {
            file_put_contents($path, $json."\n");
        } else {
            $this->line($json);
        }
        if ($path = $this->option('xml')) {
            file_put_contents($path, $feed->xml());
        }
        $this->info('Eligible: '.$report['counts']['eligible'].'; excluded: '.$report['counts']['excluded']);

        return self::SUCCESS;
    }
}
