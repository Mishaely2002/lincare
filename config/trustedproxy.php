<?php

$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [
    'proxies' => $proxies === '' ? null : ($proxies === '*' || $proxies === '**' ? $proxies : array_map('trim', explode(',', $proxies))),
];
