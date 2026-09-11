<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JackpotEntry extends Model
{
    protected $guarded = [];

    protected $casts = [
        'predicted_scorers' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function fixture()
    {
        return $this->belongsTo(Fixture::class, 'fixture_id');
    }
}