<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class OptimizeReportIndexes extends Command
{
    protected $signature = 'siupk:optimize-report-indexes
                            {--lokasi= : ID lokasi yang diproses, pisahkan dengan koma}
                            {--dry-run : Tampilkan index yang akan dibuat tanpa mengubah database}';

    protected $description = 'Membuat index pendukung laporan perkembangan piutang (idempotent)';

    /**
     * Index yang dibutuhkan laporan. Nama index sengaja diberi prefix
     * idx_siupk_ agar mudah dikenali dan aman dijalankan berulang.
     */
    private const INDEXES = [
        'real_angsuran' => [
            'idx_siupk_real_loan_tgl' => ['loan_id', 'tgl_transaksi'],
        ],
        'real_angsuran_i' => [
            'idx_siupk_real_i_loan_tgl' => ['loan_id', 'tgl_transaksi'],
        ],
        'rencana_angsuran' => [
            'idx_siupk_rencana_loan_id' => ['loan_id', 'id'],
            'idx_siupk_rencana_loan_jt' => ['loan_id', 'jatuh_tempo'],
        ],
        'rencana_angsuran_i' => [
            'idx_siupk_rencana_i_loan_id' => ['loan_id', 'id'],
            'idx_siupk_rencana_i_loan_jt' => ['loan_id', 'jatuh_tempo'],
        ],
        'pinjaman_anggota' => [
            'idx_siupk_pinjam_jenis_status' => ['jenis_pp', 'status'],
        ],
        'pinjaman_kelompok' => [
            'idx_siupk_pinkel_jenis_status' => ['jenis_pp', 'status'],
        ],
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $lokasi = $this->resolveLokasi($this->option('lokasi'));

        if (empty($lokasi)) {
            $this->warn('Tidak ada lokasi/tabel laporan yang ditemukan.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info('Mode dry-run: tidak ada perubahan pada database.');
        }

        foreach ($lokasi as $id) {
            $this->line('');
            $this->info('Lokasi ' . $id);

            foreach (self::INDEXES as $prefix => $indexes) {
                $table = $prefix . '_' . $id;

                if (!$this->tableExists($table)) {
                    continue;
                }

                $existing = $this->existingIndexes($table);

                foreach ($indexes as $name => $columns) {
                    $this->ensureIndex($table, $name, $columns, $existing, $dryRun);
                }
            }
        }

        return self::SUCCESS;
    }

    private function resolveLokasi(?string $option): array
    {
        if ($option !== null && trim($option) !== '') {
            return collect(explode(',', $option))
                ->map(fn ($id) => (int) trim($id))
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();
        }

        return DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'REGEXP', '^pinjaman_anggota_[0-9]+$')
            ->pluck('TABLE_NAME')
            ->map(fn ($table) => (int) substr($table, strlen('pinjaman_anggota_')))
            ->sort()
            ->values()
            ->all();
    }

    private function tableExists(string $table): bool
    {
        return DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->exists();
    }

    /**
     * @return array<string, array<int, string>> nama index => daftar kolom berurutan
     */
    private function existingIndexes(string $table): array
    {
        $rows = DB::table('information_schema.STATISTICS')
            ->select('INDEX_NAME', 'COLUMN_NAME', 'SEQ_IN_INDEX')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->orderBy('INDEX_NAME')
            ->orderBy('SEQ_IN_INDEX')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->INDEX_NAME][] = $row->COLUMN_NAME;
        }

        return $result;
    }

    private function ensureIndex(
        string $table,
        string $name,
        array $columns,
        array $existing,
        bool $dryRun
    ): void {
        if (isset($existing[$name])) {
            $this->line("  = {$name} sudah ada pada {$table}");
            return;
        }

        foreach ($existing as $existingName => $existingColumns) {
            if ($existingColumns === $columns) {
                $this->line("  = kolom {$name} sudah tercakup index {$existingName} pada {$table}");
                return;
            }
        }

        $columnList = implode(', ', array_map(fn ($column) => '`' . $column . '`', $columns));

        if ($dryRun) {
            $this->line("  + {$name} ({$columnList}) pada {$table}");
            return;
        }

        DB::statement("CREATE INDEX `{$name}` ON `{$table}` ({$columnList})");
        $this->info("  + {$name} ({$columnList}) dibuat pada {$table}");
    }
}
