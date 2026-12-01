<?php

namespace white\commerce\sendcloud\migrations;

use craft\db\Migration;
use craft\db\Query;
use white\commerce\sendcloud\helpers\CredentialEncryption;

/**
 * Widens the token column and encrypts existing Sendcloud credentials at rest.
 */
class m261201_145708_encrypt_integration_credentials extends Migration
{
    private const TABLE = '{{%sendcloud_integrations}}';

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $this->alterColumn(self::TABLE, 'token', $this->text()->notNull());

        $rows = (new Query())
            ->select(['id', 'token', 'secretKey'])
            ->from(self::TABLE)
            ->all();

        foreach ($rows as $row) {
            $this->update(self::TABLE, [
                'token' => CredentialEncryption::encrypt($row['token']),
                'secretKey' => CredentialEncryption::encrypt($row['secretKey']),
            ], ['id' => $row['id']]);
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        echo self::class . " cannot be reverted.\n";
        return false;
    }
}
