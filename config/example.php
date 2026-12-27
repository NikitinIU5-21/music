<?php
declare(strict_types=1);
// Copy outside the public document root; never commit real credentials.
return [
    'telegramNotificationCodeKey'=>'',
    'telegramNotificationLookupKey'=>'',
    'telegramNotificationEncryptionKey'=>'',
    'telegramNotificationKeyId'=>'',
    'applicationId'=>'myvocaldiary',
    'registrationEnabled'=>false,
    'emailLinkEnabled'=>false, // registration links only, independent of password recovery
    'registrationSmtpPassword'=>'', // private password for no-reply@myvocaldiary.ru
    'emailDeliveryEnabled'=>false, // enable after actual delivery is configured and tested
    'telegramEnabled'=>false, // enable after bot delivery is configured and tested
    'telegramProofKey'=>'',
    'telegramBotId'=>'',
    'telegramBotUsername'=>'',
    'telegramBotToken'=>'',
    'telegramWebhookSecret'=>'',
    'accountDeletionRequestsEnabled'=>false,
    'origin'=>'https://REPLACE_WITH_TEST_HOST',
    'rateLimitKey'=>'', // 32 random bytes encoded as hex; private configuration only
    'contactCodeKey'=>'',
    'contactLookupKey'=>'',
    'contactEncryptionKey'=>'',
    'contactKeyId'=>'',
    'dummyPasswordHash'=>'', // Argon2id, memory 65536, time 3, threads 1
    'deliverPasswordReset'=>null, // trusted password reset delivery callback
    'passwordResetUrl'=>'https://REPLACE_WITH_TEST_HOST/',
    'deliverContactCode'=>null, // trusted callable returning true on successful delivery
    'legalDocumentDirectory'=>'', // private directory of immutable UTF-8 documents
    'legalDocumentsPublished'=>false, // enable only after approved documents are published
    'liveRegistrationUi'=>false,
    'database'=>[
        'dsn'=>'mysql:host=127.0.0.1;dbname=REPLACE_WITH_DEDICATED_DATABASE;charset=utf8mb4',
        'user'=>'',
        'password'=>'',
    ],
];
