@extends('promoters.layout')
@section('title', __('محفظتي · المتجر الحر'))
@section('content')
<style>{!! file_get_contents(public_path('market.css')) !!}</style>
@include('market.nav')
<section class="wallet-summary">
    <div><small>{{ __('رصيدك') }}</small><strong>{{ \App\Models\Auction::money($wallet->balance) }}</strong></div>
    <div><small>{{ __('متاح للاستعمال') }}</small><strong>{{ \App\Models\Auction::money($wallet->available()) }}</strong></div>
    <div><small>{{ __('محجوز') }}</small><strong>{{ \App\Models\Auction::money($wallet->held) }}</strong><span>{{ __('تأمينات مزادات وطلبات سحب') }}</span></div>
</section>
<p class="market-lead">{{ __('المحفظة للمزادات: بتشحنها، وبينحجز منها تأمين لما تدخل مزاد، وبيرجع إذا ما ربحت. بتقدر تسحب المتاح بأي وقت.') }}</p>

@if($deposits->isNotEmpty())
<section class="panel"><h2>{{ __('تأمينات محجوزة') }}</h2><ul class="wallet-list">
@foreach($deposits as $deposit)<li><span><a href="{{ $deposit->auction?->listing?->url() }}">{{ $deposit->auction?->listing?->title }}</a><small>{{ $deposit->status === 'disputed' ? __('البائع لغى الطلب، الإدارة عم تراجع') : $deposit->auction?->statusLabel() }}</small></span><b>{{ \App\Models\Auction::money($deposit->deposit) }}</b></li>@endforeach
</ul></section>
@endif

<div class="wallet-forms">
<form class="panel stack" method="post" action="{{ route('market.wallet.topup') }}">@csrf
    <h2>💳 {{ __('اشحن رصيدك') }}</h2>
    @if(config('wallet.bank_details'))<div class="wallet-bank"><small>{{ __('حوّل على حساب أوزمان:') }}</small><pre>{{ config('wallet.bank_details') }}</pre></div>@else<p class="notice">{{ __('تفاصيل حساب الشحن رح تنزل هون قريباً.') }}</p>@endif
    <label>{{ __('المبلغ (₪)') }}<input name="amount" type="number" min="{{ config('wallet.min_topup') }}" max="{{ config('wallet.max_topup') }}" step="1" required inputmode="numeric" value="{{ old('amount') }}"></label>
    <label>{{ __('رقم الحوالة أو اسم المحوّل') }}<input name="reference" maxlength="120" required value="{{ old('reference') }}"></label>
    <button class="button" type="submit">{{ __('بعت طلب الشحن') }}</button>
    <small>{{ __('بس نتأكد إنه الحوالة وصلت بينضاف المبلغ لرصيدك.') }}</small>
</form>
@if($testTopups)
<form class="panel stack wallet-test" method="post" action="{{ route('market.wallet.test-topup') }}">@csrf
    <h2>🧪 {{ __('شحن تجريبي') }}</h2><p>{{ __('بالنسخة التجريبية بس: رصيد وهمي للتجربة.') }}</p>
    <input type="hidden" name="amount" value="200"><button class="button outline" type="submit">{{ __('ضيف 200 ₪ تجريبي') }}</button>
</form>
@endif
<form class="panel stack" method="post" action="{{ route('market.wallet.withdraw') }}">@csrf
    <h2>🏦 {{ __('اسحب رصيدك') }}</h2>
    <label>{{ __('المبلغ (₪)') }}<input name="amount" type="number" min="{{ config('wallet.min_withdrawal') }}" max="{{ max(config('wallet.min_withdrawal'), floor($wallet->available())) }}" step="1" required inputmode="numeric"></label>
    <label>{{ __('وين نبعتلك') }}<textarea name="details" rows="2" maxlength="500" required placeholder="{{ __('اسم صاحب الحساب، البنك ورقم الحساب أو رقم المحفظة') }}">{{ old('details') }}</textarea></label>
    <button class="button outline" type="submit">{{ __('بعت طلب السحب') }}</button>
</form>
</div>

@if($requests->isNotEmpty())
<section class="panel"><h2>{{ __('طلباتك') }}</h2><ul class="wallet-list">
@foreach($requests as $item)<li><span>{{ $item->typeLabel() }} · {{ $item->statusLabel() }}<small>{{ $item->created_at->diffForHumans() }}@if($item->admin_note) · {{ $item->admin_note }}@endif</small></span><b>{{ \App\Models\Auction::money($item->amount) }}</b>@if($item->status === 'pending')<form method="post" action="{{ route('market.wallet.cancel', $item) }}">@csrf @method('PATCH')<button class="text-link" type="submit">{{ __('إلغاء') }}</button></form>@endif</li>@endforeach
</ul></section>
@endif

<section class="panel"><h2>{{ __('حركات الرصيد') }}</h2>
@if($entries->isEmpty())<p class="quiet-empty">{{ __('لسا ما في حركات.') }}</p>@else<ul class="wallet-list">
@foreach($entries as $entry)<li><span>{{ $entry->kindLabel() }}<small>{{ $entry->description }} · {{ $entry->created_at->diffForHumans() }}</small></span><b @class(['is-in' => $entry->amount > 0, 'is-out' => $entry->amount < 0])>{{ $entry->amount > 0 ? '+' : '' }}{{ \App\Models\Auction::money($entry->amount) }}</b></li>@endforeach
</ul>@endif
</section>
@endsection
