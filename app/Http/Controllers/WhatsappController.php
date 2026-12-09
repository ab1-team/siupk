<?php

namespace App\Http\Controllers;

use App\Models\Whatsapp;
use App\Services\WaGateway;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Session;

class WhatsappController extends Controller
{
    /**
     * Polling status / QR instance.
     * GET /pengaturan/whatsapp/instance_state?instance=app-...
     */
    public function instanceState(Request $request): JsonResponse
    {
        $wa = $this->waSession();
        $instance = $this->resolveInstance($wa, $request->input('instance'));

        if ($instance === '') {
            return response()->json([
                'success' => true,
                'state'   => 'not_registered',
                'qr'      => null,
            ]);
        }

        $result = WaGateway::make()->instanceState($instance);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'state'   => $this->uiState($wa?->status) ?? 'disconnected',
                'qr'      => null,
                'message' => $result['message'] ?? 'Gateway tidak merespons.',
            ]);
        }

        $node = $this->instanceNode($result['data']);
        $rawState = $node['status'] ?? $node['state'] ?? $result['data']['state'] ?? null;
        $qr = $node['qr'] ?? $result['data']['qr'] ?? null;

        // Body kosong berarti workflow belum mengembalikan data. Pakai status
        // terakhir yang tersimpan agar UI tidak berubah menjadi not_registered.
        $state = $rawState !== null
            ? $this->uiState((string) $rawState)
            : $this->uiState($wa?->status);

        if ($state === null) {
            $state = $wa ? 'disconnected' : 'not_registered';
        }

        if ($wa && $state !== 'not_registered' && $wa->status !== $state) {
            $wa->update(['status' => $state]);
        }

        return response()->json([
            'success' => true,
            'state'   => $state,
            'qr'      => $qr,
        ]);
    }

    /**
     * Kirim satu pesan.
     * POST /wa/send
     */
    public function sendMessage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'number'   => 'required|string',
            'text'     => 'required|string',
            'instance' => 'nullable|string',
            'delay'    => 'nullable|integer|min:0',
        ]);

        $wa = $this->waSession();
        $instance = $this->resolveInstance($wa, $data['instance'] ?? null);

        if ($instance === '') {
            return response()->json([
                'success' => false,
                'message' => 'WhatsApp belum terhubung. Buat instance dan scan QR terlebih dahulu.',
            ], 422);
        }

        $delay = $data['delay'] ?? random_int(1500, 3500);

        $result = WaGateway::make()->sendMessage(
            $instance,
            $data['number'],
            $data['text'],
            (int) $delay,
        );

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal mengirim pesan WhatsApp.',
            ], 502);
        }

        return response()->json([
            'success' => true,
            'delay'   => (int) $delay,
        ]);
    }

    /**
     * Kirim banyak pesan.
     * POST /wa/send-bulk
     */
    public function sendMessages(Request $request): JsonResponse
    {
        $data = $request->validate([
            'instance' => 'nullable|string',
            'messages' => 'required|array|min:1',
        ]);

        $messages = [];

        foreach ($data['messages'] as $index => $item) {
            if (! is_array($item)) {
                return response()->json([
                    'success' => false,
                    'message' => "Pesan ke-".($index + 1)." tidak valid.",
                ], 422);
            }

            // Dukung format baru (number/text) sekaligus format lama (to/message).
            $number = $item['number'] ?? $item['to'] ?? null;
            $text = $item['text'] ?? $item['message'] ?? null;

            if (! is_string($number) || trim($number) === '' || ! is_string($text) || $text === '') {
                return response()->json([
                    'success' => false,
                    'message' => "Pesan ke-".($index + 1)." harus memiliki number dan text.",
                ], 422);
            }

            $messages[] = [
                'number' => $number,
                'text'   => $text,
            ];
        }

        $wa = $this->waSession();
        $instance = $this->resolveInstance($wa, $data['instance'] ?? null);

        if ($instance === '') {
            return response()->json([
                'success' => false,
                'message' => 'WhatsApp belum terhubung. Buat instance dan scan QR terlebih dahulu.',
            ], 422);
        }

        $result = WaGateway::make()->sendMessages($instance, $messages);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal mengirim pesan WhatsApp.',
            ], 502);
        }

        return response()->json([
            'success' => true,
            'count'   => count($messages),
        ]);
    }

    /**
     * Riwayat pesan keluar.
     * GET /wa/history
     */
    public function historyMessage(Request $request): JsonResponse
    {
        $wa = $this->waSession();
        $instance = $this->resolveInstance($wa, $request->input('instance'));

        if ($instance === '') {
            return response()->json([
                'success' => true,
                'data'    => [],
            ]);
        }

        $result = WaGateway::make()->historyMessage($instance);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal mengambil riwayat pesan.',
                'data'    => [],
            ], 502);
        }

        return response()->json($result['data']);
    }

    private function waSession(): ?Whatsapp
    {
        $lokasi = Session::get('lokasi');

        if ($lokasi === null || $lokasi === '') {
            return null;
        }

        return Whatsapp::where('lokasi', $lokasi)->first();
    }

    private function resolveInstance(?Whatsapp $wa, ?string $requested = null): string
    {
        $instance = trim((string) ($requested ?? ''));
        if ($instance !== '') {
            return $instance;
        }

        return trim((string) ($wa?->instance_name ?: $wa?->token ?: ''));
    }

    private function instanceNode(array $data): array
    {
        $node = $data['instance'] ?? null;

        if (! is_array($node)) {
            $nested = $data['data'] ?? null;

            if (is_array($nested)) {
                $node = $nested['instance'] ?? $nested;
            }
        }

        return is_array($node) ? $node : [];
    }

    /**
     * Status internal aplikasi: connected / pending / disconnected.
     */
    private function uiState(?string $status): ?string
    {
        return match ($status) {
            'open', 'connected'                  => 'connected',
            'connecting', 'pending'              => 'pending',
            'close', 'closed', 'disconnected'    => 'disconnected',
            default                              => null,
        };
    }
}
