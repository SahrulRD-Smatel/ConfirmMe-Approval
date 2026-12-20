<?php

namespace App\Console\Commands;

use App\Services\IntegrationOutboxService;
use Illuminate\Console\Command;

class DispatchIntegrationOutbox extends Command
{
    protected $signature = 'integrations:dispatch-outbox {--limit=50 : Maximum number of pending events to dispatch}';

    protected $description = 'Dispatch pending integration outbox events to the .NET 11 enterprise API with HMAC-SHA256 signatures';

    public function handle(IntegrationOutboxService $outbox): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $stats = $outbox->dispatchPending($limit);

        $this->info(sprintf(
            'Outbox dispatch selesai: processed=%d sent=%d retried=%d failed=%d',
            $stats['processed'],
            $stats['sent'],
            $stats['retried'],
            $stats['failed']
        ));

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
