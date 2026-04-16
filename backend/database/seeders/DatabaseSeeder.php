<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
{
    $user = \App\Models\User::create([
        'username' => 'TestUser',
        'email' => 'test@test.com',
        'password_hash' => \Illuminate\Support\Facades\Hash::make('password')
    ]);

    $user->wallet()->create([
        'cash_available' => 100000.00,
        'currency' => 'USD'
    ]);
}

}
