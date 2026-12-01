<?php

namespace white\commerce\sendcloud\helpers;

use Craft;

/**
 * Encrypts and decrypts Sendcloud credentials stored in the database, using
 * Craft's security key, which is kept outside of the database.
 */
class CredentialEncryption
{
    private const PREFIX = 'enc:v1:';

    /**
     * Encrypts a value for storage. Empty values and values that are already encrypted are returned unchanged.
     */
    public static function encrypt(?string $value): ?string
    {
        if ($value === null || $value === '' || self::isEncrypted($value)) {
            return $value;
        }

        return self::PREFIX . base64_encode(Craft::$app->getSecurity()->encryptByKey($value));
    }

    /**
     * Decrypts a stored value. Legacy plaintext values (without the prefix) are returned unchanged.
     */
    public static function decrypt(?string $value): ?string
    {
        if ($value === null || $value === '' || !self::isEncrypted($value)) {
            return $value;
        }

        $encrypted = base64_decode(substr($value, strlen(self::PREFIX)), true);
        $decrypted = $encrypted !== false ? Craft::$app->getSecurity()->decryptByKey($encrypted) : false;
        if ($decrypted === false) {
            throw new \RuntimeException('Unable to decrypt the stored Sendcloud credential. Check the Craft security key.');
        }

        return $decrypted;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }
}
