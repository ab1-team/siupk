<?php

namespace App\Utils;

class PinjamanAktif
{
    /**
     * Batasi query pinjaman pada pinjaman yang sudah dicairkan dan masih
     * berstatus aktif pada tanggal laporan.
     *
     * Pinjaman berstatus L/R/H hanya dianggap aktif bila tanggal lunasnya
     * masih setelah tanggal laporan. Pinjaman yang baru dicairkan setelah
     * tanggal laporan tidak boleh ikut terhitung.
     */
    public static function filter($query, string $table, string $tanggal)
    {
        return $query
            ->where($table . '.tgl_cair', '<=', $tanggal)
            ->where(function ($query) use ($table, $tanggal) {
                $query->where($table . '.status', 'A')
                    ->orWhere(function ($query) use ($table, $tanggal) {
                        $query->whereIn($table . '.status', ['L', 'R', 'H'])
                            ->where($table . '.tgl_lunas', '>', $tanggal);
                    });
            });
    }
}
