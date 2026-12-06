<?php

namespace Modules\Central\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Modules\Order\Models\Order;
use Modules\Permission\Services\AdminAccounts;
use Modules\Product\Models\Product;
use Modules\Shop\Models\Shop;

class CentralController
{
    private function remote(string $id, string $method, string $path, array $payload = []): array
    {
        $config = config('installations.stores')[$id] ?? null;
        abort_unless(is_array($config), 404);
        abort_unless(filter_var($config['url'] ?? '', FILTER_VALIDATE_URL)
            && parse_url($config['url'], PHP_URL_SCHEME) === 'https' && ! parse_url($config['url'], PHP_URL_USER)
            && strlen($config['key'] ?? '') >= 32, 503, 'اتصال فروشگاه تنظیم نشده است.');
        try {
            $client = Http::acceptJson()->withToken($config['key'])->withoutRedirecting()->connectTimeout(3)->timeout(10);
            $response = $client->$method(rtrim($config['url'], '/').'/api/installation/'.$path, $payload);
        } catch (ConnectionException) {
            abort(503, 'فروشگاه در دسترس نیست.');
        }
        abort_unless($response->successful(), in_array($response->status(), [403, 404, 422]) ? $response->status() : 502, 'فروشگاه درخواست را تأیید نکرد.');
        abort_unless(is_array($response->json()), 502);

        return $response->json();
    }

    public function refresh(string $installation): array
    {
        $report = $this->remote($installation, 'get', 'summary');
        DB::table('installation_reports')->upsert([['installation' => $installation,
            'report' => json_encode($report, JSON_THROW_ON_ERROR), 'synced_at' => now(),
        ]], ['installation'], ['report', 'synced_at']);

        return ['installation' => $installation, 'synced_at' => now(), 'report' => $report];
    }

    public function index()
    {
        $ids = collect(array_keys(config('installations.stores')));
        $limit = \App\Support\PanelList::limit();
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $selection = $ids->forPage($page, $limit);
        $reports = DB::table('installation_reports')->whereIn('installation', $selection)->get()->keyBy('installation');

        $items = $selection->map(function ($id) use ($reports) {
            $row = $reports->get($id);

            return ['installation' => $id, 'synced_at' => $row?->synced_at, 'report' => $row ? json_decode($row->report, true) : null];
        })->values();

        return new \Illuminate\Pagination\LengthAwarePaginator($items, $ids->count(), $limit, $page);
    }

    public function change(Request $request, string $installation, int $admin)
    {
        abort_unless(Hash::check($request->validate(['current_password' => 'required|string'])['current_password'], $request->user()->password), 403);
        $result = $this->remote($installation, 'patch', 'admins/'.$admin, [
            ...$request->only(['username', 'email', 'password']), 'operator' => (string) $request->user()->id,
        ]);
        DB::table('panel_audits')->insert(['actor' => 'central:'.$request->user()->id, 'action' => 'store-admin.update',
            'target' => $installation.'/'.$admin, 'created_at' => now(), 'updated_at' => now()]);

        return $result;
    }

    public function summary()
    {
        $paid = Order::where('status', 'paid');

        return ['shop' => Shop::first(), 'products_count' => config('panel.commerce') ? Product::count() : 0, 'paid_orders' => $paid->count(),
            'sales_rials' => (string) $paid->sum('total'),
            'superadmins' => User::role('SuperAdmin', 'api')->get(['id', 'username', 'email'])];
    }

    public function storeChange(Request $request, int $admin, AdminAccounts $accounts)
    {
        $operator = $request->validate(['operator' => 'required|integer|min:1'])['operator'];

        return $accounts->update($admin, $request->only(['username', 'email', 'password']), 'central:'.$operator)->only(['id', 'username', 'email']);
    }
}
