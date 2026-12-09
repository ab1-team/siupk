<?php

namespace App\Utils;

/**
 * Pengganti placeholder pada template pesan WhatsApp.
 *
 * Placeholder tagihan:
 * {Nama Nasabah}, {Nama Kelompok}, {Nama Desa}, {Tagihan Pokok}, {Tagihan Jasa},
 * {Pokok}, {Jasa}, {Angsuran Pokok}, {Angsuran Jasa}, {Tanggal Jatuh Tempo},
 * {Jatuh Tempo}, {Tanggal Tagihan}, {Tanggal Bayar}, {Telpon}, {Nama Lembaga},
 * {User Login}
 *
 * Placeholder angsuran:
 * {Nama Nasabah}, {Nama Kelompok}, {Nama Desa}, {Angsuran Pokok}, {Angsuran Jasa},
 * {Pokok}, {Jasa}, {Tanggal Angsuran}, {Tanggal Bayar}, {Telpon}, {Nama Lembaga},
 * {User Login}
 */
class PesanWhatsapp
{
    public static function tagihan(string $pesan, array $data): string
    {
        return strtr($pesan, [
            '{Nama Nasabah}' => (string) ($data['nama_nasabah'] ?? ''),
            '{Nama Kelompok}' => (string) ($data['nama_nasabah'] ?? ''),
            '{Nama Desa}' => (string) ($data['nama_desa'] ?? ''),
            '{Angsuran Pokok}' => (string) ($data['angsuran_pokok'] ?? '0'),
            '{Angsuran Jasa}' => (string) ($data['angsuran_jasa'] ?? '0'),
            '{Pokok}' => (string) ($data['tagihan_pokok'] ?? '0'),
            '{Jasa}' => (string) ($data['tagihan_jasa'] ?? '0'),
            '{Tagihan Pokok}' => (string) ($data['tagihan_pokok'] ?? '0'),
            '{Tagihan Jasa}' => (string) ($data['tagihan_jasa'] ?? '0'),
            '{Tanggal Jatuh Tempo}' => (string) ($data['tanggal_jatuh_tempo'] ?? ''),
            '{Jatuh Tempo}' => (string) ($data['tanggal_jatuh_tempo'] ?? ''),
            '{Tanggal Tagihan}' => (string) ($data['tanggal_jatuh_tempo'] ?? ''),
            '{Tanggal Bayar}' => (string) ($data['tanggal_bayar'] ?? ''),
            '{Telpon}' => (string) ($data['telpon'] ?? ''),
            '{Nama Lembaga}' => (string) ($data['nama_lembaga'] ?? ''),
            '{User Login}' => (string) ($data['user_login'] ?? ''),
        ]);
    }

    public static function angsuran(string $pesan, array $data): string
    {
        return strtr($pesan, [
            '{Nama Nasabah}' => (string) ($data['nama_nasabah'] ?? ''),
            '{Nama Kelompok}' => (string) ($data['nama_nasabah'] ?? ''),
            '{Nama Desa}' => (string) ($data['nama_desa'] ?? ''),
            '{Angsuran Pokok}' => (string) ($data['angsuran_pokok'] ?? '0'),
            '{Angsuran Jasa}' => (string) ($data['angsuran_jasa'] ?? '0'),
            '{Pokok}' => (string) ($data['angsuran_pokok'] ?? '0'),
            '{Jasa}' => (string) ($data['angsuran_jasa'] ?? '0'),
            '{Tanggal Angsuran}' => (string) ($data['tanggal_angsuran'] ?? ''),
            '{Tanggal Bayar}' => (string) ($data['tanggal_angsuran'] ?? ''),
            '{Telpon}' => (string) ($data['telpon'] ?? ''),
            '{Nama Lembaga}' => (string) ($data['nama_lembaga'] ?? ''),
            '{User Login}' => (string) ($data['user_login'] ?? ''),
        ]);
    }
}
