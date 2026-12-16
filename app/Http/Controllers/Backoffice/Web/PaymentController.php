<?php

namespace App\Http\Controllers\Backoffice\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class PaymentController extends Controller
{
    public function index(): View
    {
        return view('backoffice.payments.index');
    }
}
