<?php

namespace App\Http\Controllers;

use App\Models\{AuctionParticipant, Wallet, WalletRequest};
use App\Services\{AuctionService, WalletService};
use Illuminate\Http\Request;

/** The admin: confirms top-ups (the transfer arrived), pays withdrawals, and decides disputed auction deposits. */
class WalletAdminController extends Controller
{
    public function index(Request $request)
    {
        $this->admin($request);
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected', 'cancelled'], true) ? $request->query('status') : 'pending';

        return response()->view('wallet.admin', [
            'status' => $status,
            'requests' => WalletRequest::with('user:id,name,username,email,phone')->where('status', $status)->latest('id')->paginate(40)->withQueryString(),
            'disputes' => AuctionParticipant::with(['user:id,name,username,phone', 'auction.listing', 'auction.seller:id,name,phone'])
                ->where('status', AuctionParticipant::DISPUTED)->latest('id')->get(),
            'totals' => [
                'balance' => (float) Wallet::sum('balance'), 'held' => (float) Wallet::sum('held'),
                'pending_topups' => WalletRequest::where('status', 'pending')->where('type', 'topup')->count(),
                'pending_withdrawals' => WalletRequest::where('status', 'pending')->where('type', 'withdraw')->count(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, WalletRequest $walletRequest, WalletService $wallets)
    {
        $this->admin($request);
        $data = $request->validate(['action' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:500']]);
        $data['action'] === 'approve'
            ? $wallets->approve($walletRequest, $request->user(), $data['note'] ?? null)
            : $wallets->reject($walletRequest, $request->user(), $data['note'] ?? null);

        return back()->with('status', __('تم.'));
    }

    public function resolve(Request $request, AuctionParticipant $participant, AuctionService $auctions)
    {
        $this->admin($request);
        $auctions->resolve($request->user(), $participant, $request->validate(['to' => ['required', 'in:seller,buyer']])['to']);

        return back()->with('status', __('انحسم التأمين.'));
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()?->is_active && $request->user()->isSuperAdmin(), 403);
    }
}
