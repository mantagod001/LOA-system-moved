<?php

namespace App\Console\Commands;

use App\Models\LoaRequest;
use Illuminate\Console\Command;

class SendExceededLeaveNotices extends Command
{
    protected $signature = 'loa:send-exceeded-notices';

    protected $description = 'Email students whose approved leave has passed its expected return date without return or did-not-enroll confirmation';

    public function handle(): int
    {
        $sent = 0;

        LoaRequest::query()
            ->overdue()
            ->whereNull('exceeded_notice_sent_at')
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('id')
            ->each(function (LoaRequest $loa) use (&$sent): void {
                if ($loa->sendExceededNotice()) {
                    $sent++;
                } else {
                    $this->error("Exceeded notice failed for {$loa->control_number}.");
                }
            });

        $this->info("Sent {$sent} exceeded leave notice ".($sent === 1 ? 'email' : 'emails').'.');

        return self::SUCCESS;
    }
}
