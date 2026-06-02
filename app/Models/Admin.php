<?php

namespace App\Models;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Hidden;


#[Hidden(['password', 'otp', 'remember_token', 'role'])]

class Admin extends Model
{
    use HasApiTokens;
    
    protected $guarded = [];
}
