<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{AuctionParticipant, WalletEntry, WalletRequest};
use App\Services\WalletService;
use Illuminate\Http\{JsonResponse, Request};

/** The member's wallet in the app: the same as the website's wallet page. */
class WalletController extends Controller
{
    public function __construct(private WalletService $wallets) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->member($request);
        $wallet = $this->wallets->wallet($user);

        return response()->json([
            'balance' => (float) $wallet->balance, 'available' => $wallet->available(), 'held' => (float) $wallet->held,
            'bank_details' => (string) config('wallet.bank_details'),
            'test_topups' => WalletService::testTopupsAllowed(),
            'limits' => ['min_topup' => (float) config('wallet.min_topup'), 'max_topup' => (float) config('wallet.max_topup'), 'min_withdrawal' => (float) config('wallet.min_withdrawal')],
            'deposits' => AuctionParticipant::with('auction.listing')->where('user_id', $user->id)
                ->whereIn('status', [AuctionParticipant::HELD, AuctionParticipant::DISPUTED])->latest('id')->get()
                ->map(fn ($d) => ['listing_id' => $d->auction?->market_listing_id, 'title' => $d->auction?->listing?->title, 'amount' => (float) $d->deposit,
                    'status' => $d->status, 'label' => $d->status === AuctionParticipant::DISPUTED ? __('البائع لغى الطلب، الإدارة عم تراجع') : $d->auction?->statusLabel()]),
            'requests' => WalletRequest::where('user_id', $user->id)->latest('id')->limit(20)->get()->map(fn (WalletRequest $r) => [
                'id' => $r->id, 'type' => $r->type, 'type_label' => $r->typeLabel(), 'amount' => (float) $r->amount,
                'status' => $r->status, 'status_label' => $r->statusLabel(), 'note' => $r->admin_note, 'created_at' => $r->created_at?->toIso8601String()]),
            'entries' => WalletEntry::where('user_id', $user->id)->latest('id')->limit(50)->get()->map(fn (WalletEntry $e) => [
                'amount' => (float) $e->amount, 'kind' => $e->kind, 'label' => $e->kindLabel(), 'description' => $e->description,
                'created_at' => $e->created_at?->toIso8601String()]),
        ]);
    }

    public function topup(Request $request): JsonResponse
    {
        $this->wallets->requestTopup($this->member($request), $request->all());

        return $this->answer($request, __('وصلنا طلب الشحن ✅ بس نتأكد من الحوالة بينضاف المبلغ لرصيدك.'), 201);
    }

    public function testTopup(Request $request): JsonResponse
    {
        $user = $this->member($request);
        $request->validate(['amount' => ['required', 'numeric', 'min:'.config('wallet.min_topup'), 'max:'.config('wallet.max_topup')]]);
        $this->wallets->testTopup($user, (float) $request->input('amount'));

        return $this->answer($request, __('انضاف رصيد تجريبي ✅ (مش فلوس حقيقية، بس عالتجريبي).'), 201);
    }

    public function withdraw(Request $request): JsonResponse
    {
        $this->wallets->requestWithdrawal($this->member($request), $request->all());

        return $this->answer($request, __('وصلنا طلب السحب ✅ المبلغ محجوز لحد ما نبعتلك ياه.'), 201);
    }

    public function cancel(Request $request, WalletRequest $walletRequest): JsonResponse
    {
        $this->wallets->cancelRequest($this->member($request), $walletRequest);

        return $this->answer($request, __('انلغى الطلب.'));
    }

    private function answer(Request $request, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'wallet' => $this->show($request)->getData(true)], $status);
    }

    private function member(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->is_active && $user->earnsPoints(), 403, __('المحفظة لحسابات العملاء والمروّجين.'));

        return $user;
    }
}
