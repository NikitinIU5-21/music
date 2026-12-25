<?php
declare(strict_types=1);
// Copy outside the public document root; never commit real credentials.
return [
    'applicationId'=>'myvocaldiary',
    'database'=>[
        'dsn'=>'mysql:host=127.0.0.1;dbname=REPLACE_WITH_DEDICATED_DATABASE;charset=utf8mb4',
        'user'=>'',
        'password'=>'',
    ],
];
