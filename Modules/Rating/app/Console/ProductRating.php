<?php

namespace Modules\Rating\Console;

use Illuminate\Console\Command;
use Modules\Rating\Jobs\RecalculateRatings;

class ProductRating extends Command
{
    protected $signature = 'rating:calculate';
    protected $description = 'Calculate average product ratings';
    public function handle(RecalculateRatings $job): void
    {
        $job->handle();
    }
}
