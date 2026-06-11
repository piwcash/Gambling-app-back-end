<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Fixture;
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

        $service->syncFixtures();
        $this->info('Fixtures Synced');

        $fixtures = Fixture::whereBetween('starting_at', [
                now()->subDays(2),
                now()->addDays(7),
            ])
            ->orderBy('starting_at')
            ->get();

        foreach ($fixtures as $fixture) {
            $this->info("Syncing Fixture : {$fixture->sportmonks_id}");
            $service->syncFixtureDetails($fixture);
        }
        $this->info('Fixture Details Synced');
        
        $service->syncStandings();
        $this->info('Standings Synced');

        return self::SUCCESS;
    }
}