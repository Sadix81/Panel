<?php

return [
    'mode' => env('PANEL_MODE', 'store'),
    'key_hash' => env('PANEL_INSTALLATION_KEY_SHA256'),
    'stores' => json_decode(env('PANEL_STORES_JSON', '{}'), true, flags: JSON_THROW_ON_ERROR),
];
