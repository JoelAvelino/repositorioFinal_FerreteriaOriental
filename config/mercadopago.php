<?php

return [
    'enabled' => false,
    'access_token' => getenv('MERCADOPAGO_ACCESS_TOKEN') ?: null,
    'api_base_url' => 'https://api.mercadopago.com',
    'timeout_seconds' => 10,
];
