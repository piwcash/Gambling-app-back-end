<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixtureEvent extends Model
{
    protected $guarded = [];
    
    
    public function team()
    {
        return $this->belongsTo(Team::class, 'team_id');
    }
    
    public function player()
    {
        return $this->belongsTo(Player::class, 'player_id');
    }
    
    
}
