<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class ProcessReferrals extends Command
{
    protected $signature = 'referrals:process';

    protected $description = 'Проверяет стаж приглашённых, выдаёт достижения и сообщает HR о премиях';

    public function handle(\App\Actions\Referrals\ProcessReferrals $process): int
    {
        $this->info('Премий к оформлению: '.$process->handle());

        return self::SUCCESS;
    }
}
