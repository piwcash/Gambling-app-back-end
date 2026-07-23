<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixturePrediction extends Model
{
        protected $guarded = [];
        
        protected $casts = [
        'home_probability' => 'float',
        'draw_probability' => 'float',
        'away_probability' => 'float',
        'payload' => 'array',
    ];
}
