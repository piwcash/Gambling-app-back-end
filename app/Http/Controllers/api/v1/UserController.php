<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\AuthTrait;



class UserController extends Controller
{
    use AuthTrait;
    
    public function updateProfile(Request $request)
{
    try{
        $user = parent::decryptToken();
        $userId = $user->id;
        
        if($request->hasFile('profile_photo')){
            if($user->profile_photo && file_exists(storage_path('app/public/uploads/profile_pictures/' . $user->profile_photo))){
                $this->unlinkFile('profile_pictures', $user->profile_photo);
            }
        
        $uploadResponse = $this->uploadSingleFile('profile_photo', 'profile_pictures', $request);
        
        if($uploadResponse['success'] == 1){
            $photo = $uploadResponse['fileName'];
        }else{
            $photo = '';
        }
        }else{
            $photo = $user->profile_photo;
        }
        
        $user->update([
            'full_name' => $request->full_name ?? $user->full_name,
            'profile_photo' => $photo,
            'country'      => $request->country ?? $user->country
            ]);
        
        $response = [
            "status" =>parent::statusCode("success"),
            "message"=>__("messages.profileupdate"),
            "data"=>$user
            ];
        
    }catch(\Exception $e){
        $response = [
            "status" =>parent::statusCode("error"),
            "message"=>$e->getMessage()
            ];
    }
    
    return parent::sendResponse($response);
}
    
    public function contactUs(Request $request)
{
    $rules = [
        'message' => 'required|string',
        'subject' => 'nullable|string|max:255',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $name = $user->full_name ;
        $name = $name !== '' ? $name : null;

        $this->ContactUs::create([
            'name'         => $name,
            'email'        => $user->email ?? null,
            'phone_number' => $user->phone_number ?? null,
            'subject'      => $validated['subject'] ?? null,
            'message'      => $validated['message'],
        ]);

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.contactRequestSubmitted"),
        ];
    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function getSelfProfile()
{
    try {
        $user = parent::decryptToken();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.profileFetched"),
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

public function addFavoriteTeam(Request $request)
{
    $rules = [
        'team_id' => 'required|exists:teams,id',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $favorite = $this->UserFavoriteTeam::firstOrCreate([
            'user_id' => $user->id,
            'team_id' => $validated['team_id'],
        ]);

        $favorite->load([
            'team:id,name,short_code,image_path',
        ]);

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.teamAddedToFavorite"),
            "data"    => $favorite,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function removeFavoriteTeam(Request $request)
{
    $rules = [
        'team_id' => 'required|exists:teams,id',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $user = parent::decryptToken();

        $favorite = $this->UserFavoriteTeam::where('user_id', $user->id)
            ->where('team_id', $validated['team_id'])
            ->first();

        if (!$favorite) {
            $response = [
                "status"  => parent::statusCode("error"),
                "message" => __("messages.favoriteTeamNotFound"),
            ];

            return parent::sendResponse($response);
        }

        $favorite->delete();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.teamRemovedFromFavorite"),
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function myFavoriteTeams(Request $request)
{
    try {
        $user = parent::decryptToken();

        $favorites = $this->UserFavoriteTeam::with([
                'team:id,name,short_code,image_path',
            ])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $response = [
            "status"  => parent::statusCode("success"),
            "message" => __("messages.favoriteTeamsFetched"),
            "data"    => $favorites,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}

public function getNotifications()
{
    try {
        $user = parent::decryptToken();

        $this->Notification::where('receiver_id', $user->id)
            ->where('is_read', 0)
            ->update([
                'is_read' => 1,
                'read_at' => now(),
            ]);

        $notifications = $this->Notification::with([
                'sender:id,full_name,profile_photo',
                
            ])
            ->where('receiver_id', $user->id)
            ->latest()
            ->get();

        $response = [
            "status" => parent::statusCode("success"),
            "message" => __("messages.notificationsFetched"),
            "data" => $notifications,
        ];
    } catch (\Exception $e) {
        $response = [
            "status" => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);
}


}
