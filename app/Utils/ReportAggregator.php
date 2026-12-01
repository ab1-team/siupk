<?php

namespace App\Utils;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Helper agregasi laporan berbasis himpunan (set-based).
 *
 * Tujuan: mengganti pola query per-pinjaman (N+1) dan subquery berkorelasi
 * dengan satu query agregat per relasi. Semua key loan_id dinormalisasi ke
 * string agar konsisten antara kolom varchar dan int.
 */
class ReportAggregator
{
    public static function normalizeLoanIds(iterable $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            if ($id === null || $id === '') {
                continue;
            }

            $key = (string) $id;
            if ($key === '0') {
                continue;
            }

            $normalized[$key] = $key;
        }

        return array_values($normalized);
    }

    /**
     * Total realisasi pokok & jasa per loan pada rentang tanggal tertentu.
     */
    public static function realSumByLoan(
        string $table,
        iterable $loanIds,
        string $start,
        string $end,
        string $pokokColumn = 'realisasi_pokok',
        string $jasaColumn = 'realisasi_jasa'
    ): Collection {
        $ids = self::normalizeLoanIds($loanIds);
        if (empty($ids)) {
            return collect();
        }

        return DB::table($table)
            ->selectRaw("loan_id, SUM({$pokokColumn}) as total_pokok, SUM({$jasaColumn}) as total_jasa")
            ->whereIn('loan_id', $ids)
            ->whereBetween('tgl_transaksi', [$start, $end])
            ->groupBy('loan_id')
            ->get()
            ->keyBy('loan_id');
    }

    /**
     * Baris terbaru per loan berdasarkan kolom tanggal (default perilaku
     * relasi hasOne saldo di SIUPK: tanggal DESC, id DESC).
     */
    public static function latestRowsByLoan(
        string $table,
        iterable $loanIds,
        string $dateColumn,
        ?string $maxDate = null,
        array $columns = ['*']
    ): Collection {
        $ids = self::normalizeLoanIds($loanIds);
        if (empty($ids)) {
            return collect();
        }

        $query = DB::table($table)
            ->select($columns)
            ->whereIn('loan_id', $ids);

        if ($maxDate !== null) {
            $query->where($dateColumn, '<=', $maxDate);
        }

        return $query
            ->orderBy($dateColumn, 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->unique('loan_id')
            ->keyBy('loan_id');
    }

    /**
     * Baris paling awal per loan (id ASC). Dipertahankan untuk perilaku
     * legacy OJK yang membutuhkan baris pertama.
     */
    public static function earliestRowsByLoan(
        string $table,
        iterable $loanIds,
        ?string $maxDateColumn = null,
        ?string $maxDate = null,
        array $columns = ['*']
    ): Collection {
        $ids = self::normalizeLoanIds($loanIds);
        if (empty($ids)) {
            return collect();
        }

        $query = DB::table($table)
            ->select($columns)
            ->whereIn('loan_id', $ids);

        if ($maxDateColumn !== null && $maxDate !== null) {
            $query->where($maxDateColumn, '<=', $maxDate);
        }

        return $query
            ->orderBy('id', 'ASC')
            ->get()
            ->unique('loan_id')
            ->keyBy('loan_id');
    }
}
