<?php

/*
 * Reverse proxies / load balancers in front of the site (hosting panel proxy, Cloudflare).
 * TRUSTED_PROXIES="*" trusts the proxy that connects to PHP, or list IPs/CIDRs separated by commas.
 * Empty (default) = no proxy trusted, so visitors cannot fake their IP address.
 */
$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [
    'proxies' => $proxies === '' ? null : ($proxies === '*' || $proxies === '**' ? $proxies : array_map('trim', explode(',', $proxies))),
];
