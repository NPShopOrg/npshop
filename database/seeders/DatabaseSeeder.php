<?php
namespace Database\Seeders;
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
        $this->call(UsersTableSeeder::class);
        if (env('RUN_SWITCH_CHEATS_SEEDER', false)) {
            $this->call(SwitchCheatsSeeder::class);
        }
    }
}
