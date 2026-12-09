@extends('promoters.layout')
@section('title', __('محافظ الأعضاء'))
@section('content')
<style>{!! file_get_contents(public_path('market.css')) !!}</style>
<div class="section-heading page-heading"><div><span class="eyebrow">{{ __('إدارة أوزمان') }}</span><h1>{{ __('محافظ الأعضاء والمزادات') }}</h1><p>{{ __('أكّد الشحن بس لما تشوف الحوالة بالحساب. السحب: ابعت المبلغ أول وبعدين اكبس "انبعت".') }}</p></div><a class="button outline" href="{{ route('market.admin') }}">{{ __('إدارة المتجر الحر') }}</a></div>
<div class="reach-stats market-stats">
    <div><strong>{{ \App\Models\Auction::money($totals['balance']) }}</strong><span>{{ __('مجموع أرصدة الأعضاء') }}</span></div>
    <div><strong>{{ \App\Models\Auction::money($totals['held']) }}</strong><span>{{ __('منها محجوز') }}</span></div>
    <div><strong>{{ $totals['pending_topups'] }}</strong><span>{{ __('شحن بستنى') }}</span></div>
    <div><strong>{{ $totals['pending_withdrawals'] }}</strong><span>{{ __('سحب بستنى') }}</span></div>
</div>

@if($disputes->isNotEmpty())
<section class="panel"><h2>⚖️ {{ __('تأمينات مزادات بدها قرار') }}</h2><p class="market-lead">{{ __('البائع لغى طلب المزاد. اسأل الطرفين: إذا المشتري ما دفع، التأمين للبائع؛ غير هيك بيرجع للمشتري.') }}</p>
<div class="market-rows">@foreach($disputes as $d)
<article class="market-row"><div class="market-row-body"><h3><a href="{{ $d->auction?->listing?->url() }}">{{ $d->auction?->listing?->title }}</a></h3>
<p>{{ __('المشتري') }}: {{ $d->user?->name }} <span dir="ltr">{{ $d->user?->phone }}</span> · {{ __('البائع') }}: {{ $d->auction?->seller?->name }} <span dir="ltr">{{ $d->auction?->seller?->phone }}</span></p>
<p><b>{{ \App\Models\Auction::money($d->deposit) }}</b> · {{ __('السعر النهائي') }} {{ \App\Models\Auction::money($d->auction?->final_price) }}</p></div>
<div class="market-row-actions">
<form method="post" action="{{ route('market.admin.wallets.resolve', $d) }}" onsubmit="return confirm('{{ __('التأمين للبائع؟') }}')">@csrf @method('PATCH')<input type="hidden" name="to" value="seller"><button class="button small outline" type="submit">{{ __('للبائع') }}</button></form>
<form method="post" action="{{ route('market.admin.wallets.resolve', $d) }}">@csrf @method('PATCH')<input type="hidden" name="to" value="buyer"><button class="button small" type="submit">{{ __('رجّعه للمشتري') }}</button></form>
</div></article>@endforeach</div></section>
@endif

<div class="segmented">@foreach(['pending' => 'بتستنى', 'approved' => 'تمت', 'rejected' => 'مرفوضة', 'cancelled' => 'ملغية'] as $key => $label)<a href="{{ route('market.admin.wallets', ['status' => $key]) }}" @class(['is-current' => $status === $key])>{{ __($label) }}</a>@endforeach</div>
<div class="market-rows">
@forelse($requests as $item)
<article class="market-row"><div class="market-row-body">
    <h3>{{ $item->type === 'topup' ? '💳 '.__('شحن') : '🏦 '.__('سحب') }} · {{ \App\Models\Auction::money($item->amount) }} @if($item->method === 'test')<span class="market-status">{{ __('تجريبي') }}</span>@endif</h3>
    <p>{{ $item->user?->name }} <span dir="ltr">{{ '@'.$item->user?->username }} · {{ $item->user?->email }} · {{ $item->user?->phone }}</span> · {{ $item->created_at->diffForHumans() }}</p>
    @if($item->reference)<p>{{ __('رقم الحوالة / المحوّل') }}: <b dir="auto">{{ $item->reference }}</b></p>@endif
    @if($item->details)<p>{{ __('ابعتله على') }}: <b dir="auto">{{ $item->details }}</b></p>@endif
    @if($item->admin_note)<p class="market-meta">{{ $item->admin_note }}</p>@endif
</div>
@if($item->status === 'pending')<div class="market-row-actions">
    <form method="post" action="{{ route('market.admin.wallets.decide', $item) }}" onsubmit="return confirm('{{ $item->type === 'topup' ? __('الحوالة وصلت؟ بينضاف المبلغ لرصيده.') : __('بعتله المبلغ؟') }}')">@csrf @method('PATCH')<input type="hidden" name="action" value="approve"><button class="button small" type="submit">{{ $item->type === 'topup' ? __('الحوالة وصلت') : __('انبعت') }}</button></form>
    <form method="post" action="{{ route('market.admin.wallets.decide', $item) }}">@csrf @method('PATCH')<input type="hidden" name="action" value="reject"><input name="note" maxlength="500" placeholder="{{ __('السبب (اختياري)') }}"><button class="text-link danger" type="submit">{{ __('رفض') }}</button></form>
</div>@endif
</article>
@empty<p class="quiet-empty">{{ __('ما في طلبات.') }}</p>@endforelse
</div>
@include('promoters.pagination', ['items' => $requests])
@endsection
