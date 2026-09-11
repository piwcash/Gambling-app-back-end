<?php

namespace App\Services;

use App\Models\BettingResult;
use App\Models\Fixture;
use App\Models\FixtureEvent;
use App\Models\FixtureLineup;
use App\Models\FixturePlayerVote;
use App\Models\JackpotEntry;
use App\Models\TeamVotes;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VersusMatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BettingResultService
{
    private const TOKEN_VALUE_IN_CENTS = 10;

    // House cut applied to the team win/lose/tie market's payouts.
    private const TEAM_MATCH_HOUSE_CUT = 0.05;

    private const JACKPOT_ADMIN_FEE_PERCENT = 5;

    // SportMonks event type ids that represent a goal being scored.
    private const GOAL_EVENT_TYPE_IDS = [14, 15, 16];

    public function settleFixture(int $fixtureId): array
    {
        DB::transaction(function () use ($fixtureId) {
            $fixture = Fixture::where('id', $fixtureId)
                ->lockForUpdate()
                ->first();

            if (!$fixture) {
                throw new \Exception(__('messages.fixtureNotFound'));
            }

            if ((int) $fixture->state_id !== 5) {
                throw new \Exception(__('messages.fixtureNotCompleted'));
            }

            /*
             * Player best/worst markets each have their own
             * separate money pool, proportionally split.
             */
            $markets = [
                ['player', 'best'],
                ['player', 'worst'],
            ];

            foreach ($markets as [$betType, $voteType]) {
                $this->createMarketResults($fixture, $betType, $voteType);
            }

            /*
             * Team win/lose/tie is one combined market with an
             * odds-based payout, settled separately below.
             */
            $this->createTeamMatchResults($fixture);

            $this->settleJackpotEntries($fixture);

            $this->settleVersusMatches($fixture);
        }, 3);

        return $this->getFixtureSummary($fixtureId);
    }

    private function createMarketResults(
        Fixture $fixture,
        string $betType,
        string $voteType
    ): void {
        $alreadyCalculated = BettingResult::where('fixture_id', $fixture->id)
            ->where('bet_type', $betType)
            ->where('vote_type', $voteType)
            ->exists();

        if ($alreadyCalculated) {
            return;
        }

        $voteModel = $betType === 'player'
            ? FixturePlayerVote::class
            : TeamVotes::class;

        $selectedColumn = $betType === 'player' ? 'player_id' : 'team_id';

        $votes = $voteModel::where('fixture_id', $fixture->id)
            ->where('vote_type', $voteType)
            ->orderBy('user_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($votes->isEmpty()) {
            return;
        }

        $winningIds = $this->getWinningIds($fixture, $betType, $voteType);

        $winnerVotes = $votes
            ->filter(function ($vote) use ($selectedColumn, $winningIds) {
                return in_array((int) $vote->{$selectedColumn}, $winningIds, true);
            })
            ->values();

        $totalTokens = (int) $votes->sum('tokens_used');
        $hasWinners = $winnerVotes->isNotEmpty();
        $winnerPoolTokens = $hasWinners ? $totalTokens : 0;
        $winnerTokenAmounts = [];

        if ($hasWinners) {
            $totalWinnerTokens = (int) $winnerVotes->sum('tokens_used');
            $allocatedTokens = 0;
            $lastWinnerIndex = $winnerVotes->count() - 1;

            foreach ($winnerVotes as $index => $winnerVote) {
                $tokensWon = $index === $lastWinnerIndex
                    ? $winnerPoolTokens - $allocatedTokens
                    : intdiv(
                        $winnerPoolTokens * (int) $winnerVote->tokens_used,
                        $totalWinnerTokens
                    );

                $winnerTokenAmounts[$winnerVote->id] = $tokensWon;
                $allocatedTokens += $tokensWon;
            }
        }

        foreach ($votes as $vote) {
            $tokensUsed = (int) $vote->tokens_used;
            $isWinner = isset($winnerTokenAmounts[$vote->id]);
            $tokensWon = $isWinner ? $winnerTokenAmounts[$vote->id] : 0;

            $result = BettingResult::create([
                'fixture_id' => $fixture->id,
                'user_id' => $vote->user_id,
                'bet_type' => $betType,
                'vote_id' => $vote->id,
                'vote_type' => $voteType,
                'selected_id' => $vote->{$selectedColumn},
                'tokens_used' => $tokensUsed,
                'tokens_won' => $tokensWon,
                'result' => $isWinner ? 'winner' : 'loser',
            ]);

            $this->saveOutcomeTransaction($result, $tokensWon);
        }
    }

    /**
     * Team win/lose/tie is one combined market per fixture: every
     * bet (regardless of which side) shares the same pool. A winner's
     * payout depends on how big a minority they were in —
     *
     *   payout = bet + (bet * (1 - winningShare)) - (bet * 5%)
     *
     * where winningShare is the fraction of all bets on the fixture
     * that landed on the winning outcome. Losers forfeit their bet.
     */
    private function createTeamMatchResults(Fixture $fixture): void
    {
        $alreadyCalculated = BettingResult::where('fixture_id', $fixture->id)
            ->where('bet_type', 'team')
            ->exists();

        if ($alreadyCalculated) {
            return;
        }

        $votes = TeamVotes::where('fixture_id', $fixture->id)
            ->orderBy('user_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($votes->isEmpty()) {
            return;
        }

        $isDraw = (int) $fixture->home_score === (int) $fixture->away_score;

        $winningTeamId = null;
        $losingTeamId = null;

        if (!$isDraw) {
            $winningTeamId = (int) (
                $fixture->home_score > $fixture->away_score
                    ? $fixture->home_team_id
                    : $fixture->away_team_id
            );

            $losingTeamId = (int) (
                $fixture->home_score > $fixture->away_score
                    ? $fixture->away_team_id
                    : $fixture->home_team_id
            );
        }

        $winningVoteIds = $votes
            ->filter(function ($vote) use ($isDraw, $winningTeamId, $losingTeamId) {
                if ($isDraw) {
                    return $vote->vote_type === 'tie';
                }

                if ($vote->vote_type === 'best') {
                    return (int) $vote->team_id === $winningTeamId;
                }

                if ($vote->vote_type === 'worst') {
                    return (int) $vote->team_id === $losingTeamId;
                }

                return false;
            })
            ->pluck('id')
            ->all();

        $totalVotes = $votes->count();
        $winningShare = count($winningVoteIds) > 0
            ? count($winningVoteIds) / $totalVotes
            : 0;
        $inverseShare = 1 - $winningShare;

        foreach ($votes as $vote) {
            $tokensUsed = (int) $vote->tokens_used;
            $isWinner = in_array($vote->id, $winningVoteIds, true);
            $tokensWon = 0;

            if ($isWinner) {
                $payout = $tokensUsed
                    + ($inverseShare * $tokensUsed)
                    - ($tokensUsed * self::TEAM_MATCH_HOUSE_CUT);

                $tokensWon = max(0, (int) round($payout));
            }

            $result = BettingResult::create([
                'fixture_id' => $fixture->id,
                'user_id' => $vote->user_id,
                'bet_type' => 'team',
                'vote_id' => $vote->id,
                'vote_type' => $vote->vote_type,
                'selected_id' => $vote->team_id,
                'tokens_used' => $tokensUsed,
                'tokens_won' => $tokensWon,
                'result' => $isWinner ? 'winner' : 'loser',
            ]);

            $this->saveOutcomeTransaction($result, $tokensWon);
        }
    }

    /**
     * Jackpot payout is pool-based: the whole buy-in pool for this
     * fixture, minus a 5% admin fee, split evenly across however many
     * exact-match winners there are. If nobody wins, the entire pool
     * stays with the house. Remainder from integer division is handed
     * out one token at a time (by entry id) so the full distributable
     * amount is always paid out exactly, with no leftover tokens lost
     * to rounding.
     */
    private function settleJackpotEntries(Fixture $fixture): void
    {
        $entries = JackpotEntry::where('fixture_id', $fixture->id)
            ->where('result', 'pending')
            ->lockForUpdate()
            ->get();

        if ($entries->isEmpty()) {
            return;
        }

        $totalPool = (int) $entries->sum('tokens_used');
        $adminFee = (int) round($totalPool * self::JACKPOT_ADMIN_FEE_PERCENT / 100);
        $distributablePool = max(0, $totalPool - $adminFee);

        $actualScorers = FixtureEvent::where('fixture_id', $fixture->id)
            ->whereIn('event_type_id', self::GOAL_EVENT_TYPE_IDS)
            ->get()
            ->map(function ($event) {
                return [
                    'player_id' => (int) $event->player_id,
                    'minute' => $this->normalizeMinute(
                        $event->minute,
                        $this->extraMinuteFromPayload($event->payload)
                    ),
                ];
            })
            ->sortBy([['minute', 'asc'], ['player_id', 'asc']])
            ->values()
            ->all();

        $winningEntryIds = [];

        foreach ($entries as $entry) {
            $predictedScorers = collect($entry->predicted_scorers ?? [])
                ->map(function ($scorer) {
                    [$minute, $extraMinute] = $this->parseMinuteString(
                        (string) ($scorer['minute'] ?? '')
                    );

                    return [
                        'player_id' => (int) ($scorer['player_id'] ?? 0),
                        'minute' => $this->normalizeMinute($minute, $extraMinute),
                    ];
                })
                ->sortBy([['minute', 'asc'], ['player_id', 'asc']])
                ->values()
                ->all();

            $isWinner =
                (int) $entry->predicted_home_score === (int) $fixture->home_score
                && (int) $entry->predicted_away_score === (int) $fixture->away_score
                && $predictedScorers === $actualScorers;

            if ($isWinner) {
                $winningEntryIds[] = $entry->id;
            }

            // tokens_won for winners is filled in below, once the
            // per-winner share of the pool is known.
            $entry->result = $isWinner ? 'winner' : 'loser';
            $entry->tokens_won = 0;
            $entry->save();
        }

        $winnerCount = count($winningEntryIds);

        if ($winnerCount === 0) {
            return;
        }

        $basePayout = intdiv($distributablePool, $winnerCount);
        $remainder = $distributablePool % $winnerCount;

        sort($winningEntryIds);

        foreach ($winningEntryIds as $index => $entryId) {
            $entry = $entries->firstWhere('id', $entryId);

            // Distribute the leftover tokens one at a time to the
            // first $remainder winners (by entry id) so the full
            // distributable pool is paid out exactly.
            $tokensWon = $basePayout + ($index < $remainder ? 1 : 0);

            $entry->tokens_won = $tokensWon;
            $entry->save();

            $this->creditJackpotWin($entry, $tokensWon);
        }
    }

    /**
     * SportMonks events aren't split into minute/extra_minute columns
     * (see fixture_events migration) — extra_minute, when present,
     * only lives inside the raw payload JSON captured at sync time.
     */
    private function extraMinuteFromPayload(?string $payload): ?int
    {
        if (!$payload) {
            return null;
        }

        $decoded = json_decode($payload, true);

        if (!is_array($decoded) || !isset($decoded['extra_minute'])) {
            return null;
        }

        return (int) $decoded['extra_minute'];
    }

    /**
     * Parses a user-entered "45" or "45+2" string into [minute, extraMinute].
     */
    private function parseMinuteString(string $value): array
    {
        if (!preg_match('/^(\d{1,3})(?:\+(\d{1,2}))?$/', trim($value), $matches)) {
            return [-1, null];
        }

        return [
            (int) $matches[1],
            isset($matches[2]) ? (int) $matches[2] : null,
        ];
    }

    /**
     * Canonical string form used to compare a goal's timing, e.g.
     * minute=45, extraMinute=2 => "45+2"; minute=60, no extra => "60".
     */
    private function normalizeMinute(?int $minute, ?int $extraMinute): string
    {
        $minute = $minute ?? -1;

        return $extraMinute ? "{$minute}+{$extraMinute}" : (string) $minute;
    }

    private function creditJackpotWin(JackpotEntry $entry, int $tokensWon): void
    {
        $user = User::where('id', $entry->user_id)
            ->lockForUpdate()
            ->firstOrFail();

        $balanceBefore = (int) ($user->tokens ?? 0);
        $balanceAfter = $balanceBefore + $tokensWon;

        $user->tokens = (string) $balanceAfter;
        $user->save();

        Transaction::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $user->id,
            'type' => 'won',
            'status' => 'completed',
            'amount_in_cents' => $tokensWon * self::TOKEN_VALUE_IN_CENTS,
            'currency' => config('services.stripe.currency', 'usd'),
            'token_amount' => $tokensWon,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'provider' => 'internal',
            'provider_transaction_id' => 'jackpot_win_' . $entry->id,
            'metadata' => json_encode([
                'fixture_id' => $entry->fixture_id,
                'jackpot_entry_id' => $entry->id,
            ]),
            'completed_at' => now(),
        ]);
    }

    /**
     * Versus (1v1) matches: both the challenger and opponent picked a
     * team independently (see VersusController::chooseVersusTeam(),
     * which enforces the two picks differ). Whoever picked the actual
     * winning team takes the whole pot; a tie means both players
     * forfeit their stake. If both somehow ended up on the same team
     * (shouldn't happen given that validation) or on neither team,
     * treat it as a push — no winner, matching the tie behaviour.
     */
    private function settleVersusMatches(Fixture $fixture): void
    {
        $matches = VersusMatch::where('fixture_id', $fixture->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->get();

        if ($matches->isEmpty()) {
            return;
        }

        $isDraw = (int) $fixture->home_score === (int) $fixture->away_score;

        foreach ($matches as $match) {
            $winnerUserId = null;

            if (!$isDraw) {
                $winningTeamId = (int) (
                    $fixture->home_score > $fixture->away_score
                        ? $fixture->home_team_id
                        : $fixture->away_team_id
                );

                $challengerWon = (int) $match->challenger_team_id === $winningTeamId;
                $opponentWon = (int) $match->opponent_team_id === $winningTeamId;

                if ($challengerWon && !$opponentWon) {
                    $winnerUserId = $match->challenger_id;
                } elseif ($opponentWon && !$challengerWon) {
                    $winnerUserId = $match->opponent_id;
                }
                // Both/neither matching the winner is treated as a
                // push below (no credit, no winner_user_id).
            }

            if ($winnerUserId !== null) {
                $this->creditVersusWinner($match, $winnerUserId);
            }

            $match->status = 'completed';
            $match->winner_user_id = $winnerUserId;
            $match->save();
        }
    }

    private function creditVersusWinner(VersusMatch $match, int $winnerUserId): void
    {
        $pot = (int) $match->bet_amount * 2;

        $user = User::where('id', $winnerUserId)
            ->lockForUpdate()
            ->firstOrFail();

        $balanceBefore = (int) ($user->tokens ?? 0);
        $balanceAfter = $balanceBefore + $pot;

        $user->tokens = (string) $balanceAfter;
        $user->save();

        Transaction::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $user->id,
            'type' => 'won',
            'status' => 'completed',
            'amount_in_cents' => $pot * self::TOKEN_VALUE_IN_CENTS,
            'currency' => config('services.stripe.currency', 'usd'),
            'token_amount' => $pot,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'provider' => 'internal',
            'provider_transaction_id' => 'versus_win_' . $match->id,
            'metadata' => json_encode([
                'versus_match_id' => $match->id,
                'fixture_id' => $match->fixture_id,
            ]),
            'completed_at' => now(),
        ]);
    }

    private function getWinningIds(
        Fixture $fixture,
        string $betType,
        string $voteType
    ): array {
        if ($betType === 'team') {
            if ((int) $fixture->home_score === (int) $fixture->away_score) {
                return [];
            }

            if ($voteType === 'best') {
                return [
                    (int) (
                        $fixture->home_score > $fixture->away_score
                            ? $fixture->home_team_id
                            : $fixture->away_team_id
                    ),
                ];
            }

            return [
                (int) (
                    $fixture->home_score < $fixture->away_score
                        ? $fixture->home_team_id
                        : $fixture->away_team_id
                ),
            ];
        }

        $ratingQuery = FixtureLineup::where('fixture_id', $fixture->id)
            ->whereNotNull('rating');

        $winningRating = $voteType === 'best'
            ? (clone $ratingQuery)->max('rating')
            : (clone $ratingQuery)->min('rating');

        if ($winningRating === null) {
            throw new \Exception(__('messages.playerPerformanceNotAvailable'));
        }

        return FixtureLineup::where('fixture_id', $fixture->id)
            ->where('rating', $winningRating)
            ->pluck('player_id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values()
            ->all();
    }

    private function saveOutcomeTransaction(BettingResult $result, int $tokensWon): void
    {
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
            'type' => $result->result === 'winner' ? 'won' : 'loss',
            'status' => 'completed',
            'amount_in_cents' => (
                $result->result === 'winner'
                    ? $tokensWon
                    : $result->tokens_used
            ) * self::TOKEN_VALUE_IN_CENTS,
            'currency' => config('services.stripe.currency', 'usd'),
            'token_amount' => $result->result === 'winner' ? $tokensWon : $result->tokens_used,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'provider' => 'internal',
            'provider_transaction_id' => 'betting_result_' . $result->id,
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

    private function getFixtureSummary(int $fixtureId): array
    {
        $results = BettingResult::where('fixture_id', $fixtureId);

        return [
            'fixture_id' => $fixtureId,
            'total_bets' => (clone $results)->count(),
            'winner_count' => (clone $results)->where('result', 'winner')->count(),
            'loser_count' => (clone $results)->where('result', 'loser')->count(),
            'total_pool_tokens' => (int) (clone $results)->sum('tokens_used'),
            'winner_tokens' => (int) (clone $results)->sum('tokens_won'),
            'platform_tokens' => (int) (
                (clone $results)->sum('tokens_used') - (clone $results)->sum('tokens_won')
            ),
        ];
    }
}