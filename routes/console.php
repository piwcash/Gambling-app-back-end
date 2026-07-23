<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sportmonks:sync full')
    ->dailyAt('02:00')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/sportmonks-full.log'));

Schedule::command('sportmonks:sync fixtures')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/sportmonks-fixtures.log'));

Schedule::command('sportmonks:sync live')
    ->everyTwoMinutes()
    ->withoutOverlapping(5)
    ->appendOutputTo(storage_path('logs/sportmonks-live.log'));
    
Schedule::command('betting:settle')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/betting-settlement.log'));    

Schedule::command('sportmonks:sync standings')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/sportmonks-standings.log'));
    
// Schedule::command('sportmonks:sync odds')
//     ->everyTenMinutes()
//     ->withoutOverlapping(10)
//     ->appendOutputTo(storage_path('logs/sportmonks-odds.log'));    

Schedule::command('sportmonks:sync predictions')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/sportmonks-predictions.log'));