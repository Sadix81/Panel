<?php

namespace Modules\Auth\Repository;

use Modules\Auth\Services\AccountChallenges;

/** Kept for existing service-container bindings. */
class AuthRepository extends AccountChallenges implements AuthRepositoryInterface {}
