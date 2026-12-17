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
    'furniture_appliances' => [
        'classic' => [
            'name' => 'الكلاسيكي',
            'blurb' => 'صفحة الأثاث المعروفة: صور العرض فوق، والقطع حسب الغرفة بكروت.',
            'accent' => '#b98b5e',
            'ground' => '#f5efe6',
        ],
        'showroom' => [
            'name' => 'المعرض',
            'blurb' => 'القطعة قدام الزبون مجسّمة: بيلفّها بالسكرول، بيغيّر لونها، بيشوف مقاساتها، وبكبسة بيحطها بغرفته بالكاميرا.',
            'accent' => '#a8502c',
            'ground' => '#ebe5db',
            // How many pieces get a screen of their own at the top (the ones with a 3D model).
            'showcase' => 3,
            'options' => ['title', 'tagline', 'accent', 'featured', 'film'],
        ],
        'luxe' => [
            'name' => 'الفاخر',
            'blurb' => 'معرض ليلي غامق وفخم: فيلم بيفتح الصفحة والضو بيكشف القطع، وبعده القطع وحدة وحدة بصور كبيرة زي المجلة.',
            'accent' => '#c9a15c',
            'ground' => '#14110e',
            'showcase' => 3,
            'options' => ['title', 'tagline', 'accent', 'film'],
        ],
    ],
];
