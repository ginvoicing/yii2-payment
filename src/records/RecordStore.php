<?php

namespace yii\payment\records;

use DateTimeImmutable;
use yii\base\BaseObject;
use yii\db\Connection;
use yii\db\IntegrityException;
use yii\db\Query;
use yii\di\Instance;
use yii\payment\enum\RecordStatus;
use yii\payment\exceptions\DuplicateReference;
use yii\payment\exceptions\OrderAlreadyPaid;
use yii\payment\exceptions\UnknownOrder;

/**
 * Database implementation of {@see RecordStoreInterface}.
 *
 * Every state change is ONE `UPDATE ... WHERE status IN (...)`; whether it changed a row tells the caller if it won the
 * race. The unique keys on (provider, order_ref) and (provider, payment_ref) refuse a payment reference used twice.
 */
class RecordStore extends BaseObject implements RecordStoreInterface
{
    /** @var string Table name; the `{{%prefix}}` syntax is expanded by the connection. */
    public string $tableName = '{{%payment_records}}';

    /** @var array|string|Connection Connection component id, config array or instance. */
    public $connection = 'db';

    public function init(): void
    {
        parent::init();
        $this->connection = Instance::ensure($this->connection, Connection::class);
    }

    public function getTableName(): string
    {
        return $this->tableName;
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /** {@inheritdoc} */
    public function create(string $provider, string $orderRef, int $amount, string $currency, array $meta = []): Record
    {
        $now = $this->now();
        try {
            $this->connection->createCommand()->insert($this->tableName, [
                'provider' => $provider,
                'order_ref' => $orderRef,
                'amount' => $amount,
                'currency' => $currency,
                'status' => RecordStatus::CREATED->value,
                'meta' => $meta === [] ? null : json_encode($meta),
                'created_at' => $now,
                'updated_at' => $now,
            ])->execute();
        } catch (IntegrityException $e) {
            throw new DuplicateReference("Order \"$orderRef\" already exists for \"$provider\".", 0, $e);
        }

        return $this->findByOrder($provider, $orderRef);
    }

    /** {@inheritdoc} */
    public function findByOrder(string $provider, string $orderRef): ?Record
    {
        return $this->find(['provider' => $provider, 'order_ref' => $orderRef]);
    }

    /** {@inheritdoc} */
    public function findByPayment(string $provider, string $paymentRef): ?Record
    {
        return $this->find(['provider' => $provider, 'payment_ref' => $paymentRef]);
    }

    /** {@inheritdoc} */
    public function markPaid(
        string $provider,
        string $orderRef,
        string $paymentRef,
        int $paidAmount,
        ?string $method,
        array $raw,
        DateTimeImmutable $paidAt
    ): bool {
        try {
            $changed = $this->connection->createCommand()->update($this->tableName, [
                'status' => RecordStatus::PAID->value,
                'payment_ref' => $paymentRef,
                'paid_amount' => $paidAmount,
                'method' => $method,
                'raw' => json_encode($raw),
                'paid_at' => $paidAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'updated_at' => $this->now(),
            ], [
                'and',
                ['provider' => $provider, 'order_ref' => $orderRef],
                ['status' => [RecordStatus::CREATED->value, RecordStatus::FAILED->value]],
            ])->execute();
        } catch (IntegrityException $e) {
            throw new DuplicateReference("Payment reference \"$paymentRef\" is already used by another order.", 0, $e);
        }

        if ($changed === 1) {
            return true;
        }

        $record = $this->findByOrder($provider, $orderRef);
        if ($record === null) {
            throw new UnknownOrder("Order \"$orderRef\" does not exist for \"$provider\".");
        }
        if ($record->paymentRef === $paymentRef) {
            return false;
        }
        throw new OrderAlreadyPaid("Order \"$orderRef\" is already paid with another payment.");
    }

    /** {@inheritdoc} */
    public function markFailed(string $provider, string $orderRef, ?string $paymentRef, array $raw): bool
    {
        return $this->connection->createCommand()->update($this->tableName, [
            'status' => RecordStatus::FAILED->value,
            'raw' => json_encode($raw),
            'updated_at' => $this->now(),
        ], [
            'provider' => $provider,
            'order_ref' => $orderRef,
            'status' => RecordStatus::CREATED->value,
        ])->execute() === 1;
    }

    /** {@inheritdoc} */
    public function markRefunded(string $provider, string $paymentRef, array $raw): bool
    {
        $changed = $this->connection->createCommand()->update($this->tableName, [
            'status' => RecordStatus::REFUNDED->value,
            'raw' => json_encode($raw),
            'updated_at' => $this->now(),
        ], [
            'provider' => $provider,
            'payment_ref' => $paymentRef,
            'status' => RecordStatus::PAID->value,
        ])->execute();

        if ($changed === 1) {
            return true;
        }
        if ($this->findByPayment($provider, $paymentRef) === null) {
            throw new UnknownOrder("No order carries payment \"$paymentRef\" for \"$provider\".");
        }
        return false;
    }

    /**
     * @param array<string,string> $condition
     */
    private function find(array $condition): ?Record
    {
        $row = (new Query())->from($this->tableName)->where($condition)->one($this->connection);
        if ($row === false) {
            return null;
        }

        return new Record(
            (int) $row['id'],
            $row['provider'],
            $row['order_ref'],
            $row['payment_ref'],
            (int) $row['amount'],
            $row['currency'],
            RecordStatus::from($row['status']),
            $row['paid_amount'] === null ? null : (int) $row['paid_amount'],
            $row['method'],
            $row['meta'] ? json_decode($row['meta'], true) : [],
            $row['raw'] ? json_decode($row['raw'], true) : [],
            $row['paid_at'],
            $row['created_at']
        );
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
