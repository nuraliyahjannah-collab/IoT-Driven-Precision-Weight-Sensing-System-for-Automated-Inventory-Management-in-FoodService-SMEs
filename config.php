<?php
// =====================================================
// SETTINGS: edit this file only
// =====================================================

// Store the API key, database connection, stock items and Telegram settings.
return [
    'api_key' => 'stokKedai2026xQ7mP9',
    // MySQL database connection details.
    'mysql' => [
        'host' => 'localhost',
        'user' => 'root',
        'pass' => '',
        'name' => 'stockinventory_db',
    ],
    // Default item names, sensor fields, thresholds and image paths.
    'items' => [
        ['name' => 'Sugar',       'field' => 'sugar',  'min' => 0.5, 'max' => 5, 'image' => 'images/sugar.png'],
        ['name' => 'Flour',       'field' => 'flour',  'min' => 0.5, 'max' => 5,'image' => 'images/flour.png'],
        ['name' => 'Cocoa Powder', 'field' => 'cocoa', 'min' => 0.2, 'max' => 5, 'image' => 'images/cocoa powder.png'],
    ],


    // Telegram alerts. Leave bot_token empty to turn them off.
    // chat_ids: your own chat id, a group id (starts with -), or the supplier's id. Add as many as you like.
    'telegram' => [
        'bot_token' => '8939208156:AAEaU7TG2AqKWTBWJ7BGNbBxXFdkONdH4go',
        'chat_ids'  => [1563852093],
    ],

];  


