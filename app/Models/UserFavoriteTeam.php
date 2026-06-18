<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserFavoriteTeam extends Model
{
        protected $guarded = [];
        
    public function team()
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
