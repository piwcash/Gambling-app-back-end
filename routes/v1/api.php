<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\api\v1\UserController;
use App\Http\Controllers\api\v1\SportsController;
use App\Http\Controllers\api\v1\VersusController;

//for admin api path
require base_path('routes/v1/admin/admin.php');
    

Route::post('/stripe/payment/webhook',[UserController::class, 'paymentWebhook']);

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
    Route::post('/teams/favorite/add','addFavoriteTeam');
    Route::post('/teams/favorite/remove','removeFavoriteTeam');
    Route::get('/teams/favorite/list','myFavoriteTeams');
    Route::get('/notifications', 'getNotifications');
    Route::post('/cards', 'addCard');
    Route::get('/cards', 'getCards');
    Route::post('/cards/{id}', 'editCard');
    Route::delete('/cards/{id}', 'deleteCard');
    Route::get('/transactions', 'getTransactions');
    Route::post('/withdraw/tokens', 'withdrawTokens');
    

});


Route::controller(SportsController::class)->middleware(['auth:sanctum', 'role:user'])->prefix('v1/sport')->group(function(){
   
    Route::get('/league', 'leagues');
    Route::get('/fixtures', 'fixtures');
    Route::get('/fixture/details/{id}', 'fixtureDetails');
    Route::get('/fixture/lineups/{id}', 'fixtureLineups');
    Route::get('/fixture/statistics/{id}', 'fixtureStatistics');
    Route::get('/fixture/standings/{id}', 'fixtureStandings');
    Route::get('/fixture/overview/{id}', 'fixtureOverview');
    Route::get('/search/league', 'searchLeague');
    Route::get('/fixture/playing-players','fixturePlayingPlayers');
    Route::post('/make/vote', 'makeVote');
    Route::get('/player/vote/detail', 'playerVoteDetail');
    Route::get('/fixture/leaderboard/{id}', 'fixtureLeaderboard');
    Route::get('/make/team/vote', 'makeTeamVote');
    Route::get('/fixture/odds', 'fixtureOdds');
    Route::post('/tokens/purchase', 'purchaseTokens');
    Route::post('/tokens/purchase/confirm', 'confirmTokenPurchase');
    Route::post('/tokens/purchase/saved-card', 'payWithSavedCard');
    Route::post('/jackpot/join', 'joinJackpot');
    Route::get('/jackpots', 'jackpots');
    Route::get('/jackpot/details/{fixture_id}', 'jackpotDetails');
    Route::get('/fixture/squad', 'fixtureSquad');
    Route::get('/fixture/team-odds', 'teamMatchOdds');
    
});



Route::controller(VersusController::class)->middleware(['auth:sanctum', 'role:user'])->prefix('v1/versus')->group(function(){
    Route::post('/request', 'requestVersus');
    Route::post('/{id}/respond', 'respondToVersus');
    Route::post('/{id}/choose-team', 'chooseVersusTeam');
    Route::get('/mine', 'myVersusMatches');
    Route::get('/incoming', 'incomingVersusRequests');
    Route::get('/sent', 'sentVersusRequests');
    Route::get('/{id}', 'showVersusMatch');
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
