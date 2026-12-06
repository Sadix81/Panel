<?php

namespace Modules\Dashboard\Services;

use App\Models\User;
use App\Support\PersianDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderLine;
use Modules\Product\Models\Product;
use Modules\Ticket\Support\TicketStatus;

class StoreDashboard
{
    public function summary(User $user, int $days): array
    {
        $today = CarbonImmutable::today('Asia/Tehran');
        $start = $today->subDays($days - 1);
        $end = $today->addDay();

        $data = ['period' => ['days' => $days, 'from' => $start->toDateString(), 'to' => $today->toDateString()]];
        if ($user->can('reports.sales')) {
            $data['sales'] = $this->sales($start, $end, $days);
        }
        if ($user->can('orders.view')) {
            $data['orders'] = $this->orders($start, $end);
        }
        if ($user->can('products.view')) {
            $data['stock'] = ['unavailable' => Product::unavailable()->count()];
        }
        if ($user->can('tickets.view')) {
            $data['support'] = ['waiting' => TicketStatus::filter(DB::table('tickets'), 'waiting')->count()];
        }

        return $data;
    }

    private function sales(CarbonImmutable $start, CarbonImmutable $end, int $days): array
    {
        $paid = Order::where('status', 'paid')->where('paid_at', '>=', $start->utc())->where('paid_at', '<', $end->utc());
        $daily = [];
        $dateBounds = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->addDays($offset);
            $daily[] = ['date' => $date->toDateString(), 'rials' => '0'];
            $dateBounds[] = $date->addDay()->utc();
        }

        $branches = array_map(fn ($offset) => 'when paid_at < ? then '.$offset, array_keys($dateBounds));
        $bucket = 'case '.implode(' ', $branches).' end';
        $totals = (clone $paid)->selectRaw($bucket.' as day_index, SUM(total) as rials', $dateBounds)
            ->groupBy('day_index')->pluck('rials', 'day_index');
        foreach ($totals as $offset => $rials) {
            $daily[$offset]['rials'] = (string) $rials;
        }

        $summary = (clone $paid)->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(total), 0) as rials')->first();

        return ['rials' => (string) $summary->rials, 'count' => (int) $summary->orders_count,
            'daily' => $daily, 'top_products' => $this->topProducts($paid)];
    }

    private function topProducts(Builder $paid): array
    {
        $products = OrderLine::whereIn('order_id', $paid->select('id'))->select('product_id')
            ->selectRaw('SUM(quantity) as units, MIN(id) as first_line_id')
            ->groupBy('product_id')->orderByDesc('units')->orderBy('product_id')->limit(5)->get();
        $lines = OrderLine::whereIn('id', $products->pluck('first_line_id'))->get(['id', 'snapshot'])->keyBy('id');

        return $products->map(fn ($product) => ['id' => (int) $product->product_id,
            'name' => $lines[$product->first_line_id]->snapshot['name'] ?? 'کالای بدون نام', 'units' => (int) $product->units])->all();
    }

    private function orders(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $placed = Order::where('created_at', '>=', $start->utc())->where('created_at', '<', $end->utc());
        $grouped = (clone $placed)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $queue = Order::whereIn('status', ['pending', 'payment_review'])->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        $counts = [];
        foreach (['paid', 'pending', 'payment_review', 'cancelled'] as $status) {
            $counts[$status] = (int) ($grouped[$status] ?? 0);
        }

        $recent = $placed->latest('created_at')->orderByDesc('id')->limit(5)->get(['id', 'buyer', 'status', 'created_at']);

        return ['counts' => $counts, 'pending' => (int) ($queue['pending'] ?? 0),
            'review' => (int) ($queue['payment_review'] ?? 0), 'recent' => $recent->map(fn (Order $order) => [
                'id' => $order->id, 'status' => $order->status,
                'buyer' => trim(($order->buyer['username'] ?? '').' '.($order->buyer['lastname'] ?? '')),
                'created_at' => PersianDate::display($order->created_at),
            ])->all()];
    }
}
