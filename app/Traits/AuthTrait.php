<?php

namespace App\Traits;

use App\Illuminate\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\VerifySignup;
use App\Mail\ForgotPassword;
use Validator;



trait AuthTrait
{
     public function signUp(Request $request)
{
    $rules = [
        'phone_number' => 'required|unique:users',
        'password' => 'required',
        'is_term_condition_accepted' => 'required|in:1',
    ];
    
    $validated = $this->validateRequest($request, $rules);


    try {
        // $otp = $this->generateOtp();
        $otp = 1111;
           
        $user = $this->User::create(
            [
                'email' => $request->email,
                'phone_number' => $request->phone_number,
                'password' => Hash::make($request->password),
                'step' => 1,
                'is_term_condition_accepted' => $request->is_term_condition_accepted,
                'otp'  => $otp,
                'device_type' => $request->device_type,
                'device_token' => $request->device_token,
            ]
        );

            $token = parent::encryptToken($user);
            $user = $this->User::find($user->id);
            
            // Mail::to($request->email)->send (new VerifySignup($otp));
            
            $response =[
            "status" => parent::statusCode("success"),
            "message" => __('messages.register'),
            "data" => $user,
            "token" => $token,];


    } catch (\Exception $e) {
        $response = [
            "status" => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }
    
    return parent::sendResponse($response);
}

public function verifyOtp(Request $request)
 {
     $rules = [
         'otp' => 'required',
         'phone_number' => 'required'
         ];
     
     $validated = $this->validateRequest($request, $rules);
     
     try{
         
         $user = $this->User::where('phone_number',$request->phone_number)->first();
         
         if(!$user){
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.usernotfound")
                ]); 
         }
         
         if($user && $user->otp == $request->otp){
             $user->otp = null;
            if ($request->otpType == 'signup') {
                $user->step = 2;
            }
             $user->save();
             
             return response()->json([
                 "status" => parent::statusCode("success"),
                 "message"=> __("messages.otpverified"),
                 ]);
         }
         
         $response = [
             "status" => parent::statusCode("error"),
             "message" => __("messages.invalidotp")
             ];
         
     }catch(\Exception $e){
         $response = [
            "status" => parent::statusCode("error"),
            "message"=> $e->getMessage()
             ];
     }
     
     return parent::sendResponse($response);
 }

public function login(Request $request)
{
    $rules = [
        'phone_number' => 'required',
        'password' => 'required',
    ];

    $validated = $this->validateRequest($request, $rules);

    try{
        $user = $this->User::where('phone_number', $validated['phone_number'])->first();

        if(!$user || !Hash::check($validated['password'], $user->password)){
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __('messages.invalidcredentials'),
            ]);
        }

        if ($user->status == 'suspended') {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __('messages.accountsuspended'),
            ]);
        }

        if ($user->status == 'deactivated') {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.accountdeactivated"),
            ]);
        }
        $user->tokens()->delete();
        
        $user->update([
            'device_type'  => $request->device_type,
            'device_token' => $request->device_token,
        ]);

        $token = parent::encryptToken($user);

        $response = [
            "status"         => parent::statusCode("success"),
            "message"        => __("messages.loginsuccess"),
            "data"           => $user,
            "token"          => $token,
        ];

    }catch(\Exception $e){
        $response = [
            "status"  =>  parent::statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return parent::sendResponse($response);

}

public function socialLogin(Request $request)
{
    $rules = [
        'social_id' => 'required',
        'social_type' => 'required'
        ];
        
    $validated = $this->validateRequest($request, $rules);    
    
    try{
        $socialId = $request->social_id;
        
        $user = $this->User::where('social_id',$socialId)->first();
        
        if($user){
        $user->tokens()->delete();
        
        $user->update([
            'device_type' => $request->device_type,
            'device_token'=> $request->device_token
            ]);
            
        $token = parent::encryptToken($user);
            
            return parent::sendResponse([
                "status"  => parent::statusCode("success"),
                "message" => __("messages.loginsuccess"),
                "data"    => $user,
                "token"   => $token
                ]);
        }
        
        $userData = $this->User::create([
            'full_name'=> $request->full_name,
            'social_id' => $socialId,
            'social_type'=>$request->social_type,
            'device_type' => $request->device_type,
            'device_token' => $request->device_token,
            'step' => 1
            ]);
        
        
        $token = parent::encryptToken($userData);
        
        $response = [
            "status" =>parent::statusCode("success"),
            "message"=>__("messages.register"),
            "data"   =>$userData,
            "token"  =>$token,
            ];
    }catch(\Exception $e){
        $response = [
            "status" => parent::statusCode("error"),
            "message" => $e->getMessage()
            ];
    }
    return parent::sendResponse($response);
}

public function completeProfile(Request $request)
{
    try{
        $user = parent::decryptToken();
        $userId = $user->id;
        
        $payload = $request->all();
        
        if($request->hasFile('profile_photo')){
            $uploadResponse = $this->uploadSingleFile('profile_photo', 'profile_pictures', $request);
            $payload['profile_photo'] = $uploadResponse['success'] == 1 ? $uploadResponse['fileName'] : $user->profile_photo;
        } else {
            $payload['profile_photo'] = $user->profile_photo;
        }+
        
        $payload['step'] = 3;
        
        $data = $this->User::where('id', $userId)->update($payload);
        
        $response = [
            "status" =>parent::statusCode("success"),
            "message"=>__("messages.profilecreated")
            ];
        
    }catch(\Exception $e){
        $response = [
            "status" =>parent::statusCode("error"),
            "message"=>$e->getMessage()
            ];
    }
    return parent::sendResponse($response);
}

public function forgotPassword(Request $request)
{
    $rules = [
        'phone_number' => 'required|exists:users,phone_number',
        ];
    $validated = $this->validateRequest($request, $rules);
    
    try{
        $user = $this->User::where('phone_number', $validated['phone_number'])->first();
        // $otp = rand(1111, 9999);
        $otp = 1111;
        $user->otp = $otp;
        $user->save();
        
        // Mail::to($user->email)->send(new forgotPassword( $otp));

        $response = [
            "status" => parent::statusCode("success"),
            "message"=> __("messages.otpsend")
            ];

    }catch(\Exception $e){
        $response = [
             "status" =>parent::statusCode("error"),
            "message"=>$e->getMessage()
            ];
    }
    
    return parent::sendResponse($response);
}

public function resendOtp(Request $request)
{
    try{
        
        $user = $this->user::where('email', $request->email)->first();
        
        if(!$user){
            return response()->json([
                "status" => parent::statusCode("error"),
                "message" => "User not found"
                ]);
        }
        
        //  $otp = $this->generateOtp();
        $otp = 1111;

         if($otp){
             $user->otp =  $otp;
             $user->save();
             
            //  if($request->otpType == 'signup'){
            //      Mail::to($request->email)->send ( new verifySignup ($otp));
            //  } else{
            //      Mail::to($request->email)->send (new forgotPassword ($otp));
            //  }
             
             return response()->json([
                 "status" => parent::statusCode("success"),
                 "message" => __("messages.otpresend")
                 ]);
         }
        
    }catch(\Exception $e){
        $response = [
            "status" => parent::statusCode("error"),
            "message"=> $e->getMessage()
            ];
    }
    
    return parent::sendResponse($response);
}


public function resetPassword(Request $request)
{
    $rules = [
        'phone_number' => 'required',
        'password' => 'required'
        ];
    
    $validated = $this->validateRequest($request, $rules);
    
    try{
        
        if($request->filled('phone_number')){
        $user = $this->User::where('phone_number', $validated['phone_number'])->first();
        }else{
            return parent::sendResponse([
                "status" => parent::statusCode("error"),
                "message"=> __("messages.usernotfound")
                ]);
        }
        
        $user->password = Hash::make($request->password);
        $user->save();
        
        $response = [
            "status" => parent::statusCode("success"),
            "message"=> __("messages.passwordchanged")
            ];
        
    }catch(\Exception $e){
        $response = [
            "status" => parent::statusCode("error"),
            "message"=> $e->getMessage()
            ];
    }
    
    return parent::sendResponse($response);
}

public function changePassword(Request $request)
{
    $rules = [
        'current_password' => 'required'
        ];
    
    $validated = $this->validateRequest($request, $rules);
    
    try{
        $user = parent::decryptToken();
        $userId = $user->id;
        
        if(!hash::check($request->current_password, $user->password)){
            return parent::sendResponse([
                "status" => parent::statusCode("error"),
                "message"=> __("messages.wrongpassword")
                ]);
        }
        
        if(hash::check($request->new_password,$user->password)){
            return parent::sendResponse([
                "status" => parent::statusCode("error"),
                "message"=> __("messages.samepassword")
                ]);
        }
        
        $user->password = Hash::make($request->new_password);
        $user->save();
        
        $response = [
            "status" => parent::statusCode("success"),
            "message"=> __("messages.passwordchanged")
            ];
        
        
    }catch(\Exception $e){
        $response = [
            "status" => parent::statusCode("error"),
            "message"=> $e->getMessage()
            ];
    }
    
    return parent::sendResponse($response);
}


public function logout(Request $request)
{
    try{
    $user = parent::decryptToken();
    $userId = $user->id;
    
    
    $payload = [
        'device_token' => null,
        'device_type'  => null
        ];
    if($user){
    $updateUser = $this->User::where('id', $userId)->update($payload);
    
    $user->currentAccessToken()->delete();
    
    return parent::sendResponse([
        "status" => parent::statusCode("success"),
        "message"=> __("messages.logout")
        ]);
    }
    $response = [
        "status" => parent::statusCode("error"),
        "message"=> __("messages.errorlogout")
        ];
    
    }catch(\Exception $e){
        $response = [
        "status" => parent::statusCode("error"),
        "message"=> $e->getMessage()
        ];
    }
    
    return parent::sendResponse($response);
}
    
}



?>