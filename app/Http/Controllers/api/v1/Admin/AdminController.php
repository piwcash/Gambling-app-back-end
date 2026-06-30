<?php

namespace App\Http\Controllers\api\v1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function getUsers(Request $request)
{
    try {
        $perPage = (int) $request->query('per_page', 10);
        $perPage = $perPage > 0 ? min($perPage, 50) : 10;

        $query = $this->User::select('id', 'full_name', 'email', 'phone_number', 'profile_photo', 'status');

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

                $status = 'scheduled';

                if ($match->state_id == 5) {
                    $status = 'completed';
                }

                if ($match->state_id != 5 && $match->starting_at <= now()) {
                    $status = 'live';
                }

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

                    'score'           => $match->state_id == 1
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
    
            $newStatus = $user->status == 'active' ? 'suspend' : 'active';
    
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

        $newStatus = $user->is_notification == 1 ? 0 : 1;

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
    
}
