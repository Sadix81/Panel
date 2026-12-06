<?php

namespace Modules\Favorite\Http\Controllers;

use App\Models\User;
use App\Support\PanelList;
use Illuminate\Http\Request;
use Modules\Favorite\Models\Favorite;

class AdminFavoriteController
{
    public function index(Request $request, ?User $user = null)
    {
        $code = $request->validate(['code' => 'nullable|string|max:191'])['code'] ?? null;

        return Favorite::with(['user:id,username,lastname', 'product:id,name,code,thumbnail'])
            ->when($user?->exists, fn ($q) => $q->where('user_id', $user->id))
            ->when($code !== null && $code !== '', fn ($q) => $q->whereHas('product', fn ($product) => $product->where('code', 'like', '%'.$code.'%')))
            ->latest('id')->paginate(PanelList::limit($request));
    }
}
