<?php

namespace yii\payment\migrations;

/**
 * Creates the payment records table: one row per order, the place that makes payments idempotent.
 *
 * The table name and connection come from the `records` setting of the `payment` component, so an application can
 * keep its own prefix (for example `{{%ginni_payment_records}}`).
 */
class M261212090000PaymentRecords extends \yii\db\Migration
{
    public $tableName = '{{%payment_records}}';

    public function init()
    {
        /** @var \yii\payment\records\RecordStore|false $store */
        $store = \Yii::$app->payment->getRecordStore();
        if ($store === false) {
            throw new \Exception('The "records" setting of the payment component must be set.');
        }
        $this->tableName = $store->getTableName();
        $this->db = $store->getConnection();
        parent::init();
    }

    public function safeUp(): bool
    {
        $tableOptions = $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;

        $this->createTable($this->tableName, [
            'id' => $this->bigPrimaryKey(),
            'provider' => $this->string(50)->notNull(),
            'order_ref' => $this->string(100)->notNull(),
            'payment_ref' => $this->string(100)->null(),
            'amount' => $this->bigInteger()->notNull(),
            'currency' => $this->string(3)->notNull(),
            'status' => $this->string(20)->notNull()->defaultValue('created'),
            'paid_amount' => $this->bigInteger()->null(),
            'method' => $this->string(30)->null(),
            'meta' => $this->text()->null(),
            'raw' => $this->text()->null(),
            'paid_at' => $this->dateTime()->null(),
            'created_at' => $this->dateTime()->notNull(),
            'updated_at' => $this->dateTime()->notNull(),
        ], $tableOptions);

        $this->createIndex('ux_payment_records_order', $this->tableName, ['provider', 'order_ref'], true);
        $this->createIndex('ux_payment_records_payment', $this->tableName, ['provider', 'payment_ref'], true);
        $this->createIndex('ix_payment_records_status', $this->tableName, ['status']);

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTable($this->tableName);
        return true;
    }
}
