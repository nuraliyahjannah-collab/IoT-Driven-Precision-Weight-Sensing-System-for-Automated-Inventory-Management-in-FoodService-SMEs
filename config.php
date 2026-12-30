<?php
// Application settings. Set production values in Railway Variables.

return [
    'api_key' => getenv('API_KEY') ?: 'CHANGE_ME_LOCAL_API_KEY',

    'mysql' => [
        'host' => getenv('MYSQLHOST') ?: (getenv('DB_HOST') ?: 'localhost'),
        'port' => getenv('MYSQLPORT') ?: (getenv('DB_PORT') ?: '3306'),
        'user' => getenv('MYSQLUSER') ?: (getenv('DB_USERNAME') ?: 'root'),
        'pass' => getenv('MYSQLPASSWORD') ?: (getenv('DB_PASSWORD') ?: ''),
        'name' => getenv('MYSQLDATABASE') ?: (getenv('DB_DATABASE') ?: 'stockinventory_db'),
    ],

    'items' => [
        ['name' => 'Sugar', 'field' => 'sugar', 'min' => 0.5, 'max' => 5, 'image' => 'images/sugar.png'],
        ['name' => 'Flour', 'field' => 'flour', 'min' => 0.5, 'max' => 5, 'image' => 'images/flour.png'],
        ['name' => 'Cocoa Powder', 'field' => 'cocoa', 'min' => 0.2, 'max' => 5, 'image' => 'images/cocoa powder.png'],
    ],

    'telegram' => [
        'bot_token' => getenv('TELEGRAM_BOT_TOKEN') ?: '',
        'chat_ids' => array_values(array_filter(array_map('trim', explode(',', getenv('TELEGRAM_CHAT_IDS') ?: '')))),
    ],
];


