<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fixture extends Model
{
    protected $guarded = [];

    public function league()
    {
        return $this->belongsTo(League::class);
    }

    public function homeTeam()
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam()
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function events()
    {
        return $this->hasMany(FixtureEvent::class);
    }

    public function lineups()
    {
        return $this->hasMany(FixtureLineup::class);
    }

    public function statistics()
    {
        return $this->hasMany(FixtureStatistic::class);
    }
    
    public function odds()
    {
        return $this->hasMany(FixtureOdd::class);
    }
    
    public function prediction()
    {
        return $this->hasOne(\App\Models\FixturePrediction::class);
    }
    
    public function bettingResults()
    {
        return $this->hasMany(BettingResult::class);
    }
}