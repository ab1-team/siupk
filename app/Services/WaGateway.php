<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Client untuk WA Gateway berbasis n8n (lihat WA-GATEWAY-API.md).
 *
 * Semua credential disimpan di server (env) dan dikirim memakai Basic Auth.
 * User-Agent Chrome diperlukan untuk melewati Cloudflare WAF di depan n8n.
 */
class WaGateway
{
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    public function __construct(
        private string $baseUrl,
        private string $apiKey,
        private int $timeout = 30,
    ) {
    }

    public static function make(): self
    {
        return new self(
            rtrim((string) config('wagateway.base', config('wagateway.url')), '/'),
            (string) config('wagateway.key'),
            (int) config('wagateway.timeout', 30),
        );
    }

    public function createInstance(string $instance, string $lokasi): array
    {
        $payload = [
            'instance' => $instance,
            'lokasi'   => $lokasi,
        ];

        $result = $this->request('post', '/create-instance', $payload);

        // 502/5xx dari n8n/Cloudflare sering transien. Coba sekali lagi;
        // kalau instance ternyata sudah terbuat, create akan mengembalikan
        // body kosong dan controller akan fallback ke instance-state.
        if (! $result['success'] && ($result['status'] === 0 || $result['status'] >= 500)) {
            $delay = (int) config('wagateway.retry_delay_ms', 500);

            if ($delay > 0) {
                usleep($delay * 1000);
            }

            return $this->request('post', '/create-instance', $payload);
        }

        return $result;
    }

    public function instanceState(string $instance): array
    {
        return $this->request('get', '/instance-state', [
            'instance' => $instance,
        ]);
    }

    public function deleteInstance(string $instance): array
    {
        return $this->request('delete', '/delete-instance', [
            'instance' => $instance,
        ]);
    }

    public function sendMessage(string $instance, string $number, string $text, int $delay): array
    {
        return $this->request('post', '/send-message', [
            'instance' => $instance,
            'number'   => $number,
            'text'     => $text,
            'delay'    => $delay,
        ]);
    }

    public function sendMessages(string $instance, array $messages): array
    {
        return $this->request('post', '/send-messages', [
            'instance' => $instance,
            'messages' => array_values($messages),
        ]);
    }

    public function historyMessage(string $instance): array
    {
        return $this->request('get', '/history-message', [
            'instance' => $instance,
        ]);
    }

    /**
     * Hasil selalu berupa array dengan kunci:
     * - success: bool
     * - status:  int HTTP status (0 jika koneksi gagal)
     * - message: ?string
     * - data:    array body JSON (kosong jika body kosong / bukan JSON)
     */
    private function request(string $method, string $path, array $payload = []): array
    {
        $url = $this->baseUrl.$path;

        try {
            $client = Http::withHeaders([
                'Authorization' => 'Basic '.base64_encode($this->apiKey),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'User-Agent'    => self::USER_AGENT,
            ])->timeout($this->timeout);

            $response = match (strtolower($method)) {
                'get'    => $client->get($url, $payload),
                'post'   => $client->post($url, $payload),
                // DELETE di WA-GATEWAY-API.md memakai query string
                // (?instance=...), bukan body JSON.
                'delete' => $client->delete($payload === [] ? $url : $url.'?'.http_build_query($payload)),
                default  => throw new InvalidArgumentException("Metode HTTP tidak didukung: {$method}"),
            };
        } catch (ConnectionException $e) {
            Log::warning("WA gateway connection failed: {$method} {$path} - ".$e->getMessage());

            return [
                'success' => false,
                'status'  => 0,
                'message' => 'Gateway tidak merespons. Coba lagi beberapa saat.',
                'data'    => [],
            ];
        }

        return $this->normalize($response, $method, $path);
    }

    private function normalize(Response $response, string $method, string $path): array
    {
        $body = trim($response->body());
        $data = [];

        if ($body !== '') {
            $decoded = json_decode($body, true);
            $data = is_array($decoded) ? $decoded : [];
        }

        if (! $response->successful()) {
            $message = $data['message'] ?? $data['error'] ?? null;

            if (is_array($message)) {
                $message = implode(' ', array_filter($message, 'is_string'));
            }

            if (! is_string($message) || $message === '') {
                $message = $body !== ''
                    ? mb_substr($body, 0, 200)
                    : 'Gateway error ('.$response->status().').';
            }

            Log::warning("WA gateway non-success: {$method} {$path} status={$response->status()} body={$body}");

            return [
                'success' => false,
                'status'  => $response->status(),
                'message' => $message,
                'data'    => $data,
            ];
        }

        // Body kosong (mis. instance belum dikenal / workflow belum punya
        // Respond to Webhook node). Dianggap sukses tanpa data.
        if ($data === []) {
            return [
                'success' => true,
                'status'  => $response->status(),
                'message' => null,
                'data'    => [],
            ];
        }

        $success = array_key_exists('success', $data) ? (bool) $data['success'] : true;
        $message = $data['message'] ?? null;

        if (is_array($message)) {
            $message = implode(' ', array_filter($message, 'is_string'));
        }

        return [
            'success' => $success,
            'status'  => $response->status(),
            'message' => is_string($message) ? $message : null,
            'data'    => $data,
        ];
    }
}
