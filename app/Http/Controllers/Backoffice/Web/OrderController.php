<?php

namespace App\Http\Controllers\Backoffice\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('backoffice.orders.index');
    }

    public function show(int $order): View
    {
        return view('backoffice.orders.show', [
            'orderId' => $order,
        ]);
    }
}
