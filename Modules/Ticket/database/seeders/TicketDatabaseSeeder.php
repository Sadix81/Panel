<?php

namespace Modules\Ticket\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;

class TicketDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $subjects = ['راهنمای سایز شلوار', 'زمان آماده‌سازی سفارش', 'استفاده از کوپن', 'دلیل لغو سفارش', 'موجود شدن رنگ سفید'];
        $bodies = ['برای انتخاب بین L و XL به راهنمایی نیاز دارم.', 'سفارش من چه زمانی آماده می‌شود؟', 'کوپن را کجا وارد کنم؟',
            'آیا بعد از لغو می‌توانم سفارش جدید ثبت کنم؟', 'چه زمانی رنگ سفید دوباره موجود می‌شود؟'];
        $adminId = User::where('username', 'admin')->value('id');

        foreach (DemoBuyerSeeder::buyers() as $index => $buyer) {
            DB::transaction(function () use ($buyer, $index, $subjects, $bodies, $adminId) {
                if (DB::table('tickets')->where('user_id', $buyer->id)->where('subject', $subjects[$index])->exists()) {
                    return;
                }
                $now = now();
                $ticket = DB::table('tickets')->insertGetId([
                    'user_id' => $buyer->id, 'subject' => $subjects[$index], 'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('ticket_messages')->insert([
                    'ticket_id' => $ticket, 'user_id' => $buyer->id, 'body' => $bodies[$index], 'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($adminId && $index < 2) {
                    DB::table('ticket_messages')->insert([
                        'ticket_id' => $ticket, 'user_id' => $adminId, 'body' => 'درخواست شما دریافت شد و در حال پیگیری است.',
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            });
        }
    }
}
