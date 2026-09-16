<?php

namespace App\Console\Commands;

use App\Models\FixturePlayerVote;
use App\Models\JackpotEntry;
use App\Models\TeamVotes;
use App\Models\VersusMatch;
use App\Services\BettingResultService;
use Illuminate\Console\Command;

class SettleBetsCommand extends Command
{
    protected $signature = 'betting:settle {fixture_id?}';

    protected $description = 'Settle completed fixture bets';

    public function handle(
        BettingResultService $bettingResultService
    ): int {
        $fixtureId = $this->argument('fixture_id');

        if ($fixtureId) {
            try {
                $bettingResultService->settleFixture(
                    (int) $fixtureId
                );

                $this->info(
                    "Fixture {$fixtureId} bets settled."
                );

                return self::SUCCESS;
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        $fixtureIds = FixturePlayerVote::whereHas(
                'fixture',
                function ($query) {
                    $query->where('state_id', 5);
                }
            )
            ->pluck('fixture_id')
            ->merge(
                TeamVotes::whereHas(
                    'fixture',
                    function ($query) {
                        $query->where('state_id', 5);
                    }
                )->pluck('fixture_id')
            )
            ->merge(
                JackpotEntry::where('result', 'pending')
                    ->whereHas(
                        'fixture',
                        function ($query) {
                            $query->where('state_id', 5);
                        }
                    )->pluck('fixture_id')
            )
            ->merge(
                VersusMatch::where('status', 'active')
                    ->whereHas(
                        'fixture',
                        function ($query) {
                            $query->where('state_id', 5);
                        }
                    )->pluck('fixture_id')
            )
            ->unique();

        foreach ($fixtureIds as $fixtureId) {
            try {
                $bettingResultService->settleFixture(
                    (int) $fixtureId
                );

                $this->info(
                    "Fixture {$fixtureId} bets settled."
                );
            } catch (\Throwable $e) {
                $this->error(
                    "Fixture {$fixtureId}: {$e->getMessage()}"
                );
            }
        }

        return self::SUCCESS;
    }
}