<?php

namespace App\Http\Controllers;

use App\Models\FrontOrder;
use App\Models\Product;
use App\Models\PushDevice;
use App\Models\RestaurantDeliveryOffer;
use App\Models\RestaurantDriver;
use App\Models\RestaurantTable;
use App\Models\Shop;
use App\Models\VisitorRegistration;
use App\Rules\ValidPhoneNumber;
use App\Services\FirebaseMessagingService;
use App\Services\WebPushService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class RestaurantController extends Controller
{
    use \App\Http\Controllers\Concerns\TakesShopCoupons;

    /** Kitchen order: orders that still need work come first (new, cooking, ready), finished ones after. */
    private const ACTIVE_FIRST = "CASE status WHEN 'new' THEN 0 WHEN 'preparing' THEN 1 WHEN 'ready' THEN 2 WHEN 'out_for_delivery' THEN 3 ELSE 4 END";

    public function dashboard(Request $request, Shop $shop): View
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant', 404);

        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');
        $period = (string) $request->query('period', 'today');
        $allowedStatuses = ['new', 'preparing', 'ready', 'out_for_delivery', 'completed', 'cancelled'];
        $allowedTypes = ['dine_in', 'delivery', 'pickup'];
        $allowedPeriods = ['today', 'week', 'month', 'all'];
        if (! in_array($period, $allowedPeriods, true)) {
            $period = 'today';
        }
        $ordersQuery = FrontOrder::with('restaurantTable', 'restaurantDriver.user')->where('shop_id', $shop->id)->whereNotNull('order_type');
        $periodOrdersQuery = $this->filterOrdersByPeriod(clone $ordersQuery, $period);
        $latestOrderId = (int) ((clone $periodOrdersQuery)->max('id') ?? 0);
        $stats = [
            'orders' => (clone $periodOrdersQuery)->count(),
            'new' => (clone $periodOrdersQuery)->where('status', 'new')->count(),
            'preparing' => (clone $periodOrdersQuery)->where('status', 'preparing')->count(),
            'ready' => (clone $periodOrdersQuery)->where('status', 'ready')->count(),
            'sales_total' => (float) (clone $periodOrdersQuery)->where('status', 'completed')->sum('total'),
        ];

        return view('admin.restaurant.dashboard', [
            'shop' => $shop,
            'orders' => $this->filterOrdersByPeriod($ordersQuery, $period)
                ->when(in_array($status, $allowedStatuses, true), fn($query) => $query->where('status', $status))
                ->when(in_array($type, $allowedTypes, true), fn($query) => $query->where('order_type', $type))
                ->orderByRaw(self::ACTIVE_FIRST)->latest()->paginate(50)->withQueryString(),
            'stats' => $stats,
            'selectedStatus' => $status,
            'selectedType' => $type,
            'selectedPeriod' => $period,
            'selectedPeriodLabel' => [
                'today' => 'طلبات اليوم',
                'week' => 'طلبات هذا الأسبوع',
                'month' => 'طلبات هذا الشهر',
                'all' => 'كل الطلبات',
            ][$period],
            'latestOrderId' => $latestOrderId,
        ]);
    }

    public function customers(Request $request, Shop $shop): View
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant', 404);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $search = trim($validated['search'] ?? '');
        $query = VisitorRegistration::query()->where('shop_id', $shop->id)->where('type', 'customer');

        return view('admin.restaurant.customers', [
            'shop' => $shop,
            'search' => $search,
            'customersCount' => (clone $query)->count(),
            'customers' => $query->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('residence_address', 'like', "%{$search}%");
                });
            })->latest()->orderByDesc('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function tables(Request $request, Shop $shop): View
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant', 404);

        return view('admin.restaurant.tables', [
            'shop' => $shop,
            'tables' => $shop->restaurantTables()->latest()->get(),
        ]);
    }

    public function showOrder(Request $request, Shop $shop, FrontOrder $order): View
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant' && (int) $order->shop_id === (int) $shop->id, 404);

        return view('admin.restaurant.order', [
            'shop' => $shop,
            'order' => $order->load('restaurantTable', 'restaurantDriver.user'),
        ]);
    }

    public function ordersFeed(Request $request, Shop $shop): JsonResponse
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant', 404);

        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');
        $period = (string) $request->query('period', 'today');
        $allowedStatuses = ['new', 'preparing', 'ready', 'out_for_delivery', 'completed', 'cancelled'];
        $allowedTypes = ['dine_in', 'delivery', 'pickup'];
        $allowedPeriods = ['today', 'week', 'month', 'all'];
        if (! in_array($period, $allowedPeriods, true)) {
            $period = 'today';
        }
        $ordersQuery = FrontOrder::with('restaurantTable', 'restaurantDriver.user')
            ->where('shop_id', $shop->id)
            ->whereNotNull('order_type');
        $periodOrdersQuery = $this->filterOrdersByPeriod(clone $ordersQuery, $period);
        $orders = $this->filterOrdersByPeriod($ordersQuery, $period)
            ->when(in_array($status, $allowedStatuses, true), fn($query) => $query->where('status', $status))
            ->when(in_array($type, $allowedTypes, true), fn($query) => $query->where('order_type', $type))
            ->orderByRaw(self::ACTIVE_FIRST)
            ->latest()
            ->limit(50)
            ->get();
        $stats = [
            'orders' => (clone $periodOrdersQuery)->count(),
            'new' => (clone $periodOrdersQuery)->where('status', 'new')->count(),
            'preparing' => (clone $periodOrdersQuery)->where('status', 'preparing')->count(),
            'ready' => (clone $periodOrdersQuery)->where('status', 'ready')->count(),
            'sales_total' => (float) (clone $periodOrdersQuery)->where('status', 'completed')->sum('total'),
        ];
        $latestOrder = (clone $periodOrdersQuery)
            ->latest('id')
            ->first(['id', 'order_number', 'customer_name', 'order_type']);

        return response()->json([
            'latest_id' => (int) ($latestOrder?->id ?? 0),
            'latest_order' => $latestOrder ? [
                'id' => (int) $latestOrder->id,
                'number' => $latestOrder->order_number,
                'customer' => $latestOrder->customer_name,
                'type' => $latestOrder->order_type,
            ] : null,
            'stats' => $stats,
            'html' => view('admin.restaurant.partials.order_list_rows', [
                'orders' => $orders,
                'shop' => $shop,
            ])->render(),
        ]);
    }

    public function availability(Request $request, Shop $shop): RedirectResponse
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant', 404);

        $data = $request->validate([
            'is_accepting_orders' => ['required', 'boolean'],
        ]);

        $isAcceptingOrders = (bool) $data['is_accepting_orders'];
        $shop->update(['is_accepting_orders' => $isAcceptingOrders]);

        return back()->with(
            'status',
            $isAcceptingOrders
                ? 'تم فتح المطعم، ويمكن للعملاء إرسال طلبات جديدة الآن.'
                : 'تم إغلاق المطعم، وتم إيقاف استقبال الطلبات الجديدة.'
        );
    }

    public function storeTable(Request $request, Shop $shop): RedirectResponse
    {
        $this->authorizeShop($request, $shop);
        abort_unless($shop->catalog_type === 'restaurant', 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('restaurant_tables', 'name')->where('shop_id', $shop->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        abort_if($shop->restaurantTables()->count() >= 500, 422, 'تم الوصول للحد الأقصى لعدد الطاولات.');
        $data['code'] = Str::lower(Str::random(32));
        $data['is_active'] = true;
        $shop->restaurantTables()->create($data);
        return back()->with('status', 'تمت إضافة الطاولة وإنشاء QR خاص بها.');
    }

    public function destroyTable(Request $request, RestaurantTable $table): RedirectResponse
    {
        $this->authorizeShop($request, $table->shop);
        $table->delete();
        return back()->with('status', 'تم حذف الطاولة.');
    }

    public function tableQr(RestaurantTable $table): Response
    {
        abort_unless($table->is_active && $table->shop?->catalog_type === 'restaurant', 404);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(500, 2), new SvgImageBackEnd())))
            ->writeString(route('restaurant.table', [$table->shop, $table->code]));
        return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function menu(Shop $shop, ?string $tableCode = null): View
    {
        abort_unless($shop->is_active && $shop->catalog_type === 'restaurant', 404);
        $shop->loadMissing('social');
        $table = $tableCode ? $shop->restaurantTables()->where('code', $tableCode)->where('is_active', true)->firstOrFail() : null;
        $hasActiveStories = $shop->stories()->where('expires_at', '>', now())->exists();
        $displayItems = $shop->advertisements()
            ->where('is_active', true)
            ->whereNotNull('media')
            ->where('media', '!=', '')
            ->orderBy('sort_order')
            ->latest()
            ->get();
        $displayItems = $shop->activeScreens->where('placement', '!=', 'bottom')->toBase()->concat($displayItems);
        $ozmanLogo = Shop::query()
            ->where('slug', 'ozman')
            ->where('is_active', true)
            ->value('logo');
        $categories = $shop->categories()->where('is_active', true)->orderBy('name')->get();
        $products = Product::with('category')
            ->where('shop_id', $shop->id)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('category_id')
                    ->orWhereHas('category', fn($categoryQuery) => $categoryQuery->where('is_active', true));
            })
            ->get();
        // The look the restaurant picked for its page (or the one being previewed); a showcase look gets its chosen meals.
        $template = \App\Support\ShopTemplates::active($shop, request());
        $showcase = $template === 'noir'
            ? \App\Support\ShopTemplates::showcase($shop, $products, (int) config('shop_templates.restaurant.noir.showcase', 4))
            : collect();

        return view('front.restaurant_menu', compact('shop', 'table', 'products', 'categories', 'hasActiveStories', 'displayItems', 'ozmanLogo', 'template', 'showcase'));
    }

    public function storeOrder(Request $request, Shop $shop, FirebaseMessagingService $firebase): JsonResponse
    {
        abort_unless($shop->is_active && $shop->catalog_type === 'restaurant', 404);
        if (! $shop->is_accepting_orders) {
            $message = match (app()->getLocale()) {
                'he' => 'המסעדה סגורה כעת ואינה מקבלת הזמנות חדשות.',
                'en' => 'The restaurant is currently closed and is not accepting new orders.',
                default => 'المطعم مغلق حالياً ولا يستقبل طلبات جديدة.',
            };

            return response()->json(['message' => $message], 409);
        }

        $data = $request->validate([
            'order_type' => ['required', 'in:dine_in,delivery,pickup'],
            'table_code' => ['nullable', 'string', 'max:50'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:60', new ValidPhoneNumber()],
            'customer_address' => ['nullable', 'string', 'max:1000'],
            // The written address is enough for delivery; the GPS pin is optional (in-app browsers often can't share it).
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            // Where a delivery goes, for a restaurant that charges for it: its own town or anywhere else.
            'delivery_zone' => ['nullable', 'string', 'in:local,far'],
            'registration_token' => ['nullable', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'skip_signup_reward' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100'],
            'items.*.size' => ['nullable', 'string', 'max:100'],
            'items.*.addons' => ['nullable', 'array', 'max:30'],
            'items.*.addons.*' => ['string', 'max:100'],
            'items.*.excluded' => ['nullable', 'array', 'max:30'],
            'items.*.excluded.*' => ['string', 'max:100'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'items.*.choices' => ['nullable','array','max:10'],
            'items.*.choices.*.group_id' => ['required','string','max:64'],
            'items.*.choices.*.options' => ['required','array','max:30'],
            'items.*.choices.*.options.*.option_id' => ['required','string','max:64'],
            'items.*.choices.*.options.*.qty' => ['required','integer','min:1','max:20'],
        ]);

        $table = null;
        if (filled($data['table_code'] ?? null)) {
            $table = $shop->restaurantTables()
                ->where('code', $data['table_code'])
                ->where('is_active', true)
                ->firstOrFail();
            $data['order_type'] = 'dine_in';
        } elseif ($data['order_type'] === 'dine_in') {
            return response()->json(['message' => 'امسح QR الطاولة لإرسال طلب من داخل المطعم.'], 422);
        } elseif (!filled($data['customer_phone'] ?? null)) {
            return response()->json(['message' => 'رقم الهاتف مطلوب لطلبات التوصيل والاستلام.'], 422);
        }
        if ($data['order_type'] === 'delivery' && !filled($data['customer_address'] ?? null)) {
            return response()->json(['message' => 'عنوان التوصيل مطلوب.'], 422);
        }

        $products = Product::where('shop_id', $shop->id)->where('is_active', true)
            ->whereIn('id', collect($data['items'])->pluck('product_id'))->get()->keyBy('id');
        $items = [];
        $subtotal = 0;
        $estimatedPreparationMinutes = 0;
        foreach ($data['items'] as $row) {
            $product = $products->get((int) $row['product_id']);
            abort_unless($product, 422, 'إحدى الوجبات غير متاحة.');
            $attributes = $product->catalog_attributes ?? [];
            $preparationMinutes = min(1440, max(0, (int) ($attributes['preparation_time'] ?? 0)));
            $estimatedPreparationMinutes = max($estimatedPreparationMinutes, $preparationMinutes);
            $sizePrices = $this->pricedOptions($attributes['meal_size_prices'] ?? []);
            $addonPrices = $this->pricedOptions($attributes['addon_prices'] ?? []);
            $unit = (float) ($product->discount_price ?: $product->price);
            $size = $row['size'] ?? null;
            abort_if($size && !array_key_exists($size, $sizePrices), 422, 'حجم الوجبة المحدد غير متاح.');
            if ($size && array_key_exists($size, $sizePrices)) $unit = $sizePrices[$size];
            $requestedAddons = collect($row['addons'] ?? [])->unique()->values();
            abort_if($requestedAddons->contains(fn($name) => !array_key_exists($name, $addonPrices)), 422, 'إحدى الإضافات المحددة غير متاحة.');
            $requestedExcluded = collect($row['excluded'] ?? [])->unique()->values();
            $removable = collect($attributes['removable_ingredients'] ?? []);
            abort_if($requestedExcluded->diff($removable)->isNotEmpty(), 422, 'لا يمكن حذف أحد المكونات المحددة.');
            $addons = $requestedAddons;
            $unit += $addons->sum(fn($name) => $addonPrices[$name]);
            $choices = app(\App\Services\MealChoiceService::class)->resolve(app(\App\Services\MealChoiceService::class)->forProduct($product), $row['choices'] ?? []);
            $unit += $choices['extra'];
            $line = round($unit * (int) $row['qty'], 2);
            $subtotal += $line;
            $items[] = [
                'product_id' => $product->id, 'name' => $product->name, 'price' => $unit,
                'qty' => (int) $row['qty'], 'size' => $size, 'addons' => $addons->all(),
                'excluded' => $requestedExcluded->all(),
                'choices' => $choices['groups'],
                'notes' => $row['notes'] ?? null, 'line_total' => $line,
                'preparation_time' => $preparationMinutes ?: null,
            ];
        }

        $coupon = $this->couponForBasket($request, $shop, (float) $subtotal);

        $customerPushToken = $request->session()->get('app_push_token');
        if (! is_string($customerPushToken) || ! PushDevice::query()->where('token', $customerPushToken)->exists()) {
            $customerPushToken = null;
        }

        $orderAttributes = [
            'shop_id' => $shop->id, 'restaurant_table_id' => $table?->id,
            'order_number' => 'RST-' . now()->format('ymd') . '-' . Str::upper(Str::random(6)),
            'customer_name' => $data['customer_name'], 'customer_phone' => $data['customer_phone'] ?? null,
            'customer_address' => $data['customer_address'] ?? null, 'customer_notes' => $data['customer_notes'] ?? null,
            'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null,
            'map_link' => isset($data['latitude'], $data['longitude'])
                ? 'https://www.google.com/maps?q=' . $data['latitude'] . ',' . $data['longitude']
                : null,
            'items' => $items, 'subtotal' => $subtotal, 'total' => $subtotal, 'discount' => 0,
            'order_channel' => 'restaurant', 'order_type' => $data['order_type'],
            'estimated_preparation_minutes' => $estimatedPreparationMinutes ?: null,
            'customer_push_token' => $customerPushToken,
            'payment_status' => 'pending', 'status' => 'new',
        ];
        $order = \App\Services\RestaurantNotificationRewardService::applies($shop)
            ? app(\App\Services\RestaurantNotificationRewardService::class)->checkout($shop, $request, $orderAttributes)
            : app(\App\Services\ShopSignupRewardService::class)->placeOrder($shop, $data['registration_token'] ?? null, $orderAttributes);
        $couponResult = $this->takeCoupon($coupon, $order, $shop, $request);
        // Delivery is charged on top of the meals, after any discount (a discount is on the food, not on the way).
        // The zone is the customer's own choice; an app that doesn't ask yet is read from the written address.
        if ($data['order_type'] === 'delivery' && ($fees = \App\Support\DeliveryFees::for($shop))) {
            $zone = $data['delivery_zone'] ?? \App\Support\DeliveryFees::zoneFromAddress($shop, $data['customer_address'] ?? null);
            $order->forceFill(['delivery_zone' => $zone, 'delivery_fee' => $fees[$zone], 'total' => round((float) $order->total + $fees[$zone], 2)])->save();
        }
        $request->session()->put([
            'restaurant_customer_names.'.$shop->id => $data['customer_name'],
        ]);
        $this->sendNewOrderPush($shop, $order, $firebase);

        return response()->json([
            'ok' => true,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'total' => (float) $order->total,
            'delivery_fee' => (float) $order->delivery_fee,
            ...$couponResult,
            'purchase_wheel' => \App\Http\Controllers\RestaurantPurchaseWheelController::eligible($order) ? [
                'url' => URL::signedRoute('restaurant.purchase-wheel.show', $order),
                'spin_url' => URL::signedRoute('restaurant.purchase-wheel.spin', $order),
            ] : null,
            'estimated_preparation_minutes' => $order->estimated_preparation_minutes,
            'tracking_url' => URL::signedRoute('restaurant.orders.track', $order),
            'tracking' => $this->trackingPayload($order),
            'whatsapp_url' => $this->restaurantWhatsappUrl($shop, $order),
        ]);
    }

    public function track(Request $request, FrontOrder $order): JsonResponse|Response
    {
        abort_unless($order->order_type && $order->shop?->catalog_type === 'restaurant', 404);
        $tracking = $this->trackingPayload($order);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'tracking' => $tracking])
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('front.restaurant_order_tracking', [
            'order' => $order,
            'shop' => $order->shop,
            'tracking' => $tracking,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(
        Request $request,
        FrontOrder $order,
        FirebaseMessagingService $firebase,
        WebPushService $webPush,
    ): JsonResponse|RedirectResponse
    {
        abort_unless($order->shop && $order->order_type, 404);
        $this->authorizeShop($request, $order->shop);
        $data = $request->validate([
            'status' => ['required', 'in:new,preparing,ready,out_for_delivery,completed,cancelled'],
            'estimated_preparation_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'row' => ['nullable', 'in:list'],
        ]);
        // The restaurant owns its orders: it may move an order to any status, including back
        // (a mistaken "ready", a cancelled order that was revived). Only "out for delivery" needs a delivery order.
        abort_if($data['status'] === 'out_for_delivery' && $order->order_type !== 'delivery', 422, 'حالة «خرج للتوصيل» لطلبات التوصيل فقط.');
        if ($data['status'] === 'preparing' && empty($data['estimated_preparation_minutes']) && ! $order->estimated_preparation_minutes) {
            throw ValidationException::withMessages([
                'estimated_preparation_minutes' => 'حدد مدة التجهيز المتوقعة قبل نقل الطلب إلى قيد التحضير.',
            ]);
        }

        $previousStatus = $order->status;
        $previousPreparationMinutes = $order->estimated_preparation_minutes;
        unset($data['row']);
        if ($data['status'] === 'preparing' && ($previousStatus !== 'preparing' || ! $order->preparation_started_at)) {
            $data['preparation_started_at'] = now(); // The countdown starts when the kitchen starts.
        }
        if ($data['status'] === 'ready' && $previousStatus !== 'ready') {
            $data['ready_at'] = now(); // For the real prep time in the analytics.
        }
        if ($data['status'] === 'new') {
            // Back to "new": the kitchen hasn't started, so the countdown and timings restart later.
            $data['preparation_started_at'] = null;
            $data['ready_at'] = null;
        }
        $order->update($data);
        $order->refresh()->load('shop');
        $statusChanged = $previousStatus !== $order->status;
        $preparationTimeChanged = $previousPreparationMinutes !== $order->estimated_preparation_minutes;
        if ($statusChanged || $preparationTimeChanged) {
            $this->sendCustomerStatusPush($order, $firebase, $statusChanged, $preparationTimeChanged);
        }
        if (
            $order->order_type === 'delivery'
            && ! $order->restaurant_driver_id
            && in_array($order->status, ['preparing', 'ready'], true)
            && ($statusChanged || $preparationTimeChanged)
        ) {
            $this->offerDeliveryOrderToDrivers($order, $firebase, $webPush);
        }
        if ($request->expectsJson() && $request->input('row') === 'list') {
            // The dashboard's compact list re-renders just this row.
            return response()->json([
                'status' => $order->status,
                'message' => 'تم حفظ حالة الطلب ومدة التجهيز وإبلاغ العميل.',
                'html' => view('admin.restaurant.partials.order_list_rows', [
                    'orders' => collect([$order->fresh()]),
                    'shop' => $order->shop,
                    'canManageOrders' => true,
                ])->render(),
            ]);
        }
        if ($request->expectsJson()) {
            return response()->json([
                'status' => $order->status,
                'message' => 'تم حفظ حالة الطلب ومدة التجهيز وإبلاغ العميل.',
                'html' => view('admin.restaurant.partials.orders_rows', [
                    'orders' => collect([$order->fresh(['restaurantTable', 'restaurantDriver.user'])]),
                    'drivers' => $order->shop->restaurantDrivers()->with('user')->where('is_active', true)->whereHas('user', fn ($query) => $query->where('is_active', true))->get(),
                    'canManageOrders' => true,
                    'canAssignDrivers' => $request->user()->isSuperAdmin()
                        || $request->user()->canAccessRouteName('restaurant.orders.driver'),
                ])->render(),
            ]);
        }
        return back()->with('status', 'تم حفظ حالة الطلب ومدة التجهيز وإبلاغ العميل.');
    }

    private function offerDeliveryOrderToDrivers(
        FrontOrder $order,
        FirebaseMessagingService $firebase,
        WebPushService $webPush,
    ): void {
        $drivers = RestaurantDriver::query()
            ->with(['user', 'shop'])
            ->where('shop_id', $order->shop_id)
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->get();

        foreach ($drivers as $driver) {
            $offer = RestaurantDeliveryOffer::query()->firstOrCreate(
                ['front_order_id' => $order->id, 'restaurant_driver_id' => $driver->id],
                ['status' => 'offered', 'offered_at' => now()],
            );
            if ($offer->status !== 'offered') {
                continue;
            }

            $title = 'طلب توصيل جديد · '.$order->shop->name;
            $body = "الطلب {$order->order_number} قيد التحضير، والوقت المتوقع {$order->estimated_preparation_minutes} دقيقة. اقبل الطلب أو ارفضه الآن.";
            $url = route('driver.dashboard').'#delivery-offer-'.$offer->id;
            $data = [
                'type' => 'driver_delivery_offer',
                'offer_id' => $offer->id,
                'order_id' => $order->id,
                'shop_id' => $order->shop_id,
                'estimated_preparation_minutes' => $order->estimated_preparation_minutes,
                'notification_tag' => 'driver-offer-'.$order->id,
            ];

            try {
                $tokens = PushDevice::query()->where('user_id', $driver->user_id)->pluck('token');
                if ($tokens->isNotEmpty()) {
                    $firebase->sendToTokens($tokens, $title, $body, $url, $data);
                }
            } catch (Throwable $exception) {
                report($exception);
            }

            try {
                $webPush->sendToDriver($driver, $title, $body, $url, $data);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    private function pricedOptions(array $values): array
    {
        return collect($values)->mapWithKeys(function ($value) {
            [$name, $price] = array_pad(explode(':', (string) $value, 2), 2, null);
            $name = trim($name);
            return $name !== '' && is_numeric($price) ? [$name => max(0, (float) $price)] : [];
        })->all();
    }

    public function restaurantWhatsappUrl(Shop $shop, FrontOrder $order): ?string
    {
        $number = preg_replace('/\D+/', '', (string) ($shop->whatsapp ?: $shop->social?->whatsapp ?: $shop->phone));
        $number = str_starts_with($number, '00') ? substr($number, 2) : $number;

        if (str_starts_with($number, '0')) {
            $countryCode = preg_replace('/\D+/', '', (string) config('services.whatsapp_cloud.default_country_code', '972')) ?: '972';
            $number = $countryCode.ltrim($number, '0');
        }

        if (! $number || strlen($number) < 8) {
            return null;
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode($this->restaurantWhatsappMessage($shop, $order));
    }

    public function restaurantWhatsappMessage(Shop $shop, FrontOrder $order): string
    {
        $type = match ($order->order_type) {
            'delivery' => 'توصيل إلى العنوان',
            'pickup' => 'استلام من المطعم',
            'dine_in' => 'طلب داخل المطعم'.($order->restaurantTable?->name ? ' · طاولة '.$order->restaurantTable->name : ''),
            default => 'طلب جديد',
        };

        $items = collect($order->items ?? [])->map(function (array $item) use ($shop): string {
            $details = array_filter([
                filled($item['size'] ?? null) ? 'الحجم: '.$item['size'] : null,
                filled($item['addons'] ?? null) ? 'إضافات: '.implode('، ', $item['addons']) : null,
                filled($item['choices'] ?? null) ? \App\Services\MealChoiceService::summary($item['choices']) : null,
                filled($item['excluded'] ?? null) ? 'بدون: '.implode('، ', $item['excluded']) : null,
                filled($item['notes'] ?? null) ? 'ملاحظة: '.$item['notes'] : null,
            ]);

            $line = '• '.((int) ($item['qty'] ?? 1)).'× '.($item['name'] ?? 'صنف')
                .($details ? ' ('.implode(' | ', $details).')' : '')
                .' — '.number_format((float) ($item['line_total'] ?? (($item['price'] ?? 0) * ($item['qty'] ?? 1))), 2).' ₪';
            if ($shop->catalog_type === 'cosmetics' && $shop->slug === 'elegance-perfumes'
                && preg_match('/^https?:\/\/\S+$/i', $item['image_url'] ?? '')) {
                $line .= "\nصورة المنتج: ".$item['image_url'];
            }
            return $line;
        })->all();

        $lines = [
            '🆕 طلب جديد · '.$shop->name,
            'رقم الطلب: '.$order->order_number,
            // Shop orders (not a restaurant's) have no dine-in/pickup type; the pickup choice is in the notes.
            ...($order->order_type ? ['نوع الطلب: '.$type] : []),
            '',
            '👤 العميل: '.$order->customer_name,
            '📞 الجوال: '.($order->customer_phone ?: '-'),
        ];

        if ($shop->catalog_type === 'cosmetics' && filled($order->customer_whatsapp)) {
            $lines[] = 'واتساب: '.$order->customer_whatsapp;
        }

        if (filled($order->customer_address)) {
            $lines[] = '📍 العنوان: '.$order->customer_address;
        }

        if (filled($order->map_link)) {
            $lines[] = '🗺 الموقع على الخريطة: '.$order->map_link;
        }

        if (filled($order->customer_notes)) {
            $lines[] = '📝 ملاحظات العميل: '.$order->customer_notes;
        }

        $lines = array_merge($lines, ['', ($shop->catalog_type === 'restaurant' ? '🍽' : '🛍').' الأصناف:', ...$items]);
        $purchaseReward = json_decode($order->purchase_reward ?? 'null', true);
        if ($purchaseReward && ($purchaseReward['discount_type'] ?? '') !== 'none') {
            $lines[] = '🎁 جائزة عجلة الشراء مع الطلب: '.$purchaseReward['label'];
            if (!empty($purchaseReward['gift_image'])) $lines[] = 'صورة الجائزة: '.$purchaseReward['gift_image'];
        }
        if ($order->reward_discount_type === 'gift') {
            $lines[] = '🎁 هدية التسجيل مع الطلب: '.$order->reward_label;
            if ($order->reward_gift_image) $lines[] = 'صورة الهدية: '.asset($order->reward_gift_image);
        }
        if ((float) $order->discount > 0) {
            $couponOff = (float) ($order->coupon_discount ?? 0);
            $otherOff = round((float) $order->discount - $couponOff, 2);
            $lines[] = 'قبل الخصم: '.number_format((float) $order->subtotal, 2).' ₪';
            if ($otherOff > 0) {
                $lines[] = 'خصم التسجيل: -'.number_format($otherOff, 2).' ₪';
            }
            if ($couponOff > 0) {
                $lines[] = 'كود الخصم '.$order->coupon_code.': -'.number_format($couponOff, 2).' ₪';
            }
        }
        if ((float) $order->delivery_fee > 0) {
            $lines[] = '🛵 التوصيل ('.(\App\Support\DeliveryFees::label($shop, $order->delivery_zone, 'ar') ?? 'توصيل').'): '.number_format((float) $order->delivery_fee, 2).' ₪';
        }
        $lines[] = '💰 المجموع: '.number_format((float) $order->total, 2).' ₪';

        if ($order->estimated_preparation_minutes) {
            $lines[] = '⏱ وقت التجهيز المتوقع: '.$order->estimated_preparation_minutes.' دقيقة';
        }

        if ($shop->catalog_type === 'cosmetics' && $shop->slug === 'elegance-perfumes') {
            $lines[] = '';
            $lines[] = 'للرجوع والتسوّق من '.$shop->name.':';
            $lines[] = $shop->publicUrl();
        }

        return implode("\n", $lines);
    }

    private function sendNewOrderPush(Shop $shop, FrontOrder $order, FirebaseMessagingService $firebase): void
    {
        if (! $shop->user_id) {
            return;
        }

        $tokens = PushDevice::query()
            ->where('user_id', $shop->user_id)
            ->pluck('token');

        $typeLabel = match ($order->order_type) {
            'dine_in' => 'طلب طاولة',
            'delivery' => 'طلب توصيل',
            'pickup' => 'طلب استلام',
            default => 'طلب جديد',
        };
        $url = route('restaurant.dashboard', $shop).'#restaurant-order-'.$order->id;

        $notificationData = [
            'type' => 'restaurant_order',
            'screen' => 'restaurant_dashboard',
            'shop_id' => $shop->id,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
        ];
        $title = 'طلب جديد · '.$shop->name;
        $message = "{$typeLabel} رقم {$order->order_number} بقيمة {$order->total} شيكل";

        if ($tokens->isNotEmpty()) {
            try {
                $firebase->sendToTokens($tokens, $title, $message, $url, $notificationData);
            } catch (Throwable $exception) {
                // لا يجب أن يفشل طلب الزبون بسبب عطل مؤقت في خدمة الإشعارات.
                report($exception);
            }
        }

        try {
            app(WebPushService::class)->sendToShop($shop, $title, $message, $url, $notificationData);
        } catch (Throwable $exception) {
            // طلب الزبون ينجح حتى لو تعذر إرسال إشعار الويب مؤقتاً.
            report($exception);
        }
    }

    private function sendCustomerStatusPush(
        FrontOrder $order,
        FirebaseMessagingService $firebase,
        bool $statusChanged,
        bool $preparationTimeChanged,
    ): void
    {
        if (! filled($order->customer_push_token) || ! $order->shop) {
            return;
        }

        $title = ! $statusChanged && $preparationTimeChanged
            ? 'تم تحديث وقت تجهيز طلبك ⏱️'
            : match ($order->status) {
            'preparing' => 'بدأ تحضير طلبك 🍳',
            'ready' => $order->order_type === 'delivery' ? 'طلبك جاهز للتوصيل 🛵' : 'طلبك جاهز 🎉',
            'completed' => 'تم إكمال طلبك ✅',
            'cancelled' => 'تم إلغاء الطلب',
            default => 'تحديث على طلبك',
        };
        $preparationText = $order->estimated_preparation_minutes && ($order->status === 'preparing' || $preparationTimeChanged)
            ? " ومدة التجهيز المتوقعة {$order->estimated_preparation_minutes} دقيقة"
            : '';
        $body = "طلبك {$order->order_number} من {$order->shop->name}: {$order->statusLabel()}{$preparationText}.";
        $url = URL::signedRoute('restaurant.orders.track', $order);

        try {
            $firebase->sendToTokens(
                [$order->customer_push_token],
                $title,
                $body,
                $url,
                [
                    'type' => 'restaurant_order_status',
                    'screen' => 'restaurant_order_tracking',
                    'shop_id' => $order->shop_id,
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                ],
            );
        } catch (Throwable $exception) {
            // تحديث الحالة ينجح حتى لو كانت خدمة الإشعارات متوقفة مؤقتاً.
            report($exception);
        }
    }

    private function trackingPayload(FrontOrder $order): array
    {
        $order->loadMissing('shop');
        $step = match ($order->status) {
            'new' => 1,
            'preparing' => 2,
            'ready' => 3,
            'out_for_delivery' => 4,
            'completed' => $order->order_type === 'delivery' ? 5 : 4,
            default => 0,
        };
        $message = match ($order->status) {
            'new' => 'استلم المطعم طلبك وسيبدأ العمل عليه قريباً.',
            'preparing' => 'المطبخ يجهّز وجباتك الآن.',
            'ready' => $order->order_type === 'delivery'
                ? 'طلبك جاهز وسيبدأ التوصيل إليك.'
                : 'طلبك جاهز، يمكنك استلامه الآن.',
            'out_for_delivery' => 'استلم المندوب طلبك وهو الآن في الطريق إليك.',
            'completed' => 'اكتمل طلبك، نتمنى لك وجبة شهية.',
            'cancelled' => 'تم إلغاء الطلب. تواصل مع المطعم لمزيد من التفاصيل.',
            default => 'يتم الآن تحديث حالة طلبك.',
        };

        return [
            'order_number' => $order->order_number,
            'restaurant_name' => $order->shop?->name,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'status_message' => $message,
            'step' => $step,
            'is_cancelled' => $order->status === 'cancelled',
            'order_type' => $order->order_type,
            'estimated_delivery_at' => $order->order_type === 'delivery' && $order->status === 'out_for_delivery'
                ? $order->estimated_delivery_at?->toIso8601String()
                : null,
            'estimated_preparation_minutes' => $order->estimated_preparation_minutes,
            // Same moment the kitchen's countdown aims for; server_time lets the phone correct its clock.
            'preparation_due_at' => $order->preparationDueAt()?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    private function filterOrdersByPeriod($query, string $period)
    {
        return match ($period) {
            'week' => $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]),
            'month' => $query->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]),
            'all' => $query,
            default => $query->whereDate('created_at', today()),
        };
    }

    private function authorizeShop(Request $request, Shop $shop): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || in_array($shop->id, $user->accessibleShopIds(), true)), 403);
    }
}
