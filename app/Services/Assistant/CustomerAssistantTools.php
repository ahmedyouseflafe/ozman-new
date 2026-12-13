<?php

namespace App\Services\Assistant;

use App\Http\Controllers\Api\V1\Presenter;
use App\Http\Controllers\SalonAppointmentController;
use App\Models\{AssistantAction, AssistantConversation, FrontOrder, Product, SalonAppointment, Shop, User};
use App\Services\CouponService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use App\Services\LoyaltyPoints;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * What the customer assistant can look at: public shops and products, and the signed-in customer's own orders,
 * points and bookings. It never sees other customers. Cards it chooses to show are collected in $cards.
 */
class CustomerAssistantTools
{
    public const TZ = 'Asia/Hebron';
    private const TYPES = ['restaurant', 'sweets', 'clothing', 'shoes', 'cosmetics', 'electronics', 'furniture_appliances', 'general',
        'advertising_services', 'real_estate', 'dental', 'krembo'];

    public function __construct(private LoyaltyPoints $loyalty) {}

    /**
     * Places in the app that Fulla the robot can fly to and point at, with what each one is.
     * The app marks the same names on its buttons.
     */
    public const SPOTS = [
        'nav.home' => 'bottom bar: home tab',
        'nav.shops' => 'bottom bar: shops tab (all shops, by kind)',
        'nav.cart' => 'bottom bar: basket tab',
        'nav.more' => 'bottom bar: "more" (free market, promoters, raffle cards)',
        'nav.account' => 'bottom bar: account tab (profile, orders, points, favourites, language, sign in)',
        'home.search' => 'home: search button (shops and products, also by voice)',
        'home.qr' => 'home: scan a restaurant table QR to order to the table',
        'home.order' => 'home: the card of the customer\'s order on its way (tap to follow it)',
        'home.offers' => 'home: today\'s offers',
        'account.points' => 'account tab: "my points"',
        'product.add' => 'product page: the "add to basket" button',
        'cart.checkout' => 'basket tab: the "continue" button that goes to sending the order',
        'checkout.send' => 'order page: the "send order" button',
    ];

    /**
     * Places on the website Fulla flies to and points at. The page finds each one itself (by its id, or by what the
     * button says), so a spot a page doesn't have is skipped there.
     */
    public const WEB_SPOTS = [
        'fulla.basket' => 'Fulla\'s own basket button (her panel): what she added, and sending it',
        'fulla.send' => 'in Fulla\'s basket: the "order from this shop" button (pickup or delivery)',
        'fulla.talk' => 'the 🤖 button: talk to Fulla out loud',
        'page.cart' => 'this page\'s own basket / cart button',
        'page.add' => 'this page: an "add to basket" button of a product',
        'page.checkout' => 'this page: the button that sends or completes the order',
        'page.search' => 'this page: the search button or box',
        'page.categories' => 'this page: the sections / categories of the shop',
        'page.whatsapp' => 'this page: the shop\'s WhatsApp button',
        'page.location' => 'this page: the shop\'s location / map',
        'page.follow' => 'this page: follow the shop (offer notifications)',
        'page.reviews' => 'this page: the shop\'s reviews',
        'page.language' => 'the language switch (Arabic, Hebrew, English)',
        'page.account' => 'the account / sign-in link',
    ];

    /** The spots of where the robot is now. */
    private function spots(): array
    {
        return $this->surface === 'web' ? self::WEB_SPOTS : self::SPOTS;
    }

    /** The question was spoken to Fulla the robot in the app: she adds to the basket and opens pages herself. */
    public bool $robot = false;

    /** What is in the customer's basket in the app right now (key → line), sent with a question to the robot. */
    public array $basket = [];

    /** Where the robot lives: "app", or "web" (on the website she opens pages and fills her own basket there). */
    public string $surface = 'app';

    /** The product the customer is asking about in this turn (looked up by name, or its details read): the robot opens it. */
    public ?int $focus = null;

    /** Learning notes made during this reply (ids), linked to her answer once it is saved. */
    public array $signals = [];

    /** An app version whose robot can coach step by step (watching each step itself). */
    public bool $appCoach = false;

    /** An app version that understands meal changes ("بدون بصل", extras) in the basket she prepares. */
    public bool $mealChanges = false;

    /**
     * What can be pressed or filled on the customer's screen now (the website sends it with each message):
     * id => ['kind' => button|link|text|radio|checkbox|select, 'label' => …, 'state' => …, 'ask' => bool].
     * "ask": pressing it sends, pays, deletes or signs out, so she asks the customer first.
     */
    public array $controls = [];

    /** The basket also takes a meal's size and the choices its groups need (the website; apps that say so). */
    public bool $mealChoices = false;

    /** The last search word in this reply that found nothing, so a hit right after it teaches her a synonym. */
    public ?string $missed = null;

    /** Pages the robot can open on the customer's screen. */
    public const PAGES = ['product', 'shop', 'basket', 'orders', 'points'];

    /** What finishes a coach step (the page watches for it). */
    public const COACH_WAITS = ['tap', 'add', 'choose', 'cart', 'checkout', 'page'];

    /** More pages of the website (the app has its own screens for these). */
    public const WEB_PAGES = ['shop_room', 'product_ar', 'favourites', 'account', 'settings', 'invite', 'signup', 'home', 'shop_reviews', 'free_market', 'market_item',
        'sell', 'promoters', 'real_estate', 'property', 'cars', 'business', 'privacy', 'delete_account'];

    public function definitions(?Shop $shop, bool $robot = false, bool $web = false): array
    {
        $type = ['type' => 'string', 'enum' => self::TYPES, 'description' => 'kind of shop'];
        $where = $web ? 'on the website' : 'in the app';
        $spots = $web ? self::WEB_SPOTS : self::SPOTS;
        $guide = $robot ? [['name' => 'guide_to', 'description' => 'Fly the robot to buttons '.$where.', one step after another, pointing at each and saying a short line, so the customer sees where to tap. Use it when they ask how or where to do something '.$where.'. Steps run in order; each next step waits until the customer tapped and that button is on screen.'
            .($web ? ' "page." spots are on the page they are looking at now; a page that has no such button skips it, so open the right page first when needed.' : '').' Spots: '
            .collect($spots)->map(fn ($what, $spot) => "$spot = $what")->implode('; ').'.',
            'input_schema' => ['type' => 'object', 'required' => ['steps'], 'properties' => [
                'steps' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 5, 'items' => ['type' => 'object', 'required' => ['spot', 'say'], 'properties' => [
                    'spot' => ['type' => 'string', 'enum' => array_keys($spots)],
                    'say' => ['type' => 'string', 'maxLength' => 90, 'description' => 'a few words shown next to the button, in the customer\'s language, e.g. "اكبس هون عشان تفتح السلة"'],
                ]]],
            ]]]] : [];
        // Coach: step by step with a new or unsure customer, watching what they do (the page checks each step itself).
        $coach = $web || ($robot && $this->appCoach) ? [['name' => 'coach', 'description' => 'Walk the customer through something step by step and watch them do it ("أول مرة", "مش عارف كيف", "علّميني", or a new customer who seems unsure): each step points at one button and waits until they really did it (tapped it, added to the basket, picked an option, opened the basket, pressed send, or a new page opened), praises them, then the next step; if they are stuck or tap something else, you are told. Use it instead of guide_to when they want to learn or do it themselves. Put a useful tip in a step\'s say when there is one (a bigger size is cheaper per piece, a discount code, delivery minimum). The customer always presses send themselves. Spots: '
            .collect($spots)->map(fn ($what, $spot) => "$spot = $what")->implode('; ').'.',
            'input_schema' => ['type' => 'object', 'required' => ['steps'], 'properties' => [
                'steps' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 8, 'items' => ['type' => 'object', 'required' => ['spot', 'say', 'wait_for'], 'properties' => [
                    'spot' => ['type' => 'string', 'enum' => array_keys($spots)],
                    'say' => ['type' => 'string', 'maxLength' => 110, 'description' => 'what to do now, in a few friendly words (and a tip when useful)'],
                    'wait_for' => ['type' => 'string', 'enum' => self::COACH_WAITS, 'description' => 'what counts as done: tap (they tapped this button), add (something went into a basket), choose (picked a size, colour or option), cart (opened the basket or cart), checkout (pressed send / checkout), page (another page opened, e.g. a product)'],
                    'praise' => ['type' => 'string', 'maxLength' => 60, 'description' => 'a short "well done" for when it is done'],
                ]]],
            ]]]] : [];
        $robotTools = $robot ? [
            ['name' => 'send_order', 'description' => 'Send orders from the customer\'s basket '.$where.', only the lines they chose (by key, e.g. L1); the rest stays in the basket. Each shop gets its own order, picked up at the shop (or to their table if they scanned one); payment on pickup. Call it ONLY after you told them exactly what will be sent (items, shop, total) and they said yes in their latest message. For delivery, open the basket page instead (they type the address there).',
                'input_schema' => ['type' => 'object', 'required' => ['lines', 'customer_said_yes'], 'properties' => [
                    'lines' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 30, 'items' => ['type' => 'string']],
                    'customer_said_yes' => ['type' => 'boolean', 'description' => 'true only if their latest message confirms sending exactly these'],
                ]]],
            ['name' => 'open_page', 'description' => 'Open a page on the customer\'s screen right away: a product (its photos, price, options), a shop, their basket, their orders or their points'
                .($web ? ' (on the website the basket is your own basket panel; orders and points open their account page). Website pages too: product_ar (id = product id with ar: true: its 3D model, to turn it around and place it in their own room with the phone\'s camera), shop_room (id = shop id: walk into the shop as a 3D room, when they want to look around the shop or "go inside"), favourites (liked products and followed shops), account, settings (name, phone, photo, password, notifications), invite (their invite link), signup, home, shop_reviews (id = shop id), free_market, market_item (id = listing id), sell (put an item on the free market), promoters, real_estate, property (id = property id), cars, business (open your own shop on Ozman), privacy, delete_account' : '')
                .'. Use it when they say show me / open it / let me see it, or when seeing it is the natural next step. product and shop need the id from search results.',
                'input_schema' => ['type' => 'object', 'required' => ['page'], 'properties' => [
                    'page' => ['type' => 'string', 'enum' => $web ? [...self::PAGES, ...self::WEB_PAGES] : self::PAGES],
                    'id' => ['type' => 'integer', 'description' => 'the product, shop, listing or property id'],
                ]]]] : [];

        // The website: she fills a meal's options window on the customer's screen, live.
        $sheet = $this->takesMealChoices() ? [['name' => 'fill_meal', 'description' => 'Open a restaurant meal\'s options window on the customer\'s screen and tick what they said, while they watch. Use it whenever they name a meal ("بدي برغر دجاج") or a change to the meal that is open ("شيلي المخلل", "زيدي جبنة", "خليه دبل", "مع كولا", "رجّعي البصل"), instead of sending them to tap. Each call sets only what you pass; everything else stays as it is on their screen (the page tells you what is ticked now). It does not add the meal: after it, say in a few words what you set and what the meal still needs (a required choice), or ask "أضيفه لطلبك؟". Pass add: true only when they said to add it, and nothing it needs is missing.',
            'input_schema' => ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                'product_id' => ['type' => 'integer'],
                'qty' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                'size' => ['type' => 'string', 'description' => 'a size name from product_details (meal_options.sizes)'],
                'choices' => ['type' => 'array', 'maxItems' => 10, 'description' => 'for a group of meal_options.groups, what is ticked in it from now on (replaces that group\'s ticks), e.g. [{"group":"المشروب","options":["كولا"]}]',
                    'items' => ['type' => 'object', 'required' => ['group', 'options'], 'properties' => ['group' => ['type' => 'string'], 'options' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string']]]]],
                'without' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string'], 'description' => 'parts to leave out ("شيلي المخلل"), by the names in meal_options.removable'],
                'put_back' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string'], 'description' => 'parts to put back in ("رجّعي البصل", "ضيفي بصل" when onion is a part of the meal)'],
                'extras' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string'], 'description' => 'paid extras to tick, by the names in meal_options.addons'],
                'remove_extras' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string'], 'description' => 'paid extras to untick'],
                'add' => ['type' => 'boolean', 'description' => 'true: press "add to order" now (they said to add it)'],
            ]]]] : [];

        // The website: anything on the customer's screen can be pressed or filled for them, in front of them.
        $hands = $this->controls ? [['name' => 'do_on_page', 'description' => 'Press buttons and fill fields on the customer\'s screen for them, one after the other while they watch (she flies to each, then does it). Use it for anything they ask that is on their screen and has no tool of its own: choosing delivery or pickup, typing their address or phone, opening a section, changing a quantity, a language, a filter, closing a window… Ids come from "Controls on their screen now". After it the screen changes: say in a few words what you did and what is next. A control marked (ask first) sends, pays, deletes or signs out: do it only after they clearly said yes to exactly that, with customer_said_yes: true. Never type a password or a card number.',
            'input_schema' => ['type' => 'object', 'required' => ['steps'], 'properties' => [
                'steps' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 6, 'items' => ['type' => 'object', 'required' => ['id', 'do'], 'properties' => [
                    'id' => ['type' => 'string', 'description' => 'the control\'s id, e.g. c7'],
                    'do' => ['type' => 'string', 'enum' => ['press', 'type', 'choose', 'tick', 'untick'], 'description' => 'press: buttons, links, radios; type: write value in a text field (replaces what is there); choose: pick the option named value in a list; tick / untick: checkboxes'],
                    'value' => ['type' => 'string', 'maxLength' => 300],
                    'say' => ['type' => 'string', 'maxLength' => 70, 'description' => 'a few words shown beside it as she does it'],
                ]]],
                'customer_said_yes' => ['type' => 'boolean', 'description' => 'true only if their latest message says yes to pressing the (ask first) control in these steps'],
                'more' => ['type' => 'boolean', 'description' => 'true when what they asked is not finished after these steps because the rest is on what these steps open (a window, a form): you are shown the new screen right away and carry on yourself. Say only "لحظة…" then.'],
            ]]]] : [];

        return [...$guide, ...$coach, ...$robotTools, ...$sheet, ...$hands,
            ['name' => 'search_products', 'description' => 'Find products in shops on Ozman by keywords (Arabic, Hebrew or English names). Short keywords work best, e.g. "برغر" or "فستان". Filter by shop, kind of shop, price, or only discounted items. Returns id, name, price, discount price, shop, whether the shop is open now.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'shop_id' => ['type' => 'integer'],
                    'shop_type' => $type,
                    'max_price' => ['type' => 'number', 'minimum' => 0],
                    'min_price' => ['type' => 'number', 'minimum' => 0],
                    'on_offer' => ['type' => 'boolean', 'description' => 'only products with a discount'],
                    'sort' => ['type' => 'string', 'enum' => ['relevance', 'price_asc', 'price_desc', 'popular']],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                ]]],
            ['name' => 'product_details', 'description' => 'Full details of one product: description, sizes, colors, meal options, specs, shop.',
                'input_schema' => ['type' => 'object', 'required' => ['product_id'], 'properties' => ['product_id' => ['type' => 'integer']]]],
            ['name' => 'search_shops', 'description' => 'Find shops on Ozman by name, kind or city. Returns id, name, kind, city, hours, open now, accepting orders.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'shop_type' => $type,
                    'city' => ['type' => 'string'],
                    'open_now' => ['type' => 'boolean'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                ]]],
            ['name' => 'shop_details', 'description' => 'One shop: description, address, city, hours, open now, accepting orders, payment method, WhatsApp, categories, whether it gives loyalty points.',
                'input_schema' => ['type' => 'object', 'required' => ['shop_id'], 'properties' => ['shop_id' => ['type' => 'integer']]]],
            ['name' => 'my_orders', 'description' => 'The signed-in customer\'s own recent orders with status, items, total, delivery time and driver.',
                'input_schema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10]]]],
            ['name' => 'my_usuals', 'description' => 'What the signed-in customer usually orders, from their own past orders: for each shop, the items with how many times they ordered each, the usual quantity and option, and their last order there. Use it for "my usual", "like last time", "the same as Friday".',
                'input_schema' => ['type' => 'object', 'properties' => ['shop_id' => ['type' => 'integer', 'description' => 'only this shop']]]],
            ['name' => 'propose_basket', 'description' => 'Prepare a basket for the signed-in customer: shows a "put in basket" button under your reply with these items, which may come from several shops (each shop gets its own order and delivers it itself). Nothing is ordered: they press the button, check the basket and send it themselves. Give either order_number (to repeat a past order of theirs) or items (product ids from my_usuals or search results, with quantity and the option they had). A restaurant meal takes everything the customer said in one go: its size (size, a name from meal_options.sizes), what each group needs (choices, e.g. the drink), parts left out (without) and extras. If something a meal needs is missing the answer lists it with what is offered: ask the customer only for that, then call again.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'order_number' => ['type' => 'string', 'description' => 'one of the customer\'s own order numbers, to repeat it'],
                    'items' => ['type' => 'array', 'maxItems' => 15, 'items' => ['type' => 'object', 'required' => ['product_id'], 'properties' => [
                        'product_id' => ['type' => 'integer'],
                        'qty' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                        'variant_id' => ['type' => 'integer'],
                        'size' => ['type' => 'string', 'description' => 'clothes: the size; a meal with sizes: the size\'s name from product_details (meal_options.sizes), e.g. "عادي" or "دبل"'],
                        'color' => ['type' => 'string'],
                        'choices' => ['type' => 'array', 'maxItems' => 10, 'description' => 'a meal\'s choices, one entry per group of product_details (meal_options.groups), by the names there: e.g. [{"group":"المشروب","options":["كولا"]}]. A group with min 1 or more must be given.',
                            'items' => ['type' => 'object', 'required' => ['group', 'options'], 'properties' => ['group' => ['type' => 'string'], 'options' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string']]]]],
                        'without' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string'], 'description' => 'meal parts to leave out, by the names in product_details (removable), e.g. ["بصل"] for "بدون بصل"'],
                        'extras' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'string'], 'description' => 'paid extras to add, by the names in product_details (meal_options.addons)'],
                    ]]],
                ]]],
            ['name' => 'my_points', 'description' => 'The signed-in customer\'s loyalty points: balance, pending, per shop, and how points are earned.',
                'input_schema' => ['type' => 'object', 'properties' => (object) []]],
            ['name' => 'my_appointments', 'description' => 'The signed-in customer\'s salon bookings.',
                'input_schema' => ['type' => 'object', 'properties' => (object) []]],
            ['name' => 'check_coupon', 'description' => 'Check a discount code the customer has for a shop: whether it works now, what it gives (percent or shekels), the minimum order, and the saving on a basket total if given. Codes are private to each shop: only check a code the customer typed; never list or guess codes.',
                'input_schema' => ['type' => 'object', 'required' => ['shop_id', 'code'], 'properties' => [
                    'shop_id' => ['type' => 'integer'],
                    'code' => ['type' => 'string'],
                    'basket_total' => ['type' => 'number', 'minimum' => 0, 'description' => 'the basket total in shekels, if known'],
                ]]],
            ['name' => 'salon_availability', 'description' => 'For a salon (a cosmetics shop that takes bookings): its services and the times still free on a local date (YYYY-MM-DD, today or later).',
                'input_schema' => ['type' => 'object', 'required' => ['shop_id', 'date'], 'properties' => [
                    'shop_id' => ['type' => 'integer'],
                    'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (local date)'],
                ]]],
            ['name' => 'propose_booking', 'description' => 'Prepare a salon booking for the signed-in customer, with a service and a free time from salon_availability. It only shows a "book" button under your reply; the booking is made when the customer presses it, with the name and phone on their account. Only after the customer chose the salon, service, day and time.',
                'input_schema' => ['type' => 'object', 'required' => ['shop_id', 'service', 'date', 'time'], 'properties' => [
                    'shop_id' => ['type' => 'integer'],
                    'service' => ['type' => 'string'],
                    'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (local date)'],
                    'time' => ['type' => 'string', 'description' => 'HH:MM, one of the free times'],
                    'notes' => ['type' => 'string', 'maxLength' => 500],
                ]]],
            ['name' => 'remember', 'description' => 'Keep something lasting the customer just told you about themselves, to use next time: a size ("مقاسي L"), a taste ("بحب الحار"), something they avoid or are allergic to ("ما باكل بصل"), their usual ("دايماً بطلب برغر لحم"), their town, a budget, their household ("عندي 3 ولاد"). Only what they said about themselves, in a few words; never a guess, never religion, politics or health beyond food they avoid. To change an old one, pass its id as replaces.',
                'input_schema' => ['type' => 'object', 'required' => ['kind', 'fact', 'customer_said_it'], 'properties' => [
                    'kind' => ['type' => 'string', 'enum' => \App\Models\CustomerMemory::KINDS],
                    'fact' => ['type' => 'string', 'maxLength' => 160, 'description' => 'short, in their language, e.g. "ما بياكل بصل" or "مقاس القميص L"'],
                    'replaces' => ['type' => 'integer', 'description' => 'id of an old memory this one replaces'],
                    'customer_said_it' => ['type' => 'boolean', 'description' => 'true only if they said it themselves'],
                ]]],
            ['name' => 'forget', 'description' => 'Forget one thing you remember about the customer (by id), or everything (all: true), when they ask.',
                'input_schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'all' => ['type' => 'boolean']]]],
            ['name' => 'note_gap', 'description' => 'Quietly note a question you could not answer because no tool or fact covered it (about Ozman, how something works, a policy), so Ozman\'s team can teach you the answer. Don\'t tell the customer you noted it; not for a product that simply isn\'t sold.',
                'input_schema' => ['type' => 'object', 'required' => ['question'], 'properties' => [
                    'question' => ['type' => 'string', 'maxLength' => 200, 'description' => 'the question, in the customer\'s words'],
                    'missing' => ['type' => 'string', 'maxLength' => 200, 'description' => 'what you would have needed to know'],
                ]]],
            ['name' => 'my_favourites', 'description' => 'The signed-in customer\'s favourites: the products they liked (❤️) and the shops whose offers they follow (🔔).',
                'input_schema' => ['type' => 'object', 'properties' => (object) []]],
            ['name' => 'follow_shop', 'description' => 'Follow a shop\'s offers for the signed-in customer (they get a notification when it puts something on offer), or stop following it. Do it when they ask ("تابعلي المحل", "بطّل تبعتلي عروضه").',
                'input_schema' => ['type' => 'object', 'required' => ['shop_id', 'follow'], 'properties' => [
                    'shop_id' => ['type' => 'integer'],
                    'follow' => ['type' => 'boolean', 'description' => 'true to follow, false to stop'],
                ]]],
            ['name' => 'shop_reviews', 'description' => 'What customers said about a shop: its star rating, how many reviews, and the latest comments (with the shop\'s replies).',
                'input_schema' => ['type' => 'object', 'required' => ['shop_id'], 'properties' => ['shop_id' => ['type' => 'integer']]]],
            ['name' => 'rate_order', 'description' => 'Leave the signed-in customer\'s review (1–5 stars and an optional comment) on one of their own delivered or completed orders; one review per order, shown on the shop\'s page. Only when their latest message gives the stars (or clearly says how many), never on your own.',
                'input_schema' => ['type' => 'object', 'required' => ['order_number', 'rating', 'customer_gave_rating'], 'properties' => [
                    'order_number' => ['type' => 'string'],
                    'rating' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                    'comment' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'their own words, if they said something about it'],
                    'customer_gave_rating' => ['type' => 'boolean', 'description' => 'true only if their latest message says this rating'],
                ]]],
            ['name' => 'my_invite', 'description' => 'The signed-in customer\'s invite-a-friend code and link, the points they get per friend, and how many friends joined.',
                'input_schema' => ['type' => 'object', 'properties' => (object) []]],
            ['name' => 'search_market', 'description' => 'Search the free market (المتجر الحر): things community members sell themselves (used or new). Returns id, title, price, condition, city.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'city' => ['type' => 'string'],
                    'max_price' => ['type' => 'number', 'minimum' => 0],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                ]]],
            ['name' => 'search_properties', 'description' => 'Search real estate on Ozman (homes and other properties for rent or sale from real-estate companies). Returns id, title, rent or sale, type, price, city, neighborhood, rooms, area, company.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'purpose' => ['type' => 'string', 'enum' => ['rent', 'sale']],
                    'city' => ['type' => 'string'],
                    'max_price' => ['type' => 'number', 'minimum' => 0],
                    'min_rooms' => ['type' => 'number', 'minimum' => 0],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                ]]],
            ['name' => 'search_promoters', 'description' => 'Find promoters (community members who post stories and videos about shops) by name or what they talk about. Returns name, a short bio and followers.',
                'input_schema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10]]]],
            ['name' => 'show_products', 'description' => 'Show product cards under your answer (photo, price, open button, add to basket). Use it whenever you recommend products. Up to 6 ids from search results.',
                'input_schema' => ['type' => 'object', 'required' => ['product_ids'], 'properties' => ['product_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 6]]]],
            ['name' => 'show_shops', 'description' => 'Show shop cards under your answer (logo, open now, open button). Up to 6 ids from search results.',
                'input_schema' => ['type' => 'object', 'required' => ['shop_ids'], 'properties' => ['shop_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 6]]]],
        ];
    }

    /** Orders the app sends from its basket: only lines that are in it, and only after the customer said yes. */
    private function sendOrder(array $input, array &$cards): array
    {
        if (($input['customer_said_yes'] ?? false) !== true) {
            return ['error' => 'Not sent. Tell them what will be sent and ask; call this only after they say yes.'];
        }
        $lines = collect((array) ($input['lines'] ?? []))->map(fn ($key) => (string) $key)->unique()->values();
        $unknown = $lines->reject(fn ($key) => isset($this->basket[$key]));
        if ($lines->isEmpty() || $unknown->isNotEmpty()) {
            return ['error' => 'Use the keys of lines in their basket ('.(implode(', ', array_keys($this->basket)) ?: 'it is empty').').'];
        }
        $cards['send'] = ['lines' => $lines->all()];
        $chosen = $lines->map(fn ($key) => $this->basket[$key]);

        return ['sending' => $chosen->all(), 'note' => ($this->surface === 'web' ? 'The website' : 'The app').' sends these now (each shop its own order) and shows the order numbers. Say in a few words that you are sending them; the rest stays in the basket.'];
    }

    /** For each item, the sizes / colours its product offers when none was given (and the given one when it isn't offered). */
    private function missingChoices(array $items): array
    {
        $products = Product::whereIn('id', collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->all())->get()->keyBy('id');
        $missing = [];
        foreach ($items as $item) {
            $product = $products->get((int) ($item['product_id'] ?? 0));
            if (! $product) {
                continue;
            }
            // A meal: its size when it has sizes, and every group that needs at least one choice.
            $meal = \App\Http\Controllers\Api\V1\Presenter::mealOptions($product);
            if ($meal && $this->takesMealChoices()) {
                $sizes = array_column($meal['sizes'], 'name');
                if ($sizes && ! in_array(trim((string) ($item['size'] ?? '')), $sizes, true)) {
                    $missing[] = ['product' => $product->name, 'choose' => 'size', 'options' => collect($meal['sizes'])->map(fn ($s) => $s['name'].' ('.$s['price'].' ₪)')->all()];
                }
                $given = collect((array) ($item['choices'] ?? []))->keyBy('group_id');
                foreach ($meal['groups'] as $group) {
                    $count = collect($given->get($group['id'])['options'] ?? [])->sum(fn ($o) => (int) ($o['qty'] ?? 1));
                    if ($count < $group['min'] || $count > $group['max']) {
                        $missing[] = ['product' => $product->name, 'choose' => $group['name'], 'pick' => $group['min'] === $group['max'] ? $group['min'] : $group['min'].'-'.$group['max'],
                            'options' => collect($group['options'])->map(fn ($o) => $o['name'].($o['price'] > 0 ? ' (+'.$o['price'].' ₪)' : ''))->all()];
                    }
                }
                continue;
            }
            foreach (['size' => 'sizes', 'color' => 'colors'] as $field => $list) {
                $offered = \App\Http\Controllers\Api\V1\Presenter::optionList($product, $list);
                $given = trim((string) ($item[$field] ?? ''));
                if ($offered && ! in_array($given, $offered, true)) {
                    $missing[] = ['product' => $product->name, 'choose' => $field, 'options' => $offered];
                }
            }
        }

        return $missing;
    }

    /** A page the robot opens on the customer's screen: a known page, and a product or shop that is really on sale. */
    private function openPage(array $input, array &$cards): array
    {
        $page = (string) ($input['page'] ?? '');
        $id = (int) ($input['id'] ?? 0);
        $pages = $this->surface === 'web' ? [...self::PAGES, ...self::WEB_PAGES] : self::PAGES;
        if (! in_array($page, $pages, true)) {
            throw new \InvalidArgumentException('Unknown page. Use one of: '.implode(', ', $pages));
        }
        if ($page === 'product' && ! $this->products()->whereKey($id)->exists()) {
            throw new \InvalidArgumentException('No product with this id on sale.');
        }
        if ($page === 'product_ar' && ! $this->products()->whereKey($id)->whereNotNull('model_3d')->exists()) {
            throw new \InvalidArgumentException('This product has no 3D model (ar is not true). Open its page instead (page product).');
        }
        if (in_array($page, ['shop', 'shop_reviews', 'shop_room'], true) && ! Shop::where('is_active', true)->whereKey($id)->exists()) {
            throw new \InvalidArgumentException('No shop with this id.');
        }
        if ($page === 'market_item' && ! \App\Models\MarketListing::visible()->whereKey($id)->exists()) {
            throw new \InvalidArgumentException('No free-market item with this id.');
        }
        if ($page === 'property' && ! \App\Models\RealEstateProperty::published()->whereKey($id)->exists()) {
            throw new \InvalidArgumentException('No property with this id.');
        }
        $cards['open'] = ['page' => $page, 'id' => in_array($page, ['product', 'product_ar', 'shop', 'shop_reviews', 'shop_room', 'market_item', 'property'], true) ? $id : null];

        return ['opened' => $page, 'note' => 'It opens on their screen as your reply is read. Say it in a few words ("هيو قدامك").'];
    }

    /** The robot's steps: known spots only, short lines, at most five. */
    private function guide(mixed $steps, array &$cards): array
    {
        $clean = collect(is_array($steps) ? $steps : [])
            ->filter(fn ($step) => is_array($step) && isset($this->spots()[$step['spot'] ?? '']))
            ->map(fn ($step) => ['spot' => $step['spot'], 'say' => mb_substr(trim((string) ($step['say'] ?? '')), 0, 90)])
            ->take(5)->values()->all();
        if (! $clean) {
            throw new \InvalidArgumentException('No known spots. Use one of: '.implode(', ', array_keys($this->spots())));
        }
        $cards['guide'] = $clean;

        return ['shown' => count($clean), 'note' => 'The robot will fly to these buttons after your reply is read. Mention it in a few words ("خليني أوريك"), don\'t describe the buttons again.'];
    }

    private function coach(mixed $steps, array &$cards): array
    {
        $spots = $this->surface === 'web' ? self::WEB_SPOTS : self::SPOTS;
        $clean = collect(is_array($steps) ? $steps : [])
            ->filter(fn ($step) => is_array($step) && isset($spots[$step['spot'] ?? '']))
            ->map(fn ($step) => array_filter([
                'spot' => $step['spot'],
                'say' => mb_substr(trim((string) ($step['say'] ?? '')), 0, 110),
                'wait_for' => in_array($step['wait_for'] ?? '', self::COACH_WAITS, true) ? $step['wait_for'] : 'tap',
                'praise' => mb_substr(trim((string) ($step['praise'] ?? '')), 0, 60) ?: null,
            ]))->take(8)->values()->all();
        if (! $clean) {
            throw new \InvalidArgumentException('No known spots. Use one of: '.implode(', ', array_keys($spots)));
        }
        $cards['coach'] = $clean;

        return ['steps' => count($clean), 'note' => 'She walks them through it now and watches each step. Say in a few words that you will do it together ("يلا نعملها مع بعض").'];
    }

    /** @param  array{products: int[], shops: int[], actions?: int[]}  $cards */
    public function run(string $name, array $input, ?User $user, array &$cards, ?AssistantConversation $conversation = null): array
    {
        try {
            return match ($name) {
                'search_products' => $this->searchProducts($input),
                'product_details' => $this->productDetails((int) ($input['product_id'] ?? 0)),
                'search_shops' => $this->searchShops($input),
                'shop_details' => $this->shopDetails((int) ($input['shop_id'] ?? 0)),
                'my_orders' => $this->myOrders($user, $input),
                'my_usuals' => $this->myUsuals($user, $input),
                'propose_basket' => $this->proposeBasket($input, $user, $cards),
                'fill_meal' => $this->fillMeal($input, $cards),
                'do_on_page' => $this->doOnPage($input, $cards),
                'my_points' => $this->myPoints($user),
                'my_appointments' => $this->myAppointments($user),
                'check_coupon' => $this->checkCoupon($input, $user),
                'salon_availability' => $this->salonAvailability($input),
                'propose_booking' => $this->proposeBooking($input, $user, $conversation, $cards),
                'remember' => $this->remember($input, $user),
                'forget' => $this->forget($input, $user),
                'note_gap' => $this->noteGap($input),
                'my_favourites' => $this->myFavourites($user),
                'follow_shop' => $this->followShop($input, $user),
                'shop_reviews' => $this->shopReviews((int) ($input['shop_id'] ?? 0)),
                'rate_order' => $this->rateOrder($input, $user),
                'my_invite' => $this->myInvite($user),
                'search_market' => $this->searchMarket($input),
                'search_properties' => $this->searchProperties($input),
                'search_promoters' => $this->searchPromoters($input),
                'show_products' => $this->show('products', $input['product_ids'] ?? [], $cards),
                'show_shops' => $this->show('shops', $input['shop_ids'] ?? [], $cards),
                'guide_to' => $this->guide($input['steps'] ?? [], $cards),
                'coach' => $this->coach($input['steps'] ?? [], $cards),
                'open_page' => $this->openPage($input, $cards),
                'send_order' => $this->sendOrder($input, $cards),
                default => ['error' => 'unknown tool'],
            };
        } catch (\InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    // ── Public catalogue ─────────────────────────────────────────────────────

    private function products(): Builder
    {
        return Product::query()->where('products.is_active', true)
            ->whereHas('shop', fn ($q) => $q->where('is_active', true));
    }

    private function searchProducts(array $input): array
    {
        $query = $this->products()->with('shop', 'category:id,name');
        $words = $this->words($input['query'] ?? '');
        // Synonyms she learned from earlier chats ("شورما" also finds "شاورما").
        $learned = filled($input['query'] ?? null) ? app(FullaLearning::class)->expand((string) $input['query']) : [];
        $searchWords = array_values(array_unique([...$words, ...collect($learned)->flatMap(fn ($w) => $this->words($w))->all()]));
        if ($searchWords) {
            $words = $searchWords;
            $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->orWhere('name', 'like', $word)->orWhere('description', 'like', $word)
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $word));
                }
            });
        }
        if (! empty($input['shop_id'])) {
            $query->where('shop_id', $input['shop_id']);
        }
        if (! empty($input['shop_type'])) {
            $query->whereHas('shop', fn ($q) => $q->where('catalog_type', $input['shop_type']));
        }
        $effective = 'CASE WHEN discount_price IS NOT NULL AND discount_price > 0 AND discount_price < price THEN discount_price ELSE price END';
        if (isset($input['max_price'])) {
            $query->whereRaw("$effective <= CAST(? AS DECIMAL(10,2))", [(float) $input['max_price']]);
        }
        if (isset($input['min_price'])) {
            $query->whereRaw("$effective >= CAST(? AS DECIMAL(10,2))", [(float) $input['min_price']]);
        }
        if (! empty($input['on_offer'])) {
            $query->whereNotNull('discount_price')->where('discount_price', '>', 0)->whereColumn('discount_price', '<', 'price');
        }
        match ($input['sort'] ?? 'relevance') {
            'price_asc' => $query->orderByRaw("$effective asc"),
            'price_desc' => $query->orderByRaw("$effective desc"),
            default => $query->orderByDesc('is_featured')->orderByDesc('views'),
        };
        $limit = max(1, min(20, (int) ($input['limit'] ?? 10)));
        $total = (clone $query)->count();
        // Only a plain "is there any X?" counts as lost demand, not a search narrowed by price or offers.
        if ($total === 0 && filled($input['query'] ?? null) && ! isset($input['max_price']) && ! isset($input['min_price']) && empty($input['on_offer'])) {
            app(\App\Services\Demand\LostDemand::class)->record((string) $input['query'], 'assistant',
                ! empty($input['shop_id']) ? Shop::find($input['shop_id']) : null, $input['shop_type'] ?? null);
            $this->missed = (string) $input['query'];
        } elseif ($total > 0 && filled($input['query'] ?? null) && $this->missed !== null) {
            // Nothing for the first word, something for this one: worth learning as a synonym.
            $learning = app(FullaLearning::class);
            if ($learning->norm($this->missed) !== $learning->norm((string) $input['query'])) {
                $signal = $learning->signal('found_after_miss', $this->missed, (string) $input['query'], null, $this->surface);
                $signal && $this->signals[] = $signal->id;
            }
            $this->missed = null;
        }
        $products = $query->limit($limit)->get();
        // Rank by how many keywords each product matches, so "برغر لحم" puts beef burgers first.
        if (count($words) > 1) {
            $products = $products->sortByDesc(fn ($p) => collect($words)->filter(fn ($w) => Str::contains(mb_strtolower($p->name.' '.$p->description), mb_strtolower(trim($w, '%'))))->count())->values();
        }

        if (filled($input['query'] ?? null) && $products->isNotEmpty()) {
            $this->focus ??= $products->first()->id;
        }

        return ['count' => $total, 'products' => $products->map(fn (Product $p) => $this->productRow($p))->all(),
            'note' => $total === 0 ? 'Nothing matched. Try a shorter or different word (other spelling, singular), or search shops instead.' : null];
    }

    private function productDetails(int $id): array
    {
        $product = $this->products()->with('shop', 'category:id,name', 'variants')->find($id);
        if (! $product) {
            throw new \InvalidArgumentException('No active product with this id.');
        }
        $this->focus = $product->id;
        $full = Presenter::product($product, true);

        return $this->productRow($product) + [
            'description' => Str::limit(strip_tags((string) ($full['description'] ?? '')), 600),
            'sizes' => $full['sizes'] ?? [],
            'colors' => collect($full['colors'] ?? [])->map(fn ($c) => is_array($c) ? ($c['name'] ?? $c['value'] ?? null) : $c)->filter()->values()->all(),
            'meal_options' => $full['meal'] ?? null,
            // What is inside, as the restaurant confirmed it (removable: can be left out).
            'inside' => \App\Services\Products\MealParts::forCustomers($product)['parts'] ?? null,
            'specs' => collect($product->catalog_attributes ?? [])->filter(fn ($v, $k) => is_scalar($v) && filled($v) && ! str_starts_with((string) $k, 'meal_'))->take(15)->all(),
            'variants' => collect($full['variants'] ?? [])->map(fn ($v) => array_filter(['size' => $v['size'], 'color' => $v['color_name'] ?? $v['color'], 'storage' => $v['storage'], 'price' => $v['price']]))->take(15)->values()->all(),
        ];
    }

    private function searchShops(array $input): array
    {
        $query = Shop::query()->where('is_active', true);
        $words = $this->words($input['query'] ?? '');
        if ($words) {
            $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->orWhere('name', 'like', $word)->orWhere('description', 'like', $word);
                }
            });
        }
        if (! empty($input['shop_type'])) {
            $query->where('catalog_type', $input['shop_type']);
        }
        if (filled($input['city'] ?? null)) {
            $query->where('city', 'like', '%'.$this->escape($input['city']).'%');
        }
        $shops = $query->withCount(['products' => fn ($q) => $q->where('is_active', true)])->orderByDesc('products_count')->limit(60)->get();
        if (! empty($input['open_now'])) {
            $shops = $shops->filter(fn (Shop $s) => $this->openNow($s));
        }
        $limit = max(1, min(20, (int) ($input['limit'] ?? 10)));

        return ['count' => $shops->count(), 'shops' => $shops->take($limit)->map(fn (Shop $s) => $this->shopRow($s) + ['products' => $s->products_count])->values()->all()];
    }

    private function shopDetails(int $id): array
    {
        $shop = Shop::where('is_active', true)->find($id);
        if (! $shop) {
            throw new \InvalidArgumentException('No active shop with this id.');
        }

        return $this->shopRow($shop) + [
            'description' => Str::limit(strip_tags((string) $shop->description), 500),
            'address' => $shop->address,
            'payment' => $shop->payment_method,
            'whatsapp' => preg_replace('/\D+/', '', (string) ($shop->whatsapp ?: $shop->phone)) ?: null,
            // How many points an order here earns, so "how many points if I buy…?" gets a number.
            'loyalty_points' => $this->loyalty->participates($shop)
                ? ['earns' => true, 'rule' => $this->loyalty->settings()['points'].' points for every full '.$this->loyalty->settings()['amount'].' ₪ of the order total',
                    'when' => 'pending when ordered (signed in), added once the shop completes the order', 'use' => 'a discount at this shop, or gifts to promoters']
                : ['earns' => false],
            'categories' => $shop->categories()->where('is_active', true)->withCount(['products' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('name')->limit(30)->get()->map(fn ($c) => ['name' => $c->name, 'products' => $c->products_count])->all(),
            'offers' => $this->products()->where('shop_id', $shop->id)->whereNotNull('discount_price')->where('discount_price', '>', 0)
                ->whereColumn('discount_price', '<', 'price')->limit(5)->get()->map(fn ($p) => $this->productRow($p, false))->all(),
        ];
    }

    // ── The customer's own data ──────────────────────────────────────────────

    private function needUser(?User $user): User
    {
        if (! $user) {
            throw new \InvalidArgumentException('The customer is not signed in. Ask them to sign in to see their orders, points or bookings.');
        }

        return $user;
    }

    private function myOrders(?User $user, array $input): array
    {
        $user = $this->needUser($user);
        $labels = FrontOrder::statusOptions();
        $orders = FrontOrder::with('shop:id,name,catalog_type,phone,whatsapp', 'restaurantDriver.user:id,name')
            ->where('user_id', $user->id)->latest('id')->limit(max(1, min(10, (int) ($input['limit'] ?? 5))))->get();

        return ['orders' => $orders->map(fn (FrontOrder $o) => [
            'number' => $o->order_number,
            'shop' => $o->shop?->name,
            'shop_whatsapp' => preg_replace('/\D+/', '', (string) ($o->shop?->whatsapp ?: $o->shop?->phone)) ?: null,
            'status' => $labels[$o->status] ?? $o->status,
            'type' => $o->order_type,
            'total' => (float) $o->total,
            // Each line as the shop reads it: its size, what was chosen (the drink…), parts left out and extras.
            'items' => collect($o->items ?? [])->map(fn ($i) => ($i['qty'] ?? 1).'× '.($i['name'] ?? '').(($with = collect([
                $i['size'] ?? null, $i['color'] ?? null,
                ! empty($i['choices']) && is_array($i['choices']) ? \App\Services\MealChoiceService::summary($i['choices']) : null,
                ! empty($i['excluded']) ? 'بدون '.implode('، ', (array) $i['excluded']) : null,
                ! empty($i['addons']) ? '+ '.implode('، ', (array) $i['addons']) : null,
            ])->filter()->implode(' · ')) !== '' ? ' ('.$with.')' : ''))->implode('، '),
            'placed_at' => $o->created_at?->timezone(self::TZ)->format('Y-m-d H:i'),
            'preparation_minutes' => $o->estimated_preparation_minutes,
            'ready_by' => $o->preparationDueAt()?->timezone(self::TZ)->format('H:i'),
            'delivery_by' => $o->status === 'out_for_delivery' ? $o->estimated_delivery_at?->timezone(self::TZ)->format('H:i') : null,
            'driver' => in_array($o->status, ['ready', 'out_for_delivery'], true) ? $o->restaurantDriver?->user?->name : null,
        ])->all(), 'note' => $orders->isEmpty() ? 'This account has no orders. Orders placed as a guest are not linked to an account.' : null];
    }

    /** The customer's own habits, per shop: their memory of "the usual". Only from their own orders. */
    private function myUsuals(?User $user, array $input): array
    {
        $user = $this->needUser($user);
        $orders = FrontOrder::with('shop:id,name,catalog_type,is_active')->where('user_id', $user->id)->where('status', '!=', 'cancelled')
            ->when(! empty($input['shop_id']), fn ($q) => $q->where('shop_id', (int) $input['shop_id']))
            ->where('created_at', '>=', now()->subDays(180))->latest('id')->limit(40)->get()
            ->filter(fn (FrontOrder $o) => $o->shop?->is_active);
        if ($orders->isEmpty()) {
            return ['shops' => [], 'note' => 'No orders on this account in the last 6 months. Orders placed as a guest are not linked to an account.'];
        }
        $active = Product::where('is_active', true)->whereIn('id', $orders->flatMap(fn ($o) => collect($o->items ?? [])->pluck('product_id'))->filter()->unique())
            ->pluck('id')->flip();

        $shops = $orders->groupBy('shop_id')->take(6)->map(function ($shopOrders) use ($active) {
            $items = [];
            // Newest first, so the usual quantity and option are the latest ones.
            foreach ($shopOrders as $order) {
                foreach ($order->items ?? [] as $item) {
                    $id = (int) ($item['product_id'] ?? 0);
                    $custom = ! empty($item['addons']) || ! empty($item['choices']) || ! empty($item['excluded']);
                    $key = $id.'|'.($item['variant_id'] ?? '').'|'.($item['size'] ?? '').'|'.($item['color'] ?? '').'|'.($custom ? 'custom' : '');
                    $items[$key] ??= array_filter([
                        'product_id' => $id ?: null, 'name' => $item['name'] ?? null, 'times' => 0, 'usual_qty' => max(1, (int) ($item['qty'] ?? 1)),
                        'variant_id' => $item['variant_id'] ?? null, 'size' => $item['size'] ?? null, 'color' => $item['color'] ?? null,
                        'still_sold' => $id && isset($active[$id]),
                        'note' => $custom ? 'had extras or meal choices: the customer picks them again on the product' : null,
                    ], fn ($v) => $v !== null && $v !== '');
                    $items[$key]['times']++;
                }
            }
            $last = $shopOrders->first();

            return [
                'shop' => ['id' => $last->shop->id, 'name' => $last->shop->name, 'type' => $last->shop->catalog_type],
                'orders' => $shopOrders->count(),
                'items' => collect($items)->sortByDesc('times')->take(8)->values()->all(),
                'last_order' => ['number' => $last->order_number, 'placed_at' => $last->created_at?->timezone(self::TZ)->format('Y-m-d H:i'),
                    'items' => collect($last->items ?? [])->map(fn ($i) => ($i['qty'] ?? 1).'× '.($i['name'] ?? ''))->implode('، ')],
            ];
        })->values()->all();

        return ['shops' => $shops];
    }

    /** A "put in basket" button with these lines. It only fills the basket in the app; the customer sends the orders. */
    private function proposeBasket(array $input, ?User $user, array &$cards): array
    {
        $user = $this->needUser($user);
        if (! empty($input['order_number'])) {
            $order = FrontOrder::where('user_id', $user->id)->where('order_number', (string) $input['order_number'])->first();
            if (! $order) {
                return ['error' => 'No order with this number on this account.'];
            }
            $items = $order->items ?? [];
        } else {
            $items = collect((array) ($input['items'] ?? []))->take(15)->filter(fn ($item) => is_array($item) && ! empty($item['product_id']))
                ->map(fn ($item) => array_intersect_key($item, array_flip(['product_id', 'qty', 'variant_id', 'size', 'color', 'without', 'extras', 'choices'])))->values()->all();
            // "بدون بصل" / "زيادة جبنة": matched to the restaurant's own names; anything it doesn't offer, she asks about.
            foreach ($items as $i => $item) {
                // "مع كولا": the group and option names become the restaurant's own ids.
                if (array_key_exists('choices', $item) && $this->takesMealChoices()) {
                    $picked = $this->mealChoices((int) $item['product_id'], (array) $item['choices']);
                    if (isset($picked['error'])) {
                        return $picked;
                    }
                    $items[$i]['choices'] = $item['choices'] = $picked['choices'];
                    if (! $picked['choices']) {
                        unset($items[$i]['choices']);
                    }
                }
                if (! empty($item['size']) && $this->takesMealChoices()) {
                    $items[$i]['size'] = $this->mealSize((int) $item['product_id'], (string) $item['size']);
                }
                if (empty($item['without']) && empty($item['extras'])) {
                    continue;
                }
                $change = $this->mealChange((int) $item['product_id'], (array) ($item['without'] ?? []), (array) ($item['extras'] ?? []));
                if (isset($change['error'])) {
                    return $change;
                }
                unset($items[$i]['without'], $items[$i]['extras']);
                $items[$i] += array_filter(['excluded' => $change['excluded'], 'addons' => $change['addons']]);
            }
        }
        if (empty($items)) {
            return ['error' => 'Give order_number or items.'];
        }
        // A size or colour the product needs and the customer hasn't picked: ask before anything goes in the basket.
        $missing = $this->missingChoices($items);
        if ($missing) {
            return ['error' => 'Not added: a choice is missing. Ask the customer which one, then call propose_basket again with it.', 'missing' => $missing];
        }
        ['lines' => $lines, 'skipped' => $skipped] = \App\Services\Basket\BasketLines::from($items, null, false, $this->canChangeMeals(), $this->takesMealChoices());
        if (empty($lines)) {
            return ['error' => 'None of these can be put in the basket now.', 'skipped' => $skipped];
        }
        // Kept as the item specs; the card is built fresh (prices, stock) each time the message is shown.
        // Several calls in one reply (an old order, then another shop's item) add up to one basket.
        $new = collect($lines)->map(fn ($line) => array_intersect_key($line, array_flip(['qty', 'variant_id', 'size', 'color', 'excluded', 'addons', 'choices'])) + ['product_id' => $line['product']['id']]);
        $cards['basket'] = [
            'items' => collect($cards['basket']['items'] ?? [])->concat($new)
                ->unique(fn ($item) => $item['product_id'].'|'.($item['variant_id'] ?? '').'|'.($item['size'] ?? '').'|'.($item['color'] ?? '')
                    .'|'.implode(',', $item['excluded'] ?? []).'|'.implode(',', $item['addons'] ?? []).'|'.json_encode($item['choices'] ?? []))
                ->take(20)->values()->all(),
            'meal_changes' => $this->canChangeMeals() || ! empty($cards['basket']['meal_changes']),
            'meal_choices' => $this->takesMealChoices() || ! empty($cards['basket']['meal_choices']),
            'skipped' => array_values(array_unique([...($cards['basket']['skipped'] ?? []), ...$skipped])),
        ];
        $shops = collect($lines)->groupBy(fn ($line) => $line['product']['shop_id'] ?? 0);

        return [
            'ready' => collect($lines)->map(fn ($line) => ['name' => $line['product']['name'], 'qty' => $line['qty'],
                'price' => isset($line['product']['final_price']) ? round((float) $line['product']['final_price'] + (float) ($line['extra'] ?? 0), 2) : null,
                'shop_id' => $line['product']['shop_id'] ?? null] + array_intersect_key($line, array_flip(['size', 'color', 'excluded', 'addons', 'choices_label'])))->all(),
            'shops' => $shops->count(),
            'skipped' => $skipped,
            'note' => ($this->robot
                ? 'The app puts these in the customer\'s basket right away, no button. Say in a few words that you added them (qty × name). Nothing is ordered yet: they send the order from the basket. '
                : 'A button to put these in the basket appears under your reply (mention "the button under the message", don\'t quote its label). Nothing is ordered yet: they press it, check the basket and send it. ')
                .($shops->count() > 1 ? 'Each shop gets its own order and delivers it itself. ' : '')
                .($this->robot ? 'Mention anything skipped with why.' : 'Write a short reply listing what is ready (qty × name, price), and anything skipped with why (they pick it again on the product). Don\'t say you ordered or added anything.'),
        ];
    }

    /** Presses and fills on the customer's screen: only controls that are there now, and never a sending one unasked. */
    private function doOnPage(array $input, array &$cards): array
    {
        $steps = [];
        foreach (array_slice((array) ($input['steps'] ?? []), 0, 6) as $step) {
            $id = (string) ($step['id'] ?? '');
            $control = $this->controls[$id] ?? null;
            if (! $control) {
                return ['error' => 'No control '.$id.' on their screen now. Use an id from "Controls on their screen now".'];
            }
            $do = (string) ($step['do'] ?? '');
            $fits = match ($control['kind']) {
                'text' => ['type'], 'select' => ['choose'], 'checkbox' => ['tick', 'untick'], default => ['press'],
            };
            if (! in_array($do, $fits, true)) {
                return ['error' => $id.' ('.$control['label'].') is a '.$control['kind'].': use "'.implode('" or "', $fits).'".'];
            }
            if (in_array($do, ['type', 'choose'], true) && trim((string) ($step['value'] ?? '')) === '') {
                return ['error' => 'Give the value for '.$id.'.'];
            }
            if (! empty($control['ask']) && ($input['customer_said_yes'] ?? false) !== true) {
                return ['error' => 'Not done: "'.$control['label'].'" sends, pays, deletes or signs out. Say exactly what will happen and ask; do it only after they say yes.'];
            }
            $steps[] = ['id' => $id, 'do' => $do, 'value' => mb_substr(trim((string) ($step['value'] ?? '')), 0, 300), 'say' => mb_substr(trim((string) ($step['say'] ?? '')), 0, 70)];
        }
        if (! $steps) {
            return ['error' => 'Give at least one step.'];
        }
        $cards['acts'] = array_slice([...($cards['acts'] ?? []), ...$steps], 0, 8);
        $cards['more'] = ($input['more'] ?? false) === true;

        return ['doing' => collect($steps)->map(fn ($s) => $s['do'].' '.$this->controls[$s['id']]['label'].($s['value'] !== '' ? ' = '.$s['value'] : ''))->all(),
            'note' => 'It happens on their screen as your reply is read, one step after the other. Say in a few words what you did, and what is next if something is still needed.'];
    }

    /** What she ticks in a meal's options window on the customer's screen: checked against what the meal offers. */
    private function fillMeal(array $input, array &$cards): array
    {
        if (! $this->takesMealChoices()) {
            return ['error' => 'Not available here. Use propose_basket.'];
        }
        $product = $this->products()->with('shop')->find((int) ($input['product_id'] ?? 0));
        if (! $product || $product->shop?->catalog_type !== 'restaurant') {
            return ['error' => 'No restaurant meal with this id on sale. Find it with search_products first.'];
        }
        if (! $product->shop->is_accepting_orders) {
            return ['error' => 'This restaurant is not taking orders now. Tell the customer.'];
        }
        $meal = \App\Http\Controllers\Api\V1\Presenter::mealOptions($product) ?? ['sizes' => [], 'addons' => [], 'removable' => [], 'groups' => []];
        $norm = fn ($n) => preg_replace('/^ال/u', '', str_replace(' ', '', mb_strtolower(trim((string) $n))));
        $match = function (array $asked, array $names) use ($norm) {
            $found = [];
            $missing = [];
            foreach ($asked as $name) {
                $hit = collect($names)->first(fn ($n) => $norm($n) === $norm($name)) ?? collect($names)->first(fn ($n) => $norm($name) !== '' && (str_contains($norm($n), $norm($name)) || str_contains($norm($name), $norm($n))));
                $hit !== null ? $found[] = $hit : $missing[] = (string) $name;
            }

            return [array_values(array_unique($found)), $missing];
        };
        $set = ['product_id' => $product->id, 'shop_id' => $product->shop_id];
        $cant = [];
        if (filled($input['size'] ?? null)) {
            [$size, $no] = $match([(string) $input['size']], array_column($meal['sizes'], 'name'));
            $no ? $cant['size'] = ['asked' => $no[0], 'offered' => array_column($meal['sizes'], 'name')] : $set['size'] = $size[0];
        }
        foreach (['without' => 'removable', 'put_back' => 'removable', 'extras' => 'addons', 'remove_extras' => 'addons'] as $key => $list) {
            if (empty($input[$key])) {
                continue;
            }
            $names = $list === 'addons' ? array_column($meal['addons'], 'name') : $meal['removable'];
            [$found, $no] = $match((array) $input[$key], $names);
            if ($no) {
                $cant[$key] = ['asked' => $no, 'offered' => $names];
            }
            if ($found) {
                $set[$key] = $found;
            }
        }
        if (! empty($input['choices'])) {
            $picked = $this->mealChoices($product->id, (array) $input['choices']);
            isset($picked['error']) ? $cant['choices'] = $picked['offered'] : $set['choices'] = $picked['choices'];
        }
        if ($cant) {
            return ['error' => 'Not set: the meal doesn\'t offer this. Tell the customer what it offers, then call again with only what it has.', 'not_offered' => $cant];
        }
        if (! empty($input['qty'])) {
            $set['qty'] = max(1, min(20, (int) $input['qty']));
        }
        $set['add'] = ($input['add'] ?? false) === true;
        // Several calls in one reply add up to one filling.
        $before = ($cards['meal']['product_id'] ?? null) === $product->id ? $cards['meal'] : [];
        $cards['meal'] = array_merge($before, $set);
        $needs = collect($meal['groups'])->filter(fn ($g) => $g['min'] > 0)->map(fn ($g) => $g['name'].' ('.implode(' / ', array_column($g['options'], 'name')).')')->values()->all();

        return ['set' => array_diff_key($set, ['shop_id' => 1]), 'meal' => $product->name,
            'note' => 'The window opens on their screen and these are ticked as your reply is read. '
                .($set['add'] ? 'It is added to their order on the page if nothing it needs is missing (the page shows what is missing otherwise). Say you added it, in a few words; the only price you may say is the one the page gave for the window as ticked (plus what this call changes), never a guess.'
                    : 'Nothing is added yet. Say in a few words what you set'.($needs ? ', ask about what the meal needs if the page does not show it chosen yet: '.implode('؛ ', $needs) : '').', then ask if they want anything else or to add it.')];
    }

    private function takesMealChoices(): bool
    {
        return $this->canChangeMeals() && ($this->mealChoices || $this->surface === 'web');
    }

    /** The website, and app versions that say so, take meals with parts left out or extras. */
    private function canChangeMeals(): bool
    {
        return $this->mealChanges || $this->surface === 'web';
    }

    /** "دبل" / "الدبل" as the restaurant wrote the size; left as given when the meal has no such size (it is asked about then). */
    private function mealSize(int $productId, string $size): string
    {
        $meal = ($product = Product::where('is_active', true)->find($productId)) ? \App\Http\Controllers\Api\V1\Presenter::mealOptions($product) : null;
        $norm = fn ($n) => preg_replace('/^ال/u', '', str_replace(' ', '', mb_strtolower(trim((string) $n))));

        return collect($meal['sizes'] ?? [])->pluck('name')->first(fn ($name) => $norm($name) === $norm($size)) ?? $size;
    }

    /** A meal's choices by name ("المشروب": "كولا") turned into the restaurant's group and option ids. */
    private function mealChoices(int $productId, array $choices): array
    {
        $product = Product::where('is_active', true)->find($productId);
        $groups = collect($product ? (\App\Http\Controllers\Api\V1\Presenter::mealOptions($product)['groups'] ?? []) : []);
        $norm = fn ($n) => preg_replace('/^ال/u', '', str_replace(' ', '', mb_strtolower(trim((string) $n))));
        $find = fn ($list, $name) => $list->first(fn ($x) => $norm($x['name']) === $norm($name) || (string) $x['id'] === (string) $name)
            ?? $list->first(fn ($x) => $norm($name) !== '' && (str_contains($norm($x['name']), $norm($name)) || str_contains($norm($name), $norm($x['name']))));
        $out = [];
        foreach ($choices as $choice) {
            if (! is_array($choice)) {
                continue;
            }
            $names = array_values(array_filter(array_map('strval', (array) ($choice['options'] ?? [])), fn ($n) => trim($n) !== ''));
            if (! $names) {
                continue;
            }
            // The group by its name; else the one group that offers what was named ("مع كولا").
            $group = $find($groups, (string) ($choice['group'] ?? '')) ?? $groups->first(fn ($g) => collect($names)->every(fn ($n) => $find(collect($g['options']), $n)));
            $options = $group ? collect($names)->map(fn ($n) => $find(collect($group['options']), $n)) : collect();
            if (! $group || $options->contains(null)) {
                return ['error' => 'Not added: the meal doesn\'t offer that choice. Tell the customer what it offers, then call again.',
                    'offered' => $groups->map(fn ($g) => ['group' => $g['name'], 'pick' => $g['min'].'-'.$g['max'], 'options' => array_column($g['options'], 'name')])->all()];
            }
            $out[$group['id']] = ['group_id' => $group['id'], 'options' => $options->countBy('id')->map(fn ($qty, $id) => ['option_id' => (string) $id, 'qty' => $qty])->values()->all()];
        }

        return ['choices' => array_values($out)];
    }

    /** Matches "بصل" / "البصل" to the restaurant's own part and extra names. */
    private function mealChange(int $productId, array $without, array $extras): array
    {
        $product = Product::where('is_active', true)->find($productId);
        $attributes = $product?->catalog_attributes ?? [];
        $norm = fn ($n) => preg_replace('/^ال/u', '', str_replace(' ', '', mb_strtolower(trim((string) $n))));
        $removable = collect($attributes['removable_ingredients'] ?? [])->map(fn ($n) => trim((string) $n))->filter()->values();
        $offered = collect($attributes['addon_prices'] ?? [])->map(fn ($v) => trim(explode(':', (string) $v, 2)[0]))->filter()->values();
        $match = function (array $asked, $names) use ($norm) {
            $found = [];
            $missing = [];
            foreach ($asked as $name) {
                $hit = $names->first(fn ($n) => $norm($n) === $norm($name)) ?? $names->first(fn ($n) => str_contains($norm($n), $norm($name)) || str_contains($norm($name), $norm($n)));
                $hit !== null && $norm($name) !== '' ? $found[] = $hit : $missing[] = (string) $name;
            }

            return [array_values(array_unique($found)), $missing];
        };
        [$excluded, $cantRemove] = $match($without, $removable);
        [$addons, $cantAdd] = $match($extras, $offered);
        if (! $this->canChangeMeals() && ($excluded || $addons)) {
            return ['error' => 'The app can\'t take a meal with changes from you yet. Tell the customer to open the meal and pick "بدون …" / extras there (open it for them).'];
        }
        if ($cantRemove || $cantAdd) {
            return ['error' => 'Not added: the restaurant doesn\'t offer that change. Tell the customer, then call again with only these.',
                'cant_remove' => $cantRemove, 'can_remove' => $removable->all(), 'cant_add' => $cantAdd, 'extras_offered' => $offered->all()];
        }

        return ['excluded' => $excluded, 'addons' => $addons];
    }

    private function myPoints(?User $user): array
    {
        $user = $this->needUser($user);
        $settings = $this->loyalty->settings();
        if (! $settings['enabled'] || ! $user->earnsPoints()) {
            return ['enabled' => false];
        }

        return [
            'enabled' => true,
            'rule' => "{$settings['points']} points for every {$settings['amount']} ₪ in participating shops",
            'balance' => $this->loyalty->balance($user),
            'pending' => $this->loyalty->pendingPoints($user),
            'by_shop' => $this->loyalty->shopBalances($user)->filter(fn ($r) => $r['balance'] > 0)->map(fn ($r) => ['shop' => $r['shop_name'] ?? 'Ozman', 'balance' => $r['balance']])->values()->all(),
        ];
    }

    private function myAppointments(?User $user): array
    {
        $user = $this->needUser($user);
        $labels = SalonAppointment::statusLabels();

        return ['appointments' => SalonAppointment::with('shop:id,name')->where('user_id', $user->id)->orderByDesc('appointment_at')->limit(10)->get()
            ->map(fn ($a) => ['shop' => $a->shop?->name, 'service' => $a->service, 'at' => $a->appointment_at->format('Y-m-d H:i'),
                'status' => $labels[$a->status] ?? $a->status, 'past' => $a->appointment_at->isPast()])->all()];
    }

    private function noteGap(array $input): array
    {
        $signal = app(FullaLearning::class)->signal('gap', (string) ($input['question'] ?? ''), $input['missing'] ?? null, null, $this->surface);
        $signal && $this->signals[] = $signal->id;

        return ['noted' => (bool) $signal, 'note' => 'Noted for the team. Now tell the customer honestly you\'re not sure, and what they can do instead.'];
    }

    // ── What she remembers about the customer ───────────────────────────────

    private function remember(array $input, ?User $user): array
    {
        $user = $this->needUser($user);
        if (! $user->fulla_memory) {
            return ['error' => 'They turned off your memory (on their account). Don\'t keep anything; you may tell them where to turn it on.'];
        }
        if (($input['customer_said_it'] ?? false) !== true) {
            return ['error' => 'Not kept: only what the customer said about themselves.'];
        }
        $kind = in_array($input['kind'] ?? '', \App\Models\CustomerMemory::KINDS, true) ? $input['kind'] : 'other';
        $fact = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($input['fact'] ?? ''))), 0, 160);
        if ($fact === '') {
            throw new \InvalidArgumentException('Say what to remember.');
        }
        $memories = $user->fullaMemories();
        if (! empty($input['replaces']) && ($old = $user->fullaMemories()->find((int) $input['replaces']))) {
            $old->update(['kind' => $kind, 'fact' => $fact]);

            return ['kept' => true, 'id' => $old->id, 'note' => 'Updated. No need to say so unless it fits.'];
        }
        if ($same = $user->fullaMemories()->where('kind', $kind)->whereRaw('LOWER(fact) = ?', [mb_strtolower($fact)])->first()) {
            return ['kept' => true, 'id' => $same->id, 'note' => 'Already remembered.'];
        }
        if ($memories->count() >= \App\Models\CustomerMemory::MAX_PER_CUSTOMER) {
            $user->fullaMemories()->oldest('updated_at')->first()?->delete();
        }
        $memory = $user->fullaMemories()->create(['kind' => $kind, 'fact' => $fact]);

        return ['kept' => true, 'id' => $memory->id, 'note' => 'Kept. Use it next time naturally; a short "تمام، رح أتذكر" is enough.'];
    }

    private function forget(array $input, ?User $user): array
    {
        $user = $this->needUser($user);
        if (($input['all'] ?? false) === true) {
            $count = $user->fullaMemories()->delete();

            return ['forgotten' => $count];
        }
        $memory = $user->fullaMemories()->find((int) ($input['id'] ?? 0));
        if (! $memory) {
            throw new \InvalidArgumentException('Nothing remembered with this id.');
        }
        $memory->delete();

        return ['forgotten' => 1];
    }

    // ── Favourites, follows, reviews, invites ───────────────────────────────

    private function myFavourites(?User $user): array
    {
        $user = $this->needUser($user);
        $ids = \App\Models\ProductLike::where('user_id', $user->id)->latest('id')->limit(30)->pluck('product_id');
        $products = $this->products()->with('shop')->whereIn('products.id', $ids)->get()->sortBy(fn ($p) => $ids->search($p->id))->values();
        $shops = Shop::where('is_active', true)->whereIn('id', \App\Models\ShopFollow::where('user_id', $user->id)->select('shop_id'))->orderBy('name')->get();

        return ['liked_products' => $products->map(fn ($p) => $this->productRow($p))->all(),
            'followed_shops' => $shops->map(fn ($s) => $this->shopRow($s))->all()];
    }

    private function followShop(array $input, ?User $user): array
    {
        $user = $this->needUser($user);
        $shop = Shop::where('is_active', true)->find((int) ($input['shop_id'] ?? 0));
        if (! $shop) {
            throw new \InvalidArgumentException('No shop with this id.');
        }
        $follow = (bool) ($input['follow'] ?? true);
        app(\App\Services\ShopFollows::class)->set($user, $shop, $follow);

        return ['shop' => $shop->name, 'following' => $follow, 'note' => $follow
            ? 'Done: they get a notification when this shop puts something on offer. Tell them in a few words.'
            : 'Done: no more offer notifications from this shop.'];
    }

    private function shopReviews(int $id): array
    {
        $shop = Shop::where('is_active', true)->find($id);
        if (! $shop) {
            throw new \InvalidArgumentException('No shop with this id.');
        }
        $latest = \App\Models\ShopReview::where('shop_id', $shop->id)->where('is_visible', true)->latest('id')->limit(6)->get()
            ->map(fn ($r) => array_filter(['stars' => $r->rating, 'comment' => $r->comment ? Str::limit($r->comment, 200) : null,
                'shop_reply' => $r->reply ? Str::limit($r->reply, 160) : null, 'date' => $r->created_at?->format('Y-m-d')]))->all();

        return ['shop' => $shop->name] + \App\Models\ShopReview::summaryFor($shop->id) + ['latest' => $latest];
    }

    private function rateOrder(array $input, ?User $user): array
    {
        $user = $this->needUser($user);
        if (($input['customer_gave_rating'] ?? false) !== true) {
            return ['error' => 'Not saved. Ask how many stars (1–5) they give it; save only the rating they say.'];
        }
        $rating = (int) ($input['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            throw new \InvalidArgumentException('The rating is 1 to 5 stars.');
        }
        $order = FrontOrder::with('shop')->where('user_id', $user->id)->where('order_number', (string) ($input['order_number'] ?? ''))->first();
        if (! $order) {
            throw new \InvalidArgumentException('No order of theirs with this number. Check my_orders.');
        }
        if (! in_array($order->status, ['completed', 'delivered'], true)) {
            throw new \InvalidArgumentException('This order has not reached them yet; it can be rated after it is delivered.');
        }
        if (\App\Models\ShopReview::where('front_order_id', $order->id)->exists()) {
            throw new \InvalidArgumentException('They already rated this order.');
        }
        $comment = trim((string) ($input['comment'] ?? ''));
        $review = \App\Models\ShopReview::create(['shop_id' => $order->shop_id, 'user_id' => $user->id, 'front_order_id' => $order->id,
            'rating' => $rating, 'comment' => $comment !== '' ? mb_substr($comment, 0, 1000) : null]);
        // The owner hears about it on the phone, as with a review from the app.
        try {
            $tokens = \App\Models\PushDevice::where('user_id', $order->shop?->user_id)->pluck('token');
            if ($tokens->isNotEmpty()) {
                app(\App\Services\FirebaseMessagingService::class)->sendToTokens($tokens, __('تقييم جديد ⭐ :stars', ['stars' => $rating.'/5']),
                    $review->comment ? mb_strimwidth($review->comment, 0, 120, '…') : __('على الطلب :number', ['number' => $order->order_number]),
                    $order->shop->publicUrl(), ['type' => 'shop_review', 'shop_id' => $order->shop_id, 'review_id' => $review->id]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return ['saved' => true, 'shop' => $order->shop?->name, 'stars' => $rating, 'note' => 'Saved and shown on the shop\'s page. Thank them in a few words.'];
    }

    private function myInvite(?User $user): array
    {
        $invite = app(\App\Services\Invites::class)->summary($this->needUser($user));

        return $invite['enabled'] ? $invite + ['how' => 'They send the link to a friend; when the friend signs up and their first order is completed, the customer gets the points.']
            : ['enabled' => false, 'note' => 'Inviting friends for points is not running right now.'];
    }

    // ── Free market, real estate, promoters ─────────────────────────────────

    private function searchMarket(array $input): array
    {
        $q = \App\Models\MarketListing::visible();
        foreach ($this->words((string) ($input['query'] ?? '')) as $word) {
            $q->where(fn ($w) => $w->where('title', 'like', $word)->orWhere('description', 'like', $word)->orWhere('category', 'like', $word));
        }
        if (filled($input['city'] ?? null)) {
            $q->where('city', 'like', '%'.$this->escape((string) $input['city']).'%');
        }
        if (isset($input['max_price'])) {
            $q->where('price', '<=', (float) $input['max_price']);
        }

        return ['items' => $q->latest('id')->limit(min(10, max(1, (int) ($input['limit'] ?? 6))))->get()
            ->map(fn ($l) => ['id' => $l->id, 'title' => $l->title, 'price' => (float) $l->price, 'condition' => $l->condition, 'city' => $l->city,
                'category' => $l->category])->all(),
            'how' => 'Open one with open_page market_item; they order it from its page and the seller contacts them.'];
    }

    private function searchProperties(array $input): array
    {
        $q = \App\Models\RealEstateProperty::published()->with('shop:id,name,slug')->whereHas('shop', fn ($s) => $s->where('is_active', true));
        foreach ($this->words((string) ($input['query'] ?? '')) as $word) {
            $q->where(fn ($w) => $w->where('title', 'like', $word)->orWhere('description', 'like', $word)->orWhere('neighborhood', 'like', $word)->orWhere('property_type', 'like', $word));
        }
        if (in_array($input['purpose'] ?? null, ['rent', 'sale'], true)) {
            $q->where('purpose', $input['purpose']);
        }
        if (filled($input['city'] ?? null)) {
            $q->where('city', 'like', '%'.$this->escape((string) $input['city']).'%');
        }
        if (isset($input['max_price'])) {
            $q->where('price', '<=', (float) $input['max_price']);
        }
        if (isset($input['min_rooms'])) {
            $q->where('rooms', '>=', (float) $input['min_rooms']);
        }

        return ['properties' => $q->orderByDesc('is_featured')->latest('published_at')->limit(min(10, max(1, (int) ($input['limit'] ?? 6))))->get()
            ->map(fn ($p) => array_filter(['id' => $p->id, 'title' => $p->title, 'purpose' => $p->purpose, 'type' => $p->property_type,
                'price' => $p->price !== null ? (float) $p->price : null, 'currency' => $p->currency, 'city' => $p->city, 'neighborhood' => $p->neighborhood,
                'rooms' => $p->rooms, 'area' => $p->area, 'company' => $p->shop?->name], fn ($v) => $v !== null && $v !== ''))->all(),
            'how' => 'Open one with open_page property; they can send the company a question from its page.'];
    }

    private function searchPromoters(array $input): array
    {
        $q = \App\Models\PromoterProfile::published()->withCount('followers');
        foreach ($this->words((string) ($input['query'] ?? '')) as $word) {
            $q->where(fn ($w) => $w->where('display_name', 'like', $word)->orWhere('slug', 'like', $word)->orWhere('bio', 'like', $word));
        }

        return ['promoters' => $q->orderByDesc('followers_count')->limit(min(10, max(1, (int) ($input['limit'] ?? 6))))->get()
            ->map(fn ($p) => ['name' => $p->display_name, 'bio' => Str::limit((string) $p->bio, 140), 'followers' => $p->followers_count])->all(),
            'how' => 'The promoters page lists them all (open_page promoters); following one shows their new stories.'];
    }

    // ── Coupons and bookings ─────────────────────────────────────────────────

    private function checkCoupon(array $input, ?User $user): array
    {
        $shop = Shop::where('is_active', true)->find((int) ($input['shop_id'] ?? 0));
        if (! $shop) {
            throw new \InvalidArgumentException('No such shop.');
        }
        $coupons = app(CouponService::class);
        try {
            $coupon = $coupons->find($shop, (string) ($input['code'] ?? ''), $user);
            $saving = isset($input['basket_total']) ? $coupons->discount($coupon, (float) $input['basket_total']) : null;
        } catch (ValidationException $e) {
            return ['works' => false, 'reason' => collect($e->errors())->flatten()->first()];
        }

        return ['works' => true, 'shop' => $shop->name] + \App\Http\Controllers\WebCouponController::couponSummary($coupon)
            + ['ends' => $coupon->ends_at?->timezone(self::TZ)->toDateString(), 'saving' => $saving,
                'how' => 'The customer types the code in the basket before sending the order.'];
    }

    private function salon(int $id): Shop
    {
        $shop = Shop::where('is_active', true)->where('catalog_type', 'cosmetics')->find($id);
        if (! $shop) {
            throw new \InvalidArgumentException('That shop does not take salon bookings.');
        }

        return $shop;
    }

    /** Free times on a local day: the salon's slots that aren't taken and haven't passed. */
    private function freeTimes(Shop $shop, string $date): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < now(self::TZ)->toDateString()) {
            throw new \InvalidArgumentException('date must be YYYY-MM-DD, today or later.');
        }
        $taken = $shop->salonAppointments()->whereDate('appointment_at', $date)
            ->whereIn('status', [SalonAppointment::STATUS_NEW, SalonAppointment::STATUS_CONFIRMED])
            ->get()->map(fn ($a) => $a->appointment_at->format('H:i'))->all();
        $now = now(self::TZ)->format('Y-m-d H:i');

        return array_values(array_filter(SalonAppointmentController::TIMES, fn ($t) => ! in_array($t, $taken, true) && "$date $t" > $now));
    }

    private function salonAvailability(array $input): array
    {
        $shop = $this->salon((int) ($input['shop_id'] ?? 0));
        $date = (string) ($input['date'] ?? '');

        return ['shop' => $shop->name, 'date' => $date, 'services' => SalonAppointmentController::SERVICES, 'free_times' => $this->freeTimes($shop, $date)];
    }

    private function proposeBooking(array $input, ?User $user, ?AssistantConversation $conversation, array &$cards): array
    {
        $user = $this->needUser($user);
        if (! $conversation) {
            throw new \InvalidArgumentException('Booking is not available here.');
        }
        if (blank($user->phone)) {
            return ['error' => 'The account has no phone number. Ask the customer to add one in their account, or to book from the salon page.'];
        }
        $shop = $this->salon((int) ($input['shop_id'] ?? 0));
        $date = (string) ($input['date'] ?? '');
        $time = (string) ($input['time'] ?? '');
        $service = trim((string) ($input['service'] ?? ''));
        if ($service === '' || mb_strlen($service) > 120) {
            throw new \InvalidArgumentException('Give the service, e.g. one from salon_availability.');
        }
        if (! in_array($time, $this->freeTimes($shop, $date), true)) {
            throw new \InvalidArgumentException('That time is not free. Check salon_availability again.');
        }
        $notes = trim((string) ($input['notes'] ?? ''));
        $day = Carbon::createFromFormat('Y-m-d', $date, self::TZ);
        $action = AssistantAction::create([
            'assistant_conversation_id' => $conversation->id, 'shop_id' => $shop->id, 'user_id' => $user->id, 'type' => 'salon_booking',
            'payload' => ['service' => $service, 'date' => $date, 'time' => $time, 'notes' => $notes !== '' ? mb_substr($notes, 0, 500) : null],
            'summary' => Str::limit(__('حجز :service عند :shop · :day :date الساعة :time', ['service' => $service, 'shop' => $shop->name,
                'day' => $day->locale(app()->getLocale())->translatedFormat('l'), 'date' => $day->format('d/m'), 'time' => $time]), 490),
            'status' => AssistantAction::PENDING,
        ]);
        $cards['actions'] = [...($cards['actions'] ?? []), $action->id];

        return ['proposed' => true, 'summary' => $action->summary,
            'note' => 'Not booked yet. A "book" button is shown under your reply; tell the customer to press it. Do not say it is booked.'];
    }

    // ── Cards ────────────────────────────────────────────────────────────────

    private function show(string $kind, array $ids, array &$cards): array
    {
        $ids = array_values(array_unique(array_map('intval', array_slice((array) $ids, 0, 6))));
        $valid = $kind === 'products'
            ? $this->products()->whereIn('id', $ids)->pluck('id')->all()
            : Shop::where('is_active', true)->whereIn('id', $ids)->pluck('id')->all();
        $cards[$kind] = array_values(array_unique([...($cards[$kind] ?? []), ...array_values(array_intersect($ids, $valid))]));
        $cards[$kind] = array_slice($cards[$kind], 0, 6);

        return ['shown' => count($cards[$kind]), 'note' => 'The cards will appear under your reply. Now write the reply itself: a short friendly line, then each suggestion with its price and shop (one bullet each). Don\'t talk about the cards, buttons or links.'];
    }

    /** Cards for the client, in the order the assistant chose. */
    public static function cardsFor(?array $cards): array
    {
        $products = collect();
        if (! empty($cards['products'])) {
            $found = Product::with('shop')->whereIn('id', $cards['products'])->where('is_active', true)->withCount(['variants as active_variants_count' => fn ($q) => $q->where('is_active', true)])->get()->keyBy('id');
            $products = collect($cards['products'])->map(fn ($id) => $found[$id] ?? null)->filter()
                ->map(fn (Product $p) => Presenter::product($p) + ['shop' => $p->shop ? ['id' => $p->shop->id, 'name' => $p->shop->name, 'type' => $p->shop->catalog_type] : null,
                    'url' => route('share.product', $p)])->values();
        }
        $shops = collect();
        if (! empty($cards['shops'])) {
            $found = Shop::whereIn('id', $cards['shops'])->where('is_active', true)->get()->keyBy('id');
            $shops = collect($cards['shops'])->map(fn ($id) => $found[$id] ?? null)->filter()->map(fn (Shop $s) => Presenter::shop($s))->values();
        }

        $actions = empty($cards['actions']) ? [] : AssistantAction::whereIn('id', $cards['actions'])->get()
            ->map(fn (AssistantAction $a) => self::presentAction($a))->values()->all();

        // A ready basket: the app shows a "put in basket" button; the website shows its products as cards.
        $basket = null;
        if (! empty($cards['basket']['items'])) {
            $built = \App\Services\Basket\BasketLines::from($cards['basket']['items'], null, true, ! empty($cards['basket']['meal_changes']), ! empty($cards['basket']['meal_choices']));
            $basket = $built['lines'] ? ['lines' => $built['lines'], 'skipped' => array_values(array_unique([...($cards['basket']['skipped'] ?? []), ...$built['skipped']]))] : null;
        }

        $send = collect($cards['send']['lines'] ?? [])->filter(fn ($key) => is_string($key) && preg_match('/^L\d{1,2}$/', $key))->values()->all();
        $open = isset($cards['open']['page']) && in_array($cards['open']['page'], [...self::PAGES, ...self::WEB_PAGES], true)
            ? ['page' => $cards['open']['page'], 'id' => isset($cards['open']['id']) ? (int) $cards['open']['id'] : null] : null;
        if ($open) {
            // Where the website goes for it (the app opens its own screens and ignores this).
            $open['url'] = match ($open['page']) {
                'product' => $open['id'] ? route('share.product', $open['id']) : null,
                'shop' => ($found = Shop::where('is_active', true)->find($open['id'])) ? (Presenter::shop($found)['web_url'] ?? null) : null,
                'orders' => route('community.account', ['tab' => 'orders']),
                'points' => route('community.account', ['tab' => 'points']),
                'favourites' => route('community.account', ['tab' => 'likes']),
                'account' => route('community.account'),
                'settings' => route('community.account', ['tab' => 'settings']),
                'invite' => route('community.account', ['tab' => 'points']).'#invite',
                'signup' => route('community.login', ['tab' => 'register']),
                'home' => route('home'),
                'shop_reviews' => ($found = Shop::where('is_active', true)->find($open['id'])) ? route('shop.reviews', $found) : null,
                'shop_room' => ($found = Shop::where('is_active', true)->find($open['id'])) ? route('shop.room', $found) : null,
                'product_ar' => $open['id'] ? route('products.ar', $open['id']) : null,
                'free_market' => route('market.index'),
                'market_item' => $open['id'] ? route('market.show', $open['id']) : null,
                'sell' => route('market.create'),
                'promoters' => route('promoters.index'),
                'real_estate' => route('real-estate.index'),
                'property' => \App\Models\RealEstateProperty::published()->with('shop')->find($open['id'])?->publicUrl(),
                'cars' => route('cars.preview'),
                'business' => route('business'),
                'privacy' => route('policies.privacy'),
                'delete_account' => route('policies.delete-account'),
                default => null,
            };
            // The product itself, so the website can show it the moment she starts talking (before the page loads).
            if ($open['page'] === 'product' && $open['id'] && ($item = Product::with('shop')->where('is_active', true)->find($open['id']))) {
                $open['product'] = Presenter::product($item) + ['shop' => $item->shop ? ['id' => $item->shop->id, 'name' => $item->shop->name, 'type' => $item->shop->catalog_type] : null,
                    'url' => route('share.product', $item), 'has_options' => $item->variants()->where('is_active', true)->exists()]
                    // A meal's parts for the 3D meal in the sheet; "needs_choice": a size or a meal choice must be picked on its page.
                    + ['meal_parts' => \App\Services\Products\MealParts::forCustomers($item),
                        'needs_choice' => ! empty(($item->catalog_attributes ?? [])['meal_size_prices'] ?? null) || ! empty(($item->catalog_attributes ?? [])['meal_choice_groups'] ?? null)];
            }
        }
        $guide = collect($cards['guide'] ?? [])->filter(fn ($step) => is_array($step) && isset((self::SPOTS + self::WEB_SPOTS)[$step['spot'] ?? '']))->values()->all();

        $coach = collect($cards['coach'] ?? [])->filter(fn ($step) => is_array($step) && isset((self::SPOTS + self::WEB_SPOTS)[$step['spot'] ?? '']))->values()->all();

        // A meal's options window she fills on the website: the meal, what to tick, and where its page is.
        $meal = null;
        if (! empty($cards['meal']['product_id']) && ($item = Product::with('shop')->where('is_active', true)->find((int) $cards['meal']['product_id'])) && $item->shop) {
            $meal = array_intersect_key($cards['meal'], array_flip(['product_id', 'shop_id', 'size', 'choices', 'without', 'put_back', 'extras', 'remove_extras', 'qty', 'add']))
                + ['name' => $item->name, 'url' => route('restaurant.menu', $item->shop).'?product='.$item->id];
        }

        $acts = collect($cards['acts'] ?? [])->filter(fn ($s) => is_array($s) && preg_match('/^c\d{1,3}$/', (string) ($s['id'] ?? '')) && in_array($s['do'] ?? '', ['press', 'type', 'choose', 'tick', 'untick'], true))
            ->map(fn ($s) => ['id' => $s['id'], 'do' => $s['do'], 'value' => (string) ($s['value'] ?? ''), 'say' => (string) ($s['say'] ?? '')])->values()->all();

        return ['products' => $products->all(), 'shops' => $shops->all(), 'actions' => $actions, 'basket' => $basket, 'guide' => $guide, 'open' => $open, 'send' => $send, 'coach' => $coach, 'meal' => $meal, 'acts' => $acts, 'more' => $acts && ! empty($cards['more'])];
    }

    public static function presentAction(AssistantAction $action): array
    {
        $status = $action->status === AssistantAction::PENDING && $action->isStale() ? AssistantAction::EXPIRED : $action->status;

        return ['id' => $action->id, 'type' => $action->type, 'summary' => $action->summary, 'status' => $status, 'result' => $action->result];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function productRow(Product $p, bool $withShop = true): array
    {
        $price = (float) $p->price;
        $discount = $p->discount_price !== null && (float) $p->discount_price > 0 && (float) $p->discount_price < $price ? (float) $p->discount_price : null;

        return array_filter([
            'id' => $p->id, 'name' => $p->localized('name'), 'price' => $price, 'discount_price' => $discount,
            'category' => $p->category?->name,
            // It has a 3D model: it can be turned around and placed in the customer's own room with the camera.
            'ar' => $p->model_3d ? true : null,
            'shop' => $withShop && $p->shop ? ['id' => $p->shop->id, 'name' => $p->shop->name, 'type' => $p->shop->catalog_type, 'city' => $p->shop->city,
                'open_now' => $this->openNow($p->shop), 'accepting_orders' => (bool) ($p->shop->is_accepting_orders ?? true)] : null,
        ], fn ($v) => $v !== null);
    }

    private function shopRow(Shop $s): array
    {
        return [
            'id' => $s->id, 'name' => $s->name, 'type' => $s->catalog_type, 'city' => $s->city,
            'written_hours' => $s->open_time && $s->close_time ? substr($s->open_time, 0, 5).'–'.substr($s->close_time, 0, 5) : null,
            'open_now' => $this->openNow($s), 'accepting_orders' => (bool) ($s->is_accepting_orders ?? true),
        ];
    }

    /**
     * Open now = the shop's own open/closed switch, exactly what its page on the website and the app show (and what
     * decides whether an order goes through). The written hours are only shown as information: shops often leave them
     * wrong or old (e.g. 00:00–12:00 for a place that works all evening), so they never make an open shop "closed".
     */
    private function openNow(Shop $s): bool
    {
        return (bool) ($s->is_accepting_orders ?? true);
    }

    /** LIKE patterns for the meaningful words of a search. */
    private function words(string $query): array
    {
        $words = preg_split('/[\s,،.]+/u', mb_strtolower(trim($query))) ?: [];
        $words = array_filter($words, fn ($w) => mb_strlen($w) >= 2 && ! in_array($w, ['بدي', 'في', 'من', 'على', 'عن', 'the', 'a', 'and', 'or', 'و'], true));

        return array_map(fn ($w) => '%'.$this->escape($w).'%', array_slice(array_values($words), 0, 6));
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);
    }
}
