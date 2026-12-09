<?php

namespace App\Services;

use App\Models\{User, Wallet, WalletEntry, WalletRequest};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member's money with Ozman. Every change happens inside a transaction with the wallet row locked, so two
 * requests at once (two bids, a bid and a withdrawal) can't spend the same shekel twice. Money in comes from a
 * top-up (a bank transfer the admin confirms, a payment provider once one is connected, or a test top-up off
 * production); money out is a withdrawal the admin pays. `held` is money the member can't use for now: auction
 * deposits and withdrawals waiting to be paid.
 */
class WalletService
{
    public function wallet(User|int $user): Wallet
    {
        return Wallet::firstOrCreate(['user_id' => $user instanceof User ? $user->id : $user]);
    }

    /** Run [$work] with the member's wallet locked. Must be called inside DB::transaction. */
    public function locked(int $userId): Wallet
    {
        Wallet::query()->insertOrIgnore(['user_id' => $userId, 'balance' => 0, 'held' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Wallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
    }

    // ---- Holds (auction deposits) ----

    /** Puts [$amount] on hold, or says how much more the member needs to charge. Inside a transaction. */
    public function hold(int $userId, float $amount): void
    {
        $wallet = $this->locked($userId);
        if ($wallet->available() + 0.0001 < $amount) {
            throw ValidationException::withMessages(['wallet' => __('رصيدك المتاح :available وبدك :amount. اشحن :missing وارجع.', [
                'available' => self::money($wallet->available()), 'amount' => self::money($amount),
                'missing' => self::money($amount - $wallet->available())])]);
        }
        $wallet->update(['held' => round((float) $wallet->held + $amount, 2)]);
    }

    /** Gives back money that was on hold. Inside a transaction. */
    public function release(int $userId, float $amount): void
    {
        $wallet = $this->locked($userId);
        $wallet->update(['held' => max(0, round((float) $wallet->held - $amount, 2))]);
    }

    /** Takes money that was on hold out of the wallet for good. Inside a transaction. */
    public function takeHeld(int $userId, float $amount, string $kind, string $description, ?string $refType = null, ?int $refId = null, ?int $by = null): WalletEntry
    {
        $wallet = $this->locked($userId);
        $wallet->update(['held' => max(0, round((float) $wallet->held - $amount, 2)), 'balance' => round((float) $wallet->balance - $amount, 2)]);

        return $this->entry($wallet, -$amount, $kind, $description, $refType, $refId, $by);
    }

    /** Adds money to a wallet. Inside a transaction. */
    public function credit(int $userId, float $amount, string $kind, string $description, ?string $refType = null, ?int $refId = null, ?int $by = null): WalletEntry
    {
        $wallet = $this->locked($userId);
        $wallet->update(['balance' => round((float) $wallet->balance + $amount, 2)]);

        return $this->entry($wallet, $amount, $kind, $description, $refType, $refId, $by);
    }

    // ---- Top-ups ----

    /** The member says they transferred money to Ozman's account; the admin confirms it arrived. */
    public function requestTopup(User $user, array $input): WalletRequest
    {
        $data = validator($input, [
            'amount' => ['required', 'numeric', 'min:'.config('wallet.min_topup'), 'max:'.config('wallet.max_topup')],
            'reference' => ['required', 'string', 'min:3', 'max:120'],
        ], ['reference.required' => __('اكتب رقم الحوالة أو اسم المحوّل عشان نلاقي الحوالة.')])->validate();
        $this->tooManyPending($user, 'topup');

        return WalletRequest::create(['user_id' => $user->id, 'type' => 'topup', 'amount' => round((float) $data['amount'], 2),
            'method' => 'bank_transfer', 'reference' => trim($data['reference']), 'status' => WalletRequest::PENDING]);
    }

    /** Off production only: money appears at once, to try auctions without a real transfer. */
    public function testTopup(User $user, float $amount): WalletRequest
    {
        abort_unless(self::testTopupsAllowed(), 404);
        $amount = round(max((float) config('wallet.min_topup'), min($amount, (float) config('wallet.max_topup'))), 2);

        return DB::transaction(function () use ($user, $amount) {
            $request = WalletRequest::create(['user_id' => $user->id, 'type' => 'topup', 'amount' => $amount, 'method' => 'test',
                'reference' => 'test', 'status' => WalletRequest::APPROVED, 'handled_at' => now()]);
            $this->credit($user->id, $amount, 'topup', __('شحن تجريبي (مش فلوس حقيقية)'), 'wallet_request', $request->id);

            return $request;
        });
    }

    /**
     * For a payment provider's confirmed payment (its webhook, once one is connected). The provider's transaction id
     * is unique, so the same payment reported twice is credited once.
     */
    public function gatewayTopup(User $user, float $amount, string $gatewayRef): WalletRequest
    {
        return DB::transaction(function () use ($user, $amount, $gatewayRef) {
            $existing = WalletRequest::query()->where('gateway_ref', $gatewayRef)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $request = WalletRequest::create(['user_id' => $user->id, 'type' => 'topup', 'amount' => round($amount, 2), 'method' => 'gateway',
                'reference' => $gatewayRef, 'gateway_ref' => $gatewayRef, 'status' => WalletRequest::APPROVED, 'handled_at' => now()]);
            $this->credit($user->id, round($amount, 2), 'topup', __('شحن بالبطاقة'), 'wallet_request', $request->id);

            return $request;
        });
    }

    // ---- Withdrawals ----

    /** The member asks for their money back; it's on hold until the admin sends it. */
    public function requestWithdrawal(User $user, array $input): WalletRequest
    {
        $data = validator($input, [
            'amount' => ['required', 'numeric', 'min:'.config('wallet.min_withdrawal'), 'max:1000000'],
            'details' => ['required', 'string', 'min:6', 'max:500'],
        ], ['details.required' => __('اكتب وين نبعتلك المصاري: اسم صاحب الحساب ورقم الحساب أو المحفظة.')])->validate();
        $this->tooManyPending($user, 'withdraw');
        $amount = round((float) $data['amount'], 2);

        return DB::transaction(function () use ($user, $amount, $data) {
            $this->hold($user->id, $amount);

            return WalletRequest::create(['user_id' => $user->id, 'type' => 'withdraw', 'amount' => $amount, 'method' => 'bank_transfer',
                'details' => trim($data['details']), 'status' => WalletRequest::PENDING]);
        });
    }

    /** The member cancels their own request while it's still waiting. */
    public function cancelRequest(User $user, WalletRequest $request): WalletRequest
    {
        abort_unless((int) $request->user_id === (int) $user->id, 403);

        return $this->close($request, WalletRequest::CANCELLED, null, null);
    }

    // ---- The admin ----

    public function approve(WalletRequest $request, User $admin, ?string $note = null): WalletRequest
    {
        return $this->close($request, WalletRequest::APPROVED, $admin, $note);
    }

    public function reject(WalletRequest $request, User $admin, ?string $note = null): WalletRequest
    {
        return $this->close($request, WalletRequest::REJECTED, $admin, $note);
    }

    private function close(WalletRequest $request, string $status, ?User $admin, ?string $note): WalletRequest
    {
        $error = DB::transaction(function () use ($request, $status, $admin, $note) {
            $request = WalletRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== WalletRequest::PENDING) {
                return __('الطلب انعالج من قبل.');
            }
            $amount = (float) $request->amount;
            if ($request->type === 'topup' && $status === WalletRequest::APPROVED) {
                $this->credit($request->user_id, $amount, 'topup', __('شحن بحوالة (:ref)', ['ref' => $request->reference]), 'wallet_request', $request->id, $admin?->id);
            } elseif ($request->type === 'withdraw' && $status === WalletRequest::APPROVED) {
                $this->takeHeld($request->user_id, $amount, 'withdrawal', __('سحب رصيد'), 'wallet_request', $request->id, $admin?->id);
            } elseif ($request->type === 'withdraw') {
                $this->release($request->user_id, $amount);
            }
            $request->update(['status' => $status, 'handled_by' => $admin?->id, 'handled_at' => now(), 'admin_note' => $note ? mb_substr($note, 0, 500) : null]);

            return null;
        });
        if ($error) {
            throw ValidationException::withMessages(['request' => $error]);
        }

        return $request->fresh();
    }

    private function tooManyPending(User $user, string $type): void
    {
        if (WalletRequest::where('user_id', $user->id)->where('type', $type)->where('status', WalletRequest::PENDING)->count() >= 3) {
            throw ValidationException::withMessages(['amount' => __('عندك 3 طلبات لسا بتستنى. استنى لحد ما ننهيهم.')]);
        }
    }

    private function entry(Wallet $wallet, float $amount, string $kind, string $description, ?string $refType, ?int $refId, ?int $by): WalletEntry
    {
        return WalletEntry::create(['user_id' => $wallet->user_id, 'amount' => round($amount, 2), 'balance_after' => $wallet->balance,
            'kind' => $kind, 'description' => mb_substr($description, 0, 255), 'reference_type' => $refType, 'reference_id' => $refId, 'created_by' => $by]);
    }

    public static function testTopupsAllowed(): bool
    {
        return ! app()->environment('production') && (bool) config('wallet.test_topups', true);
    }

    public static function money(float|string|null $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.').' ₪';
    }
}
