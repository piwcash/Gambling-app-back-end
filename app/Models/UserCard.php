<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserCard extends Model
{
    protected $guarded = [];

    protected $hidden = [
        'payment_method_hash',
    ];

    protected function casts(): array
    {
        return [
            'stripe_payment_method_id' => 'encrypted',
            'cardholder_name' => 'encrypted',
            'brand' => 'encrypted',
            'last_four' => 'encrypted',
            'expiry_month' => 'encrypted',
            'expiry_year' => 'encrypted',
            'is_default' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}