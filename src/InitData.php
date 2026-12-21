<?php

/**
 * Sahifani kim ochganini tekshiradi. Telegram foydalanuvchi ma'lumotini bot tokeni bilan imzolaydi,
 * tokenni bilmagan odam imzoni yasay olmaydi.
 */
class InitData
{
    private const MAX_AGE = 86400; // imzo 24 soat yaroqli

    /** Imzo to'g'ri bo'lsa Telegram foydalanuvchisi, aks holda null */
    public static function user(string $initData, string $token, int $now): ?array
    {
        parse_str($initData, $fields);
        $hash = $fields['hash'] ?? null;
        unset($fields['hash']);
        if (!is_string($hash) || $fields === [] || array_filter($fields, 'is_array') !== []) {
            return null;
        }

        ksort($fields);
        $lines = array_map(fn($k, $v) => "{$k}={$v}", array_keys($fields), $fields);
        $key   = hash_hmac('sha256', $token, 'WebAppData', true);
        if (!hash_equals(hash_hmac('sha256', implode("\n", $lines), $key), $hash)) {
            return null;
        }

        $age  = $now - (int) ($fields['auth_date'] ?? 0);
        $user = json_decode($fields['user'] ?? '', true);
        return $age <= self::MAX_AGE && $age >= -300 && is_int($user['id'] ?? null) && $user['id'] > 0 ? $user : null;
    }
}
