<?php

/*
 * The looks a shop can pick for its public page, per kind of shop. The first one of each kind is what a shop gets
 * until it picks another. A template never changes what the shop sells or how orders work: same products, prices,
 * basket and order flow, shown differently. Names and blurbs are shown to the shop owner (Arabic, translated in lang/).
 */
return [
    'restaurant' => [
        'classic' => [
            'name' => 'الكلاسيكي',
            'blurb' => 'المنيو الغامق المعروف: الأقسام على الجنب، والوجبات بكروت.',
            'accent' => '#08def4',
            'ground' => '#05070a',
        ],
        'noir' => [
            'name' => 'نوار',
            'blurb' => 'الوجبة هي البطل: عنوان ضخم، والوجبة بتنبني قدام الزبون طبقة طبقة وهو نازل بالصفحة، وبعدها المنيو كامل.',
            'accent' => '#1d1712',
            'ground' => '#f1e9da',
            // How many meals get a screen of their own at the top.
            'showcase' => 4,
            // What the shop can make its own in this look (the "شكل المحل" page shows a field for each).
            'options' => ['title', 'tagline', 'hero', 'accent', 'featured'],
        ],
    ],
];
