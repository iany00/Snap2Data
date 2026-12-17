<?php

/*
 * Proxies allowed to set X-Forwarded-For / -Proto (Laravel's TrustProxies
 * middleware reads this). Behind a reverse proxy this must be set, or every
 * visitor has the proxy's IP (one rate-limit bucket for everyone) and asset
 * URLs come out as http:// on an https page.
 *
 * "*" trusts whoever connects, which is safe only when nothing but the proxy
 * can reach the app: docker-compose.yml publishes the port on 127.0.0.1 only.
 * Unset (the default outside Docker): no proxy is trusted.
 */
return [
    'proxies' => env('TRUSTED_PROXIES'),
];
