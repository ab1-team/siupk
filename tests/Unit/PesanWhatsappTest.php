<?php

namespace Tests\Unit;

use App\Utils\PesanWhatsapp;
use PHPUnit\Framework\TestCase;

class PesanWhatsappTest extends TestCase
{
    public function test_placeholder_tagihan_diganti_dengan_data(): void
    {
        $pesan = 'Yth. {Nama Nasabah} {Nama Desa}, pokok {Pokok} jasa {Jasa}. '
            . 'Jatuh tempo {Tanggal Jatuh Tempo}, bayar {Tanggal Bayar}. '
            . 'Salam {Nama Lembaga}, {Telpon}.';

        $hasil = PesanWhatsapp::tagihan($pesan, [
            'nama_nasabah' => 'Kelompok Maju',
            'nama_desa' => 'Desa Salawu',
            'tagihan_pokok' => '9,000,500',
            'tagihan_jasa' => '1,800,500',
            'tanggal_jatuh_tempo' => '09/12/2026',
            'tanggal_bayar' => '15/12/2026',
            'nama_lembaga' => 'UPK Kec Salawu',
            'telpon' => '0265-2553085',
        ]);

        $this->assertSame(
            'Yth. Kelompok Maju Desa Salawu, pokok 9,000,500 jasa 1,800,500. '
            . 'Jatuh tempo 09/12/2026, bayar 15/12/2026. '
            . 'Salam UPK Kec Salawu, 0265-2553085.',
            $hasil
        );
    }

    public function test_alias_placeholder_tagihan(): void
    {
        $hasil = PesanWhatsapp::tagihan(
            '{Nama Kelompok}|{Tagihan Pokok}|{Tagihan Jasa}|{Jatuh Tempo}|{Tanggal Tagihan}|{Angsuran Pokok}|{Angsuran Jasa}',
            [
                'nama_nasabah' => 'Kelompok A',
                'tagihan_pokok' => '100',
                'tagihan_jasa' => '20',
                'tanggal_jatuh_tempo' => '01/01/2027',
                'angsuran_pokok' => '10',
                'angsuran_jasa' => '2',
            ]
        );

        $this->assertSame('Kelompok A|100|20|01/01/2027|01/01/2027|10|2', $hasil);
    }

    public function test_placeholder_angsuran_diganti_dengan_data(): void
    {
        $hasil = PesanWhatsapp::angsuran(
            '{Nama Nasabah} membayar {Angsuran Pokok} dan {Angsuran Jasa} pada {Tanggal Angsuran}. {Telpon}',
            [
                'nama_nasabah' => 'Budi',
                'angsuran_pokok' => '500,000',
                'angsuran_jasa' => '100,000',
                'tanggal_angsuran' => '09/12/2026',
                'telpon' => '081234567890',
            ]
        );

        $this->assertSame('Budi membayar 500,000 dan 100,000 pada 09/12/2026. 081234567890', $hasil);
    }

    public function test_placeholder_tidak_dikenal_dibiarkan(): void
    {
        $this->assertSame(
            'Halo {Tidak Ada}',
            PesanWhatsapp::tagihan('Halo {Tidak Ada}', [])
        );
    }
}
