<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use App\Models\Utility;
use DB;

class UsersTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Super admin
        $superAdminRole = Role::create(
            [
                'name' => 'super admin',
                'created_by' => 0,
            ]
        );

        $superAdmin = User::create(
            [
                'username' => 'Community Admin',
                'name' => 'Community Admin',
                'email' => 'admin@example.invalid',
                'email_verified_at' => date("H:i:s"),
                'is_certified' => true,
                'password' => Hash::make('change-me-super-admin'),
                'type' => 'super admin',
                'lang' => 'pt',
                'avatar' => 'avatar.png',
                'created_by' => 0,
            ]
        );
        $superAdmin->assignRole($superAdminRole);

        // usuario padrao

        $ownerRole = Role::create(
            [
                'name' => 'Usuario',
                'created_by' => $superAdmin->id,
            ]
        );

        $owner = User::create(
            [
                'username' => 'community-owner',
                'name' => 'Community Owner',
                'email' => 'owner@example.invalid',
                'email_verified_at' => date('H:i:s'),
                'is_certified' => true,
                'password' => Hash::make('change-me-owner'),
                'type' => 'padrao',
                'lang' => 'pt',
                'title' => '-',
                'avatar' => 'avatar.png',
                'plan' => 1,
                'created_by' => $superAdmin->id,
            ]
        );
        $owner->assignRole($ownerRole);
    }

}
