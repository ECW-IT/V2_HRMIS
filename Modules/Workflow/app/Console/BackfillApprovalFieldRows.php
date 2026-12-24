<?php

namespace Modules\Workflow\Console;

use Illuminate\Console\Command;
use Modules\Workflow\Services\ApprovalService;

class BackfillApprovalFieldRows extends Command
{
    protected $signature = 'workflow:backfill-approval-fields';

    protected $description = 'Write field, old value, and new value rows for existing approval requests';

    public function handle(ApprovalService $approvals): int
    {
        $updated = $approvals->backfillFieldRows();
        $this->info("Backfilled {$updated} approval group(s).");

        return self::SUCCESS;
    }
}
