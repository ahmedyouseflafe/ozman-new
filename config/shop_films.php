<?php

/*
 * Opening films: a short video cut into pictures (a wide cut for computers and a tall one for phones) that fills the
 * first screen of a shop's page and is played by the customer's scroll, with a few big headlines over it. A film is
 * only the page's opening; nothing is sold from it. Each belongs to a kind of shop and to the looks it suits; the
 * first one listed for a look is the one that look opens with until the shop picks another (or none).
 *
 * The pictures live under public/{base}NNN.webp. The headlines are the film's own words; a shop can write its own
 * over them from its "شكل المحل" page.
 */
return [
    'room-born' => [
        'name' => 'الغرفة بتتفرش',
        'blurb' => 'غرفة فاضية وضو الشمس، والقطع بتوصل وحدة وحدة لحد ما تصير بيت.',
        'catalog' => 'furniture_appliances',
        'templates' => ['showroom'],
        'tone' => ['bg' => '#e6dfd3', 'ink' => '#1d1a16'],
        'base' => 'templates/showroom/story/demo-room/f-', 'count' => 192, 'width' => 1280, 'height' => 720,
        'base_tall' => 'templates/showroom/story/demo-room-tall/f-', 'count_tall' => 192,
        'poster' => 'templates/showroom/story/demo-room/f-191.webp',
        'headlines' => [
            ['from' => 0, 'ar' => 'كل بيت|بيبدأ فاضي.', 'he' => 'כל בית|מתחיל ריק.', 'en' => 'Every home|starts empty.'],
            ['from' => 0.2, 'ar' => 'قطعة|ورا قطعة.', 'he' => 'פריט|אחרי פריט.', 'en' => 'Piece|by piece.'],
            ['from' => 0.55, 'ar' => 'لحد ما|يصير إلك.', 'he' => 'עד שהוא|נהיה שלכם.', 'en' => 'Until it|becomes yours.'],
            ['from' => 0.86, 'ar' => 'هلقيت|صار بيت.', 'he' => 'עכשיו|זה בית.', 'en' => 'Now|it is home.'],
        ],
    ],
    'night-light' => [
        'name' => 'الضو بيكشف',
        'blurb' => 'صالون بالعتمة، وضو دافي بيمشي على القطع وبيكشفها وحدة وحدة.',
        'catalog' => 'furniture_appliances',
        'templates' => ['luxe'],
        'tone' => ['bg' => '#14110e', 'ink' => '#f4ecdf'],
        'base' => 'templates/luxe/film/night-light/f-', 'count' => 192, 'width' => 1280, 'height' => 720,
        'base_tall' => 'templates/luxe/film/night-light-tall/f-', 'count_tall' => 192,
        'poster' => 'templates/luxe/film/night-light/f-191.webp',
        'headlines' => [
            ['from' => 0, 'ar' => 'بالعتمة|كل إشي بيتشابه.', 'he' => 'בחושך|הכול נראה אותו דבר.', 'en' => 'In the dark|everything looks alike.'],
            ['from' => 0.22, 'ar' => 'لحد ما|يوصلها الضو.', 'he' => 'עד שהאור|מגיע.', 'en' => 'Until the light|finds it.'],
            ['from' => 0.58, 'ar' => 'تفاصيل|بتنشاف عن قرب.', 'he' => 'פרטים|שרואים מקרוב.', 'en' => 'Details|worth a closer look.'],
            ['from' => 0.86, 'ar' => 'هاد|مش أي أثاث.', 'he' => 'זה לא|סתם ריהוט.', 'en' => 'This is not|just furniture.'],
        ],
    ],
];
