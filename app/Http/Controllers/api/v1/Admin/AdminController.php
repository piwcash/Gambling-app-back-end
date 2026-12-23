<?php

namespace App\Http\Controllers\api\v1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Jobs\SendNotificationJob;
use Illuminate\Support\Facades\Mail;

class AdminController extends Controller
{
    private function getMatchStatus($match)
    {
        if ($match->state_id == 5) {
            return 'completed';
        }

        if (!$match->starting_at) {
            return 'scheduled';
        }

        $startingAt = \Carbon\Carbon::parse($match->starting_at);

        if ($startingAt->isFuture()) {
            return 'scheduled';
        }

        if ($startingAt->copy()->addHours(3)->greaterThanOrEqualTo(now())) {
            return 'live';
        }

        return 'completed';
    }
    
    private function formatDecimal($value)
    {
        return number_format((float) $value, 2, '.', '');
    }

    public function dashboard()
    {
        try {
            $completedPurchases = $this->Transaction::where('type', 'token_purchase')
                ->where('status', 'completed');

            $revenueInCents = (clone $completedPurchases)
                ->sum('amount_in_cents');
            $liveFrom = now()->subHours(3);
            $liveTo = now();

            $matches = $this->Fixture::with([
                    'league:id,name,short_code,image_path',
                    'homeTeam:id,name,short_code,image_path',
                    'awayTeam:id,name,short_code,image_path',
                ])
                ->latest('starting_at')
                ->take(5)
                ->get()
                ->map(function ($match) {
                    $status = $this->getMatchStatus($match);

                    return [
                        'id' => $match->id,
                        'status' => $status,
                        'league' => $match->league,
                        'home_team' => $match->homeTeam,
                        'away_team' => $match->awayTeam,
                        'match_name' => optional($match->homeTeam)->name . ' vs ' . optional($match->awayTeam)->name,
                        'score' => $status == 'scheduled'
                            ? '-'
                            : $match->home_score . ' - ' . $match->away_score,
                        'starting_at' => $match->starting_at,
                    ];
                });

            $recentUsers = $this->User::select(
                    'id',
                    'full_name',
                    'email',
                    'tokens',
                    'created_at'
                )
                ->latest()
                ->take(5)
                ->get();

            $latestTransactions = $this->Transaction::with('user:id,full_name,email')
                ->latest()
                ->take(5)
                ->get()
                ->map(function ($transaction) {
                    return [
                        'id' => $transaction->id,
                        'reference' => $transaction->reference,
                        'user' => $transaction->user,
                        'type' => $transaction->type,
                        'status' => $transaction->status,
                        'amount' => $transaction->amount_in_cents / 100,
                        'currency' => strtoupper($transaction->currency),
                        'tokens' => (int) $transaction->token_amount,
                        'created_at' => $transaction->created_at,
                    ];
                });

            $response = [
                'status' => parent::statusCode('success'),
                'message' => __('messages.dashboardFetched'),
                'data' => [
                    'stats' => [
                        'total_users' => $this->User::count(),
                        'live_matches' => $this->Fixture::where('starting_at', '<=', $liveTo)
                            ->where('starting_at', '>=', $liveFrom)
                            ->where(function ($query) {
                                $query->where('state_id', '!=', 5)
                                    ->orWhereNull('state_id');
                            })
                            ->count(),
                        'vote_balance' => (int) (clone $completedPurchases)
                            ->sum('token_amount'),
                        'revenue' => round($revenueInCents / 100, 2),
                    ],
                    'matches' => $matches,
                    'recent_users' => $recentUsers,
                    'latest_transactions' => $latestTransactions,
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

    public function getUsers(Request $request)
{
    try {
        $perPage = (int) $request->query('per_page', 10);
        $perPage = $perPage > 0 ? min($perPage, 50) : 10;

        $query = $this->User::select('id', 'full_name', 'email', 'phone_number', 'profile_photo', 'tokens', 'status')
            ->where('role', 'user');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $members = $query->latest()
            ->paginate($perPage)
            ->appends($request->query());

        $members->getCollection()->transform(function ($member) {
            $member->plan = 'none';
            return $member;
        });

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __('messages.membersFetched'),
            'data' => $members,
        ];
    } catch (\Exception $e) {
        $response = [
            'status' => parent::statusCode('error'),
            'message' => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

    public function getAgents(Request $request)
    {
        $validated = $this->validateRequest($request, [
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|in:all,active,inactive,suspended',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        try {
            $perPage = (int) $request->query('per_page', 10);
            $perPage = $perPage > 0 ? min($perPage, 50) : 10;
    
            $query = $this->User::query()->where('role', 'agent');

            $totalAgents = (clone $query)->count();
            $activeAgents = (clone $query)->whereIn('status', ['1', 'active'])->count();
            $stats = [
                'total_agents' => $totalAgents,
                'active_agents' => $activeAgents,
                'active_percentage' => $totalAgents > 0
                    ? round($activeAgents / $totalAgents * 100, 2) : 0,
                'total_players' => $this->AgentClient
                    ->whereIn('agent_id', (clone $query)->select('id'))->count(),
                'agent_balance' => round((float) (clone $query)->sum('tokens') * 0.10, 2),
                'currency' => strtoupper(config('services.stripe.currency', 'usd')),
            ];

            $statuses = [
                'active' => ['1', 'active'],
                'inactive' => ['0', 'inactive', 'deactivated'],
                'suspended' => ['suspend', 'suspended'],
            ];
            $status = $validated['status'] ?? 'all';
            if ($status !== 'all') {
                $query->whereIn('status', $statuses[$status]);
            }
    
            if ($search = $request->query('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('full_name', 'LIKE', "%{$search}%")
                      ->orWhere('email', 'LIKE', "%{$search}%")
                      ->orWhere('phone_number', 'LIKE', "%{$search}%");
                    $id = preg_replace('/^AG-/i', '', trim($search));
                    if (ctype_digit($id)) {
                        $q->orWhere('id', $id);
                    }
                });
            }
    
            $agents = $query->latest()
                ->orderByDesc('id')
                ->paginate($perPage)
                ->appends($request->query());
    
            $agents->getCollection()->transform(function ($agent) {
                $agent->plan = 'none';
                $agent->agent_code = 'AG-' . $agent->id;
                $agent->registration_date = $agent->created_at;
                $status = (string) $agent->status;
                if (in_array($status, ['1', 'active'], true)) {
                    $agent->status_label = 'active';
                } elseif (in_array($status, ['suspend', 'suspended'], true)) {
                    $agent->status_label = 'suspended';
                } else {
                    $agent->status_label = 'inactive';
                }
                return $agent;
            });
    
            $response = [
                'status' => parent::statusCode('success'),
                'message' => __('messages.agentsFetched'),
                'stats' => $stats,
                'data' => $agents,
            ];
        } catch (\Exception $e) {
            report($e);
    
            $response = [
                'status' => parent::statusCode('error'),
                'message' => $e->getMessage(),
            ];
        }
    
        return parent::sendResponse($response);
    }
    
    public function getAgentDetail(Request $request, $id)
    {
        $admin = parent::decryptToken();
        $validated = $this->validateRequest($request, [
            'players_page' => 'nullable|integer|min:1',
            'transactions_page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $agent = $this->User::where('role', 'agent')->find($id);
        if (!$agent) {
            return parent::sendResponse([
                'status' => 404,
                'message' => 'Agent not found.',
            ]);
        }

        $perPage = $validated['per_page'] ?? 10;
        $players = $this->AgentClient->where('agent_id', $agent->id)
            ->select('id', 'full_name', 'email', 'phone_number', 'profile_photo', 'status', 'created_at')
            ->latest()->orderByDesc('id')
            ->paginate($perPage, ['*'], 'players_page')
            ->appends($request->query());

        $transactions = $this->Transaction->where('user_id', $agent->id);
        $earnings = (clone $transactions)->where('type', 'won')
            ->where('status', 'completed')->sum('amount_in_cents');
        $recentTransactions = $transactions->latest()->orderByDesc('id')
            ->paginate($perPage, ['*'], 'transactions_page')
            ->appends($request->query());
        $recentTransactions->getCollection()->transform(function ($transaction) {
            return [
                'id' => $transaction->id,
                'reference' => $transaction->reference,
                'type' => $transaction->type,
                'status' => $transaction->status,
                'amount' => round($transaction->amount_in_cents / 100, 2),
                'currency' => strtoupper($transaction->currency),
                'token_amount' => (int) $transaction->token_amount,
                'created_at' => $transaction->created_at,
            ];
        });

        $status = (string) $agent->status;
        $statusLabel = 'inactive';
        if (in_array($status, ['1', 'active'], true)) {
            $statusLabel = 'active';
        } elseif (in_array($status, ['suspend', 'suspended'], true)) {
            $statusLabel = 'suspended';
        }

        return parent::sendResponse([
            'status' => 200,
            'message' => 'Agent details fetched successfully.',
            'data' => [
                'agent' => [
                    'id' => $agent->id,
                    'agent_code' => 'AG-' . $agent->id,
                    'full_name' => $agent->full_name,
                    'email' => $agent->email,
                    'phone_number' => $agent->phone_number,
                    'profile_photo' => $agent->profile_photo,
                    'status' => $agent->status,
                    'status_label' => $statusLabel,
                    'created_at' => $agent->created_at,
                ],
                'stats' => [
                    'managed_players' => $players->total(),
                    'wallet_balance' => round((int) $agent->getRawOriginal('tokens') * 0.10, 2),
                    'total_earnings' => round($earnings / 100, 2),
                    'currency' => strtoupper(config('services.stripe.currency', 'usd')),
                ],
                'players' => $players,
                'transactions' => $recentTransactions,
            ],
        ]);
    }
    
    public function getUserDetail($id)
    {
        try {
            $user = $this->User::find($id);
    
            if (!$user) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.userNotFound"),
                ];
    
                return parent::sendResponse($response);
            }
    
            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.userDetailFetched"),
                "data"    => $user,
            ];
    
        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
        }
    
        return parent::sendResponse($response);
    }    
    
    public function getLeagues(Request $request)
    {
        $rules = [
            'name' => 'nullable',
        ];
    
        $validated = $this->validateRequest($request, $rules);
    
        try {
            $leagues = $this->League::select(
                    'id',
                    'sportmonks_id',
                    'name',
                    'image_path'
                )
                ->where('active', 1);
    
            if (!empty($validated['name'])) {
                $leagues->where('name', 'LIKE', '%' . $validated['name'] . '%');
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
    
    public function getMatches(Request $request)
{
    $rules = [
        'league_id'   => 'nullable',
        'league_name' => 'nullable',
        'date'        => 'nullable',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $matches = $this->Fixture::with([
                'league:id,name,short_code,image_path',
                'homeTeam:id,name,short_code,image_path',
                'awayTeam:id,name,short_code,image_path',
            ]);

        if (!empty($validated['league_id'])) {
            $matches->where('league_id', $validated['league_id']);
        }

        if (!empty($validated['league_name'])) {
            $leagueName = $validated['league_name'];

            $matches->whereHas('league', function ($query) use ($leagueName) {
                $query->where('name', 'LIKE', '%' . $leagueName . '%');
            });
        }

        if (!empty($validated['date'])) {
            $matches->whereDate('starting_at', $validated['date']);
        }

        $matches = $matches
            ->orderBy('starting_at', 'asc')
            ->get()
            ->map(function ($match) {
                $status = $this->getMatchStatus($match);

                return [
                    'id'              => $match->id,
                    'sportmonks_id'   => $match->sportmonks_id,
                    'status'          => $status,

                    'league'          => $match->league,
                    'home_team'       => $match->homeTeam,
                    'away_team'       => $match->awayTeam,

                    'match_name'      => optional($match->homeTeam)->name . ' vs ' . optional($match->awayTeam)->name,

                    'home_score'      => $match->home_score,
                    'away_score'      => $match->away_score,

                    'score'           => $status == 'scheduled'
                        ? '-'
                        : $match->home_score . ' - ' . $match->away_score,

                    'date'            => $match->starting_at
                        ? \Carbon\Carbon::parse($match->starting_at)->format('M d, Y')
                        : null,

                    'time'            => $match->starting_at
                        ? \Carbon\Carbon::parse($match->starting_at)->format('h:i A')
                        : null,

                    'venue_name'      => $match->venue_name,
                    'venue_city_name' => $match->venue_city_name,
                    'result_info'     => $match->result_info,
                ];
            });

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.matchesFetched"),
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

    public function toggleUserStatus($id)
    {
        try {
            $user = $this->User::find($id);
    
            if (!$user) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.usernotfound"),
                ];
    
                return parent::sendResponse($response);
            }
    
            $newStatus = $user->status == '1' ? '0' : '1';
            $user->update([
                'status' => $newStatus,
            ]);
    
            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.userStatusUpdated"),
                "data"    => [
                    "id"     => $user->id,
                    "status" => $user->status,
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
    
    public function sendNotificationToUsers(Request $request)
{
    $validated = $this->validateRequest($request, [
        'title' => 'required',
        'message' => 'required',
    ]);

    try {
        $admin = parent::decryptToken();
        $usersCount = $this->User::count();

        SendNotificationJob::dispatch(
            $validated['title'],
            $validated['message'],
            $admin->id
        );

        return parent::sendResponse([
            "status"  => parent::statusCode("success"),
            "message" => __("messages.notificationQueued"),
            "data"    => [
                "total_users" => $usersCount,
                "title" => $validated['title'],
                "message" => $validated['message'],
            ],
        ]);
    } catch (\Exception $e) {
        return parent::sendResponse([
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ]);
    }
}
   
   public function adminProfile(Request $request)
{
    try {
        $authAdmin = parent::decryptToken();

        $admin = $this->Admin::select(
                'id',
                'name',
                'email',
                'profile_photo',
                'created_at'
            )
            ->find($authAdmin->id);

        if (!$admin) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.userNotFound"),
            ];

            return parent::sendResponse($response);
        }

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.adminProfileFetched"),
            "data"    => $admin,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

    public function toggleNotification(Request $request)
    {
        try {
            $admin = parent::decryptToken();
    
            $user = $this->Admin::find($admin->id);
    
            if (!$user) {
                $response = [
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.userNotFound"),
                ];
    
                return parent::sendResponse($response);
            }
    
            $newStatus = $user->status == '1' ? '0' : '1';
    
            $user->update([
                'is_notification' => $newStatus,
            ]);
    
            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.notificationStatusUpdated"),
                "data"    => [
                    "id"              => $user->id,
                    "is_notification" => $user->is_notification,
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

    public function getContactUs(Request $request)
    {
        try {
            $perPage = (int) $request->query('per_page', 10);
            $perPage = $perPage > 0 ? min($perPage, 100) : 10;
    
            $search = $request->query('search');
    
            $query = $this->ContactUs::query();
    
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('email', 'LIKE', "%{$search}%")
                        ->orWhere('phone_number', 'LIKE', "%{$search}%")
                        ->orWhere('subject', 'LIKE', "%{$search}%")
                        ->orWhere('message', 'LIKE', "%{$search}%");
                });
            }
    
            $queries = $query
                ->latest()
                ->paginate($perPage)
                ->appends($request->query());
    
            $response = [
                "status"  => parent::statusCode("success"),
                "message" => __("messages.queriesFound"),
                "data"    => $queries,
            ];
            return parent::sendResponse($response);
    
        } catch (\Exception $e) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => $e->getMessage(),
            ];
            return parent::sendResponse($response);
        }
    }
    
    public function replyContactUs(Request $request, $id)
{
    $validated = $this->validateRequest($request, [
        'subject' => 'required',
        'message' => 'required',
    ]);

    try {
        $query = $this->ContactUs::find($id);

        if (!$query) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.queryNotFound"),
            ]);
        }

        if (empty($query->email)) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.emailNotFound"),
            ]);
        }

        $mail = parent::sendreply(
            $validated['subject'],
            $validated['message'],
            $query->email
        );

        if (($mail['success'] ?? 0) != 1) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => $mail['message'] ?? __("messages.somethingWentWrong"),
            ]);
        }

        $query->update([
            'status' => 'replied',
        ]);

        return parent::sendResponse([
            "status"  => parent::statusCode("success"),
            "message" => __("messages.replySent"),
            "data"    => $query,
        ]);
    } catch (\Exception $e) {
        return parent::sendResponse([
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ]);
    }
}

    public function getReports()
    {
        try {
            $year = now()->year;

            $completedPurchases = $this->Transaction::where('type', 'token_purchase')
                ->where('status', 'completed');

            $completedWithdrawals = $this->Transaction::where('type', 'withdraw')
                ->where('status', 'completed');

            $totalRevenueInCents = (clone $completedPurchases)
                ->sum('amount_in_cents');

            $totalPayoutInCents = (clone $completedWithdrawals)
                ->sum('amount_in_cents');

            $totalPlayerBets = $this->FixturePlayerVote::count();
            $totalTeamBets = $this->TeamVotes::count();
            $totalBets = $totalPlayerBets + $totalTeamBets;

            $monthlyReports = collect(range(1, 12))->map(function ($month) use ($year) {
                $date = \Carbon\Carbon::create($year, $month, 1);

                return [
                    'month' => $date->format('M'),
                    'revenue' => round($this->Transaction::where('type', 'token_purchase')
                        ->where('status', 'completed')
                        ->whereYear('created_at', $year)
                        ->whereMonth('created_at', $month)
                        ->sum('amount_in_cents') / 100, 2),
                    'users' => $this->User::whereYear('created_at', $year)
                        ->whereMonth('created_at', $month)
                        ->count(),
                ];
            });

            $playerBetsByLeague = DB::table('fixture_player_votes')
                ->join('fixtures', 'fixture_player_votes.fixture_id', '=', 'fixtures.id')
                ->join('leagues', 'fixtures.league_id', '=', 'leagues.id')
                ->select('leagues.id', 'leagues.name', DB::raw('COUNT(*) as total_bets'))
                ->groupBy('leagues.id', 'leagues.name')
                ->get();

            $teamBetsByLeague = DB::table('team_votes')
                ->join('fixtures', 'team_votes.fixture_id', '=', 'fixtures.id')
                ->join('leagues', 'fixtures.league_id', '=', 'leagues.id')
                ->select('leagues.id', 'leagues.name', DB::raw('COUNT(*) as total_bets'))
                ->groupBy('leagues.id', 'leagues.name')
                ->get();

            $betsByLeague = $playerBetsByLeague
                ->concat($teamBetsByLeague)
                ->groupBy('id')
                ->map(function ($items) use ($totalBets) {
                    $bets = $items->sum('total_bets');

                    return [
                        'league_id' => $items->first()->id,
                        'league_name' => $items->first()->name,
                        'total_bets' => $bets,
                        'percentage' => $this->formatDecimal($totalBets > 0
                            ? ($bets / $totalBets) * 100
                            : 0),
                    ];
                })
                ->sortByDesc('total_bets')
                ->values()
                ->take(5);

            $topBettors = $this->BettingResult::with('user:id,full_name,email')
                ->select(
                    'user_id',
                    DB::raw('COUNT(*) as total_bets'),
                    DB::raw("SUM(CASE WHEN result = 'winner' THEN 1 ELSE 0 END) as wins"),
                    DB::raw('SUM(tokens_won) as tokens_won')
                )
                ->groupBy('user_id')
                ->orderByDesc('tokens_won')
                ->take(5)
                ->get()
                ->map(function ($bettor) {
                    return [
                        'user' => $bettor->user,
                        'total_bets' => (int) $bettor->total_bets,
                        'wins' => (int) $bettor->wins,
                        'win_rate' => $this->formatDecimal($bettor->total_bets > 0
                            ? ($bettor->wins / $bettor->total_bets) * 100
                            : 0),
                        'tokens_won' => (int) $bettor->tokens_won,
                        'amount_won' => $this->formatDecimal(((int) $bettor->tokens_won * 10) / 100),
                    ];
                });

            $response = [
                'status' => parent::statusCode('success'),
                'message' => __('messages.reportsFetched'),
                'data' => [
                    'stats' => [
                        'total_revenue' => round($totalRevenueInCents / 100, 2),
                        'total_bets_placed' => $totalBets,
                        'active_users' => $this->User::whereIn('status', ['1', 'active'])->count(),
                        'payout_ratio' => $this->formatDecimal($totalRevenueInCents > 0
                            ? ($totalPayoutInCents / $totalRevenueInCents) * 100
                            : 0),
                    ],
                    'revenue_trend' => $monthlyReports->map(function ($report) {
                        return [
                            'month' => $report['month'],
                            'revenue' => $report['revenue'],
                        ];
                    })->values(),
                    'user_registrations' => $monthlyReports->map(function ($report) {
                        return [
                            'month' => $report['month'],
                            'users' => $report['users'],
                        ];
                    })->values(),
                    'bets_by_league' => $betsByLeague,
                    'top_bettors' => $topBettors,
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
    
    public function getTransactions(Request $request)
    {
        try {
            $perPage = (int) $request->query('per_page', 10);
            $perPage = $perPage > 0 ? min($perPage, 100) : 10;

            $tab = $request->query('tab', 'all');
            $type = $request->query('type');
            $status = $request->query('status');
            $search = $request->query('search');

            $query = $this->Transaction::with('user:id,full_name,email')
                ->latest();

            if ($tab == 'paid') {
                $query->where('status', 'completed');
            }

            if ($tab == 'review') {
                $query->where('status', 'pending');
            }

            if (!empty($type) && $type != 'all') {
                $query->where('type', $type);
            }

            if (!empty($status) && $status != 'all') {
                $statusAliases = [
                    'paid' => 'completed',
                    'review' => 'pending',
                ];

                $query->where('status', $statusAliases[$status] ?? $status);
            }

            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('reference', 'LIKE', "%{$search}%")
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('full_name', 'LIKE', "%{$search}%")
                                ->orWhere('email', 'LIKE', "%{$search}%");
                        });
                });
            }

            $transactions = $query
                ->paginate($perPage)
                ->appends($request->query());

            $transactions->getCollection()->transform(function ($transaction) {
                $typeLabels = [
                    'token_purchase' => 'Vote package',
                    'withdraw' => 'Withdrawal',
                    'bet' => 'Bet',
                    'won' => 'Win',
                    'loss' => 'Loss',
                ];

                $statusLabels = [
                    'completed' => 'Paid',
                    'pending' => 'Review',
                    'failed' => 'Failed',
                ];

                $amount = round($transaction->amount_in_cents / 100, 2);
                $signedAmount = in_array($transaction->type, ['withdraw', 'loss'])
                    ? -$amount
                    : $amount;

                return [
                    'id' => $transaction->id,
                    'transaction_id' => $transaction->reference,
                    'reference' => $transaction->reference,
                    'user_id' => $transaction->user_id,
                    'username' => optional($transaction->user)->full_name,
                    'email' => optional($transaction->user)->email,
                    'type' => $transaction->type,
                    'type_label' => $typeLabels[$transaction->type] ?? ucfirst($transaction->type),
                    'votes' => (int) $transaction->token_amount,
                    'amount' => $signedAmount,
                    'amount_text' => ($signedAmount < 0 ? '-' : '') .
                        strtoupper($transaction->currency) . ' ' .
                        $this->formatDecimal(abs($signedAmount)),
                    'status' => $transaction->status,
                    'status_label' => $statusLabels[$transaction->status] ?? ucfirst($transaction->status),
                    'provider' => $transaction->provider,
                    'provider_transaction_id' => $transaction->provider_transaction_id,
                    'failure_reason' => $transaction->failure_reason,
                    'created_at' => $transaction->created_at,
                    'completed_at' => $transaction->completed_at,
                ];
            });

            $response = [
                'status' => parent::statusCode('success'),
                'message' => __('messages.transactionsFetched'),
                'data' => [
                    'summary' => [
                        'all' => $this->Transaction::count(),
                        'paid' => $this->Transaction::where('status', 'completed')->count(),
                        'review' => $this->Transaction::where('status', 'pending')->count(),
                        'failed' => $this->Transaction::where('status', 'failed')->count(),
                    ],
                    'transactions' => $transactions,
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
    
}
