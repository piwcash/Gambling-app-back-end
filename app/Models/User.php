<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;




#[Hidden(['password', 'remember_token', 'otp', 'otp_expire_at'])]
class User extends Authenticatable
{

    use HasFactory, Notifiable, HasApiTokens;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
    
    public function connectedAccount()
    {
        return $this->hasOne(ConnectedAccount::class);
    }
    
    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }
    
    public function cards()
    {
        return $this->hasMany(UserCard::class);
    }
    
    public function agentClients()
    {
        return $this->hasMany(
            AgentClient::class,
            'agent_id'
        );
    }
}
