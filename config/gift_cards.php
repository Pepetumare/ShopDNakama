<?php

return [
    // Sale activation is a manual Housekeeping record after the operator verifies the ATOM receipt.
    // Physical and digital redemption remain closed pending approved accounting and owner-auth flows.
    'physical_redemption_enabled' => false,
    'digital_redemption_enabled' => false,
    'batch_limit' => 50,
    'card_width_mm' => 85.6,
    'card_height_mm' => 54,
    'cards_per_sheet' => 2,
    'print' => [
        'paper_profiles' => [
            '10x15' => [
                'label' => '10 × 15 cm',
                'width_mm' => 100.0,
                'height_mm' => 150.0,
                'slot_x_mm' => 7.2,
                'slot_y_mm' => [16.0, 74.0],
            ],
            '4x6' => [
                'label' => '4 × 6 pulgadas',
                'width_mm' => 101.6,
                'height_mm' => 152.4,
                'slot_x_mm' => 8.0,
                'slot_y_mm' => [18.4, 76.4],
            ],
        ],
        'default_profile' => [
            'paper_profile' => '10x15',
            'flip_mode' => 'left_right',
            'rotate_180' => false,
            'offset_x_mm' => 0.0,
            'offset_y_mm' => 0.0,
            'reverse_page_order' => false,
            'cut_guides' => true,
        ],
        'offset_limit_mm' => 2.0,
        'offset_step_mm' => 0.25,
    ],
    'font_path' => env('GIFT_CARDS_TTF_FONT'),
    'digest_key' => env('GIFT_CARDS_HASH_KEY'),
];
