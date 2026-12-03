<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Los 22 departamentos de la República de Guatemala.
 *
 * `ine_code` corresponde al código oficial de departamento del INE (2 dígitos)
 * e `iso_code` al código ISO 3166-2 (GT-XX). Las coordenadas son centroides
 * aproximados de la cabecera departamental.
 */
class DepartmentSeeder extends Seeder
{
    /** @var list<array{name: string, iso_code: string, ine_code: string, slug: string, latitude: float, longitude: float}> */
    private const DEPARTMENTS = [
        ['name' => 'Guatemala', 'iso_code' => 'GT-GU', 'ine_code' => '01', 'slug' => 'guatemala', 'latitude' => 14.6349, 'longitude' => -90.5069],
        ['name' => 'El Progreso', 'iso_code' => 'GT-PR', 'ine_code' => '02', 'slug' => 'el-progreso', 'latitude' => 14.8525, 'longitude' => -90.0694],
        ['name' => 'Sacatepéquez', 'iso_code' => 'GT-SA', 'ine_code' => '03', 'slug' => 'sacatepequez', 'latitude' => 14.5611, 'longitude' => -90.7344],
        ['name' => 'Chimaltenango', 'iso_code' => 'GT-CM', 'ine_code' => '04', 'slug' => 'chimaltenango', 'latitude' => 14.6611, 'longitude' => -90.8194],
        ['name' => 'Escuintla', 'iso_code' => 'GT-ES', 'ine_code' => '05', 'slug' => 'escuintla', 'latitude' => 14.3050, 'longitude' => -90.7850],
        ['name' => 'Santa Rosa', 'iso_code' => 'GT-SR', 'ine_code' => '06', 'slug' => 'santa-rosa', 'latitude' => 14.2750, 'longitude' => -90.3000],
        ['name' => 'Sololá', 'iso_code' => 'GT-SO', 'ine_code' => '07', 'slug' => 'solola', 'latitude' => 14.7667, 'longitude' => -91.1833],
        ['name' => 'Totonicapán', 'iso_code' => 'GT-TO', 'ine_code' => '08', 'slug' => 'totonicapan', 'latitude' => 14.9117, 'longitude' => -91.3606],
        ['name' => 'Quetzaltenango', 'iso_code' => 'GT-QZ', 'ine_code' => '09', 'slug' => 'quetzaltenango', 'latitude' => 14.8347, 'longitude' => -91.5181],
        ['name' => 'Suchitepéquez', 'iso_code' => 'GT-SU', 'ine_code' => '10', 'slug' => 'suchitepequez', 'latitude' => 14.5333, 'longitude' => -91.5000],
        ['name' => 'Retalhuleu', 'iso_code' => 'GT-RV', 'ine_code' => '11', 'slug' => 'retalhuleu', 'latitude' => 14.5333, 'longitude' => -91.6833],
        ['name' => 'San Marcos', 'iso_code' => 'GT-SM', 'ine_code' => '12', 'slug' => 'san-marcos', 'latitude' => 14.9667, 'longitude' => -91.8000],
        ['name' => 'Huehuetenango', 'iso_code' => 'GT-HU', 'ine_code' => '13', 'slug' => 'huehuetenango', 'latitude' => 15.3167, 'longitude' => -91.4667],
        ['name' => 'Quiché', 'iso_code' => 'GT-QC', 'ine_code' => '14', 'slug' => 'quiche', 'latitude' => 15.0333, 'longitude' => -91.1500],
        ['name' => 'Baja Verapaz', 'iso_code' => 'GT-BV', 'ine_code' => '15', 'slug' => 'baja-verapaz', 'latitude' => 15.1000, 'longitude' => -90.3167],
        ['name' => 'Alta Verapaz', 'iso_code' => 'GT-AV', 'ine_code' => '16', 'slug' => 'alta-verapaz', 'latitude' => 15.4833, 'longitude' => -90.3833],
        ['name' => 'Petén', 'iso_code' => 'GT-PE', 'ine_code' => '17', 'slug' => 'peten', 'latitude' => 16.9167, 'longitude' => -89.8833],
        ['name' => 'Izabal', 'iso_code' => 'GT-IZ', 'ine_code' => '18', 'slug' => 'izabal', 'latitude' => 15.7167, 'longitude' => -88.6000],
        ['name' => 'Zacapa', 'iso_code' => 'GT-ZA', 'ine_code' => '19', 'slug' => 'zacapa', 'latitude' => 14.9667, 'longitude' => -89.5333],
        ['name' => 'Chiquimula', 'iso_code' => 'GT-CH', 'ine_code' => '20', 'slug' => 'chiquimula', 'latitude' => 14.8000, 'longitude' => -89.5500],
        ['name' => 'Jalapa', 'iso_code' => 'GT-JA', 'ine_code' => '21', 'slug' => 'jalapa', 'latitude' => 14.6333, 'longitude' => -89.9833],
        ['name' => 'Jutiapa', 'iso_code' => 'GT-JU', 'ine_code' => '22', 'slug' => 'jutiapa', 'latitude' => 14.2833, 'longitude' => -89.8833],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::DEPARTMENTS as $index => $department) {
                // withTrashed(): un departamento dado de baja debe poder re-sembrarse
                // en lugar de chocar con el índice único de `iso_code`.
                $model = Department::withTrashed()->updateOrCreate(
                    ['iso_code' => $department['iso_code']],
                    [
                        'name' => $department['name'],
                        'ine_code' => $department['ine_code'],
                        'slug' => $department['slug'],
                        'sort_order' => ($index + 1) * 10,
                        'latitude' => $department['latitude'],
                        'longitude' => $department['longitude'],
                        'is_active' => true,
                    ],
                );

                if ($model->trashed()) {
                    $model->restore();
                }
            }
        });

        $this->command?->info(sprintf('Departamentos sembrados: %d', Department::count()));
    }
}
