<?php

namespace App\Console\Commands;

use App\Models\Gym;
use App\Services\MemberAccess;
use Illuminate\Console\Command;

class RefreshAccess extends Command
{
    protected $signature = 'gym:refresh-access';

    protected $description = 'Recompute defaulter, freeze, and door-lock state for every gym';

    public function handle(MemberAccess $access): int
    {
        $count = 0;
        Gym::query()->where('is_active', true)->each(function (Gym $gym) use ($access, &$count) {
            $count += $access->refreshGym($gym);
        });
        $this->info('Refreshed '.$count.' members.');

        return self::SUCCESS;
    }
}
