<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\v1\UserController;


//for admin api path
require base_path('routes/v1/admin/admin.php');
    

Route::controller(UserController::class)->prefix('v1/user')->group(function(){
   
    Route::post('/signup', 'signUp');
    Route::post('/verify/otp', 'verifyOtp');
    Route::post('/social/login', 'socialLogin');
    Route::post('/forgot/password', 'forgotPassword');
    Route::post('/reset/password', 'resetPassword');
    Route::post('/login', 'login');
    
    
});

Route::controller(UserController::class)->middleware(['auth:sanctum', 'role:user'])->prefix('v1/user')->group(function(){
    
    Route::post('/complete/profile', 'completeProfile');
    Route::post('/change/password', 'changePassword');
    Route::post('/update/profile', 'updateProfile');
    Route::post('/contact/us', 'contactUs');
    Route::post('/logout', 'logout');
    Route::get('/self/profile', 'getSelfProfile');
    

});


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
