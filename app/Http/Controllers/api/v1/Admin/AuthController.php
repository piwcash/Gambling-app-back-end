<?php

namespace App\Http\Controllers\api\v1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
{
    $rules = [
        'email'    => 'required|email',
        'password' => 'required',
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $admin = $this->Admin::where('email', $request->email)->where('role',$request->role)->first();

        if (!$admin || !Hash::check($request->password, $admin->password)) {
            return $this->sendResponse([
                "status"  => $this->statusCode("error"),
                "message" => __('messages.invalidcredentials'),
            ]);
        }

        $admin->tokens()->delete();

        $admin->update([
            'device_type'  => $request->device_type,
            'device_token' => $request->device_token,
        ]);

        $token = $this->encryptToken($admin);

        $response = [
            "status"  => $this->statusCode("success"),
            "message" => __("messages.loginsuccess"),
            "data"    => $admin,
            "token"   => $token,
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => $this->statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return $this->sendResponse($response);
}

    public function logout(Request $request)
    {
        try {
            $admin = $this->decryptToken();

            $this->Admin::where('id', $admin->id)->update([
                'device_token' => null,
                'device_type'  => null,
            ]);

            $admin->currentAccessToken()->delete();

            return $this->sendResponse([
                "status"  => $this->statusCode("success"),
                "message" => __("messages.logout"),
            ]);

        } catch (\Exception $e) {
            return $this->sendResponse([
                "status"  => $this->statusCode("error"),
                "message" => $e->getMessage(),
            ]);
        }
    }

public function forgotPassword(Request $request)
{
    $rules = [
        'email' => 'required|email|exists:admins,email',
    ];

    $messages = [
        'email.required' => __("messages.emailRequired"),
        'email.exists'   => __('messages.invalidcredentials'),
    ];

    $validated = $this->validateRequest($request, $rules);

    try {
        $admin = $this->Admin::where('email', $request->email)->first();

        $otp = 1111;
        $admin->otp      = $otp;
        $admin->save();

        // Mail::to($admin->email)->send(new ForgotPassword($otp));

        $response = [
            "status"  => $this->statusCode("success"),
            "message" => __("messages.otpSent"),
        ];

    } catch (\Exception $e) {
        $response = [
            "status"  => $this->statusCode("error"),
            "message" => $e->getMessage(),
        ];
    }

    return $this->sendResponse($response);
}

public function verifyOtp(Request $request)
{
    $rules = [
    'otp' => 'required',
    'email' =>'required'
    ];
    
    $validated = $this->validateRequest($request, $rules);

    try {

        $admin = $this->Admin::where('email', $request->email)->first();

        if (!$admin || $admin->otp != $request->otp) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.invalidotp"),
            ]);
        }

        $admin->update(['otp' => null]);

        return parent::sendResponse([
            "status"  => parent::statusCode("success"),
            "message" => __("messages.otpverified"),
            "data"    => $admin,
        ]);

    } catch (\Exception $e) {
        return parent::sendResponse([
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ]);
    }
}

public function resetPassword(Request $request)
{
    $rules = [
        'password' => 'required',
        'email' => 'required'
        ];
    
        $validated = $this->validateRequest($request, $rules);
    
    try{
        $user = $this->Admin::where('email', $request->email)->first();
       
          if (!$user) {
            return parent::sendResponse([
                "status"  => parent::statusCode("error"),
                "message" => __("messages.usernotfound")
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

public function updateProfile(Request $request)
{
    $rules = [
        'name'             => 'required|string|max:255',
        'current_password' => 'nullable|required_with:new_password',
        'new_password'     => 'nullable|required_with:current_password|min:6',
        'profile_photo'    => 'nullable|image',
    ];

    try {
        $validated = $this->validateRequest($request, $rules);
    } catch (\Illuminate\Validation\ValidationException $e) {
        return parent::sendResponse([
            "status"  => parent::statusCode("error"),
            "message" => $e->validator->errors()->first(),
        ]);
    }

    try {
        $admin = auth()->user();

        $admin->update([
            'name' => $request->name,
        ]);

        if ($request->filled('current_password')) {
            if (!Hash::check($request->current_password, $admin->password)) {
                return parent::sendResponse([
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.wrongpassword"),
                ]);
            }

            if ($request->current_password === $request->new_password) {
                return parent::sendResponse([
                    "status"  => parent::statusCode("error"),
                    "message" => __("messages.samepassword"),
                ]);
            }

            $admin->update([
                'password' => Hash::make($request->new_password),
            ]);
        }

        if ($request->hasFile('profile_photo')) {
            $upload = $this->uploadSingleFile('profile_photo', 'admin_profile', $request);

            if ($upload['success'] == 1) {
                if (!empty($admin->profile_photo)) {
                    parent::unlinkFile('admin_profile', $admin->profile_photo);
                }

                $admin->update([
                    'profile_photo' => $upload['fileName'],
                ]);
            } else {
                return parent::sendResponse([
                    "status"  => parent::statusCode("error"),
                    "message" => $upload['message'],
                ]);
            }
        }

        return parent::sendResponse([
            "status"  => parent::statusCode("success"),
            "message" => __("messages.profileUpdated"),
            "data"    => $admin,
        ]);
    } catch (\Exception $e) {
        return parent::sendResponse([
            "status"  => parent::statusCode("error"),
            "message" => $e->getMessage(),
        ]);
    }
}


}