<?php

namespace Tests\Unit;

use App\Services\RealSimpananGenerator;
use App\Services\SimpananBatchGenerator;
use PHPUnit\Framework\TestCase;

class SimpananBatchGeneratorTest extends TestCase
{
    private function parser(): SimpananBatchGenerator
    {
        return new SimpananBatchGenerator(new RealSimpananGenerator());
    }

    public function test_input_kosong_menghasilkan_daftar_kosong(): void
    {
        $result = $this->parser()->parseCifInput('   ');

        $this->assertSame([], $result['ids']);
        $this->assertSame([], $result['invalid']);
    }

    public function test_parsing_mendukung_koma_spasi_newline_dan_titik_koma(): void
    {
        $result = $this->parser()->parseCifInput(" 1, 2\n3;2;abc,-1,4.5; 0 ");

        $this->assertSame([1, 2, 3], $result['ids']);
        $this->assertSame(['abc', '-1', '4.5', '0'], $result['invalid']);
    }

    public function test_duplikat_dihapus_dan_hasil_diurutkan(): void
    {
        $result = $this->parser()->parseCifInput('145,2,3,2,145,6,8');

        $this->assertSame([2, 3, 6, 8, 145], $result['ids']);
        $this->assertSame([], $result['invalid']);
    }
}
