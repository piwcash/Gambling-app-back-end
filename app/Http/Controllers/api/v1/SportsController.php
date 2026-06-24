<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SportsController extends Controller
{
    private function formatPercentage($value)
{
    return number_format((float) $value, 2, '.', '');
}
    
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
        'player_id'  => 'required|exists:players,id',
        'vote_type'  => 'required|in:best,worst',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $tokenColumn = 'tokens'; 
        $voteCost = 1;


        $lineup = $this->FixtureLineup::where('fixture_id', $validated['fixture_id'])
            ->where('player_id', $validated['player_id'])
            ->first();

        if (!$lineup) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.playerNotInFixture"),
            ];

            return parent::sendResponse($response);
        }


        $alreadyVoted = $this->FixturePlayerVote::where('user_id', $user->id)
            ->where('fixture_id', $validated['fixture_id'])
            ->where('vote_type', $validated['vote_type'])
            ->exists();

        if ($alreadyVoted) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.alreadyVoted"),
            ];

            return parent::sendResponse($response);
        }


        if (($user->{$tokenColumn} ?? 0) < $voteCost) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.insufficientTokens"),
                "data"    => [
                    "required_tokens"  => $voteCost,
                    "available_tokens" => $user->{$tokenColumn} ?? 0,
                ],
            ];

            return parent::sendResponse($response);
        }

        // Deduct token
        $user->decrement($tokenColumn, $voteCost);

        // Create vote
        $vote = $this->FixturePlayerVote::create([
            'user_id'     => $user->id,
            'fixture_id'  => $validated['fixture_id'],
            'team_id'     => $lineup->team_id,
            'player_id'   => $validated['player_id'],
            'vote_type'   => $validated['vote_type'],
            'is_public'   => 0,
            'tokens_used' => $voteCost,
        ]);

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.voteSubmitted"),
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
                "vote_cost"    => 1,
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

public function fixtureLeaderboard($id)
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

        $votes = $this->FixturePlayerVote::with(['user'])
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
                'user_id' => $vote->user_id,
                'name'    => $vote->user->name ?? $vote->user->full_name ?? 'User',
                'image'   => $vote->user->profile_image ?? null,
                'status'  => $isWinner ? 'Winner' : 'Loser',
                'points'  => $isWinner ? 30 : -20,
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

}