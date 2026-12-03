<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Models\CandidateProfile;
use App\Models\Review;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Elimina los datos de prueba creados por `DemoContentSeeder` antes de la primera
 * importación real. Conserva catálogos (departamentos, partidos) y las cuentas de
 * prueba usadas por la suite de extremo a extremo.
 */
final class PurgeDemoDataCommand extends Command
{
    protected $signature = 'data:purge-demo {--force : No pedir confirmación}';

    protected $description = 'Borra las candidaturas de demostración (perfiles y reseñas incluidas)';

    /** Slugs creados por `Database\\Seeders\\DemoContentSeeder`. */
    private const DEMO_SLUGS = [
        'carlos-mendoza',
        'ana-lucia-ordonez',
        'maria-lopez',
        'jose-ramirez',
        'rosa-chub',
        'elena-castillo',
        'diego-arriaga',
    ];

    public function handle(): int
    {
        $candidates = Candidate::withTrashed()->whereIn('slug', self::DEMO_SLUGS)->get();

        if ($candidates->isEmpty()) {
            $this->components->info('No hay datos de demostración que borrar.');

            return self::SUCCESS;
        }

        $this->table(
            ['Candidatura', 'Cargo', 'Período'],
            $candidates->map(fn (Candidate $candidate): array => [
                $candidate->full_name,
                $candidate->office->label(),
                $candidate->electoral_period,
            ])->all(),
        );

        if (! $this->option('force') && ! $this->confirm('¿Borrar estas candidaturas con sus perfiles y reseñas?', false)) {
            $this->components->warn('Cancelado.');

            return self::FAILURE;
        }

        $deleted = DB::transaction(function () use ($candidates): array {
            $ids = $candidates->pluck('id')->all();

            $reviews = Review::withTrashed()->whereIn('candidate_id', $ids)->forceDelete();
            $profiles = CandidateProfile::query()->whereIn('candidate_id', $ids)->delete();
            $removed = Candidate::withTrashed()->whereIn('id', $ids)->forceDelete();

            return ['candidates' => $removed, 'profiles' => $profiles, 'reviews' => $reviews];
        });

        $this->components->info(sprintf(
            'Datos de prueba eliminados: %d candidaturas, %d perfiles, %d reseñas.',
            $deleted['candidates'],
            $deleted['profiles'],
            $deleted['reviews'],
        ));

        $this->line('Cuentas de prueba conservadas: '.User::query()->count());

        return self::SUCCESS;
    }
}
