<?php

namespace Modules\Rating\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Product;
use Modules\Rating\Http\Requests\RatingRequest;
use Modules\Rating\Models\Rate;
use Modules\Rating\Repository\RatingRepository;
use Modules\Rating\Transformers\IndexRatingResource;
use Modules\Rating\Transformers\ProductRatingResource;
use Modules\Rating\Transformers\ShowRatingResource;

class RatingController extends Controller
{
    private $rateRepo;

    public function __construct(RatingRepository $rateRepo)
    {
        $this->rateRepo = $rateRepo;
    }

    public function index()
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return IndexRatingResource::collection($this->rateRepo->index());
    }

    public function products()
    {
        $query = $this->latestRatings()->join('products', 'products.id', '=', 'rates.product_id')->whereNull('products.deleted_at')
            ->select('rates.product_id', 'products.name as product_name')
            ->selectRaw('AVG(rates.rating) as average_rating, COUNT(*) as ratings_count')
            ->groupBy('rates.product_id', 'products.name')->orderBy('rates.product_id');

        return $query->paginate(\App\Support\PanelList::limit());
    }

    private function latestRatings()
    {
        return Rate::whereIn('rates.id', Rate::selectRaw('MAX(id)')->groupBy('product_id', 'user_id'));
    }

    public function store(RatingRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->rateRepo->store($request);
        if ($error === null) {
            return response()->json(['message' => 'امتیاز محصول با موفقیت ثبت شد'], 201);
        }

        return response()->json(['message' => 'امتیاز محصول ثبت نشد'], 500);
    }

    public function show(Product $product)
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $ratings = $this->latestRatings()->with('user:id,username')
            ->where('product_id', $product->id)
            ->select('id', 'rating', 'user_id', 'product_id');

        $finalAverageRating = $ratings->avg('rating');
        $page = $ratings->latest('id')->paginate(\App\Support\PanelList::limit());

        return response()->json([
            'average_rating' => $finalAverageRating,
            'ratings_count' => $page->total(),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
            ],
            'ratings' => ShowRatingResource::collection($page->getCollection()),
            'ratings_page' => $page,
        ]);
    }

    public function update(RatingRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $rate = Rate::where('user_id', $user->id)
            ->where('product_id', $request->product_id)
            ->first();

        if (! $rate) {
            return $this->store($request);
        }

        $error = $this->rateRepo->update($rate, $request);
        if ($error === null) {
            return response()->json(['message' => 'امتیاز محصول با موفقیت ویرایش شد'], 200);
        }

        return response()->json(['message' => 'امتیاز محصول ویرتیش نشد'], 500);
    }

    public function rateCalculate()
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }


        $ratings = DB::table('rate_products')->get();

        return ProductRatingResource::collection($ratings);
    }
}
