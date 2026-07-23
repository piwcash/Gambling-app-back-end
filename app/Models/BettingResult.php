<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BettingResult extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tokens_used' => 'integer',
            'tokens_won' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function fixture()
    {
        return $this->belongsTo(Fixture::class);
    }
}
