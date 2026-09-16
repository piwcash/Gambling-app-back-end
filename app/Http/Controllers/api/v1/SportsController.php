<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\StripeService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class SportsController extends Controller
{
    private const TEAM_MATCH_BET_COST = 25;
    private const JACKPOT_BUY_IN = 1000;
    private const JACKPOT_PAYOUT = 50000;
    private const JACKPOT_ADMIN_FEE_PERCENT = 5;

    
    private function formatPercentage($value)
    {
        return number_format((float) $value, 2, '.', '');
    }

    private const VOTE_COST = 20;
    private const TOKEN_VALUE_IN_CENTS = 10;
    
    public function leagues(Request $request)
    {
        try {
            $limit = (int) ($request->limit ?? 20);
            $limit = $limit > 100 ? 100 : $limit;

            $query = $this->League::query()
                ->where('active', 1);

            if ($request->filled('search')) {
                $query->where('name', 'like', '%' . $request->search . '%');
            }

            $data = $query
                ->orderBy('name', 'asc')
                ->paginate($limit);

            return response()->json([
                'status'  => true,
                'message' => __('messages.leaguesFetched'),
                'data'    => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.somethingWentWrong'),
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
    
    public function searchLeague(Request $request)
    {
        $rules = [
            'name' => 'nullable|string',
        ];
    
        $validated = $this->validateRequest($request, $rules);
    
        try {
            $name = $validated['name'] ?? null;
    
            $leagues = $this->League::select(
                    'id',
                    'sportmonks_id',
                    'name',
                    'short_code',
                    'image_path',
                    'active'
                )
                ->where('active', 1);
    
            if (!empty($name)) {
                $leagues->where('name', 'LIKE', '%' . $name . '%');
            }
    
            $leagues = $leagues
                ->orderBy('name', 'asc')
                ->get();
    
            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.leaguesFetched"),
                "data"    => $leagues,
            ];
    
        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }
    
        return parent::sendResponse($response);
    }    

    public function fixtures(Request $request)
    {
        try {
            $limit = (int) ($request->limit ?? 20);
            $limit = $limit > 100 ? 100 : $limit;

            $query = $this->Fixture::with([
                    'league:id,name,image_path,short_code',
                    'homeTeam:id,name,image_path,short_code',
                    'awayTeam:id,name,image_path,short_code',
                    'prediction:id,fixture_id,home_probability,draw_probability,away_probability',

                ])
                ->select(
                    'id',
                    'sportmonks_id',
                    'league_id',
                    'home_team_id',
                    'away_team_id',
                    'season_id',
                    'state_id',
                    'starting_at',
                    'home_score',
                    'away_score',
                    'result_info'
                );

            if ($request->filled('league_id')) {
                $query->where('league_id', $request->league_id);
            }

            if ($request->filled('date')) {
                $query->whereDate('starting_at', $request->date);
            }

            if ($request->filled('status')) {
                if ($request->status === 'upcoming') {
                    $query->where('starting_at', '>=', now());
                }

                if ($request->status === 'completed') {
                    $query->where('starting_at', '<', now());
                }
            }

            $data = $query
                ->orderBy('starting_at', 'asc')
                ->paginate($limit);

            return response()->json([
                'status'  => true,
                'message' => __('messages.fixturesFetched'),
                'data'    => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.somethingWentWrong'),
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

   public function fixtureDetails($id)
{
    try {
        $user = parent::decryptToken();

        $fixture = $this->Fixture::with([
                'league:id,name,image_path,short_code',
                'homeTeam:id,name,image_path,short_code',
                'awayTeam:id,name,image_path,short_code',
                'lineups.team:id,name,image_path,short_code',
                'lineups.player:id,name,display_name,image_path,position_id',
                'events.team:id,name,image_path,short_code',
                'events.player:id,name,display_name,image_path,position_id',
            ])
            ->withCount([
                'events',
                'lineups',
                'statistics',
            ])
            ->find($id);

        if (!$fixture) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.fixtureNotFound'),
            ], 404);
        }

        $isFavorite = $this->UserFavoriteTeam::where('user_id', $user->id)
            ->whereIn('team_id', [
                $fixture->home_team_id,
                $fixture->away_team_id,
            ])
            ->exists();

        $fixtureData = $fixture->toArray();

        $fixtureData['is_favorite'] = $isFavorite ? 1 : 0;

        return response()->json([
            'status'  => true,
            'message' => __('messages.fixtureDetailsFetched'),
            'data'    => $fixtureData,
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => __('messages.somethingWentWrong'),
            'error'   => $e->getMessage(),
        ], 500);
    }
}

    public function fixtureLineups($id)
    {
        try {
            $fixture = $this->Fixture::find($id);

            if (!$fixture) {
                return response()->json([
                    'status'  => false,
                    'message' => __('messages.fixtureNotFound'),
                ], 404);
            }

            $data = $this->FixtureLineup::with([
                    'team:id,name,image_path,short_code',
                    'player:id,name,display_name,image_path,position_id',
                ])
                ->where('fixture_id', $fixture->id)
                ->orderBy('team_id')
                ->orderBy('lineup_type')
                ->orderBy('jersey_number')
                ->get();

            return response()->json([
                'status'  => true,
                'message' => __('messages.fixtureLineupsFetched'),
                'data'    => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.somethingWentWrong'),
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
    
    private function getFixtureStatisticValue($statistics, int $typeId, string $location)
{
    $statistic = $statistics
        ->where('type_id', $typeId)
        ->where('location', $location)
        ->first();

    if (!$statistic) {
        return 0;
    }

    return is_numeric($statistic->value)
        ? $statistic->value
        : 0;
}

    private function formatStatisticValue($value, string $suffix = '')
    {
        if (!is_numeric($value)) {
            $value = 0;
        }
    
        $value = (float) $value;
    
        if (floor($value) == $value) {
            $value = (int) $value;
        }
    
        return $suffix
            ? $value . $suffix
            : (string) $value;
    }

public function fixtureStatistics($id)
{
    try {
        $fixture = $this->Fixture::with([
                'homeTeam:id,name,image_path,short_code',
                'awayTeam:id,name,image_path,short_code',
            ])
            ->find($id);

        if (!$fixture) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.fixtureNotFound'),
            ], 404);
        }

        $statistics = $this->FixtureStatistic::where('fixture_id', $fixture->id)
            ->get();

        $statRows = [
            [
                'key'     => 'possession',
                'label'   => 'Possession',
                'type_id' => 45,
                'suffix'  => '%',
            ],
            [
                'key'     => 'shots',
                'label'   => 'Shots',
                'type_id' => 42,
                'suffix'  => '',
            ],
            [
                'key'     => 'shots_on_target',
                'label'   => 'Shots on target',
                'type_id' => 86,
                'suffix'  => '',
            ],
            [
                'key'     => 'corners',
                'label'   => 'Corners',
                'type_id' => 34,
                'suffix'  => '',
            ],
            [
                'key'     => 'fouls',
                'label'   => 'Fouls',
                'type_id' => 56,
                'suffix'  => '',
            ],
            [
                'key'     => 'red_cards',
                'label'   => 'Red Cards',
                'type_id' => 83,
                'suffix'  => '',
            ],
            [
                'key'     => 'passes',
                'label'   => 'Passes',
                'type_id' => 80,
                'suffix'  => '',
            ],
            [
                'key'     => 'pass_accuracy',
                'label'   => 'Pass Accuracy',
                'type_id' => 82,
                'suffix'  => '%',
            ],
        ];

        $formattedStats = [];

        foreach ($statRows as $row) {

            $homeValue = $this->getFixtureStatisticValue(
                $statistics,
                $row['type_id'],
                'home'
            );

            $awayValue = $this->getFixtureStatisticValue(
                $statistics,
                $row['type_id'],
                'away'
            );

            $homeNumber = (float) $homeValue;
            $awayNumber = (float) $awayValue;

            if ($row['suffix'] === '%') {
                $homePercentage = $homeNumber;
                $awayPercentage = $awayNumber;
            } else {
                $total = $homeNumber + $awayNumber;

                $homePercentage = $total > 0
                    ? round(($homeNumber / $total) * 100, 2)
                    : 0;

                $awayPercentage = $total > 0
                    ? round(($awayNumber / $total) * 100, 2)
                    : 0;
            }

            $formattedStats[] = [
                'key'             => $row['key'],
                'label'           => $row['label'],
                'type_id'         => $row['type_id'],

                'home_value'      => $this->formatStatisticValue(
                    $homeValue,
                    $row['suffix']
                ),
                'away_value'      => $this->formatStatisticValue(
                    $awayValue,
                    $row['suffix']
                ),

                'home_raw_value'  => $homeNumber,
                'away_raw_value'  => $awayNumber,

                'home_percentage' => $this->formatPercentage($homePercentage),
                'away_percentage' => $this->formatPercentage($awayPercentage),
            ];
        }

        return response()->json([
            'status'  => true,
            'message' => __('messages.fixture_statistics_fetched_successfully'),
            'data'    => [
                'fixture_id' => $fixture->id,

            'home_team' => [
                'id'         => optional($fixture->homeTeam)->id,
                'name'       => optional($fixture->homeTeam)->name,
                'short_code' => optional($fixture->homeTeam)->short_code,
                'image_path' => optional($fixture->homeTeam)->image_path,
            ],
            
            'away_team' => [
                'id'         => optional($fixture->awayTeam)->id,
                'name'       => optional($fixture->awayTeam)->name,
                'short_code' => optional($fixture->awayTeam)->short_code,
                'image_path' => optional($fixture->awayTeam)->image_path,
            ],

                'statistics' => $formattedStats,
            ],
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => __('messages.something_went_wrong'),
            'error'   => $e->getMessage(),
        ], 500);
    }
}

    public function fixtureStandings($id)
    {
        try {
            $fixture = $this->Fixture::find($id);

            if (!$fixture) {
                return response()->json([
                    'status'  => false,
                    'message' => __('messages.fixtureNotFound'),
                ], 404);
            }

            $data = $this->Standing::with([
                    'league:id,name,image_path,short_code',
                    'team:id,name,image_path,short_code',
                ])
                ->where('league_id', $fixture->league_id)
                ->orderBy('position', 'asc')
                ->get();

            return response()->json([
                'status'  => true,
                'message' => __('messages.standingsFetched'),
                'data'    => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.somethingWentWrong'),
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function fixturePlayers($id)
    {
        try {
            $fixture = $this->Fixture::find($id);

            if (!$fixture) {
                return response()->json([
                    'status'  => false,
                    'message' => __('messages.fixtureNotFound'),
                ], 404);
            }

            $data = $this->Player::select(
                    'players.id',
                    'players.sportmonks_id',
                    'players.team_id',
                    'players.name',
                    'players.display_name',
                    'players.position_id',
                    'players.image_path'
                )
                ->join('fixture_lineups', 'players.id', '=', 'fixture_lineups.player_id')
                ->where('fixture_lineups.fixture_id', $fixture->id)
                ->with('team:id,name,image_path,short_code')
                ->distinct()
                ->get();

            return response()->json([
                'status'  => true,
                'message' => __('messages.fixturePlayersFetched'),
                'data'    => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.somethingWentWrong'),
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
    
    
    private function getSimpleEventTypeName($typeId)
    {
        $types = [
            14 => 'Goal',
            15 => 'Own Goal',
            16 => 'Penalty Goal',
            18 => 'Substitution',
            19 => 'Yellow Card',
            20 => 'Red Card',
            21 => 'Yellow Red Card',
        ];
    
        return $types[$typeId] ?? 'Event';
    }
    
    
    public function fixtureOverview($id)
{
    try {
        $fixture = $this->Fixture::with([
                'league:id,name,image_path,short_code',
                'homeTeam:id,name,image_path,short_code',
                'awayTeam:id,name,image_path,short_code',
            ])
            ->find($id);

        if (!$fixture) {
            return response()->json([
                'status'  => false,
                'message' => __('messages.fixture_not_found'),
            ], 404);
        }

        $events = $this->FixtureEvent::with([
                'team:id,name,image_path,short_code',
                'player:id,name,display_name,image_path,position_id',
            ])
            ->where('fixture_id', $fixture->id)
            ->orderBy('minute')
            ->get();

        $goalTypeIds = [14, 15, 16];
        $cardTypeIds = [19, 20, 21];

        $goals = [];
        $cards = [];

        foreach ($events as $event) {

            $payload = json_decode($event->payload, true);

            if (!is_array($payload)) {
                $payload = [];
            }

            $item = [
                'id'             => $event->id,
                'minute'         => $event->minute,
                'display_minute' => $event->minute . '’',
                'type_id'        => $event->event_type_id,
                'type_name'      => $this->getSimpleEventTypeName($event->event_type_id),
                'score'          => $payload['result'] ?? null,

                'team' => [
                    'id'         => optional($event->team)->id,
                    'name'       => optional($event->team)->name,
                    'short_code' => optional($event->team)->short_code,
                    'image_path' => optional($event->team)->image_path,
                ],

                'player' => [
                    'id'           => optional($event->player)->id,
                    'name'         => optional($event->player)->name,
                    'display_name' => optional($event->player)->display_name,
                    'image_path'   => optional($event->player)->image_path,
                ],

                'player_name' => optional($event->player)->display_name
                    ?? optional($event->player)->name
                    ?? ($payload['player_name'] ?? null),

                'team_name' => optional($event->team)->name
                    ?? ($payload['team_name'] ?? null),
            ];

            if (in_array((int) $event->event_type_id, $goalTypeIds)) {
                $goals[] = $item;
            }

            if (in_array((int) $event->event_type_id, $cardTypeIds)) {
                $cards[] = $item;
            }
        }

        return response()->json([
            'status'  => true,
            'message' => __('messages.fixture_overview_fetched_successfully'),
            'data'    => [
                'fixture' => [
                    'id'              => $fixture->id,
                    'sportmonks_id'   => $fixture->sportmonks_id,
                    'league'          => $fixture->league,
                    'home_team'       => $fixture->homeTeam,
                    'away_team'       => $fixture->awayTeam,
                    'home_score'      => $fixture->home_score,
                    'away_score'      => $fixture->away_score,
                    'starting_at'     => $fixture->starting_at,
                    'venue_name'      => $fixture->venue_name,
                    'venue_city_name' => $fixture->venue_city_name,
                    'venue_address'   => $fixture->venue_address,
                    'location'        => collect([
                        $fixture->venue_name,
                        $fixture->venue_city_name,
                    ])->filter()->implode(', '),
                ],

                'goals' => $goals,

                'cards' => $cards,

                'match_info' => [
                    'referee'    => null,
                    'attendance' => null,
                    'weather'    => null,
                ],
            ],
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => __('messages.something_went_wrong'),
            'error'   => $e->getMessage(),
        ], 500);
    }
}

    public function fixturePlayingPlayers(Request $request)
    {
        $rules = [
            'fixture_id' => 'required|exists:fixtures,id',
            'team_id'    => 'nullable|exists:teams,id',
        ];
    
        $validated = $this->validateRequest($request, $rules);
    
        try {
            $fixture = $this->Fixture::with([
                    'homeTeam:id,name,short_code,image_path',
                    'awayTeam:id,name,short_code,image_path',
                ])
                ->find($validated['fixture_id']);
    
            if (!$fixture) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.fixtureNotFound"),
                ];
    
                return parent::sendResponse($response);
            }
    
            $playersQuery = $this->FixtureLineup::with([
                    'team:id,name,short_code,image_path',
                    'player:id,name,display_name,image_path,position_id',
                ])
                ->where('fixture_id', $validated['fixture_id']);
    
            if (!empty($validated['team_id'])) {
                $playersQuery->where('team_id', $validated['team_id']);
            }
    
            $players = $playersQuery
                ->orderBy('team_id')
                ->orderBy('jersey_number')
                ->get();
    
            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.fixturePlayersFetched"),
                "data"    => [
                    "fixture_id" => $fixture->id,
                    "home_team"  => $fixture->homeTeam,
                    "away_team"  => $fixture->awayTeam,
                    "players"    => $players,
                ],
            ];
    
        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }
    
        return parent::sendResponse($response);
    }
    
    public function makeVote(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
        'player_id' => 'required|exists:players,id',
        'vote_type' => 'required|in:best,worst',
    ];

    $validated = $this->validateRequest(
        $request,
        $rules
    );

    try {
        $user = parent::decryptToken();

        $fixture = $this->Fixture::find(
            $validated['fixture_id']
        );

        if (
            now()->greaterThanOrEqualTo(
                $fixture->starting_at
            )
        ) {
            return parent::sendResponse([
                'status' => parent::statusCode('error'),
                'message' => __('messages.voteClosed'),
            ]);
        }

        $lineup = $this->FixtureLineup
            ->where(
                'fixture_id',
                $validated['fixture_id']
            )
            ->where(
                'player_id',
                $validated['player_id']
            )
            ->first();

        if (!$lineup) {
            return parent::sendResponse([
                'status' => parent::statusCode('error'),
                'message' => __(
                    'messages.playerNotInFixture'
                ),
            ]);
        }

        $voteCost = self::VOTE_COST;

        $vote = DB::transaction(function () use (
            $user,
            $validated,
            $lineup,
            $voteCost
        ) {
            $lockedUser = $this->User
                ->where('id', $user->id)
                ->lockForUpdate()
                ->first();

            $alreadyVoted = $this->FixturePlayerVote
                ->where('user_id', $lockedUser->id)
                ->where(
                    'fixture_id',
                    $validated['fixture_id']
                )
                ->where(
                    'vote_type',
                    $validated['vote_type']
                )
                ->exists();

            if ($alreadyVoted) {
                throw new \Exception(
                    __('messages.alreadyVoted')
                );
            }

            $availableTokens = (int) (
                $lockedUser->tokens ?? 0
            );

            if ($availableTokens < $voteCost) {
                throw new \Exception(
                    __('messages.insufficientTokens')
                );
            }

            // Keep tokens as string.
            $lockedUser->tokens = (string) (
                $availableTokens - $voteCost
            );

            $lockedUser->save();

            $vote = $this->FixturePlayerVote->create([
                'user_id' => $lockedUser->id,
                'fixture_id' => $validated['fixture_id'],
                'team_id' => $lineup->team_id,
                'player_id' => $validated['player_id'],
                'vote_type' => $validated['vote_type'],
                'is_public' => 0,
                'tokens_used' => $voteCost,
            ]);

            $balanceAfter = $availableTokens - $voteCost;

            $this->Transaction->create([
                'reference' => (string) Str::uuid(),
                'user_id' => $lockedUser->id,
                'type' => 'bet',
                'status' => 'completed',
                'amount_in_cents' =>
                    $voteCost * self::TOKEN_VALUE_IN_CENTS,
                'currency' => config(
                    'services.stripe.currency',
                    'usd'
                ),
                'token_amount' => $voteCost,
                'balance_before' => $availableTokens,
                'balance_after' => $balanceAfter,
                'provider' => 'internal',
                'provider_transaction_id' =>
                    'player_vote_' . $vote->id,
                'metadata' => json_encode([
                    'fixture_id' => $vote->fixture_id,
                    'bet_type' => 'player',
                    'vote_id' => $vote->id,
                    'vote_type' => $vote->vote_type,
                ]),
                'completed_at' => now(),
            ]);

            return $vote;
        }, 3);

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __('messages.voteSubmitted'),
            'data' => $vote,
        ];
    } catch (\Exception $e) {
        $response = [
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function playerVoteDetail(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
        'player_id'  => 'required|exists:players,id',
        'vote_type'  => 'required|in:best,worst',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $tokenColumn = 'tokens';

        $lineup = $this->FixtureLineup::with([
                'team:id,name,short_code,image_path',
                'player:id,name,display_name,image_path,position_id',
            ])
            ->where('fixture_id', $validated['fixture_id'])
            ->where('player_id', $validated['player_id'])
            ->first();

        if (!$lineup) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.playerNotInFixture"),
            ];

            return parent::sendResponse($response);
        }

        $voteCount = $this->FixturePlayerVote::where('fixture_id', $validated['fixture_id'])
            ->where('player_id', $validated['player_id'])
            ->where('vote_type', $validated['vote_type'])
            ->count();

        $rank = $this->FixturePlayerVote::selectRaw('player_id, COUNT(*) as total_votes')
            ->where('fixture_id', $validated['fixture_id'])
            ->where('vote_type', $validated['vote_type'])
            ->groupBy('player_id')
            ->orderByDesc('total_votes')
            ->pluck('player_id')
            ->search($validated['player_id']);

        $rank = $rank === false ? null : $rank + 1;

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.playerVoteDetailFetched"),
            "data"    => [
                "fixture_id"   => $validated['fixture_id'],
                "vote_type"    => $validated['vote_type'],
                "vote_label"   => $validated['vote_type'] === 'best' ? 'Best Player' : 'Worst Player',
                "vote_count"   => $voteCount,
                "rank"         => $rank,
                "user_balance" => $user->{$tokenColumn} ?? 0,
                "vote_cost"    => self::VOTE_COST,
                "team"         => $lineup->team,
                "player"       => $lineup->player,
                'position_id'  => $lineup->position_id,
                'jersey_number'=> $lineup->jersey_number,
            ],
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function makeTeamVote(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
        'vote_type'  => 'required|in:best,worst,tie',
        'team_id'    => 'required_if:vote_type,best,worst|nullable|exists:teams,id',
    ];

    $validated = $this->validateRequest($request, $rules);
    $voteType = $validated['vote_type'];
    $teamId = $voteType == 'tie' ? null : (int) $validated['team_id'];

    try {
        $user = parent::decryptToken();
        $fixture = $this->Fixture::find($validated['fixture_id']);
        $betCost = self::TEAM_MATCH_BET_COST;

        if (
            $teamId !== null &&
            !in_array($teamId, [$fixture->home_team_id, $fixture->away_team_id])
        ) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.teamNotInFixture"),
            ]);
        }

        if (now()->greaterThanOrEqualTo($fixture->starting_at)) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.voteClosed"),
            ]);
        }

        $vote = DB::transaction(function () use ($user, $validated, $voteType, $teamId, $betCost) {
            $lockedUser = $this->User->where('id', $user->id)->lockForUpdate()->first();

            // One match-outcome bet per user per fixture.
            $alreadyVoted = $this->TeamVotes
                ->where('user_id', $lockedUser->id)
                ->where('fixture_id', $validated['fixture_id'])
                ->exists();

            if ($alreadyVoted) {
                throw new \Exception(__('messages.teamAlreadyVoted'));
            }

            $balanceBefore = (int) ($lockedUser->tokens ?? 0);

            if ($balanceBefore < $betCost) {
                throw new \Exception(__('messages.insufficientTokens'));
            }

            $balanceAfter = $balanceBefore - $betCost;
            $lockedUser->tokens = (string) $balanceAfter;
            $lockedUser->save();

            $vote = $this->TeamVotes->create([
                'user_id'     => $lockedUser->id,
                'fixture_id'  => $validated['fixture_id'],
                'team_id'     => $teamId,
                'vote_type'   => $voteType,
                'is_public'   => 0,
                'tokens_used' => $betCost,
            ]);

            $this->Transaction->create([
                'reference' => (string) Str::uuid(),
                'user_id' => $lockedUser->id,
                'type' => 'bet',
                'status' => 'completed',
                'amount_in_cents' => $betCost * self::TOKEN_VALUE_IN_CENTS,
                'currency' => config('services.stripe.currency', 'usd'),
                'token_amount' => $betCost,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'provider' => 'internal',
                'provider_transaction_id' => 'team_vote_' . $vote->id,
                'metadata' => json_encode([
                    'fixture_id' => $vote->fixture_id,
                    'bet_type' => 'team',
                    'vote_id' => $vote->id,
                    'vote_type' => $vote->vote_type,
                ]),
                'completed_at' => now(),
            ]);

            return $vote;
        }, 3);

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.teamVoteSubmitted"),
            "data"    => $vote,
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function fixtureLeaderboard(Request $request, $id)
{
    try {
        $fixture = $this->Fixture::find($id);

        if (!$fixture) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.fixtureNotFound"),
            ];

            return parent::sendResponse($response);
        }

        $type = $request->query('type', 'player');

        if (!in_array($type, ['player', 'team'])) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.invalidLeaderboardType"),
            ];

            return parent::sendResponse($response);
        }

        if ($type === 'team') {
            return $this->teamLeaderboard($fixture);
        }

        $bestPlayer = $this->FixtureLineup::where('fixture_id', $fixture->id)
            ->whereNotNull('rating')
            ->orderByDesc('rating')
            ->first();

        $worstPlayer = $this->FixtureLineup::where('fixture_id', $fixture->id)
            ->whereNotNull('rating')
            ->orderBy('rating', 'asc')
            ->first();

        if (!$bestPlayer || !$worstPlayer) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.playerPerformanceNotAvailable"),
            ];

            return parent::sendResponse($response);
        }

        $votes = $this->FixturePlayerVote::with([
                'user',
                'team:id,name,short_code,image_path',
                'player:id,name,display_name,image_path',
            ])
            ->where('fixture_id', $fixture->id)
            ->get();

        $leaderboard = [];

        foreach ($votes as $vote) {

            $isWinner = false;

            if ($vote->vote_type == 'best' && $vote->player_id == $bestPlayer->player_id) {
                $isWinner = true;
            }

            if ($vote->vote_type == 'worst' && $vote->player_id == $worstPlayer->player_id) {
                $isWinner = true;
            }

            $leaderboard[] = [
                'user_id'     => $vote->user_id,
                'name'        => $vote->user->name ?? $vote->user->full_name ?? 'User',
                'image'       => $vote->user->profile_photo ?? null,
                'team_id'     => $vote->team_id,
                'team_name'   => optional($vote->team)->name,
                'player_id'   => $vote->player_id,
                'player_name' => optional($vote->player)->display_name
                    ?? optional($vote->player)->name,
                'vote_type'   => $vote->vote_type,
                'status'      => $isWinner ? 'Winner' : 'Loser',
                'points'      => $isWinner ? 30 : -20,
            ];
        }

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.leaderboardFetched"),
            "data"    => $leaderboard,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

private function teamLeaderboard($fixture)
{
    if ($fixture->home_score == $fixture->away_score) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => __("messages.teamPerformanceNotAvailable"),
        ];

        return parent::sendResponse($response);
    }

    $bestTeamId = $fixture->home_score > $fixture->away_score
        ? $fixture->home_team_id
        : $fixture->away_team_id;

    $worstTeamId = $fixture->home_score < $fixture->away_score
        ? $fixture->home_team_id
        : $fixture->away_team_id;

    $votes = $this->TeamVotes::with(['user', 'team'])
        ->where('fixture_id', $fixture->id)
        ->get();

    $leaderboard = [];

    foreach ($votes as $vote) {
        $isWinner = false;

        if ($vote->vote_type == 'best' && $vote->team_id == $bestTeamId) {
            $isWinner = true;
        }

        if ($vote->vote_type == 'worst' && $vote->team_id == $worstTeamId) {
            $isWinner = true;
        }

        $leaderboard[] = [
            'user_id'   => $vote->user_id,
            'name'      => $vote->user->name ?? $vote->user->full_name ?? 'User',
            'image'     => $vote->user->profile_photo ?? null,
            'team'      => $vote->team,
            'vote_type' => $vote->vote_type,
            'status'    => $isWinner ? 'Winner' : 'Loser',
            'points'    => $isWinner ? 30 : -20,
        ];
    }

    $response = [
        "status"  => parent::statusCode("success"),
        "message" => __("messages.leaderboardFetched"),
        "data"    => $leaderboard,
    ];

    return parent::sendResponse($response);
}

public function fixtureOdds(Request $request)
{
    $request->validate([
        'fixture_id' => 'required|exists:fixtures,id',
        'market_id'  => 'nullable|integer',
        'market'     => 'nullable|string',
        'bookmaker'  => 'nullable|string',
        'limit'      => 'nullable|integer',
    ]);

    $fixture = $this->Fixture::with(['homeTeam', 'awayTeam', 'league'])
        ->findOrFail($request->fixture_id);

    $limit = $request->limit ?? 50;

    $query = $this->FixtureOdd::query()
        ->where('fixture_id', $fixture->id)
        ->where('stopped', false);

    if (!empty($request->market_id)) {
        $query->where('market_id', $request->market_id);
    }

    if (!empty($request->market)) {
        $query->where('market_name', 'LIKE', '%' . $request->market . '%');
    }

    if (!empty($request->bookmaker)) {
        $query->where('bookmaker_name', $request->bookmaker);
    }

    $odds = $query
        ->select([
            'id',
            'market_id',
            'market_name',
            'bookmaker_name',
            'name',
            'label',
            'value',
            'probability',
            'is_live',
        ])
        ->orderBy('market_name')
        ->orderByDesc('probability')
        ->limit($limit)
        ->get();

        return response()->json([
            'status' => true,
            'message' => 'Odds fetched successfully.',
            'data' => [
                'fixture' => [
                    'id' => $fixture->id,
                    'league' => optional($fixture->league)->name,
                    'home_team' => optional($fixture->homeTeam)->name,
                    'away_team' => optional($fixture->awayTeam)->name,
                    'starting_at' => $fixture->starting_at,
                ],
        
                'team_win_percentages' => $this->getTeamWinOdds($fixture),
        
                'markets' => $odds->groupBy('market_name')->map(function ($items, $marketName) {
                    return [
                        'market_id' => optional($items->first())->market_id,
                        'market_name' => $marketName,
                        'options' => $items->map(function ($odd) {
                            return [
                                'id' => $odd->id,
                                'label' => $odd->label ?: $odd->name,
                                'odd_value' => $odd->value,
                                'probability' => $odd->probability ? round($odd->probability, 2) : null,
                                'probability_text' => $odd->probability
                                    ? round($odd->probability) . '%'
                                    : null,
                                'bookmaker' => $odd->bookmaker_name,
                                'is_live' => $odd->is_live,
                            ];
                        })->values(),
                    ];
                })->values(),
            ],
        ]);
}

private function getTeamWinOdds($fixture)
{
    $homeTeam = optional($fixture->homeTeam)->name;
    $awayTeam = optional($fixture->awayTeam)->name;

    $winnerMarketNames = [
        'Fulltime Result',
        'Full Time Result',
        'Match Winner',
        'Winner',
        'To Qualify',
        'To Advance',
        'Draw No Bet',
    ];

    $odds = $this->FixtureOdd::where('fixture_id', $fixture->id)
        ->where('stopped', false)
        ->where(function ($q) use ($winnerMarketNames) {
            foreach ($winnerMarketNames as $marketName) {
                $q->orWhere('market_name', 'LIKE', '%' . $marketName . '%');
            }
        })
        ->where('bookmaker_name', 'bet365')
        ->get();

    $homeOdd = null;
    $awayOdd = null;
    $drawOdd = null;

    foreach ($odds as $odd) {
        $label = strtolower(trim($odd->label ?: $odd->name));

        if (
            $label === '1' ||
            str_contains($label, strtolower($homeTeam))
        ) {
            $homeOdd = $odd;
        }

        if (
            $label === '2' ||
            str_contains($label, strtolower($awayTeam))
        ) {
            $awayOdd = $odd;
        }

        if (
            $label === 'x' ||
            $label === 'draw' ||
            $label === 'tie'
        ) {
            $drawOdd = $odd;
        }
    }

    return [
        'home_team' => [
            'name' => $homeTeam,
            'odd_value' => optional($homeOdd)->value,
            'probability' => optional($homeOdd)->probability ? round($homeOdd->probability, 2) : null,
            'probability_text' => optional($homeOdd)->probability ? round($homeOdd->probability) . '%' : null,
        ],
        'away_team' => [
            'name' => $awayTeam,
            'odd_value' => optional($awayOdd)->value,
            'probability' => optional($awayOdd)->probability ? round($awayOdd->probability, 2) : null,
            'probability_text' => optional($awayOdd)->probability ? round($awayOdd->probability) . '%' : null,
        ],
        'draw' => $drawOdd ? [
            'name' => 'Draw',
            'odd_value' => $drawOdd->value,
            'probability' => round($drawOdd->probability, 2),
            'probability_text' => round($drawOdd->probability) . '%',
        ] : null,
    ];
}

public function purchaseTokens(Request $request)
{
    $validated = $this->validateRequest($request, [
        'amount' => 'required',
    ]);

    $transaction = null;

    try {
        $user = parent::decryptToken();
        $stripe = app(StripeService::class);

        $amount = (int) $validated['amount'];
        $amountInCents = $amount * 100;
        $tokens = $amount * 10;

        if (!$user->stripe_customer_id) {
            $user->stripe_customer_id =
                $stripe->createCustomerForUser($user);

            $user->save();
        }

        $transaction = $this->Transaction::create([
            'user_id' => $user->id,
            'reference' => (string) Str::uuid(),
            'type' => 'token_purchase',
            'amount_in_cents' => $amountInCents,
            'currency' => 'usd',
            'token_amount' => (string) $tokens,
            'status' => 'pending',
        ]);

        $paymentIntent = $stripe->createTokenPaymentIntent(
            $user,
            $amountInCents,
            $tokens
        );

        $transaction->update([
            'provider_transaction_id' =>
                $paymentIntent['payment_intent_id'],
        ]);

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => 'Payment intent created successfully.',
            'data' => [
                'transaction_id' => $transaction->id,
                'payment_intent_id' =>
                    $paymentIntent['payment_intent_id'],
                'client_secret' =>
                    $paymentIntent['client_secret'],
                'amount' => $amount,
                'tokens' => $tokens,
            ],
        ]);
    } catch (\Throwable $e) {
        if ($transaction) {
            $transaction->update([
                'status' => 'failed',
                'failure_reason' => $e->getMessage(),
            ]);
        }

        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function confirmTokenPurchase(Request $request)
{
    $validated = $this->validateRequest($request, [
        'transaction_id' => 'required',
    ]);

    try {
        $user = parent::decryptToken();

        $transaction = $this->Transaction::where(
                'id',
                $validated['transaction_id']
            )
            ->where('user_id', $user->id)
            ->where('type', 'token_purchase')
            ->first();

        if (!$transaction) {
            throw new \Exception('Transaction not found.');
        }

        if ($transaction->status != 'completed') {
            $stripe = app(StripeService::class);

            $payment = $stripe->retrievePaymentIntent(
                $transaction->provider_transaction_id
            );

            if ($payment['status'] !== 'succeeded') {
                throw new \Exception('Payment is not completed.');
            }

            if (
                (int) $payment['amount_received'] !==
                (int) $transaction->amount_in_cents
            ) {
                throw new \Exception('Payment amount does not match.');
            }

            if (
                (int) $payment['user_id'] !== (int) $user->id ||
                (int) $payment['tokens'] !==
                    (int) $transaction->token_amount
            ) {
                throw new \Exception('Payment information does not match.');
            }

            DB::transaction(function () use ($transaction, $user) {
                $lockedTransaction = $this->Transaction::whereKey(
                        $transaction->id
                    )
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedTransaction->status == 'completed') {
                    return;
                }

                $lockedUser = $this->User::whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $balanceBefore = (int) ($lockedUser->tokens ?? '0');

                $balanceAfter = $balanceBefore +
                    (int) $lockedTransaction->token_amount;

                $lockedUser->tokens = (string) $balanceAfter;
                $lockedUser->save();

                $lockedTransaction->update([
                    'status' => 'completed',
                    'balance_before' => (string) $balanceBefore,
                    'balance_after' => (string) $balanceAfter,
                    'completed_at' => now(),
                ]);
            });
        }

        $user->refresh();
        $transaction->refresh();

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => 'Tokens purchased successfully.',
            'data' => [
                'transaction_id' => $transaction->id,
                'transaction_reference' =>
                    $transaction->reference,
                'payment_intent_id' =>
                    $transaction->provider_transaction_id,
                'status' => $transaction->status,
                'amount_paid' =>
                    $transaction->amount_in_cents / 100,
                'currency' => strtoupper(
                    $transaction->currency
                ),
                'purchased_tokens' =>
                    (string) $transaction->token_amount,
                'token_balance' => (string) $user->tokens,
                'date_time' => (string) (
                    $transaction->completed_at ??
                    $transaction->updated_at
                ),
            ],
        ]);
    } catch (\Throwable $e) {
        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function payWithSavedCard(Request $request)
{
    $validated = $this->validateRequest($request, [
        'amount' => 'required|numeric|min:1',
        'payment_method_id' => 'required|string',
    ]);

    $transaction = null;

    try {
        $user = parent::decryptToken();
        $stripe = app(StripeService::class);

        if (!$user->stripe_customer_id) {
            throw new \Exception(__('messages.noCustomerRecord'));
        }

        $amount = (float) $validated['amount'];
        $amountInCents = (int) round($amount * 100);
        $tokens = (int) round($amount * 10);

        $transaction = $this->Transaction::create([
            'user_id' => $user->id,
            'reference' => (string) Str::uuid(),
            'type' => 'token_purchase',
            'amount_in_cents' => $amountInCents,
            'currency' => config('services.stripe.currency', 'usd'),
            'token_amount' => (string) $tokens,
            'status' => 'pending',
        ]);

        $charge = $stripe->chargeSavedPaymentMethod(
            $user,
            $validated['payment_method_id'],
            $amountInCents,
            $tokens
        );

        $transaction->update([
            'provider_transaction_id' => $charge['payment_intent_id'],
        ]);

        // A saved card can still need bank authentication.
        if ($charge['status'] === 'requires_action') {
            return parent::sendResponse([
                'status' => parent::statusCode('success'),
                'message' => 'Additional authentication required.',
                'data' => [
                    'transaction_id' => $transaction->id,
                    'payment_intent_id' => $charge['payment_intent_id'],
                    'requires_action' => true,
                    'client_secret' => $charge['client_secret'],
                ],
            ]);
        }

        if ($charge['status'] !== 'succeeded') {
            throw new \Exception(__('messages.paymentFailed'));
        }

        // Charge succeeded synchronously — credit tokens right here, same atomic pattern as confirmTokenPurchase.
        DB::transaction(function () use ($transaction, $user, $tokens) {
            $lockedTransaction = $this->Transaction::whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransaction->status === 'completed') {
                return;
            }

            $lockedUser = $this->User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $balanceBefore = (int) ($lockedUser->tokens ?? 0);
            $balanceAfter = $balanceBefore + $tokens;

            $lockedUser->tokens = (string) $balanceAfter;
            $lockedUser->save();

            $lockedTransaction->update([
                'status' => 'completed',
                'balance_before' => (string) $balanceBefore,
                'balance_after' => (string) $balanceAfter,
                'completed_at' => now(),
            ]);
        });

        $user->refresh();
        $transaction->refresh();

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => 'Tokens purchased successfully.',
            'data' => [
                'transaction_id' => $transaction->id,
                'transaction_reference' => $transaction->reference,
                'payment_intent_id' => $charge['payment_intent_id'],
                'status' => 'completed',
                'amount_paid' => round($amountInCents / 100, 2),
                'currency' => strtoupper($transaction->currency),
                'purchased_tokens' => (string) $tokens,
                'token_balance' => (string) $user->tokens,
            ],
        ]);
    } catch (\Throwable $e) {
        if ($transaction) {
            $transaction->update([
                'status' => 'failed',
                'failure_reason' => $e->getMessage(),
            ]);
        }

        return parent::sendResponse([
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ]);
    }
}

public function bettingResults(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
        'bet_type' => 'nullable|in:player,team',
        'vote_type' => 'nullable|in:best,worst',
    ];

    $validated = $this->validateRequest(
        $request,
        $rules
    );

    try {
        $query = $this->BettingResult::with([
                'user:id,full_name,profile_photo',
            ])
            ->where(
                'fixture_id',
                $validated['fixture_id']
            );

        if (!empty($validated['bet_type'])) {
            $query->where(
                'bet_type',
                $validated['bet_type']
            );
        }

        if (!empty($validated['vote_type'])) {
            $query->where(
                'vote_type',
                $validated['vote_type']
            );
        }

        $results = $query
            ->orderByRaw("
                CASE
                    WHEN result = 'winner' THEN 1
                    ELSE 2
                END
            ")
            ->orderByDesc('tokens_won')
            ->get();

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __(
                'messages.bettingResultsFetched'
            ),
            'data' => [
                'total_pool_tokens' => (int) $results
                    ->sum('tokens_used'),

                'winner_tokens' => (int) $results
                    ->sum('tokens_won'),

                'platform_tokens' => (int) (
                    $results->sum('tokens_used')
                    - $results->sum('tokens_won')
                ),

                'winner_count' => $results
                    ->where('result', 'winner')
                    ->count(),

                'loser_count' => $results
                    ->where('result', 'loser')
                    ->count(),

                'results' => $results,
            ],
        ];
    } catch (\Exception $e) {
        $response = [
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function joinJackpot(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
        'predicted_home_score' => 'required|integer|min:0',
        'predicted_away_score' => 'required|integer|min:0',
        'predicted_scorers' => 'nullable|array',
        'predicted_scorers.*.player_id' => 'required_with:predicted_scorers|exists:players,id',
        'predicted_scorers.*.minute' => 'required_with:predicted_scorers|integer|min:0|max:130',
    ];

    $validated = $this->validateRequest($request, $rules);
    $buyIn = self::JACKPOT_BUY_IN;

    try {
        $user = parent::decryptToken();
        $fixture = $this->Fixture::find($validated['fixture_id']);

        if (now()->greaterThanOrEqualTo($fixture->starting_at)) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.voteClosed"),
            ]);
        }

        $entry = DB::transaction(function () use ($user, $validated, $buyIn) {
            $lockedUser = $this->User->where('id', $user->id)->lockForUpdate()->first();

            $alreadyEntered = $this->JackpotEntry
                ->where('user_id', $lockedUser->id)
                ->where('fixture_id', $validated['fixture_id'])
                ->exists();

            if ($alreadyEntered) {
                throw new \Exception(__('messages.jackpotAlreadyEntered'));
            }

            $balanceBefore = (int) ($lockedUser->tokens ?? 0);

            if ($balanceBefore < $buyIn) {
                throw new \Exception(__('messages.insufficientTokens'));
            }

            $balanceAfter = $balanceBefore - $buyIn;
            $lockedUser->tokens = (string) $balanceAfter;
            $lockedUser->save();

            $entry = $this->JackpotEntry->create([
                'user_id' => $lockedUser->id,
                'fixture_id' => $validated['fixture_id'],
                'predicted_home_score' => $validated['predicted_home_score'],
                'predicted_away_score' => $validated['predicted_away_score'],
                'predicted_scorers' => $validated['predicted_scorers'] ?? [],
                'tokens_used' => $buyIn,
            ]);

            $this->Transaction->create([
                'reference' => (string) Str::uuid(),
                'user_id' => $lockedUser->id,
                'type' => 'bet',
                'status' => 'completed',
                'amount_in_cents' => $buyIn * self::TOKEN_VALUE_IN_CENTS,
                'currency' => config('services.stripe.currency', 'usd'),
                'token_amount' => $buyIn,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'provider' => 'internal',
                'provider_transaction_id' => 'jackpot_entry_' . $entry->id,
                'metadata' => json_encode([
                    'fixture_id' => $entry->fixture_id,
                    'jackpot_entry_id' => $entry->id,
                ]),
                'completed_at' => now(),
            ]);

            return $entry;
        }, 3);

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.jackpotEntrySubmitted"),
            "data"    => $entry,
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function jackpots(Request $request)
{
    try {
        $user = parent::decryptToken();
 
        $fixtures = $this->Fixture
            ->with(['homeTeam', 'awayTeam'])
            ->where('starting_at', '>', now())
            ->orderBy('starting_at', 'asc')
            ->get();
 
        $myEntries = $this->JackpotEntry
            ->where('user_id', $user->id)
            ->whereIn('fixture_id', $fixtures->pluck('id'))
            ->get()
            ->keyBy('fixture_id');
 
        // Live pool per fixture = sum of everyone's buy-in on that fixture,
        // minus the admin fee — this is what actually gets paid out,
        // not the fixed JACKPOT_PAYOUT number.
        $poolByFixture = $this->JackpotEntry
            ->whereIn('fixture_id', $fixtures->pluck('id'))
            ->selectRaw('fixture_id, SUM(tokens_used) as total_pool')
            ->groupBy('fixture_id')
            ->pluck('total_pool', 'fixture_id');
 
        $jackpots = $fixtures->values()->map(function ($fixture, $index) use ($myEntries, $poolByFixture) {
            $entry = $myEntries->get($fixture->id);
            $totalPool = (int) ($poolByFixture->get($fixture->id) ?? 0);
            $adminFee = (int) round($totalPool * self::JACKPOT_ADMIN_FEE_PERCENT / 100);
 
            return [
                'fixture_id' => $fixture->id,
                'title' => 'Jackpot ' . ($index + 1),
                'home_team_name' => $fixture->homeTeam->name ?? null,
                'away_team_name' => $fixture->awayTeam->name ?? null,
                'entry_fee' => self::JACKPOT_BUY_IN,
                'prize_pool' => max(0, $totalPool - $adminFee),
                'description' => __('messages.jackpotDescription'),
                'has_entered' => (bool) $entry,
                'submission_status' => $entry ? __('messages.jackpotSubmissionReceived') : null,
            ];
        });
 
        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.jackpotsFetched"),
            "data"    => $jackpots,
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }
 
    return parent::sendResponse($response);
}
 
/*
  Details of a single jackpot (the fixture) plus the current user's
  submitted entry, if any — score prediction, home team name, and
  each predicted goal scorer with the player's name and minute.
 */
public function jackpotDetails(Request $request, $fixture_id)
{
    try {
        $user = parent::decryptToken();
 
        $fixture = $this->Fixture->with(['homeTeam', 'awayTeam'])->find($fixture_id);
 
        if (!$fixture) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.fixtureNotFound"),
            ]);
        }
 
        $entry = $this->JackpotEntry
            ->where('user_id', $user->id)
            ->where('fixture_id', $fixture_id)
            ->first();
 
        $totalPool = (int) $this->JackpotEntry
            ->where('fixture_id', $fixture_id)
            ->sum('tokens_used');
        $adminFee = (int) round($totalPool * self::JACKPOT_ADMIN_FEE_PERCENT / 100);
        $livePrizePool = max(0, $totalPool - $adminFee);
 
        $entryData = null;
 
        if ($entry) {
            $playerIds = collect($entry->predicted_scorers ?? [])->pluck('player_id');
            $players = $this->Player->whereIn('id', $playerIds)->get()->keyBy('id');
 
            $entryData = [
                'predicted_home_score' => $entry->predicted_home_score,
                'predicted_away_score' => $entry->predicted_away_score,
                'home_team_name' => $fixture->homeTeam->name ?? null,
                'result' => $entry->result,
                'tokens_won' => $entry->tokens_won,
                'scorers' => collect($entry->predicted_scorers ?? [])
                    ->values()
                    ->map(function ($scorer, $index) use ($players) {
                        $player = $players->get($scorer['player_id'] ?? null);
 
                        return [
                            'goal_number' => $index + 1,
                            'player_id' => $scorer['player_id'] ?? null,
                            'player_name' => $player->display_name ?? ($player->name ?? null),
                            'minute' => ($scorer['minute'] ?? '') . "'",
                        ];
                    }),
            ];
        }
 
        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.jackpotDetailsFetched"),
            "data"    => [
                'fixture_id' => $fixture->id,
                'entry_fee' => self::JACKPOT_BUY_IN,
                'prize_pool' => $livePrizePool,
                'description' => __('messages.jackpotDescription'),
                'has_entered' => (bool) $entry,
                'submission_status' => $entry ? __('messages.jackpotSubmissionReceived') : null,
                'entry' => $entryData,
            ],
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }
 
    return parent::sendResponse($response);
}
 

/*
  Squad list for a fixture (both teams), for the jackpot's scorer
  picker. Only players who are actually in this fixture's lineup are
 * returned, so a prediction can't name someone who wasn't playing.
 */
public function fixtureSquad(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
    ];

    $validated = $this->validateRequest($request, $rules);

    $fixture = $this->Fixture::find($validated['fixture_id']);

    $lineups = $this->FixtureLineup::with('player')
        ->where('fixture_id', $fixture->id)
        ->whereNotNull('player_id')
        ->get();

    $squad = [
        'home_team_id' => $fixture->home_team_id,
        'away_team_id' => $fixture->away_team_id,
        'home_players' => $lineups
            ->where('team_id', $fixture->home_team_id)
            ->map(function ($lineup) {
                return [
                    'player_id' => $lineup->player_id,
                    'name' => $lineup->player->display_name ?? $lineup->player->name,
                    'jersey_number' => $lineup->jersey_number,
                ];
            })
            ->values(),
        'away_players' => $lineups
            ->where('team_id', $fixture->away_team_id)
            ->map(function ($lineup) {
                return [
                    'player_id' => $lineup->player_id,
                    'name' => $lineup->player->display_name ?? $lineup->player->name,
                    'jersey_number' => $lineup->jersey_number,
                ];
            })
            ->values(),
    ];

    $response = [
        "status"  => parent::statusCode("success"),
        "message" => __("messages.squadFetched"),
        "data"    => $squad,
    ];

    return parent::sendResponse($response);
}

public function teamMatchOdds(Request $request)
{
    $rules = [
        'fixture_id' => 'required|exists:fixtures,id',
    ];

    $validated = $this->validateRequest($request, $rules);

    $fixture = $this->Fixture::find($validated['fixture_id']);

    $votes = $this->TeamVotes
        ->where('fixture_id', $fixture->id)
        ->get();

    $totalVotes = $votes->count();

    $homeWinVotes = $votes->filter(function ($vote) use ($fixture) {
        return $vote->vote_type == 'best'
            && (int) $vote->team_id == (int) $fixture->home_team_id;
    })->count();

    $awayWinVotes = $votes->filter(function ($vote) use ($fixture) {
        return $vote->vote_type == 'best'
            && (int) $vote->team_id == (int) $fixture->away_team_id;
    })->count();

    // "worst" (predicting a team loses) counts toward the other
    // team's win column — predicting the away team loses is the
    // same outcome as predicting the home team wins.
    $homeWinVotes += $votes->filter(function ($vote) use ($fixture) {
        return $vote->vote_type == 'worst'
            && (int) $vote->team_id == (int) $fixture->away_team_id;
    })->count();

    $awayWinVotes += $votes->filter(function ($vote) use ($fixture) {
        return $vote->vote_type == 'worst'
            && (int) $vote->team_id == (int) $fixture->home_team_id;
    })->count();

    $tieVotes = $votes->filter(function ($vote) {
        return $vote->vote_type == 'tie';
    })->count();

    $percent = function (int $count) use ($totalVotes) {
        return $totalVotes > 0
            ? $this->formatPercentage(($count / $totalVotes) * 100)
            : $this->formatPercentage(100 / 3);
    };

    $data = [
        'fixture_id' => $fixture->id,
        'total_bets' => $totalVotes,
        'home_win' => [
            'team_id' => $fixture->home_team_id,
            'bet_count' => $homeWinVotes,
            'percentage' => $percent($homeWinVotes),
        ],
        'away_win' => [
            'team_id' => $fixture->away_team_id,
            'bet_count' => $awayWinVotes,
            'percentage' => $percent($awayWinVotes),
        ],
        'tie' => [
            'bet_count' => $tieVotes,
            'percentage' => $percent($tieVotes),
        ],
        'bet_cost' => self::TEAM_MATCH_BET_COST,
    ];

    $response = [
        "status"  => parent::statusCode("success"),
        "message" => __("messages.oddsFetched"),
        "data"    => $data,
    ];

    return parent::sendResponse($response);
}

}
