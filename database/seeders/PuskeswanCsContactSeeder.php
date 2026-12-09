<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PuskeswanCsContact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class PuskeswanCsContactSeeder extends Seeder
{
    /**
     * Seed official-format Kabupaten Banyumas Puskeswan CS contacts (idempotent).
     */
    public function run(): void
    {
        if (! Schema::hasTable('puskeswan_cs_contacts')) {
            return;
        }

        $contacts = [
            [
                'nama_puskeswan' => 'Puskeswan Purwokerto',
                'nama_petugas' => 'drh. Hendro Suryo, M.Si',
                'jabatan' => 'Dokter Hewan Penanggung Jawab',
                'nomor_whatsapp' => '0811-2681-7290',
                'nomor_telepon' => '(0281) 681729',
                'wilayah_layanan' => 'Baturraden, Sumbang, Kedungbanteng, Purwokerto Utara, Purwokerto Timur, Purwokerto Barat',
                'jam_layanan' => 'Senin–Jumat 08:00–15:30 WIB (Siaga Darurat 24 Jam via WA)',
                'aktif' => true,
                'urutan' => 1,
            ],
            [
                'nama_puskeswan' => 'Puskeswan Ajibarang',
                'nama_petugas' => 'drh. Anjar Wibowo',
                'jabatan' => 'Dokter Hewan Penanggung Jawab',
                'nomor_whatsapp' => '0811-2657-3310',
                'nomor_telepon' => '(0281) 657331',
                'wilayah_layanan' => 'Ajibarang, Pekuncen, Gumelar, Cilongok, Karanglewas',
                'jam_layanan' => 'Senin–Jumat 08:00–15:30 WIB (Siaga Darurat 24 Jam via WA)',
                'aktif' => true,
                'urutan' => 2,
            ],
            [
                'nama_puskeswan' => 'Puskeswan Wangon',
                'nama_petugas' => 'drh. Eko Prasetyo',
                'jabatan' => 'Dokter Hewan Penanggung Jawab',
                'nomor_whatsapp' => '0811-2657-8020',
                'nomor_telepon' => '(0281) 657802',
                'wilayah_layanan' => 'Wangon, Lumbir, Jatilawang, Rawalo, Purwojati',
                'jam_layanan' => 'Senin–Jumat 08:00–15:30 WIB (Siaga Darurat 24 Jam via WA)',
                'aktif' => true,
                'urutan' => 3,
            ],
            [
                'nama_puskeswan' => 'Puskeswan Sokaraja',
                'nama_petugas' => 'drh. Nurul Hidayati',
                'jabatan' => 'Dokter Hewan Penanggung Jawab',
                'nomor_whatsapp' => '0811-2644-5120',
                'nomor_telepon' => '(0281) 644512',
                'wilayah_layanan' => 'Sokaraja, Kembaran, Kalibagor, Banyumas, Purwokerto Selatan, Patikraja',
                'jam_layanan' => 'Senin–Jumat 08:00–15:30 WIB (Siaga Darurat 24 Jam via WA)',
                'aktif' => true,
                'urutan' => 4,
            ],
            [
                'nama_puskeswan' => 'Puskeswan Sumpiuh',
                'nama_petugas' => 'drh. Bambang Triyono',
                'jabatan' => 'Dokter Hewan Penanggung Jawab',
                'nomor_whatsapp' => '0811-2689-1040',
                'nomor_telepon' => '(0281) 689104',
                'wilayah_layanan' => 'Sumpiuh, Tambak, Kemranjen, Somagede, Kebasen',
                'jam_layanan' => 'Senin–Jumat 08:00–15:30 WIB (Siaga Darurat 24 Jam via WA)',
                'aktif' => true,
                'urutan' => 5,
            ],
        ];

        foreach ($contacts as $contact) {
            PuskeswanCsContact::updateOrCreate(
                ['nama_puskeswan' => $contact['nama_puskeswan']],
                [
                    'nama_petugas' => $contact['nama_petugas'],
                    'jabatan' => $contact['jabatan'],
                    'nomor_whatsapp' => $contact['nomor_whatsapp'],
                    'nomor_telepon' => $contact['nomor_telepon'],
                    'wilayah_layanan' => $contact['wilayah_layanan'],
                    'jam_layanan' => $contact['jam_layanan'],
                    'aktif' => $contact['aktif'],
                    'urutan' => $contact['urutan'],
                ]
            );
        }
    }
}
