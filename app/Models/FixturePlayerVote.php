<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixturePlayerVote extends Model
{
    protected $guarded = [];

    protected $table = 'fixture_player_votes';

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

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