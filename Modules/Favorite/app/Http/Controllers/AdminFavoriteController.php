<?php

namespace Modules\Favorite\Http\Controllers;

use App\Models\User;
use Modules\Favorite\Models\Favorite;

class AdminFavoriteController
{
    public function index(?User $user = null)
    {
        return Favorite::with(['user:id,username,lastname', 'product:id,name,code,thumbnail'])
            ->when($user?->exists, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(25);
    }
}
