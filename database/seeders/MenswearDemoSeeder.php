<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class MenswearDemoSeeder extends Seeder
{
    public function run(): void
    {
        // Optional isolated preview only: never run on production or MariaDB.
        if (! app()->environment('local', 'testing') || config('database.default') !== 'sqlite') {
            throw new \RuntimeException('MenswearDemoSeeder is restricted to local SQLite previews.');
        }

        // Fixture account for the isolated local demonstration, never production.
        $owner = User::firstOrCreate(['email' => 'owner@larashop.test'], [
            'name' => 'Chủ cửa hàng LARASHOP', 'password' => bin2hex(random_bytes(24)),
        ]);
        if ($owner->wasRecentlyCreated) {
            $owner->forceFill(['role' => 'owner', 'active' => true])->save();
        }

        $this->call(MenswearCatalogSeeder::class);
    }
}
