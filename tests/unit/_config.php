<?php

// The database comes from the environment so CI can run the same tests on SQLite (default) and MySQL/MariaDB.
return [
    'id' => 'payment-tests',
    'class' => \yii\console\Application::class,
    'basePath' => \Yii::getAlias('@tests'),
    'runtimePath' => \Yii::getAlias('@tests/_output'),
    'bootstrap' => ['log'],
    'controllerMap' => [
        'migrate' => [
            'class' => 'yii\console\controllers\MigrateController',
            'migrationPath' => null,
            'migrationNamespaces' => [
                'yii\payment\migrations',
            ],
        ],
    ],
    'components' => [
        'db' => [
            'class' => \yii\db\Connection::class,
            'dsn' => getenv('PAYMENT_TEST_DSN') ?: 'sqlite:' . codecept_output_dir('/db.sqlite'),
            'username' => getenv('PAYMENT_TEST_DB_USER') ?: null,
            'password' => getenv('PAYMENT_TEST_DB_PASSWORD') ?: null,
        ],
        'payment' => [
            'class' => \yii\payment\Gateway::class,
            'logging' => [
                'connection' => 'db',
                'tableName' => 'ginni_payment_logs',
            ],
            'records' => [
                'connection' => 'db',
                'tableName' => 'ginni_payment_records',
            ],
            'providers' => [
                // Dummy credentials: no test reaches the network, the API is replaced by a fake client.
                'razorpay' => [
                    'class' => \yii\payment\provider\RazorPay::class,
                    'countries' => ['IN'],
                    'apiKey' => 'rzp_test_dummykey',
                    'apiSecret' => 'dummy_api_secret',
                    'webhookSecret' => 'dummy_webhook_secret',
                ],
                'manual' => [
                    'class' => \yii\payment\provider\Manual::class,
                ],
            ],
        ],
        'log' => [
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                ],
            ],
        ],
    ],
];
