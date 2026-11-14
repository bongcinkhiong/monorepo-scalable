<?php

namespace App\Console\Commands;

use App\Models\PoemIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

class BackfillPoems extends Command
{
    protected $signature = 'poems:backfill';

    protected $description = 'Import published poems from Puisi Service into Search Index';

    public function handle(): int
    {
        $baseUrl = rtrim(
            (string) config('services.puisi.url'),
            '/'
        );

        if ($baseUrl === '') {
            $this->error('PUISI_SERVICE_URL belum dikonfigurasi.');
            return self::FAILURE;
        }

        $page = 1;
        $processed = 0;
        $skipped = 0;

        try {
            do {
                $response = Http::acceptJson()
                    ->timeout(15)
                    ->get($baseUrl . '/api/poems', [
                        'page' => $page,
                        'per_page' => 100,
                    ]);

                if (!$response->successful()) {
                    $this->error(
                        "Gagal mengambil halaman {$page}: HTTP {$response->status()}"
                    );

                    return self::FAILURE;
                }

                $result = $response->json();

                if (!is_array($result) || !isset($result['data'])) {
                    $this->error('Format respons API Puisi tidak valid.');
                    return self::FAILURE;
                }

                foreach ($result['data'] as $poem) {
                    if (($poem['status'] ?? null) !== 'published') {
                        $skipped++;
                        continue;
                    }

                    if (
                        empty($poem['id']) ||
                        empty($poem['title']) ||
                        empty($poem['body'])
                    ) {
                        $this->warn(
                            'Puisi dilewati karena data wajib tidak lengkap.'
                        );

                        $skipped++;
                        continue;
                    }

                    PoemIndex::updateOrCreate(
                        ['poem_id' => $poem['id']],
                        [
                            'title' => $poem['title'],
                            'body' => $poem['body'],
                            'author_name' => $poem['author_name'] ?? null,
                            'category' => $poem['category'] ?? null,
                            'background' => $poem['background'] ?? null,
                        ]
                    );

                    $processed++;
                }

                $lastPage = (int) ($result['last_page'] ?? $page);

                $this->info("Halaman {$page}/{$lastPage} selesai.");

                $page++;

            } while ($page <= $lastPage);

            $this->newLine();
            $this->info('Backfill selesai.');
            $this->info("Puisi diproses: {$processed}");
            $this->info("Puisi dilewati: {$skipped}");

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error('Backfill gagal: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
