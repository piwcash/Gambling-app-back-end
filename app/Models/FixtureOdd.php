<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FixtureOdd extends Model
{
    protected $guarded = [];
    
    protected $casts = [
    'probability' => 'float',
    'is_live' => 'boolean',
    'stopped' => 'boolean',
    'payload' => 'array',
];
}
