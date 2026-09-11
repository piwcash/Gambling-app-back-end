<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VersusMatch extends Model
{
    protected $guarded = [];

    public function challenger()
    {
        return $this->belongsTo(User::class, 'challenger_id');
    }

    public function opponent()
    {
        return $this->belongsTo(User::class, 'opponent_id');
    }

    public function fixture()
    {
        return $this->belongsTo(Fixture::class, 'fixture_id');
    }

    public function challengerTeam()
    {
        return $this->belongsTo(Team::class, 'challenger_team_id');
    }

    public function opponentTeam()
    {
        return $this->belongsTo(Team::class, 'opponent_team_id');
    }

    public function winner()
    {
        return $this->belongsTo(User::class, 'winner_user_id');
    }
}