<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WalletLedger;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\Request;

class RetailerCreditLedgerController extends Controller
{
    public function index(Request $request): Response
    {
        $retailerId = $request->integer('retailer_id');
        $selectedRetailer = $retailerId ? User::where('role', 'retailer')->find($retailerId) : null;

        $credits = null;
        if ($selectedRetailer) {
            $credits = WalletLedger::query()
                ->whereHas('wallet', fn ($q) => $q->where('user_id', $selectedRetailer->id))
                ->where('type', 'credit')
                ->latest()
                ->paginate(25)
                ->withQueryString();
        }

        $retailers = User::where('role', 'retailer')
            ->orderBy('name')
            ->get(['id', 'name', 'shop_name', 'email', 'postcode']);

        return Inertia::render('Admin/Retailers/Credits', [
            'retailers' => $retailers,
            'selectedRetailer' => $selectedRetailer,
            'credits' => $credits,
            'filters' => $request->only('retailer_id'),
        ]);
    }
}
