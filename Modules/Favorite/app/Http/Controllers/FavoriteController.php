<?php

namespace Modules\Favorite\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Favorite\Http\Requests\CreateFavoriteRequest;
use Modules\Favorite\Models\Favorite;
use Modules\Favorite\Repository\FavoriteRepository;
use Modules\Favorite\Transformers\IndexFavoriteResource;

class FavoriteController extends Controller
{
    private $favoriteRepo;

    public function __construct(FavoriteRepository $favoriteRepo)
    {
        $this->favoriteRepo = $favoriteRepo;
    }

    public function index()
    {
        return IndexFavoriteResource::collection($this->favoriteRepo->index());
    }

    public function selection(\Illuminate\Http\Request $request)
    {
        $data = $request->validate([
            'products' => 'required|array|max:40',
            'products.*' => 'integer|min:1',
        ]);

        return Favorite::where('user_id', $request->user()->id)
            ->whereIn('product_id', $data['products'])->get(['id', 'product_id', 'property_id']);
    }

    public function store(CreateFavoriteRequest $request)
    {
        $favorite = $this->favoriteRepo->store($request);
        return response()->json(['message' => __('messages.favorite.store.success'), 'id' => $favorite->id], 201);
    }

    public function remove(Favorite $favorite)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        if ($favorite->user_id != $user->id) {

            abort(403);
        }

        $error = $this->favoriteRepo->remove($favorite);
        if ($error === null) {
            return response()->json(['message' => __('messages.favorite.remove.success')], 201);
        }

        return response()->json(['message' => __('messages.favorite.remove.failed')], 500);

    }
}
