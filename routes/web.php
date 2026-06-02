<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});


Route::get('/about-us', function(){
   
   return view('setting-views.about_us');
    
});

Route::get('/privacy-policy', function(){
   
   return view('setting-views.privacy_policy');
    
});

Route::get('/terms-condtions', function(){
   
   return view('setting-views.terms_conditions');
    
});