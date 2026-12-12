<?php

use yii\db\IntegrityException;
use yii\payment\tests\PaymentTestCase;

/**
 * The records table the migration creates, on whichever database the suite runs on (SQLite, MySQL, MariaDB).
 */
class MigrationTest extends PaymentTestCase
{
    private function insert(string $provider, string $orderRef, ?string $paymentRef): void
    {
        \Yii::$app->db->createCommand()->insert('ginni_payment_records', [
            'provider' => $provider,
            'order_ref' => $orderRef,
            'payment_ref' => $paymentRef,
            'amount' => 100,
            'currency' => 'INR',
            'status' => 'created',
            'created_at' => '2026-12-12 00:00:00',
            'updated_at' => '2026-12-12 00:00:00',
        ])->execute();
    }

    public function testTableHasTheExpectedColumns(): void
    {
        $columns = array_keys(\Yii::$app->db->getTableSchema('ginni_payment_records', true)->columns);

        foreach (['id', 'provider', 'order_ref', 'payment_ref', 'amount', 'currency', 'status', 'paid_amount', 'method', 'meta', 'raw', 'paid_at', 'created_at', 'updated_at'] as $column) {
            $this->assertContains($column, $columns);
        }
    }

    public function testOrderReferenceIsUniquePerProvider(): void
    {
        $this->insert('razorpay', 'order_1', null);
        $this->insert('manual', 'order_1', null);

        $this->expectException(IntegrityException::class);
        $this->insert('razorpay', 'order_1', null);
    }

    public function testPaymentReferenceIsUniquePerProvider(): void
    {
        $this->insert('razorpay', 'order_1', 'pay_1');
        $this->insert('manual', 'order_2', 'pay_1');

        $this->expectException(IntegrityException::class);
        $this->insert('razorpay', 'order_3', 'pay_1');
    }

    public function testManyOrdersMayWaitWithoutAPaymentReference(): void
    {
        $this->insert('razorpay', 'order_1', null);
        $this->insert('razorpay', 'order_2', null);

        $this->assertSame(2, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM ginni_payment_records')->queryScalar());
    }

    public function testRunningTheMigrationAgainChangesNothing(): void
    {
        $this->insert('razorpay', 'order_1', null);

        \Yii::$app->runAction('migrate/up', ['interactive' => 0]);

        $this->assertSame(1, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM ginni_payment_records')->queryScalar());
    }
}
