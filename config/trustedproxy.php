<?php

return [
    // Comma separated addresses, or * to trust whatever connects.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
