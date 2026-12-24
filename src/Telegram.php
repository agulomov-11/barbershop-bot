<?php

/**
 * Telegram Bot API bilan aloqa.
 */
class Telegram
{
    private string $apiUrl;

    public function __construct(string $token)
    {
        $this->apiUrl = "https://api.telegram.org/bot{$token}/";
    }

    public function request(string $method, array $params = []): array
    {
        $ch = curl_init($this->apiUrl . $method);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 60,
        ]);
        $response = curl_exec($ch);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            echo "Tarmoq xatosi: {$error}\n";
            return [];
        }

        $result = json_decode($response, true) ?? [];
        if (empty($result['ok']) && !str_contains($result['description'] ?? '', 'message is not modified')) {
            echo "API xatosi ({$method}): " . ($result['description'] ?? $response) . "\n";
        }
        return $result;
    }

    /** getFile bergan yo'l bo'yicha faylni yuklab oladi (10 MB gacha). Bo'lmasa null. */
    public function download(string $path): ?string
    {
        $ch = curl_init(str_replace('/bot', '/file/bot', $this->apiUrl) . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER   => true,
            CURLOPT_TIMEOUT          => 60,
            CURLOPT_NOPROGRESS       => false,
            CURLOPT_PROGRESSFUNCTION => fn($h, $total, $got) => $got > 10_000_000 ? 1 : 0, // juda katta bo'lsa to'xtaydi
        ]);
        $bytes = curl_exec($ch);
        $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return is_string($bytes) && $code === 200 ? $bytes : null;
    }

    public function sendMessage(int $chatId, string $text, ?array $markup = null): array
    {
        $params = ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML'];
        if ($markup !== null) {
            $params['reply_markup'] = $markup;
        }
        return $this->request('sendMessage', $params);
    }

    /** Mavjud xabarni o'zgartiradi (inline tugmalar bosilganda) */
    public function editMessage(int $chatId, int $messageId, string $text, ?array $markup = null): void
    {
        $params = ['chat_id' => $chatId, 'message_id' => $messageId, 'text' => $text, 'parse_mode' => 'HTML'];
        if ($markup !== null) {
            $params['reply_markup'] = $markup;
        }
        $this->request('editMessageText', $params);
    }

    public function sendLocation(int $chatId, float $lat, float $lng): void
    {
        $this->request('sendLocation', ['chat_id' => $chatId, 'latitude' => $lat, 'longitude' => $lng]);
    }

    /** Inline tugma bosilganini tasdiqlaydi (aks holda tugmada "soat" aylanib turadi) */
    public function answerCallback(string $callbackId, string $text = '', bool $alert = false): void
    {
        $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackId,
            'text'              => $text,
            'show_alert'        => $alert,
        ]);
    }
}
