<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\UatService;
use Illuminate\Console\Command;

class ImportUatGoogleFormCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'uat:import-google-form {file : Path to CSV or Excel file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import UAT responses from Google Form CSV or Excel spreadsheet into TernakVerse';

    /**
     * Execute the console command.
     */
    public function handle(UatService $uatService): int
    {
        $filePath = (string) $this->argument('file');

        if (! file_exists($filePath)) {
            if (file_exists(base_path($filePath))) {
                $filePath = base_path($filePath);
            } else {
                $this->error("Berkas tidak ditemukan: {$filePath}");

                return Command::FAILURE;
            }
        }

        $this->info('===========================================================');
        $this->info('  TERNAKVERSE: Importer Hasil Pengujian UAT (Google Form)  ');
        $this->info('===========================================================');
        $this->info("Memproses berkas: {$filePath}");

        try {
            $result = $uatService->importGoogleFormSpreadsheet($filePath);
        } catch (\Throwable $e) {
            $this->error("Terjadi kesalahan saat memproses spreadsheet: {$e->getMessage()}");

            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('[SELESAI] Hasil Ringkasan Impor Pengujian UAT:');

        $scores = array_map(fn ($sub) => (float) $sub->sus_score, $result['submissions']);
        $avgSus = count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : 0.0;

        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Total Baris Data', $result['total_rows']],
                ['Berhasil Diimpor', $result['imported']],
                ['Dilewati / Gagal', $result['skipped']],
                ['Rata-rata Skor SUS Impor', $avgSus],
            ]
        );

        if (! empty($result['errors'])) {
            $this->newLine();
            $this->warn('Daftar Catatan / Kesalahan Impor:');
            foreach ($result['errors'] as $error) {
                $this->line(" - {$error}");
            }
        }

        return Command::SUCCESS;
    }
}
