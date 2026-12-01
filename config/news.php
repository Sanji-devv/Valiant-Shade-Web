<?php

return [
    'public_cache_ttl' => (int) env('NEWS_PUBLIC_CACHE_TTL', 300),

    /** Aynı IP + haber için okunma sayacı en fazla bu kadar saatte bir artar. */
    'view_throttle_hours' => (int) env('NEWS_VIEW_THROTTLE_HOURS', 6),

    'types' => [
        'royal_news' => [
            'label' => 'Kraliyet Haberleri',
            'picker_label' => 'Kraliyet Haberleri',
            'badge_color' => 'primary',
            'category_icon' => 'icon-base ti tabler-crown',
            'filter_class' => 'filter-royal',
        ],
        'guild_news' => [
            'label' => 'Lonca Haberleri',
            'picker_label' => 'Lonca Haberleri',
            'badge_color' => 'success',
            'category_icon' => 'icon-base ti tabler-shield',
            'filter_class' => 'filter-guild',
        ],
        'local_news' => [
            'label' => 'Yerel Haberler',
            'picker_label' => 'Yerel Haberler',
            'badge_color' => 'dark',
            'category_icon' => 'icon-base ti tabler-map-pin',
            'filter_class' => 'filter-local',
        ],
        'gossip_whispers' => [
            'label' => 'Söylentiler ve dedikodular',
            'picker_label' => 'Söylentiler ve dedikodular',
            'badge_color' => 'warning',
            'category_icon' => 'icon-base ti tabler-message-circle-question',
            'filter_class' => 'filter-rumor',
        ],
        'expedition_reports' => [
            'label' => 'Sefer ve görevler',
            'picker_label' => 'Sefer ve görevler',
            'badge_color' => 'success',
            'category_icon' => 'icon-base ti tabler-scroll',
            'filter_class' => 'filter-expedition',
        ],
        'death_memorial' => [
            'label' => 'Ölüm ve anma',
            'picker_label' => 'Ölüm ve anma',
            'badge_color' => 'danger',
            'category_icon' => 'icon-base ti tabler-candle',
            'filter_class' => 'filter-fallen',
        ],
        'assassination_treason' => [
            'label' => 'Suikast ve İhanet',
            'picker_label' => 'Suikast ve İhanet',
            'badge_color' => 'danger',
            'category_icon' => 'icon-base ti tabler-swords',
            'filter_class' => 'filter-assassination',
        ],
        'mystery_prophecy' => [
            'label' => 'Gizem ve Kehanet',
            'picker_label' => 'Gizem ve Kehanet',
            'badge_color' => 'info',
            'category_icon' => 'icon-base ti tabler-eye',
            'filter_class' => 'filter-env',
        ],
    ],

    /**
     * Eski haberlerdeki birleştirilmiş news_type anahtarlarını yeni 8 kategoriye eşler.
     */
    'type_aliases' => [
        'royal_rumor' => 'gossip_whispers',
        'guild_rumor' => 'gossip_whispers',
        'environment_rumor' => 'gossip_whispers',
        'gossip_scandal' => 'gossip_whispers',
        'gossip_warning' => 'gossip_whispers',
        'guild_council' => 'guild_news',
        'treasury_funding' => 'guild_news',
        'expedition_victory' => 'expedition_reports',
        'expedition_call' => 'expedition_reports',
        'fallen_martyrs' => 'death_memorial',
        'death_fallen' => 'death_memorial',
        'memorial_ceremony' => 'death_memorial',
    ],

    'category_aliases' => [
        'Kraliyet Haberleri' => 'royal_news',
        'Kraliyet Haberi' => 'royal_news',
        'Kraliyet' => 'royal_news',
        'Lonca Haberleri' => 'guild_news',
        'Lonca Haberi' => 'guild_news',
        'Lonca & Meclis' => 'guild_news',
        'Lonca' => 'guild_news',
        'Yerel Haberler' => 'local_news',
        'Yerel' => 'local_news',
        'Söylentiler ve dedikodular' => 'gossip_whispers',
        'Söylenti & Dedikodu' => 'gossip_whispers',
        'Söylenti' => 'gossip_whispers',
        'Kraliyet Söylentisi' => 'gossip_whispers',
        'Lonca Söylentisi' => 'gossip_whispers',
        'Çevre Söylentileri' => 'gossip_whispers',
        'Ölüm ve anma' => 'death_memorial',
        'Ölüm & Anma' => 'death_memorial',
        'Sefer ve görevler' => 'expedition_reports',
        'Sefer & Görevler' => 'expedition_reports',
        'Seferler' => 'expedition_reports',
        'Suikast ve İhanet' => 'assassination_treason',
        'Suikast & İhanet' => 'assassination_treason',
        'Gizem ve Kehanet' => 'mystery_prophecy',
        'Gizem & Kehanet' => 'mystery_prophecy',
    ],

    'statuses' => [
        'pending' => 'Beklemede',
        'published' => 'Yayında',
        'rejected' => 'Reddedildi',
    ],
];
