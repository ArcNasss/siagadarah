<?php

namespace Database\Seeders;

use App\Models\District;
use Illuminate\Database\Seeder;

class DistrictSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Andir', -6.913, 107.575],
            ['Antapani', -6.912, 107.660],
            ['Arcamanik', -6.912, 107.676],
            ['Astanaanyar', -6.927, 107.600],
            ['Babakan Ciparay', -6.945, 107.578],
            ['Bandung Kidul', -6.958, 107.628],
            ['Bandung Kulon', -6.928, 107.565],
            ['Bandung Wetan', -6.903, 107.618],
            ['Batununggal', -6.939, 107.640],
            ['Bojongloa Kaler', -6.927, 107.585],
            ['Bojongloa Kidul', -6.945, 107.595],
            ['Buahbatu', -6.952, 107.645],
            ['Cibeunying Kaler', -6.890, 107.635],
            ['Cibeunying Kidul', -6.901, 107.643],
            ['Cibiru', -6.918, 107.722],
            ['Cicendo', -6.905, 107.585],
            ['Cidadap', -6.865, 107.605],
            ['Cinambo', -6.927, 107.697],
            ['Coblong', -6.888, 107.617],
            ['Gedebage', -6.950, 107.690],
            ['Kiaracondong', -6.925, 107.646],
            ['Lengkong', -6.932, 107.625],
            ['Mandalajati', -6.900, 107.670],
            ['Panyileukan', -6.935, 107.710],
            ['Rancasari', -6.950, 107.670],
            ['Regol', -6.938, 107.608],
            ['Sukajadi', -6.882, 107.592],
            ['Sukasari', -6.872, 107.588],
            ['Sumur Bandung', -6.915, 107.613],
            ['Ujungberung', -6.910, 107.705],
        ] as [$name, $latitude, $longitude]) {
            District::query()->updateOrCreate(
                ['name' => $name],
                [
                    'city' => 'Kota Bandung',
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                ],
            );
        }
    }
}
