<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp')) {
            return;
        }

        $addInstanceName = ! Schema::hasColumn('whatsapp', 'instance_name');

        if ($addInstanceName) {
            Schema::table('whatsapp', function (Blueprint $table) {
                $table->string('instance_name', 255)->nullable()->after('nama');
            });
        }

        // Isi instance_name dari token lama agar data yang sudah ada tetap
        // dikenali oleh integrasi n8n (termasuk instalasi yang kolomnya sudah
        // ada tetapi masih kosong).
        if (Schema::hasColumn('whatsapp', 'token')) {
            DB::table('whatsapp')
                ->whereNull('instance_name')
                ->whereNotNull('token')
                ->update(['instance_name' => DB::raw('token')]);
        }
    }

    public function down(): void
    {
        // Tidak menghapus kolom: pada sebagian instalasi kolom ini sudah ada
        // lebih dulu (ditambahkan manual), jadi rollback tidak boleh
        // menghilangkan data instance yang sedang dipakai.
    }
};
