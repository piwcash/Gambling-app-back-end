<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 1v1 "versus" bets:
 *  1. Challenger finds an opponent by phone number and sends a request.
 *  2. Opponent accepts (and picks the fixture) or declines.
 *  3. Both the challenger and opponent independently pick a team from
 *     that fixture they expect to win.
 *  4. Both stakes are collected once both team picks are made.
 *  5. BettingResultService settles the match when the fixture ends —
 *     whoever picked the winning team takes the pot; a tie means both
 *     players forfeit their stake.
 */
class VersusController extends Controller
{
    private const TOKEN_VALUE_IN_CENTS = 10;

    public function requestVersus(Request $request)
    {
        $rules = [
            'opponent_phone' => 'required|string',
            'bet_amount' => 'required|integer|min:1',
        ];

        $validated = $this->validateRequest($request, $rules);

        try {
            $user = parent::decryptToken();

            $opponent = $this->User
                ->where('phone_number', $validated['opponent_phone'])
                ->first();

            if (!$opponent) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.usernotfound"),
                ];

                return parent::sendResponse($response);
            }

            if ((int) $opponent->id === (int) $user->id) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.versusCannotChallengeSelf"),
                ];

                return parent::sendResponse($response);
            }

            $match = $this->VersusMatch->create([
                'challenger_id' => $user->id,
                'opponent_id' => $opponent->id,
                'bet_amount' => $validated['bet_amount'],
                'status' => 'pending',
            ]);

            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.versusRequestSent"),
                "data"    => $match,
            ];

        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }

        return parent::sendResponse($response);
    }

    /**
     * Opponent accepts (choosing the fixture) or declines.
     */
    public function respondToVersus(Request $request, $id)
    {
        $rules = [
            'action' => 'required|in:accept,decline',
            'fixture_id' => 'required_if:action,accept|exists:fixtures,id',
        ];

        $validated = $this->validateRequest($request, $rules);

        try {
            $user = parent::decryptToken();

            $match = $this->VersusMatch
                ->where('id', $id)
                ->where('opponent_id', $user->id)
                ->where('status', 'pending')
                ->first();

            if (!$match) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.versusMatchNotFound"),
                ];

                return parent::sendResponse($response);
            }

            if ($validated['action'] === 'decline') {
                $match->status = 'declined';
                $match->save();

                $response = [
                    "status"  => parent::statusCode("success"),
                    "message" => __("messages.versusDeclined"),
                    "data"    => $match,
                ];

                return parent::sendResponse($response);
            }

            $fixture = $this->Fixture::find($validated['fixture_id']);

            if (now()->greaterThanOrEqualTo($fixture->starting_at)) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.voteClosed"),
                ];

                return parent::sendResponse($response);
            }

            $match->fixture_id = $fixture->id;
            $match->status = 'awaiting_team_pick';
            $match->save();

            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.versusAccepted"),
                "data"    => $match,
            ];

        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }

        return parent::sendResponse($response);
    }

    /**
     * Either player picks the team they expect to win, independently.
     * Callable by the challenger or the opponent, in either order.
     * Once BOTH picks are in, both stakes are collected and the match
     * goes active. The two picks must differ (see BettingResultService::
     * settleVersusMatches() for how a winner is resolved).
     */
    public function chooseVersusTeam(Request $request, $id)
    {
        $rules = [
            'team_id' => 'required|exists:teams,id',
        ];

        $validated = $this->validateRequest($request, $rules);

        try {
            $user = parent::decryptToken();

            $match = $this->VersusMatch
                ->where('id', $id)
                ->where('status', 'awaiting_team_pick')
                ->where(function ($query) use ($user) {
                    $query->where('challenger_id', $user->id)
                        ->orWhere('opponent_id', $user->id);
                })
                ->first();

            if (!$match) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.versusMatchNotFound"),
                ];

                return parent::sendResponse($response);
            }

            $fixture = $this->Fixture::find($match->fixture_id);

            if (!in_array($validated['team_id'], [
                $fixture->home_team_id,
                $fixture->away_team_id,
            ])) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.teamNotInFixture"),
                ];

                return parent::sendResponse($response);
            }

            if (now()->greaterThanOrEqualTo($fixture->starting_at)) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.voteClosed"),
                ];

                return parent::sendResponse($response);
            }

            $isChallenger = (int) $match->challenger_id === (int) $user->id;
            $otherPick = $isChallenger
                ? $match->opponent_team_id
                : $match->challenger_team_id;

            if ($otherPick !== null && (int) $otherPick === (int) $validated['team_id']) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.versusTeamAlreadyTaken"),
                ];

                return parent::sendResponse($response);
            }

            $betAmount = (int) $match->bet_amount;

            DB::transaction(function () use (
                $match,
                $validated,
                $betAmount,
                $isChallenger
            ) {
                $lockedMatch = $this->VersusMatch
                    ->where('id', $match->id)
                    ->lockForUpdate()
                    ->first();

                if ($isChallenger) {
                    $lockedMatch->challenger_team_id = $validated['team_id'];
                } else {
                    $lockedMatch->opponent_team_id = $validated['team_id'];
                }

                $bothPicked = $lockedMatch->challenger_team_id !== null
                    && $lockedMatch->opponent_team_id !== null;

                if (!$bothPicked) {
                    $lockedMatch->save();

                    return;
                }

                foreach ([$lockedMatch->challenger_id, $lockedMatch->opponent_id] as $userId) {
                    $lockedUser = $this->User
                        ->where('id', $userId)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $balanceBefore = (int) ($lockedUser->tokens ?? 0);

                    if ($balanceBefore < $betAmount) {
                        throw new \Exception(
                            __('messages.insufficientTokens')
                        );
                    }

                    $balanceAfter = $balanceBefore - $betAmount;
                    $lockedUser->tokens = (string) $balanceAfter;
                    $lockedUser->save();

                    $this->Transaction->create([
                        'reference' => (string) Str::uuid(),
                        'user_id' => $lockedUser->id,
                        'type' => 'bet',
                        'status' => 'completed',
                        'amount_in_cents' => $betAmount * self::TOKEN_VALUE_IN_CENTS,
                        'currency' => config('services.stripe.currency', 'usd'),
                        'token_amount' => $betAmount,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'provider' => 'internal',
                        'provider_transaction_id' => 'versus_stake_' . $lockedMatch->id . '_' . $lockedUser->id,
                        'metadata' => json_encode([
                            'versus_match_id' => $lockedMatch->id,
                            'fixture_id' => $lockedMatch->fixture_id,
                        ]),
                        'completed_at' => now(),
                    ]);
                }

                $lockedMatch->status = 'active';
                $lockedMatch->save();
            }, 3);

            $match = $match->fresh();

            $response = [
                "status"  => parent::statusCode("success"),
                "message" => $match->status === 'active'
                    ? __("messages.versusStarted")
                    : __("messages.versusTeamPicked"),
                "data"    => $match,
            ];

        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }

        return parent::sendResponse($response);
    }

    /**
     * Pending versus requests where the current user is the one being
     * challenged — i.e. what image 4's "Versus requests" screen shows.
     */
    public function incomingVersusRequests(Request $request)
    {
        try {
            $user = parent::decryptToken();

            $requests = $this->VersusMatch
                ->with(['challenger'])
                ->where('opponent_id', $user->id)
                ->where('status', 'pending')
                ->orderByDesc('id')
                ->get();

            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.versusMatchesFetched"),
                "data"    => $requests,
            ];

        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }

        return parent::sendResponse($response);
    }

    public function myVersusMatches(Request $request)
    {
        try {
            $user = parent::decryptToken();

            $matches = $this->VersusMatch
                ->with(['challenger', 'opponent', 'fixture', 'challengerTeam', 'opponentTeam', 'winner'])
                ->where('challenger_id', $user->id)
                ->orWhere('opponent_id', $user->id)
                ->orderByDesc('id')
                ->get();

            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.versusMatchesFetched"),
                "data"    => $matches,
            ];

        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }

        return parent::sendResponse($response);
    }
}