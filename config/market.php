<?php

// المتجر الحر: categories, conditions and suggested cities for community listings.
return [
    'categories' => [
        'clothing' => 'ملابس وأحذية',
        'electronics' => 'إلكترونيات وجوالات',
        'home' => 'بيت وأثاث',
        'beauty' => 'تجميل وعناية',
        'kids' => 'أطفال وألعاب',
        'sports' => 'رياضة',
        'vehicles' => 'سيارات وقطع',
        'food' => 'أكل وحلويات بيتية',
        'handmade' => 'أشغال يدوية',
        'books' => 'كتب وقرطاسية',
        'other' => 'أشياء ثانية',
    ],
    'conditions' => [
        'new' => 'جديد',
        'used' => 'مستعمل',
    ],
    'cities' => ['رام الله', 'نابلس', 'الخليل', 'جنين', 'طولكرم', 'قلقيلية', 'بيت لحم', 'أريحا', 'سلفيت', 'طوباس', 'القدس', 'الناصرة', 'حيفا', 'يافا', 'عكا', 'أم الفحم', 'الطيبة', 'رهط', 'غزة'],
    'max_images' => 6,
    'max_active_listings' => 50,

    // Auctions: the seller sets a start price and the smallest raise; to bid, a member puts a deposit on hold
    // from their wallet (back to them if they don't win; the winner's comes back once the sale is done).
    'auction' => [
        'durations' => [1, 3, 5, 7], // days
        'deposit_percent' => 10,     // of the start price
        'deposit_min' => 20,
        'deposit_max' => 1000,
        // A bid in the last minutes moves the end, so nobody wins by bidding in the last second.
        'extend_minutes' => 2,
    ],
];
