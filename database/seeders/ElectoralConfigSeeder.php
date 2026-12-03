<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ConfigDataType;
use App\Models\ElectoralConfig;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Parámetros base del proceso electoral. Los valores se guardan tipados en jsonb
 * (la columna `data_type` obliga por constraint a que el tipo declarado coincida).
 */
class ElectoralConfigSeeder extends Seeder
{
    /** @var list<array{key: string, config_group: string, data_type: ConfigDataType, value: mixed, description: string, is_public: bool}> */
    private const CONFIGS = [
        ['key' => 'process.active', 'config_group' => 'process', 'data_type' => ConfigDataType::Boolean, 'value' => true, 'description' => 'Indica si el proceso electoral está vigente.', 'is_public' => true],
        ['key' => 'process.electoral_period', 'config_group' => 'process', 'data_type' => ConfigDataType::String, 'value' => '2028-2032', 'description' => 'Período constitucional que se elige en el proceso vigente.', 'is_public' => true],
        ['key' => 'election.date', 'config_group' => 'schedule', 'data_type' => ConfigDataType::Date, 'value' => '2027-06-27', 'description' => 'Fecha de la primera vuelta electoral.', 'is_public' => true],
        ['key' => 'runoff.enabled', 'config_group' => 'rounds', 'data_type' => ConfigDataType::Boolean, 'value' => true, 'description' => 'Si el proceso contempla segunda vuelta presidencial.', 'is_public' => true],
        ['key' => 'runoff.date', 'config_group' => 'rounds', 'data_type' => ConfigDataType::Date, 'value' => '2027-08-22', 'description' => 'Fecha prevista de la segunda vuelta.', 'is_public' => true],
        ['key' => 'runoff.positions', 'config_group' => 'rounds', 'data_type' => ConfigDataType::Json, 'value' => ['presidente', 'vicepresidente'], 'description' => 'Cargos que se definen en segunda vuelta.', 'is_public' => true],
        ['key' => 'moderation.auto_approve_min_chars', 'config_group' => 'process', 'data_type' => ConfigDataType::Integer, 'value' => 120, 'description' => 'Longitud mínima de una reseña para aprobación automática.', 'is_public' => false],

        // Veda electoral: durante la veda la API no publica el índice de popularidad
        // (las reseñas siguen visibles). Son parámetros públicos porque la app móvil
        // necesita explicar al ciudadano por qué el rating aparece vacío.
        ['key' => 'veda.active', 'config_group' => 'veda', 'data_type' => ConfigDataType::Boolean, 'value' => false, 'description' => 'Indica si está vigente la veda electoral y, por tanto, si se oculta el índice de popularidad.', 'is_public' => true],
        ['key' => 'veda.message', 'config_group' => 'veda', 'data_type' => ConfigDataType::String, 'value' => 'Por veda electoral, el índice de popularidad no está disponible hasta después de las elecciones.', 'description' => 'Mensaje que la app muestra al ciudadano cuando la veda está activa.', 'is_public' => true],
        ['key' => 'veda.legal_reference', 'config_group' => 'veda', 'data_type' => ConfigDataType::String, 'value' => 'Art. 223 Ley Electoral y de Partidos Políticos', 'description' => 'Fundamento legal de la veda electoral.', 'is_public' => true],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::CONFIGS as $config) {
                ElectoralConfig::updateOrCreate(
                    ['key' => $config['key']],
                    [
                        'config_group' => $config['config_group'],
                        'data_type' => $config['data_type'],
                        'value' => $config['value'],
                        'description' => $config['description'],
                        'is_public' => $config['is_public'],
                        'is_active' => true,
                    ],
                );
            }
        });

        $this->command?->info(sprintf('Parámetros electorales sembrados: %d', ElectoralConfig::count()));
    }
}
