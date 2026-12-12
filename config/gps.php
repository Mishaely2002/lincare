<?php

return [

    'tiles' => [
        'url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAP_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap</a> contributors'),
        'max_zoom' => (int) env('MAP_TILE_MAX_ZOOM', 19),
    ],

    'default_center' => [-6.7924, 39.2083],

    'bounds' => ['lat_min' => -12.2, 'lat_max' => -0.8, 'lng_min' => 29.0, 'lng_max' => 41.0],

    'max_accuracy_m' => (int) env('GPS_MAX_ACCURACY_M', 3000),
    'warn_accuracy_m' => (int) env('GPS_WARN_ACCURACY_M', 100),

    'live' => [
        'session_minutes' => (int) env('GPS_LIVE_SESSION_MINUTES', 60),
        'min_interval_seconds' => (int) env('GPS_LIVE_MIN_INTERVAL', 5),
        'min_movement_m' => (int) env('GPS_LIVE_MIN_MOVEMENT_M', 8),
        'heartbeat_seconds' => (int) env('GPS_LIVE_HEARTBEAT', 60),
        'poll_seconds' => (int) env('GPS_LIVE_POLL_SECONDS', 10),
    ],

    'retention_days' => (int) env('GPS_RETENTION_DAYS', 30),
];
