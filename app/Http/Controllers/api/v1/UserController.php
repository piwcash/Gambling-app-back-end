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
            'name' => 'required|string',
            'email' => 'nullable|email',
            'phone_number' => 'nullable',
            'address' => 'nullable',
            'subject' => 'required',
            'message' => 'required',
        ];

        $validated = $this->validateRequest($request, $rules);

        try {
            $contactUs = $this->ContactUs::create($validated);

            $response = [
                "status" => parent::statusCode("success"),
                "message" => __("messages.contactuscreated"),
                "data" => $contactUs,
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
