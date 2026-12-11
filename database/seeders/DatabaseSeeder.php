<?php

namespace Database\Seeders;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin']);
        $teamMemberRole = Role::firstOrCreate(['name' => 'Team Member']);

        $superAdmin = User::firstOrCreate([
            'email' => 'admin@whatsappcrm.test',
        ], [
            'name' => 'Super Admin',
            'password' => Hash::make('password'),
        ]);

        if (!$superAdmin->hasRole('Super Admin')) {
            $superAdmin->assignRole($superAdminRole);
        }
    }
}
