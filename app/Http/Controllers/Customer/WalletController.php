<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WalletController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $customer */
        $customer = $request->user('web');
        $type = (string) $request->query('type', 'all');

        $walletBalance = $customer->walletBalance();
        $referralCredits = (float) $customer->walletTransactions()
            ->where('type', 'credit')
            ->where('category', 'referral')
            ->where('status', 'completed')
            ->sum('amount');
        $refundCredits = (float) $customer->walletTransactions()
            ->where('type', 'credit')
            ->where('category', 'refund')
            ->where('status', 'completed')
            ->sum('amount');
        $totalDebits = (float) $customer->walletTransactions()
            ->where('type', 'debit')
            ->where('status', 'completed')
            ->sum('amount');

        $query = $customer->walletTransactions();
        if (in_array($type, ['credit', 'debit'], true)) {
            $query->where('type', $type);
        }
        $transactions = $query->paginate(12)->withQueryString();

        // Hide internal multi-level descriptions from customer-facing wallet view while preserving DB audit records
        $transactions->getCollection()->transform(function ($txn) {
            if ($txn->category === 'referral' && preg_match('/\blevel\s*\d+/i', (string) $txn->description)) {
                $txn->description = 'Referral reward credited';
            }
            return $txn;
        });

        return view('customer.wallet', compact(
            'customer',
            'walletBalance',
            'referralCredits',
            'refundCredits',
            'totalDebits',
            'transactions',
            'type'
        ));
    }
}
