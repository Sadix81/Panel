<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Modules\Permission\Services\AdminAccounts;
use Modules\Shop\Models\Shop;

return new class extends Migration
{
    public function up(): void
    {
        if (config('installations.mode') !== 'store' || ! ($email = Shop::query()->value('email'))) {
            return;
        }

        $owners = User::role('SuperAdmin', 'api');
        if ((clone $owners)->where('email', $email)->exists()) {
            return;
        }

        $candidates = $owners->limit(2)->get(['id']);
        if ($candidates->isEmpty()) {
            return;
        }
        if ($candidates->count() !== 1) {
            throw new RuntimeException('Choose the store owner from the central panel before aligning the store email.');
        }

        app(AdminAccounts::class)->update($candidates->first()->id, ['email' => $email], 'installation:store-email');
    }
};
