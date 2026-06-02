<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Admin;
use Illuminate\Support\Facades\Hash;


class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Admin::updateOrCreate([
            'name'  => 'admin',
            'email' =>'admin@sportsbetting.com',
            'password' =>  Hash::make('Test@123'),
            'role' => 'superadmin'
            ]);
    }
}
