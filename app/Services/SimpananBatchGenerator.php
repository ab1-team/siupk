<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SimpananBatchGenerator
{
    public const BATCH_SIZE = 30;

    private const RUN_TTL_SECONDS = 600;
    private const DONE_TTL_SECONDS = 300;
    private const START_LOCK_SECONDS = 60;
    private const BATCH_LOCK_SECONDS = 300;

    public function __construct(private RealSimpananGenerator $generator)
    {
    }

    /**
     * Pisahkan input CIF dari textarea menjadi daftar CIF valid dan token invalid.
     *
     * Pemisah yang didukung: koma, spasi, baris baru, dan titik koma.
     *
     * @return array{ids: int[], invalid: string[]}
     */
    public function parseCifInput(?string $input): array
    {
        $input = trim((string) $input);

        if ($input === '') {
            return ['ids' => [], 'invalid' => []];
        }

        $tokens = preg_split('/[\s,;]+/', $input, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $ids = [];
        $invalid = [];

        foreach ($tokens as $token) {
            $token = trim($token);

            if ($token === '') {
                continue;
            }

            if (ctype_digit($token)) {
                $cif = (int) $token;

                if ($cif > 0) {
                    $ids[$cif] = $cif;
                    continue;
                }
            }

            $invalid[] = $token;
        }

        $ids = array_values($ids);
        sort($ids, SORT_NUMERIC);

        return ['ids' => $ids, 'invalid' => $invalid];
    }

    /**
     * Tahap awal: hitung target dan kunci proses untuk lokasi ini.
     */
    public function start(int $lokasi, ?string $cifInput, ?string $runId = null): array
    {
        $this->assertLokasi($lokasi);

        $table = $this->tableName($lokasi);
        if (!Schema::hasTable($table)) {
            throw new RuntimeException("Tabel {$table} tidak ditemukan.", 422);
        }

        $runId = $this->normalizeRunId($runId);
        $runKey = $this->runKey($lokasi);
        $lock = Cache::lock($this->startLockKey($lokasi), self::START_LOCK_SECONDS);

        if (!$lock->get()) {
            throw new RuntimeException('Proses start sedang berjalan. Coba lagi beberapa saat.', 409);
        }

        try {
            $state = Cache::get($runKey);

            if (is_array($state) && ($state['status'] ?? null) === 'processing') {
                if (($state['run_id'] ?? null) !== $runId) {
                    throw new RuntimeException('Proses generate simpanan lain sedang berjalan untuk lokasi ini.', 409);
                }

                $this->refreshRun($runKey, $state);

                return $this->startResponse($state);
            }

            if (is_array($state) && ($state['run_id'] ?? null) === $runId && ($state['status'] ?? null) === 'done') {
                $this->refreshRun($runKey, $state, self::DONE_TTL_SECONDS);

                return $this->startResponse($state);
            }

            $hasInput = trim((string) $cifInput) !== '';
            $parsed = $this->parseCifInput($cifInput);
            $invalid = $parsed['invalid'];
            $notFound = [];
            $cifIds = null;
            $total = 0;

            if (!$hasInput) {
                // Input kosong = semua CIF pada tenant ini. Jangan dimuat ke memori.
                $total = (int) DB::table($table)->count();
            } elseif (empty($parsed['ids'])) {
                // Input terisi, tetapi tidak ada token CIF yang valid.
                $total = 0;
            } else {
                $found = [];

                foreach (array_chunk($parsed['ids'], 1000) as $chunk) {
                    $ids = DB::table($table)
                        ->whereIn('id', $chunk)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    $found = array_merge($found, $ids);
                }

                $found = array_values(array_unique($found));
                sort($found, SORT_NUMERIC);

                $foundMap = array_fill_keys($found, true);
                $notFound = array_values(array_filter(
                    $parsed['ids'],
                    fn ($id) => !isset($foundMap[$id])
                ));

                $cifIds = $found;
                $total = count($found);
            }

            $state = [
                'run_id' => $runId,
                'status' => $total > 0 ? 'processing' : 'done',
                'total' => $total,
                'mode' => $hasInput ? 'ids' : 'all',
                'cif_ids' => $cifIds,
                'invalid' => $invalid,
                'not_found' => $notFound,
                'processed' => 0,
                'failures' => [],
                'started_at' => now()->toIso8601String(),
                'finished_at' => $total > 0 ? null : now()->toIso8601String(),
            ];

            $this->refreshRun(
                $runKey,
                $state,
                $total > 0 ? self::RUN_TTL_SECONDS : self::DONE_TTL_SECONDS
            );

            return $this->startResponse($state);
        } finally {
            $lock->release();
        }
    }

    /**
     * Proses satu batch (maksimal BATCH_SIZE CIF).
     */
    public function process(int $lokasi, ?string $runId, int $offset = 0): array
    {
        $this->assertLokasi($lokasi);

        if ($offset < 0) {
            throw new RuntimeException('Offset tidak valid.', 422);
        }

        $runId = $this->normalizeRunId($runId);
        $runKey = $this->runKey($lokasi);
        $state = Cache::get($runKey);

        if (!is_array($state) || ($state['run_id'] ?? null) !== $runId) {
            throw new RuntimeException('Sesi generate tidak ditemukan atau sudah kedaluwarsa. Silakan mulai ulang proses.', 409);
        }

        if (($state['status'] ?? null) === 'done') {
            return $this->doneResponse($state);
        }

        $batchLock = Cache::lock($this->batchLockKey($lokasi, $runId), self::BATCH_LOCK_SECONDS);
        if (!$batchLock->get()) {
            throw new RuntimeException('Batch ini sedang diproses. Coba lagi.', 409);
        }

        try {
            $state = Cache::get($runKey);

            if (!is_array($state) || ($state['run_id'] ?? null) !== $runId) {
                throw new RuntimeException('Sesi generate tidak ditemukan atau sudah kedaluwarsa. Silakan mulai ulang proses.', 409);
            }

            if (($state['status'] ?? null) === 'done') {
                return $this->doneResponse($state);
            }

            $total = (int) ($state['total'] ?? 0);
            $processedBefore = (int) ($state['processed'] ?? 0);

            if ($offset > $processedBefore) {
                throw new RuntimeException('Offset tidak sesuai dengan progres proses. Silakan muat ulang halaman.', 409);
            }

            if ($offset >= $total) {
                $state['status'] = 'done';
                $state['processed'] = $total;
                $state['finished_at'] = now()->toIso8601String();
                $this->refreshRun($runKey, $state, self::DONE_TTL_SECONDS);

                return $this->batchResponse($state, [], 0);
            }

            $ids = $this->batchIds($lokasi, $state, $offset);

            if (empty($ids)) {
                $state['status'] = 'done';
                $state['processed'] = $offset;
                $state['finished_at'] = now()->toIso8601String();
                $this->refreshRun($runKey, $state, self::DONE_TTL_SECONDS);

                return $this->batchResponse($state, [], 0);
            }

            $errors = [];
            $failures = $state['failures'] ?? [];

            foreach ($ids as $cif) {
                $cif = (int) $cif;

                try {
                    $this->generator->generateForCif($cif, $lokasi);

                    unset($failures[(string) $cif]);
                } catch (Throwable $e) {
                    $message = $this->errorMessage($e);
                    $errors[] = ['cif' => $cif, 'message' => $message];
                    $failures[(string) $cif] = $message;

                    Log::warning('SimpananBatchGenerator: generate CIF gagal', [
                        'lokasi' => $lokasi,
                        'cif' => $cif,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $batchCount = count($ids);
            $nextOffset = $offset + $batchCount;

            $state['failures'] = $failures;
            $state['processed'] = max($processedBefore, $nextOffset);

            $done = $nextOffset >= $total || $batchCount < self::BATCH_SIZE;

            if ($done) {
                $state['status'] = 'done';
                $state['finished_at'] = now()->toIso8601String();
                $this->refreshRun($runKey, $state, self::DONE_TTL_SECONDS);
            } else {
                $this->refreshRun($runKey, $state);
            }

            return $this->batchResponse($state, $errors, $batchCount);
        } finally {
            $batchLock->release();
        }
    }

    private function batchIds(int $lokasi, array $state, int $offset): array
    {
        if (($state['mode'] ?? 'all') === 'ids') {
            $ids = $state['cif_ids'] ?? [];

            return array_map('intval', array_slice($ids, $offset, self::BATCH_SIZE));
        }

        return DB::table($this->tableName($lokasi))
            ->orderBy('id', 'ASC')
            ->skip($offset)
            ->take(self::BATCH_SIZE)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function startResponse(array $state): array
    {
        $total = (int) ($state['total'] ?? 0);
        $failures = $state['failures'] ?? [];
        $processed = min((int) ($state['processed'] ?? 0), $total);
        $done = ($state['status'] ?? null) === 'done' || $total === 0;

        return [
            'run_id' => (string) ($state['run_id'] ?? ''),
            'total' => $total,
            'batch_size' => self::BATCH_SIZE,
            'invalid' => array_values($state['invalid'] ?? []),
            'not_found' => array_values($state['not_found'] ?? []),
            'processed' => $processed,
            'next_offset' => (int) ($state['processed'] ?? 0),
            'success_count' => max(0, $processed - count($failures)),
            'failed_count' => count($failures),
            'all_errors' => $this->failuresList($failures),
            'done' => $done,
        ];
    }

    private function doneResponse(array $state): array
    {
        $total = (int) ($state['total'] ?? 0);
        $failures = $state['failures'] ?? [];
        $processed = min((int) ($state['processed'] ?? $total), $total);
        $failedCount = count($failures);

        return [
            'run_id' => (string) $state['run_id'],
            'total' => $total,
            'processed' => $processed,
            'next_offset' => $total,
            'batch_count' => 0,
            'batch_success_count' => 0,
            'batch_error_count' => 0,
            'success_count' => max(0, $processed - $failedCount),
            'failed_count' => $failedCount,
            'errors' => [],
            'all_errors' => $this->failuresList($failures),
            'done' => true,
        ];
    }

    private function batchResponse(array $state, array $errors, int $batchCount): array
    {
        $total = (int) ($state['total'] ?? 0);
        $storedProcessed = (int) ($state['processed'] ?? 0);
        $processed = min($storedProcessed, $total);
        $failures = $state['failures'] ?? [];
        $failedCount = count($failures);
        $batchErrors = count($errors);
        $done = ($state['status'] ?? null) === 'done';

        return [
            'run_id' => (string) $state['run_id'],
            'total' => $total,
            'processed' => $processed,
            'next_offset' => $storedProcessed,
            'batch_count' => $batchCount,
            'batch_success_count' => max(0, $batchCount - $batchErrors),
            'batch_error_count' => $batchErrors,
            'success_count' => max(0, $processed - $failedCount),
            'failed_count' => $failedCount,
            'errors' => $errors,
            'all_errors' => $done ? $this->failuresList($failures) : [],
            'done' => $done,
        ];
    }

    private function failuresList(array $failures): array
    {
        $list = [];

        foreach ($failures as $cif => $message) {
            $list[] = [
                'cif' => (int) $cif,
                'message' => (string) $message,
            ];
        }

        usort($list, fn ($a, $b) => $a['cif'] <=> $b['cif']);

        return $list;
    }

    private function normalizeRunId(?string $runId): string
    {
        $runId = trim((string) $runId);

        if ($runId === '' || !preg_match('/^[A-Za-z0-9._-]{8,80}$/', $runId)) {
            return (string) Str::uuid();
        }

        return $runId;
    }

    private function errorMessage(Throwable $e): string
    {
        $message = trim($e->getMessage());

        if ($message === '') {
            $message = class_basename($e);
        }

        return mb_substr($message, 0, 500);
    }

    private function refreshRun(string $key, array $state, ?int $ttl = null): void
    {
        Cache::put($key, $state, $ttl ?? self::RUN_TTL_SECONDS);
    }

    private function tableName(int $lokasi): string
    {
        return 'simpanan_anggota_' . $lokasi;
    }

    private function runKey(int $lokasi): string
    {
        return 'generate-simpanan:run:' . $lokasi;
    }

    private function startLockKey(int $lokasi): string
    {
        return 'generate-simpanan:start-lock:' . $lokasi;
    }

    private function batchLockKey(int $lokasi, string $runId): string
    {
        return 'generate-simpanan:batch-lock:' . $lokasi . ':' . $runId;
    }

    private function assertLokasi(int $lokasi): void
    {
        if ($lokasi <= 0) {
            throw new RuntimeException('Sesi lokasi tidak valid. Silakan login ulang.', 422);
        }
    }
}
