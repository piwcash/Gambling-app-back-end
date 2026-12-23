<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AgentController extends Controller
{
    public function dashboard()
    {
        $agent = parent::decryptToken();

        $totalVotes = $this->FixturePlayerVote
            ->where('user_id', $agent->id)
            ->count()
            + $this->TeamVotes
                ->where('user_id', $agent->id)
                ->count();

        $transactions = $this->Transaction
            ->where('user_id', $agent->id);

        $earnedInCents = (clone $transactions)
            ->where('type', 'won')
            ->where('status', 'completed')
            ->sum('amount_in_cents');

        $recentTransactions = (clone $transactions)
            ->with('user:id,full_name,email')
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($transaction) {
                $amount = round($transaction->amount_in_cents / 100, 2);

                if (in_array($transaction->type, ['withdraw', 'bet', 'loss'])) {
                    $amount *= -1;
                }

                return [
                    'id' => $transaction->id,
                    'reference' => $transaction->reference,
                    'user' => $transaction->user,
                    'type' => $transaction->type,
                    'status' => $transaction->status,
                    'amount' => $amount,
                    'currency' => strtoupper($transaction->currency),
                    'votes' => (int) $transaction->token_amount,
                    'created_at' => $transaction->created_at,
                ];
            });

        return $this->sendResponse([
            'status' => 200,
            'message' => __('messages.dashboardFetched'),
            'data' => [
                'agent' => [
                    'id' => $agent->id,
                    'full_name' => $agent->full_name,
                    'email' => $agent->email,
                    'tokens' => (int) ($agent->getRawOriginal('tokens') ?? 0),
                ],
                'stats' => [
                    'total_votes' => $totalVotes,
                    'total_transactions' => (clone $transactions)->count(),
                    'total_earned' => round($earnedInCents / 100, 2),
                ],
                'recent_transactions' => $recentTransactions,
            ],
        ]);
    }
    
    public function bets(Request $request)
    {
        $agent = parent::decryptToken();
        $filters = $this->validateRequest($request, [
            'category' => 'nullable|in:best_player,worst_player,match_winner',
            'status' => 'nullable|in:pending,won,lost',
            'date' => 'nullable|date_format:Y-m-d',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $players = $this->FixturePlayerVote->with('player')
            ->where('user_id', $agent->id)->get();
        $teams = $this->TeamVotes->with('team')
            ->where('user_id', $agent->id)->get();
        $results = $this->BettingResult->where('user_id', $agent->id)->get()
            ->keyBy(function ($result) {
                return $result->bet_type . '_' . $result->vote_id;
            });

        $bets = collect();
        foreach (['player' => $players, 'team' => $teams] as $type => $votes) {
            foreach ($votes as $vote) {
                $id = $type . '_' . $vote->id;
                $result = $results->get($id);
                $bets->push([
                    'id' => $id,
                    'fixture_id' => $vote->fixture_id,
                    'user' => $agent->only(['id', 'full_name', 'profile_photo']),
                    'player' => $type === 'player' ? $vote->player : null,
                    'team' => $type === 'team' ? $vote->team : null,
                    'category' => $type === 'player' ? $vote->vote_type . '_player' : 'match_winner',
                    'selection' => $vote->vote_type,
                    'votes' => (int) $vote->tokens_used,
                    'amount' => round($vote->tokens_used * 0.10, 2),
                    'tokens_won' => (int) ($result->tokens_won ?? 0),
                    'status' => !$result ? 'pending' : ($result->result === 'winner' ? 'won' : 'lost'),
                    'created_at' => $vote->created_at,
                ]);
            }
        }

        // Match the existing betting services: one token is worth ten cents.
        $stats = [
            'wallet_balance' => round((int) $agent->getRawOriginal('tokens') * 0.10, 2),
            'total_votes' => $bets->sum('votes'),
            'total_winnings' => round($bets->sum('tokens_won') * 0.10, 2),
            'currency' => strtoupper(config('services.stripe.currency', 'usd')),
        ];

        foreach (['category', 'status'] as $filter) {
            if (!empty($filters[$filter])) {
                $bets = $bets->where($filter, $filters[$filter]);
            }
        }
        if (!empty($filters['date'])) {
            $bets = $bets->filter(function ($bet) use ($filters) {
                return $bet['created_at']->format('Y-m-d') === $filters['date'];
            });
        }

        $bets = $bets->sortByDesc('created_at')->values();
        $perPage = $filters['per_page'] ?? 10;
        $page = $filters['page'] ?? 1;

        return parent::sendResponse([
            'status' => 200,
            'message' => 'Bets fetched successfully.',
            'data' => [
                'stats' => $stats,
                'bets' => new \Illuminate\Pagination\LengthAwarePaginator(
                    $bets->forPage($page, $perPage)->values(),
                    $bets->count(), $perPage, $page,
                    ['path' => $request->url(), 'query' => $request->query()]
                ),
            ],
        ]);
    }
    
    public function addNote(Request $request)
    {
        $user = parent::decryptToken();

        $validated = $this->validateRequest($request, [
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:10000',
            'reminder_at' => 'nullable|date_format:Y-m-d\TH:i:sP',
        ]);

        if (!empty($validated['reminder_at'])) {
            $validated['reminder_at'] = Carbon::parse($validated['reminder_at'])->utc();
        }

        $note = $this->AgentNote::create([
            'user_id' => $user->id,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'reminder_at' => $validated['reminder_at'] ?? null,
        ]);

        return $this->sendResponse([
            'status' => 200,
            'message' => 'Note added successfully.',
            'data' => $note,
        ]);
    }

    public function getNotes(Request $request)
    {
        $user = parent::decryptToken();

        $validated = $this->validateRequest($request, [
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $notes = $this->AgentNote::where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 20);

        return $this->sendResponse([
            'status' => 200,
            'message' => 'Notes fetched successfully.',
            'data' => $notes,
        ]);
    }

    public function deleteNote(Request $request, int $id)
    {
        $user = parent::decryptToken();

        $note = $this->AgentNote::where('user_id', $user->id)->find($id);

        if (!$note) {
            return $this->sendResponse([
                'status' => 404,
                'message' => 'Note not found.',
            ]);
        }

        $note->delete();

        return $this->sendResponse([
            'status' => 200,
            'message' => 'Note deleted successfully.',
        ]);
    }
    
    public function addClient(Request $request)
{
    $rules = [
        'full_name' => 'required',
        'email' => 'required|email|unique:agent_clients,email',
        'phone_number' => 'required',
        'password' => 'required',
        'profile_photo' => 'nullable',
        'address' => 'nullable',
        'city' => 'nullable',
        'state' => 'nullable',
        'country' => 'nullable',
        'postal_code' => 'nullable',
        'document_type' => 'nullable',
        'document_number' => 'nullable',
        'document_front' => 'nullable',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $agent = parent::decryptToken();

        $profilePhoto = null;
        $documentFront = null;

        if ($request->hasFile('profile_photo')) {
            $upload = $this->uploadSingleFile(
                'profile_photo',
                'client_profile_pictures',
                $request
            );

            if ($upload['success'] != 1) {
                return parent::sendResponse([
                    'status' => parent::statusCode('error'),
                    'message' => $upload['message'],
                ]);
            }

            $profilePhoto = $upload['fileName'];
        }

        if ($request->hasFile('document_front')) {
            $upload = $this->uploadSingleFile(
                'document_front',
                'client_documents',
                $request
            );

            if ($upload['success'] != 1) {
                return parent::sendResponse([
                    'status' => parent::statusCode('error'),
                    'message' => $upload['message'],
                ]);
            }

            $documentFront = $upload['fileName'];
        }

        $client = $this->AgentClient::create([
            'agent_id' => $agent->id,
            'full_name' => trim($validated['full_name']),
            'email' => strtolower($validated['email']),
            'phone_number' => $validated['phone_number'],
            'password' => Hash::make($validated['password']),
            'profile_photo' => $profilePhoto,
            'address' => $validated['address'] ?? null,
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? null,
            'country' => $validated['country'] ?? 'India',
            'postal_code' => $validated['postal_code'] ?? null,
            'document_type' => $validated['document_type'] ?? null,
            'document_number' => $validated['document_number'] ?? null,
            'document_front' => $documentFront,

            'status' => '1',
        ]);

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __('messages.clientAdded'),
            'data' => $client,
        ];
        } catch (\Exception $e) {
            $response = [
                'status' => parent::statusCode('error'),
                'message' => $e->getMessage(),
            ];
        }

    return parent::sendResponse($response);
}

    public function getClients(Request $request)
    {
        $rules = [
            'search' => 'nullable',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ];
    
        $validated = $this->validateRequest($request, $rules);
    
        try {
            $agent = parent::decryptToken();
    
            $clients = $this->AgentClient
                ->where('agent_id', $agent->id);
    
            if (!empty($validated['search'])) {
                $search = $validated['search'];
    
                $clients->where(function ($query) use ($search) {
                    $query->where('full_name', 'LIKE', '%' . $search . '%')
                        ->orWhere('email', 'LIKE', '%' . $search . '%')
                        ->orWhere('phone_number', 'LIKE', '%' . $search . '%');
                });
            }
            $clients = $clients
                ->latest()
                ->paginate($validated['per_page'] ?? 10)
                ->appends($request->query());

            $response = [
                'status' => parent::statusCode('success'),
                'message' => __('messages.clientsFetched'),
                'data' => $clients,
            ];
            } catch (\Exception $e) {
                $response = [
                    'status' => parent::statusCode('error'),
                    'message' => $e->getMessage(),
                ];
            }
    
        return parent::sendResponse($response);
    }
    
    public function getClientDetail($id)
    {
        try {
            $agent = parent::decryptToken();
    
            $client = $this->AgentClient
                ->where('agent_id', $agent->id)
                ->where('id', $id)
                ->first();
    
            if (!$client) {
                return parent::sendResponse([
                    'status' => parent::statusCode('error'),
                    'message' => __('messages.clientNotFound'),
                ]);
            }
    
            return parent::sendResponse([
                'status' => parent::statusCode('success'),
                'message' => 'Client details fetched successfully.',
                'data' => $client,
            ]);
        } catch (\Exception $e) {
            return parent::sendResponse([
                'status' => parent::statusCode('error'),
                'message' => $e->getMessage(),
            ]);
        }
    }
    
    public function deleteClient($id)
    {
        $agent = parent::decryptToken();

        $client = $this->AgentClient
            ->where('agent_id', $agent->id)
            ->find($id);

        if (!$client) {
            return parent::sendResponse([
                'status' => 404,
                'message' => __('messages.clientNotFound'),
            ]);
        }

        $client->delete();

        return parent::sendResponse([
            'status' => parent::statusCode('success'),
            'message' => __('messages.clientDeleted'),
        ]);
    }

    public function toggleClientStatus($id)
    {
        try {
            $agent = parent::decryptToken();
    
            $client = $this->AgentClient
                ->where('agent_id', $agent->id)
                ->find($id);
    
            if (!$client) {
                return parent::sendResponse([
                    'status' => parent::statusCode('error'),
                    'message' => 'Client not found.',
                ]);
            }
    
            $newStatus = $client->status == '1' ? '0' : '1';
    
            $client->update([
                'status' => $newStatus,
            ]);

        $response = [
            'status' => parent::statusCode('success'),
            'message' => __('messages.clientStatusUpdated'),
            'data' => [
                'id' => $client->id,
                'status' => $client->status,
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
    
//     public function votingStatistics(Request $request)
// {
//     $agent = parent::decryptToken();

//     $validated = $this->validateRequest($request, [
//         'start_date' => 'required|date_format:Y-m-d',
//         'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
//         'league_id' => 'nullable|integer|exists:leagues,id',
//         'team_id' => 'nullable|integer|exists:teams,id',
//         'vote_type' => 'nullable|in:best,worst,all',
//     ]);

//     $query = $this->FixturePlayerVote
//         ->with([
//             'player:id,name,display_name,image_path',
//             'user:id,country',
//         ])
//         ->whereDate('created_at', '>=', $validated['start_date'])
//         ->whereDate('created_at', '<=', $validated['end_date']);

//     if (!empty($validated['league_id'])) {
//         $query->whereHas('fixture', function ($query) use ($validated) {
//             $query->where('league_id', $validated['league_id']);
//         });
//     }

//     if (!empty($validated['team_id'])) {
//         $query->where('team_id', $validated['team_id']);
//     }

//     if (
//         !empty($validated['vote_type'])
//         && $validated['vote_type'] !== 'all'
//     ) {
//         $query->where('vote_type', $validated['vote_type']);
//     }

//     $votes = $query->get();
//     $totalVotes = $votes->count();

//     $players = $votes->groupBy('player_id')
//         ->map(function ($items) use ($totalVotes) {
//             $player = $items->first()->player;
//             $count = $items->count();

//             return [
//                 'player_id' => $items->first()->player_id,
//                 'name' => $player->display_name
//                     ?? $player->name
//                     ?? 'Unknown',
//                 'image' => $player->image_path ?? null,
//                 'votes' => $count,
//                 'percentage' => round($count / $totalVotes * 100, 2),
//             ];
//         })
//         ->sortByDesc('votes')
//         ->values();

//     $countries = $votes->groupBy(function ($vote) {
//         return trim($vote->user->country ?? '') ?: 'Unknown';
//     })
//         ->map(function ($items, $country) use ($totalVotes) {
//             $count = $items->count();

//             return [
//                 'country' => $country,
//                 'votes' => $count,
//                 'percentage' => round($count / $totalVotes * 100, 2),
//             ];
//         })
//         ->sortByDesc('votes')
//         ->values();

//     return parent::sendResponse([
//         'status' => parent::statusCode('success'),
//         'message' => 'Voting statistics fetched successfully.',
//         'data' => [
//             'total_votes' => $totalVotes,
//             'players' => $players,
//             'countries' => $countries,
//         ],
//     ]);
// }
}
