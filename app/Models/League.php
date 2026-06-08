<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class League extends Model
{
    protected $guarded = [];
    
    public function fixtures()
    {
        return $this->hasMany(Fixture::class);
    }
}
