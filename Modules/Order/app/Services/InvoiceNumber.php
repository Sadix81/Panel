<?php

namespace Modules\Order\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

class InvoiceNumber
{
    public static function next(): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Invoice numbers must be issued in the order transaction.');
        }

        $sequence = DB::table('invoice_sequences')->where('id', 1);
        if ($sequence->increment('last_number') !== 1) {
            throw new LogicException('The invoice number sequence is missing.');
        }

        return (int) $sequence->value('last_number');
    }
}
