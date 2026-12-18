<?php

namespace Tests\Unit;

use App\Utils\PinjamanAktif;
use Illuminate\Database\SQLiteConnection;
use PDO;
use PHPUnit\Framework\TestCase;

class PinjamanAktifTest extends TestCase
{
    public function test_hanya_pinjaman_yang_sudah_cair_dan_aktif_pada_tanggal_laporan(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE pinjaman_kelompok_3 (
            id INTEGER PRIMARY KEY,
            status TEXT,
            tgl_cair TEXT,
            tgl_lunas TEXT
        )');

        $rows = [
            [1, 'A', '2025-03-01', '2026-01-01'], // aktif, sudah cair
            [2, 'L', '2025-04-14', '2026-04-22'], // dicairkan setelah tanggal laporan
            [3, 'L', '2025-01-01', '2025-03-31'], // lunas tepat pada tanggal laporan
            [4, 'L', '2025-01-01', '2025-04-01'], // masih aktif pada tanggal laporan
            [5, 'R', '2025-01-01', '2025-03-31'], // lunas pada tanggal laporan (status R)
            [6, 'H', '2025-02-01', '2025-04-02'], // masih tercatat aktif pada tanggal laporan
            [7, 'L', '2024-01-01', '2024-12-31'], // lunas tahun sebelumnya
            [8, 'A', '2025-04-01', '2026-01-01'], // status aktif tetapi belum dicairkan
        ];

        $insert = $pdo->prepare('INSERT INTO pinjaman_kelompok_3 (id, status, tgl_cair, tgl_lunas) VALUES (?, ?, ?, ?)');
        foreach ($rows as $row) {
            $insert->execute($row);
        }

        $connection = new SQLiteConnection($pdo);
        $query = $connection->table('pinjaman_kelompok_3');

        $ids = PinjamanAktif::filter($query, 'pinjaman_kelompok_3', '2025-03-31')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->assertSame([1, 4, 6], array_map('intval', $ids));
    }
}
