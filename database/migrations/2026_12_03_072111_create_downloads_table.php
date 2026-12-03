<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('downloads', function (Blueprint $table) {
            $table->id();
            $table->text('url');
            $table->string('platform')->default('unknown');
            $table->string('media_id')->nullable();
            $table->string('title')->nullable();
            $table->text('thumbnail')->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->string('uploader')->nullable();

            // Pilihan format
            $table->string('kind')->default('video');      // video | audio
            $table->string('quality')->nullable();          // mis. 1080p / 320 kbps
            $table->string('format_id')->nullable();        // format yt-dlp (opsional)

            // Progres
            $table->string('status')->default('queued');    // queued|downloading|processing|completed|failed|canceled
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedBigInteger('downloaded_bytes')->default(0);
            $table->unsignedBigInteger('total_bytes')->default(0);
            $table->string('speed')->nullable();
            $table->string('eta')->nullable();

            // Hasil
            $table->string('file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->text('error')->nullable();
            $table->text('log')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('downloads');
    }
};
