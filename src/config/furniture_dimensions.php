<?php

return [
    // Variants created before this rollout remain usable even when legacy data
    // assigned their product to a root category. Only new model confirmations
    // are required to use a leaf category.
    'leaf_enforcement_started_at' => env(
        'MODEL_SCALE_LEAF_ENFORCEMENT_STARTED_AT',
        '2026-07-16T00:00:00+07:00',
    ),

    'categories' => [
        'ghe-sofa' => [
            'name' => 'Ghế sofa',
            'width_cm' => [120, 350],
            'height_cm' => [60, 120],
            'depth_cm' => [70, 180],
        ],
        'ban-tra' => [
            'name' => 'Bàn trà',
            'width_cm' => [50, 160],
            'height_cm' => [25, 60],
            'depth_cm' => [40, 100],
        ],
        'ke-tv' => [
            'name' => 'Kệ TV',
            'width_cm' => [80, 240],
            'height_cm' => [35, 100],
            'depth_cm' => [30, 65],
        ],
        'tu-ke' => [
            'name' => 'Tủ kệ',
            'width_cm' => [40, 260],
            'height_cm' => [50, 240],
            'depth_cm' => [25, 80],
        ],
        'giuong-ngu' => [
            'name' => 'Giường ngủ',
            'width_cm' => [90, 220],
            'height_cm' => [25, 140],
            'depth_cm' => [190, 240],
        ],
        'tu-quan-ao' => [
            'name' => 'Tủ quần áo',
            'width_cm' => [60, 320],
            'height_cm' => [160, 260],
            'depth_cm' => [45, 80],
        ],
        'ban-dau-giuong' => [
            'name' => 'Bàn đầu giường',
            'width_cm' => [30, 80],
            'height_cm' => [35, 80],
            'depth_cm' => [30, 65],
        ],
        'ban-an' => [
            'name' => 'Bàn ăn',
            'width_cm' => [70, 300],
            'height_cm' => [68, 80],
            'depth_cm' => [70, 140],
        ],
        'ghe-an' => [
            'name' => 'Ghế ăn',
            'width_cm' => [40, 75],
            'height_cm' => [70, 120],
            'depth_cm' => [40, 75],
        ],
        'tu-bep' => [
            'name' => 'Tủ bếp',
            'width_cm' => [30, 300],
            'height_cm' => [40, 240],
            'depth_cm' => [30, 75],
        ],
    ],

    'default' => [
        'name' => 'Nội thất',
        'width_cm' => [20, 500],
        'height_cm' => [10, 300],
        'depth_cm' => [20, 300],
    ],
];
