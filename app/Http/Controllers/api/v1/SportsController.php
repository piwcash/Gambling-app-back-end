<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SportsController extends Controller
{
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

            return response()->json([
                'status'  => true,
                'message' => __('messages.fixtureDetailsFetched'),
                'data'    => $fixture,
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

    public function fixtureStatistics($id)
    {
        try {
            $fixture = $this->Fixture::find($id);

            if (!$fixture) {
                return response()->json([
                    'status'  => false,
                    'message' => __('messages.fixtureNotFound'),
                ], 404);
            }

            $data = $this->FixtureStatistic::where('fixture_id', $fixture->id)
                ->orderBy('location')
                ->orderBy('type_id')
                ->get();

            return response()->json([
                'status'  => true,
                'message' => __('messages.fixtureStatisticsFetched'),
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
}