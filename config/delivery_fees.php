<?php

/*
 * What a restaurant charges to deliver an order, by where the customer is: in the restaurant's own town, or
 * anywhere else. Keyed by the shop's slug; a restaurant that is not here delivers at no charge.
 * The customer picks one of the two when ordering for delivery (the restaurant sees the choice with the address).
 */
return [
    'bankai-sushi' => [
        'town' => ['ar' => 'المغار', 'he' => 'מגאר', 'en' => 'Maghar'],
        'local' => 20,
        'far' => 35,
    ],
    // The staging demo restaurant, so the charge can be tried there (there is no such shop on the live site).
    'demo-restaurant' => [
        'town' => ['ar' => 'رام الله', 'he' => 'רמאללה', 'en' => 'Ramallah'],
        'local' => 20,
        'far' => 35,
    ],
];
