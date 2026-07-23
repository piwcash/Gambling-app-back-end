<?php

namespace App\Services;

use App\Models\BettingResult;
use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Models\FixturePlayerVote;
use App\Models\TeamVotes;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BettingResultService
{
    private const TOKEN_VALUE_IN_CENTS = 10;

    public function settleFixture(int $fixtureId): array
    {
        DB::transaction(function () use ($fixtureId) {
            $fixture = Fixture::where(
                    'id',
                    $fixtureId
                )
                ->lockForUpdate()
                ->first();

            if (!$fixture) {
                throw new \Exception(
                    __('messages.fixtureNotFound')
                );
            }

            if ((int) $fixture->state_id !== 5) {
                throw new \Exception(
                    __('messages.fixtureNotCompleted')
                );
            }

            /*
             * Each market has its own separate money pool.
             */
            $markets = [
                ['player', 'best'],
                ['player', 'worst'],
                ['team', 'best'],
                ['team', 'worst'],
            ];

            foreach ($markets as [$betType, $voteType]) {
                $this->createMarketResults(
                    $fixture,
                    $betType,
                    $voteType
                );
            }
        }, 3);

        return $this->getFixtureSummary($fixtureId);
    }

    private function createMarketResults(
        Fixture $fixture,
        string $betType,
        string $voteType
    ): void {
        $alreadyCalculated = BettingResult::where(
                'fixture_id',
                $fixture->id
            )
            ->where('bet_type', $betType)
            ->where('vote_type', $voteType)
            ->exists();

        if ($alreadyCalculated) {
            return;
        }

        $voteModel = $betType === 'player'
            ? FixturePlayerVote::class
            : TeamVotes::class;

        $selectedColumn = $betType === 'player'
            ? 'player_id'
            : 'team_id';

        $votes = $voteModel::where(
                'fixture_id',
                $fixture->id
            )
            ->where('vote_type', $voteType)
            ->orderBy('user_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($votes->isEmpty()) {
            return;
        }

        $winningIds = $this->getWinningIds(
            $fixture,
            $betType,
            $voteType
        );

        $winnerVotes = $votes
            ->filter(function ($vote) use (
                $selectedColumn,
                $winningIds
            ) {
                return in_array(
                    (int) $vote->{$selectedColumn},
                    $winningIds,
                    true
                );
            })
            ->values();

        $totalTokens = (int) $votes->sum(
            'tokens_used'
        );

        $hasWinners = $winnerVotes->isNotEmpty();

        $winnerPoolTokens = $hasWinners
            ? $totalTokens
            : 0;

        $winnerTokenAmounts = [];

        if ($hasWinners) {
            $totalWinnerTokens = (int) $winnerVotes
                ->sum('tokens_used');

            $allocatedTokens = 0;
            $lastWinnerIndex = $winnerVotes->count() - 1;

            foreach ($winnerVotes as $index => $winnerVote) {
                $tokensWon = $index === $lastWinnerIndex
                    ? $winnerPoolTokens - $allocatedTokens
                    : intdiv(
                        $winnerPoolTokens
                            * (int) $winnerVote->tokens_used,
                        $totalWinnerTokens
                    );

                $winnerTokenAmounts[$winnerVote->id] =
                    $tokensWon;

                $allocatedTokens += $tokensWon;
            }
        }

        foreach ($votes as $vote) {
            $tokensUsed = (int) $vote->tokens_used;
            $isWinner = isset(
                $winnerTokenAmounts[$vote->id]
            );

            $tokensWon = $isWinner
                ? $winnerTokenAmounts[$vote->id]
                : 0;

            $result = BettingResult::create([
                'fixture_id' => $fixture->id,
                'user_id' => $vote->user_id,
                'bet_type' => $betType,
                'vote_id' => $vote->id,
                'vote_type' => $voteType,
                'selected_id' =>
                    $vote->{$selectedColumn},
                'tokens_used' => $tokensUsed,
                'tokens_won' => $tokensWon,
                'result' => $isWinner
                    ? 'winner'
                    : 'loser',
            ]);

            $this->saveOutcomeTransaction(
                $result,
                $tokensWon
            );
        }
    }

    private function getWinningIds(
        Fixture $fixture,
        string $betType,
        string $voteType
    ): array {
        if ($betType === 'team') {
            if (
                (int) $fixture->home_score
                === (int) $fixture->away_score
            ) {
                return [];
            }

            if ($voteType === 'best') {
                return [
                    (int) (
                        $fixture->home_score
                            > $fixture->away_score
                                ? $fixture->home_team_id
                                : $fixture->away_team_id
                    ),
                ];
            }

            return [
                (int) (
                    $fixture->home_score
                        < $fixture->away_score
                            ? $fixture->home_team_id
                            : $fixture->away_team_id
                ),
            ];
        }

        $ratingQuery = FixtureLineup::where(
                'fixture_id',
                $fixture->id
            )
            ->whereNotNull('rating');

        $winningRating = $voteType === 'best'
            ? (clone $ratingQuery)->max('rating')
            : (clone $ratingQuery)->min('rating');

        if ($winningRating === null) {
            throw new \Exception(
                __('messages.playerPerformanceNotAvailable')
            );
        }

        return FixtureLineup::where(
                'fixture_id',
                $fixture->id
            )
            ->where('rating', $winningRating)
            ->pluck('player_id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values()
            ->all();
    }

    private function saveOutcomeTransaction(
        BettingResult $result,
        int $tokensWon
    ): void {
        $user = User::where('id', $result->user_id)
            ->lockForUpdate()
            ->firstOrFail();

        $balanceBefore = (int) ($user->tokens ?? 0);
        $balanceAfter = $balanceBefore;

        if ($result->result === 'winner') {
            $balanceAfter += $tokensWon;
            $user->tokens = (string) $balanceAfter;
            $user->save();
        }

        Transaction::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $user->id,
            'type' => $result->result === 'winner'
                ? 'won'
                : 'loss',
            'status' => 'completed',
            'amount_in_cents' => (
                $result->result === 'winner'
                    ? $tokensWon
                    : $result->tokens_used
            ) * self::TOKEN_VALUE_IN_CENTS,
            'currency' => config(
                'services.stripe.currency',
                'usd'
            ),
            'token_amount' =>
                $result->result === 'winner'
                    ? $tokensWon
                    : $result->tokens_used,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'provider' => 'internal',
            'provider_transaction_id' =>
                'betting_result_' . $result->id,
            'metadata' => json_encode([
                'fixture_id' => $result->fixture_id,
                'betting_result_id' => $result->id,
                'bet_type' => $result->bet_type,
                'vote_id' => $result->vote_id,
                'vote_type' => $result->vote_type,
            ]),
            'completed_at' => now(),
        ]);
    }

    private function getFixtureSummary(
        int $fixtureId
    ): array {
        $results = BettingResult::where(
            'fixture_id',
            $fixtureId
        );

        return [
            'fixture_id' => $fixtureId,

            'total_bets' => (clone $results)->count(),

            'winner_count' => (clone $results)
                ->where('result', 'winner')
                ->count(),

            'loser_count' => (clone $results)
                ->where('result', 'loser')
                ->count(),

            'total_pool_tokens' => (int) (
                clone $results
            )->sum('tokens_used'),

            'winner_tokens' => (int) (
                clone $results
            )->sum('tokens_won'),

            'platform_tokens' => (int) (
                (clone $results)->sum('tokens_used')
                - (clone $results)->sum('tokens_won')
            ),
        ];
    }
}
