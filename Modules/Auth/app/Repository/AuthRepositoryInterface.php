<?php

namespace Modules\Auth\Repository;

use App\Models\User;

interface AuthRepositoryInterface
{
    public function issue(User $user, string $purpose): string;
}
