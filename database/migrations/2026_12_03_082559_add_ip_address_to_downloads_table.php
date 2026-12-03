<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('downloads', function (Blueprint $table) {
            // Menyimpan IP pemilik unduhan agar tiap pengunjung hanya melihat
            // dan mengunduh berkasnya sendiri.
            $table->string('ip_address', 45)->nullable()->after('id');
            $table->index('ip_address');
        });
    }

    public function down(): void
    {
        Schema::table('downloads', function (Blueprint $table) {
            $table->dropIndex(['ip_address']);
            $table->dropColumn('ip_address');
        });
    }
};
