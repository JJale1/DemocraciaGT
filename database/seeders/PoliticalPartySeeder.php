<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PartyScope;
use App\Models\PoliticalParty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Partidos políticos de referencia (Guatemala). Datos mínimos verificables:
 * nombre legal, siglas, color institucional y año de constitución.
 * No es un padrón oficial: sirve como catálogo base editable por administración.
 */
class PoliticalPartySeeder extends Seeder
{
    /** @var list<array{name: string, acronym: string, color_hex: string, founded_on: string, ideology: string}> */
    private const PARTIES = [
        ['name' => 'Unidad Nacional de la Esperanza', 'acronym' => 'UNE', 'color_hex' => '#00539B', 'founded_on' => '2001-09-05', 'ideology' => 'Socialdemocracia'],
        ['name' => 'Visión con Valores', 'acronym' => 'VAMOS', 'color_hex' => '#F2A900', 'founded_on' => '2017-05-10', 'ideology' => 'Conservadurismo'],
        ['name' => 'Movimiento Semilla', 'acronym' => 'SEMILLA', 'color_hex' => '#16A34A', 'founded_on' => '2017-09-11', 'ideology' => 'Progresismo'],
        ['name' => 'Partido Cabal', 'acronym' => 'CABAL', 'color_hex' => '#6D28D9', 'founded_on' => '2021-01-14', 'ideology' => 'Conservadurismo'],
        ['name' => 'Valor', 'acronym' => 'VALOR', 'color_hex' => '#DC2626', 'founded_on' => '2019-11-20', 'ideology' => 'Liberalismo'],
        ['name' => 'Todos', 'acronym' => 'TODOS', 'color_hex' => '#F97316', 'founded_on' => '2019-08-08', 'ideology' => 'Centro'],
        ['name' => 'Compromiso, Renovación y Orden', 'acronym' => 'CREO', 'color_hex' => '#7C3AED', 'founded_on' => '2010-03-25', 'ideology' => 'Conservadurismo'],
        ['name' => 'Partido de Avanzada Nacional', 'acronym' => 'PAN', 'color_hex' => '#2563EB', 'founded_on' => '1989-06-15', 'ideology' => 'Liberalismo'],
        ['name' => 'Movimiento para la Liberación de los Pueblos', 'acronym' => 'MLP', 'color_hex' => '#B91C1C', 'founded_on' => '2020-02-18', 'ideology' => 'Izquierda'],
        ['name' => 'Unidad Revolucionaria Nacional Guatemalteca', 'acronym' => 'URNG', 'color_hex' => '#991B1B', 'founded_on' => '1998-12-18', 'ideology' => 'Izquierda'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::PARTIES as $party) {
                $model = PoliticalParty::withTrashed()->updateOrCreate(
                    ['acronym' => $party['acronym']],
                    [
                        'name' => $party['name'],
                        'color_hex' => $party['color_hex'],
                        'founded_on' => $party['founded_on'],
                        'ideology' => $party['ideology'],
                        'scope' => PartyScope::National,
                        'is_active' => true,
                    ],
                );

                if ($model->trashed()) {
                    $model->restore();
                }
            }
        });

        $this->command?->info(sprintf('Partidos sembrados: %d', PoliticalParty::count()));
    }
}
