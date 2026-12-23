<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\v1\Admin\AuthController;
use App\Http\Controllers\api\v1\Admin\AdminController;


Route::prefix('v1/admin')->group(function () {

    Route::controller(AuthController::class)->group(function () {
        Route::post('/login', 'login');
        Route::post('/forgot/password', 'forgotPassword');
        Route::post('/verify/otp', 'verifyOtp');
        Route::post('/reset/password', 'resetPassword');
    });

    // Protected routes
    Route::controller(AuthController::class)->middleware(['auth:sanctum', 'role:admin'])->group(function () {
        Route::post('/logout', 'logout');
        Route::post('/update/profile', 'updateProfile');
        
        });
        
    Route::controller(AdminController::class)->middleware(['auth:sanctum', 'role:admin'])->group(function () {
        Route::get('/dashboard', 'dashboard');
        Route::get('/reports', 'getReports');
        Route::get('/users', 'getUsers');
        Route::get('/agents', 'getAgents');
        Route::get('/agent/detail/{id}', 'getAgentDetail');
        Route::get('/leagues', 'getLeagues');
        Route::get('/matches', 'getMatches');
        Route::post('/update/user/status/{id}', 'toggleUserStatus');
        Route::get('/user/detail/{id}', 'getUserDetail');
        Route::get('/profile', 'adminProfile');
        Route::post('/toggle/notification', 'toggleNotification');
        Route::get('/transactions', 'getTransactions');
        Route::get('/contact/us', 'getContactUs');
        Route::post('/notifications/send', 'sendNotificationToUsers');
        Route::post('/contact/us/reply/{id}', 'replyContactUs');



});    

});


