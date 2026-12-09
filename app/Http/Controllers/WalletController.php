<?php

namespace App\Http\Controllers;

use App\Models\{AuctionParticipant, WalletEntry, WalletRequest};
use App\Services\WalletService;
use Illuminate\Http\Request;

/** The member's wallet on the website: balance, history, top-up and withdrawal requests. */
class WalletController extends Controller
{
    public function __construct(private WalletService $wallets) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $this->member($request);

        return response()->view('wallet.index', [
            'wallet' => $this->wallets->wallet($user),
            'entries' => WalletEntry::where('user_id', $user->id)->latest('id')->limit(50)->get(),
            'requests' => WalletRequest::where('user_id', $user->id)->latest('id')->limit(20)->get(),
            'deposits' => AuctionParticipant::with('auction.listing')->where('user_id', $user->id)
                ->whereIn('status', [AuctionParticipant::HELD, AuctionParticipant::DISPUTED])->latest('id')->get(),
            'testTopups' => WalletService::testTopupsAllowed(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function topup(Request $request)
    {
        $this->member($request);
        $this->wallets->requestTopup($request->user(), $request->all());

        return back()->with('status', __('وصلنا طلب الشحن ✅ بس نتأكد من الحوالة بينضاف المبلغ لرصيدك.'));
    }

    public function testTopup(Request $request)
    {
        $this->member($request);
        $request->validate(['amount' => ['required', 'numeric', 'min:'.config('wallet.min_topup'), 'max:'.config('wallet.max_topup')]]);
        $this->wallets->testTopup($request->user(), (float) $request->input('amount'));

        return back()->with('status', __('انضاف رصيد تجريبي ✅ (مش فلوس حقيقية، بس عالتجريبي).'));
    }

    public function withdraw(Request $request)
    {
        $this->member($request);
        $this->wallets->requestWithdrawal($request->user(), $request->all());

        return back()->with('status', __('وصلنا طلب السحب ✅ المبلغ محجوز لحد ما نبعتلك ياه.'));
    }

    public function cancel(Request $request, WalletRequest $walletRequest)
    {
        $this->member($request);
        $this->wallets->cancelRequest($request->user(), $walletRequest);

        return back()->with('status', __('انلغى الطلب.'));
    }

    private function member(Request $request): void
    {
        abort_unless($request->user()?->is_active && $request->user()->earnsPoints(), 403, __('المحفظة لحسابات العملاء والمروّجين.'));
    }
}
