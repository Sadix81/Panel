<?php

namespace Modules\Invoice\Http\Controllers;

use App\Support\PersianDate;
use Illuminate\Http\Request;
use Modules\Order\Models\Order;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class InvoiceController
{
    public function __invoke(Request $request, Order $order)
    {
        abort_unless($request->user()->id == $order->user_id || $request->user()->can('invoices.view'), 403);
        abort_unless($order->status === 'paid', 409, 'فاکتور فروش پس از پرداخت موفق صادر می‌شود.');
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'default_font' => 'dejavusans',
            'tempDir' => storage_path('framework/cache/mpdf'), 'margin_top' => 18, 'margin_bottom' => 18]);
        $pdf->SetDirectionality('rtl');
        $pdf->SetTitle('فاکتور فروش '.$order->invoice_number_display);
        $pdf->SetHTMLFooter('<div style="text-align:center;font-size:9pt">{PAGENO} / {nbpg}</div>');
        $pdf->WriteHTML(view('invoice::document', ['order' => $order->load('lines'), 'date' => PersianDate::display($order->paid_at)])->render());

        return response($pdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="invoice-'.$order->invoice_number_display.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
