<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp')) {
            return;
        }

        // Sebagian instalasi masih memakai skema lama (instance_name) atau belum
        // punya kolom instance_token. Samakan dulu sebelum aplikasi menulis data.
        $addToken = !Schema::hasColumn('whatsapp', 'token');
        $addInstanceToken = !Schema::hasColumn('whatsapp', 'instance_token');

        if ($addToken || $addInstanceToken) {
            Schema::table('whatsapp', function (Blueprint $table) use ($addToken, $addInstanceToken) {
                if ($addToken) {
                    $table->string('token', 100)->nullable();
                }

                if ($addInstanceToken) {
                    $table->string('instance_token', 255)->nullable();
                }
            });
        }

        if ($addToken && Schema::hasColumn('whatsapp', 'instance_name')) {
            DB::table('whatsapp')
                ->whereNull('token')
                ->whereNotNull('instance_name')
                ->update(['token' => DB::raw('instance_name')]);
        }
    }

    public function down(): void
    {
        // Sengaja tidak menghapus kolom: pada sebagian instalasi kolom ini sudah
        // ada lebih dulu (ditambahkan manual), jadi rollback tidak boleh
        // menghilangkan data token yang sedang dipakai.
    }
};
