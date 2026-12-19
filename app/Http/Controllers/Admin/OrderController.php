<?php

namespace App\Http\Controllers\Admin;

use App\Models\JobOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OrderController
{
    public function __invoke(Request $request): View
    {
        $orders = JobOrder::whereNotNull('reference')->with(['jobListing', 'user'])
            ->when($request->boolean('review'), fn ($q) => $q->whereNotNull('review_reason'))
            ->latest('id')->paginate(20)->withQueryString();

        return view('admin.orders', compact('orders'));
    }
}
