<?php

return [
    'annual_plans' => [
        'toad' => ['name' => 'Toad', 'price' => 49.90, 'monthly_gb' => 100],
        'yoshi' => ['name' => 'Yoshi', 'price' => 99.90, 'monthly_gb' => 280],
        'luigi' => ['name' => 'Luigi', 'price' => 129.90, 'monthly_gb' => 440],
        'mario' => ['name' => 'Mario', 'price' => 169.90, 'monthly_gb' => 640],
        'fire_mario' => ['name' => 'Fire Mario', 'price' => 219.90, 'monthly_gb' => 880],
        'galaxy' => ['name' => 'Galaxy', 'price' => 299.90, 'monthly_gb' => 1280],
        'rainbow_star' => ['name' => 'Rainbow Star', 'price' => 399.90, 'monthly_gb' => 1800],
    ],

    /*
     * Monthly recurring plans. coins_value is the price in the user's local currency
     * (1 coin = 1 unit of their currency). monthly_gb is the same franquia as the
     * corresponding annual plan tier. No Toad monthly by design.
     */
    'monthly_plans' => [
        'yoshi'        => ['name' => 'Yoshi',        'coins_value' => 4.99,  'monthly_gb' => 140],
        'luigi'        => ['name' => 'Luigi',         'coins_value' => 6.99,  'monthly_gb' => 220],
        'mario'        => ['name' => 'Mario',         'coins_value' => 11.99, 'monthly_gb' => 320],
        'galaxy'       => ['name' => 'Galaxy',        'coins_value' => 19.99, 'monthly_gb' => 640],
        'rainbow_star' => ['name' => 'Rainbow Star',  'coins_value' => 24.99, 'monthly_gb' => 900],
    ],
    'data_packs' => [
        'cogumelo' => ['name' => 'Cogumelo', 'price' => 9.90, 'data_gb' => 15],
        'pokebola' => ['name' => 'Pokebola', 'price' => 19.90, 'data_gb' => 25],
        'great_ball' => ['name' => 'Great Ball', 'price' => 34.90, 'data_gb' => 50],
        'ultra_ball' => ['name' => 'Ultra Ball', 'price' => 49.90, 'data_gb' => 75],
        'star' => ['name' => 'Star', 'price' => 59.90, 'data_gb' => 100],
        'master_ball' => ['name' => 'Master Ball', 'price' => 79.90, 'data_gb' => 150],
        'one_up_pack' => ['name' => '1-Up Pack', 'price' => 99.90, 'data_gb' => 200],
        'rainbow_pack' => ['name' => 'Rainbow Pack', 'price' => 119.90, 'data_gb' => 250],
    ],
];

