<?php

namespace App\Traits;

use App\Illuminate\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\VerifySignup;
use App\Services\StripeService;
use App\Models\ConnectedAccount;
use App\Mail\ForgotPassword;
use Validator;
use App\Services\TwilioService;



trait AuthTrait
{
public function signUp(Request $request)
{
    $rules = [
        'role' => 'nullable|in:user,agent',
        'email' => 'nullable|email|unique:users,email|required_without:phone_number',
        'phone_number' => 'nullable|unique:users,phone_number|required_without:email',
        'password' => 'required',
        'is_term_condition_accepted' => 'required|in:1',
    ];

    $validated = $this->validateRequest($request, $rules, [
        'email.unique' => __('messages.emailExists'),
        'phone_number.unique' => __('messages.phoneExists'),
    ]);

    try {

        // For testing
        // $otp = 1111;

        // For production
        $otp = $this->generateOtp();

        $user = $this->User::create([
            'role' => $validated['role'] ?? 'user',
            'email' => $request->email,
            'phone_number' => $request->phone_number,
            'password' => Hash::make($request->password),
            'step' => 1,
            'is_term_condition_accepted' => $request->is_term_condition_accepted,
            'otp' => $otp,
            'device_type' => $request->device_type,
            'device_token' => $request->device_token,
        ]);

        $token = parent::encryptToken($user);

        $user = $this->User::find($user->id);

        // Send OTP only when signup is through phone number
        if (!empty($request->phone_number)) {

            app(TwilioService::class)->sendOtp(
                $request->phone_number,
                $otp
            );
        }

        // Send OTP only when signup is through email
        // if (!empty($request->email)) {

        //     Mail::to($request->email)
        //         ->send(new VerifySignup($otp));
        // }

        $response = [
            "status" => parent::statusCode("success"),
            "message" => __('messages.register'),
            "data" => $user,
            "token" => $token,
        ];

    } catch (UniqueConstraintViolationException $e) {

        $response = [
            'status' => parent::statusCode('error'),
            'message' => __('messages.signupAccountExists'),
        ];

    } catch (\Exception $e) {

        \Log::error('Signup Error: ' . $e->getMessage());

        $response = [
            "status" => parent::statusCode("error"),
            "message" => __('messages.somethingWentWrong'),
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
        'role' => 'required|in:user,agent',
        'password' => 'required',
        'email' => 'nullable|email|required_without:phone_number',
        'phone_number' => 'nullable|required_without:email',
    ];

    $validated = $this->validateRequest($request, $rules);

    try{
        $query = $this->User::where('role', $request->role);
        if ($request->filled('email')) {
            $query->where('email', $request->email);
        } else {
            $query->where('phone_number', $request->phone_number);
        }
        
        $user = $query->first();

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
        
        $payload = $request->except(['tokens', 'stripe_customer_id', 'stripe_account_id']);
        
        if (!empty($payload['email']) && $this->User::where('email', $payload['email'])->where('id', '!=', $user->id)->exists()) {
            $response = [
                "status" => parent::statusCode("error"),
                "message" => __("messages.emailExists")
            ];
            return parent::sendResponse($response);
        }
        
        if($request->hasFile('profile_photo')){
            $uploadResponse = $this->uploadSingleFile('profile_photo', 'profile_pictures', $request);
            $payload['profile_photo'] = $uploadResponse['success'] == 1 ? $uploadResponse['fileName'] : $user->profile_photo;
        } else {
            $payload['profile_photo'] = $user->profile_photo;
        }
        
        // $payload['step'] = 3;

        $stripe = app(StripeService::class);
        $user->fill($payload);
        $fullName = trim($payload['full_name'] ?? $user->full_name ?? '');
        $nameParts = preg_split('/\s+/', $fullName, 2);
        $countryCode = $request->countryCode ?? $request->country_code ?? '';
        $phoneNumber = $request->phoneNumber ?? $request->phone_number ?? $user->phone_number;

        if (!$user->stripe_customer_id) {
            $customerResponse = $stripe->createCustomer([
                'countryCode' => $countryCode,
                'phoneNumber' => $phoneNumber,
                'fullName' => $fullName,
                'email' => $payload['email'] ?? $user->email,
            ]);

            if (($customerResponse['status'] ?? 0) != 1) {
                throw new \Exception($customerResponse['message'] ?? 'Unable to create Stripe customer.');
            }

            $user->stripe_customer_id = $customerResponse['customerID'];
        }

        $connectedAccount = ConnectedAccount::where('user_id', $user->id)->first();

        if (!$connectedAccount) {
        $fullName = trim($payload['full_name'] ?? $user->full_name ?? '');
        $nameParts = preg_split('/\s+/', $fullName, 2);
        
        $accountResponse = $stripe->createAccount([
            'email' => $payload['email'] ?? $user->email,
            'country' => $payload['country'] ?? $user->country ?? config('services.stripe.country', 'US'),
            'firstName' => $nameParts[0] ?? '',
            'lastName' => $nameParts[1] ?? $nameParts[0] ?? '',
            'countryCode' => '',
            'phoneNumber' => $user->phone_number,
        ]);
            if (($accountResponse['status'] ?? 0) != 1) {
                throw new \Exception($accountResponse['message'] ?? 'Unable to create Stripe connected account.');
            }

            $connectedAccount = ConnectedAccount::create([
                'user_id' => $user->id,
                'stripe_account_id' => $accountResponse['accountID'],
            ]);
        }

        $user->save();

        $onboardingUrl = $stripe->createOnboardingLink($connectedAccount->stripe_account_id);
        
        $response = [
            "status" =>parent::statusCode("success"),
            "message"=>__("messages.profilecreated"),
            "data" => [
                "stripe_customer_id" => $user->stripe_customer_id,
                "stripe_account_id" => $connectedAccount->stripe_account_id,
                "stripe_onboarding_url" => $onboardingUrl,
            ],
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