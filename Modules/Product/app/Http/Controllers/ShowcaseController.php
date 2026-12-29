<?php

namespace Modules\Product\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Product\Models\Product;
use Modules\Product\Models\StorefrontSetting;
use Modules\Product\Services\StorefrontCatalog;
use Modules\Promotion\Models\Promotion;

class ShowcaseController
{
    public function __construct(private StorefrontCatalog $store) {}

    private function item(Product $product, ?Promotion $promotion, string $section): array
    {
        $card = $this->store->card($product, $promotion, $section === 'offers');
        unset($card['description']);

        $reason = match (true) {
            ! $product->status => 'محصول غیرفعال است.',
            ! $card['available'] => 'موجودی محصول تمام شده است.',
            $section === 'offers' && $card['price'] === null => 'هیچ تنوع تخفیف‌داری موجود نیست.',
            default => null,
        };

        return [...$card, 'available' => ! $reason, 'reason' => $reason, 'sold_quantity' => (int) $product->sold_quantity];
    }

    public function index(): array
    {
        $settings = StorefrontSetting::current();
        $promotion = Promotion::active()->first();
        $result = ['footer' => (object) ($settings->footer ?? []),
            'today_local' => now('Asia/Tehran')->format('Y-m-d'),
            'logo' => $this->store->image($settings->logo),
            'start_local' => $settings->starts
                ? CarbonImmutable::createFromTimestamp($settings->starts, 'Asia/Tehran')->format('Y-m-d H:i') : null,
            'deadline_local' => $settings->deadline
                ? CarbonImmutable::createFromTimestamp($settings->deadline, 'Asia/Tehran')->format('Y-m-d H:i') : null];

        $result['bestsellers_days'] = $settings->bestsellers_days;
        $result['categories_days'] = $settings->categories_days;
        $categories = $settings->categories ? $this->store->rankedCategories(0) : collect();
        $result['categories'] = collect($settings->categories)->map(fn ($id) => $categories->get($id)
            ?? ['id' => $id, 'name' => "دستهٔ شمارهٔ $id", 'available' => false]);

        foreach (['offers', 'latest', 'bestsellers'] as $section) {
            $ids = $settings->{$section} ?? [];
            $query = $section === 'offers' ? Product::with('properties') : $this->store->listing($section, $promotion);
            $items = $query->whereIn('products.id', $ids)->get()->keyBy('id');
            $result[$section] = collect($ids)->map(fn ($id) => isset($items[$id])
                ? $this->item($items[$id], $promotion, $section)
                : ['id' => $id, 'name' => "کالای شمارهٔ $id", 'available' => false]);
        }

        return $result;
    }

    public function products(Request $request)
    {
        $input = $request->validate([
            'section' => 'required|in:offers,latest,bestsellers,categories',
            'days' => 'sometimes|integer|in:0,30,90',
            'q' => 'nullable|string|max:100',
            'page' => 'sometimes|integer|min:1|max:100000',
        ]);
        $promotion = Promotion::active()->first();
        $section = $input['section'];
        $days = (int) ($input['days'] ?? 0);
        if ($section === 'categories') {
            $items = $this->store->rankedCategories($days)
                ->filter(fn ($row) => (! $days || $row['sold_quantity'] > 0) && str_contains($row['name'], $input['q'] ?? ''));

            return ['data' => $items->forPage($input['page'] ?? 1, 10)->values(), 'total' => $items->count(),
                'last_page' => max(1, (int) ceil($items->count() / 10))];
        }
        $query = $section === 'offers'
            ? Product::with('properties')->whereHas('properties', fn ($variants) => $this->store->saleVariants($variants, $promotion))
                ->latest('id')
            : $this->store->listing($section, $promotion, null, $days);
        if (isset($input['q'])) {
            $this->store->search($query, $input['q']);
        }

        return $query->paginate(10)->through(fn ($product) => $this->item($product, $promotion, $section));
    }

    public function update(Request $request, string $section): array
    {
        $categories = $section === 'categories';
        $field = $categories ? 'category_ids' : 'product_ids';
        $input = $request->validate([
            $field => 'present|array|list|max:'.($categories ? 5 : 10),
            $field.'.*' => 'integer|min:1|distinct',
            'fill_days' => 'sometimes|integer|in:30,90',
        ], [$field.'.max' => $categories ? 'حداکثر ۵ دسته انتخاب کنید.' : 'حداکثر ۱۰ کالا انتخاب کنید.',
            $field.'.*.distinct' => 'انتخاب تکراری مجاز نیست.']);
        $ids = array_map('intval', $input[$field]);
        $settings = StorefrontSetting::current();
        if (in_array($section, ['categories', 'bestsellers'], true) && isset($input['fill_days'])) {
            $settings->{$section.'_days'} = (int) $input['fill_days'];
        }
        if ($section === 'offers') {
            $oldStart = $settings->starts;
            $oldEnd = $settings->deadline;
            $settings->starts = null;
            $settings->deadline = null;
            if ($ids) {
                $values = $request->validate(['start_local' => 'required|date_format:Y-m-d H:i',
                    'deadline_local' => 'required|date_format:Y-m-d H:i|after:start_local'],
                    ['start_local.*' => 'تاریخ و ساعت شروع را مشخص کنید.',
                        'deadline_local.after' => 'زمان پایان باید بعد از شروع باشد.',
                        'deadline_local.*' => 'تاریخ و ساعت پایان پیشنهاد را مشخص کنید.']);
                $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $values['start_local'], 'Asia/Tehran');
                $continuing = $oldStart === $start->timestamp && $oldEnd > now()->timestamp;
                if (! $continuing && $start->lt(CarbonImmutable::now('Asia/Tehran')->startOfDay())) {
                    throw ValidationException::withMessages(['start_local' => 'شروع پیشنهاد نمی‌تواند قبل از امروز به وقت تهران باشد.']);
                }
                $settings->starts = $start->timestamp;
                $end = CarbonImmutable::createFromFormat('!Y-m-d H:i', $values['deadline_local'], 'Asia/Tehran');
                if (! $end->isFuture()) {
                    throw ValidationException::withMessages(['deadline_local' => 'پایان پیشنهاد باید در آینده باشد.']);
                }
                $settings->deadline = $end->timestamp;
            }
        }
        if ($categories && $ids && $this->store->rankedCategories(0)->only($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => 'فقط دسته‌های دارای کالای موجود را انتخاب کنید.']);
        }
        if (! $categories && $ids && $this->store->listing($section, Promotion::active()->first())
            ->whereIn('products.id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['product_ids' => $section === 'offers'
                ? 'فقط کالاهای موجود با تخفیف فعال را انتخاب کنید.'
                : 'یک یا چند کالا دیگر قابل فروش نیست. انتخاب‌ها را بررسی کنید.']);
        }
        $settings->{$section} = $ids;
        $settings->save();

        return ['message' => 'چیدمان ویترین ذخیره شد.'];
    }

    public function logo(Request $request): array
    {
        $request->validate(['logo' => 'required|image|mimes:jpg,jpeg,png,webp|max:1024']);
        $file = $request->file('logo');
        $settings = StorefrontSetting::current();
        $old = $settings->logo;
        $name = $file->hashName();
        $file->move(public_path('images/logos'), $name);
        $settings->logo = 'images/logos/'.$name;
        $settings->saveOrFail();
        if ($old) {
            \Illuminate\Support\Facades\File::delete(public_path($old));
        }

        return ['logo' => $this->store->image($settings->logo), 'message' => 'نشان فروشگاه ذخیره شد.'];
    }

    public function footer(Request $request): array
    {
        $fields = $request->validate([
            'instagram' => ['nullable', 'url:https', 'max:500', 'regex:~^https://(www\.)?instagram\.com/[^/?#\s]+~i'],
            'telegram' => ['nullable', 'url:https', 'max:500', 'regex:~^https://(t\.me|telegram\.me)/[^/?#\s]+~i'],
            'whatsapp' => ['nullable', 'url:https', 'max:500', 'regex:~^https://(wa\.me|(www\.|api\.|chat\.)?whatsapp\.com)/[^/?#\s]+~i'],
            'about' => 'nullable|string|max:5000',
        ], ['*.regex' => 'لینک کامل و معتبر همان شبکه را با https وارد کنید.',
            '*.url' => 'نشانی باید با https شروع شود.']);
        $settings = StorefrontSetting::current();
        $settings->footer = $fields;
        $settings->save();

        return ['message' => 'اطلاعات پایین صفحه ذخیره شد.'];
    }
}
