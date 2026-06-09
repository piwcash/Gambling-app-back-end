<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Services\SportMonksService;


class SportMonksSyncCommand extends Command
{
    protected $signature = 'sportmonks:sync';
    protected $description = 'Sync SportMonks data';
    
    public function handle(SportMonksService $service)
    {
        $this->info('Sync Started');

        $service->syncLeagues();
        $this->info('Leagues Synced');
        
        $service->syncTeams();
        $this->info('Teams Synced');

        $service->syncFixturesByDate('2025-04-04');
        $this->info('Fixtures Synced');

        return self::SUCCESS;
    }
}






