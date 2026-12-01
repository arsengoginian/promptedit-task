<?php

namespace Database\Seeders;

use App\Billing\CreditLedger;
use App\Billing\Money;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Safe to run more than once.
     */
    public function run(): void
    {
        if (User::where('email', 'admin@example.com')->exists()) {
            return;
        }

        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
        ]);
        $admin->forceFill(['is_admin' => true])->save();

        app(CreditLedger::class)->purchase($admin, 5 * Money::NANOS_PER_USD);
    }
}
