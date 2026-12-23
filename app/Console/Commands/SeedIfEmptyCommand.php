<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SeedIfEmptyCommand extends Command
{
    protected $signature = 'db:seed-if-empty';

    protected $description = 'Jalankan DatabaseSeeder hanya jika tabel users masih kosong';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->info('Database sudah terisi; seeding dilewati.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--force' => true]);
        $this->info('DatabaseSeeder berhasil dijalankan.');

        return self::SUCCESS;
    }
}
