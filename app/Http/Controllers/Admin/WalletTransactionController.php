<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The wallet ledger across all riders and drivers (read-only; adjustments are new entries). */
class WalletTransactionController extends Controller
{
    /** Ledger entries newest first, for one user or searched by name or phone, filtered by credit or debit, source and day. */
    public function index(Request $request): View
    {
        $transactions = WalletTransaction::query()
            ->with(['user:id,name,user_type,country_code,phone', 'reference', 'createdByAdmin:id,name'])
            ->when($request->filled('user'), fn ($q) => $q->where('user_id', $request->integer('user')))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('user', fn ($u) => $u
                ->where('name', 'like', '%'.$request->string('search').'%')
                ->orWhere('phone', 'like', '%'.$request->string('search').'%')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->string('source')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('created_at', $request->date('date')))
            ->latest('id')
            ->paginate((int) setting('admin.per_page'))
            ->withQueryString();

        return view('admin.finance.transactions', [
            'transactions' => $transactions,
            'types' => TransactionType::options(),
            'sources' => TransactionSource::options(),
        ]);
    }
}
