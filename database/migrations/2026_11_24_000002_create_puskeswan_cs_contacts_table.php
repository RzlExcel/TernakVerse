<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puskeswan_cs_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('nama_puskeswan', 150);
            $table->string('nama_petugas', 150);
            $table->string('jabatan', 100)->nullable();
            $table->string('nomor_whatsapp', 30);
            $table->string('nomor_telepon', 30)->nullable();
            $table->text('wilayah_layanan')->nullable();
            $table->string('jam_layanan', 100)->nullable();
            $table->boolean('aktif')->default(true);
            $table->integer('urutan')->default(0);
            $table->timestamps();

            $table->index(['aktif', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('puskeswan_cs_contacts');
    }
};
