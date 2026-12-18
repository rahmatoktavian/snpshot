<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! User::where('email', config('snpshot.admin_email'))->exists()) {
            $password = config('snpshot.admin_password');
            if (! $password) {
                throw new \RuntimeException('Atur SEED_ADMIN_PASSWORD di .env sebelum menjalankan seed.');
            }
            User::create(['name' => 'Researcher', 'email' => config('snpshot.admin_email'), 'password' => Hash::make($password)]);
        }
        $this->call([ToolSeeder::class, DemoPipelineSeeder::class]);
    }
}
