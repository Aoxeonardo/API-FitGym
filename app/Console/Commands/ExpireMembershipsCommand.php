<?php

namespace App\Console\Commands;

use App\Models\Membership;
use Illuminate\Console\Command;

class ExpireMembershipsCommand extends Command
{
    protected $signature = 'memberships:expire';

    protected $description = 'Tandai membership aktif yang tanggal berakhirnya sudah lewat menjadi expired';

    public function handle(): int
    {
        $updated = Membership::where('status', Membership::STATUS_ACTIVE)
            ->whereDate('end_date', '<', today())
            ->update(['status' => Membership::STATUS_EXPIRED]);

        $this->info("Berhasil memperbarui {$updated} membership menjadi expired.");

        return self::SUCCESS;
    }
}
