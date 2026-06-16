<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixtureLineup extends Model
{
    protected $guarded = [];
     
    public function fixture()
    {
        return $this->belongsTo(Fixture::class, 'fixture_id');
    }

    public function team()
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function player()
    {
        return $this->belongsTo(Player::class, 'player_id');
    }
    
}
