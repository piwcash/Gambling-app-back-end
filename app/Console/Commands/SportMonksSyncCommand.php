<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Fixture;
use App\Services\SportMonksService;

class SportMonksSyncCommand extends Command
{
    protected $signature = 'sportmonks:sync {type=full : full|fixtures|live|standings|predictions}';

    protected $description = 'Sync SportMonks data';

    public function handle(SportMonksService $service)
    {
        $type = $this->argument('type');

        $this->info("SportMonks Sync Started: {$type}");

        switch ($type) {

            case 'full':
                $this->runFullSync($service);
                break;

            case 'fixtures':
                $this->runFixturesSync($service);
                break;

            case 'live':
                $this->runLiveSync($service);
                break;

            case 'standings':
                $this->runStandingsSync($service);
                break;
                
            // case 'odds':
            //     $this->runOddsSync($service);
            //     break;    
            
            case 'predictions':
                $this->runPredictionsSync($service);
                break;

            default:
                $this->error('Invalid sync type.');
                return self::FAILURE;
        }

        $this->info("SportMonks Sync Completed: {$type}");

        return self::SUCCESS;
    }

    private function runFullSync(SportMonksService $service): void
    {
        $service->syncLeagues();
        $this->info('Leagues Synced');

        $service->syncTeams();
        $this->info('Teams Synced');

        $service->syncFixtures();
        $this->info('Fixtures Synced');

        $this->syncFixtureDetailsForWindow(
            $service,
            now()->subDays(2),
            now()->addDays(7)
        );

        $service->syncStandings();
        $this->info('Standings Synced');
    }

    private function runFixturesSync(SportMonksService $service): void
    {
        $service->syncFixtures();

        $this->info('Fixtures Synced');
    }

    private function runLiveSync(SportMonksService $service): void
    {
        $this->syncFixtureDetailsForWindow(
            $service,
            now('UTC')->subHours(2),
            now('UTC')->addHours(12)
        );
    }

    private function runStandingsSync(SportMonksService $service): void
    {
        $service->syncStandings();

        $this->info('Standings Synced');
    }

    private function syncFixtureDetailsForWindow(
        SportMonksService $service,
        $from,
        $to
    ): void {
        $fixtures = Fixture::whereBetween('starting_at', [
                $from->format('Y-m-d H:i:s'),
                $to->format('Y-m-d H:i:s'),
            ])
            ->orderBy('starting_at')
            ->get();
    
        if ($fixtures->isEmpty()) {
            $this->info(
                'No fixtures found for details sync window. Window: ' .
                $from->format('Y-m-d H:i:s') .
                ' to ' .
                $to->format('Y-m-d H:i:s')
            );
    
            return;
        }
    
        foreach ($fixtures as $fixture) {
            $this->info(
                "Syncing Fixture Details: {$fixture->sportmonks_id}"
            );
    
            $service->syncFixtureDetails($fixture);
        }
    
        $this->info('Fixture Details Synced');
    }
    
    // private function runOddsSync(SportMonksService $service): void
    // {
    //     $service->syncOdds();
    
    //     $this->info('Odds Synced');
    // }
    
    
    private function runPredictionsSync(SportMonksService $service): void
    {
        $service->syncPredictions();
    
        $this->info('Predictions Synced');
    }
    
}