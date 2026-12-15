<?php

namespace Database\Seeders;

use App\Models\BuildingType;
use App\Models\MapBuilding;
use App\Models\MapPortal;
use App\Models\MapTileType;
use App\Models\TerritoryMap;
use App\Support\Map\IsenburgTerrainBuilder;
use Database\Seeders\Concerns\EnsuresTerritoryMapStubs;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class IsenburgMapSeeder extends Seeder
{
    use EnsuresTerritoryMapStubs;

    public function run(): void
    {
        $width = 36;
        $height = 28;

        $terrainPath = 'maps/isonburg/terrain.json';
        $absolutePath = public_path($terrainPath);
        File::ensureDirectoryExists(dirname($absolutePath));
        if (! File::exists($absolutePath)) {
            File::put($absolutePath, json_encode(IsenburgTerrainBuilder::build($width, $height), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $map = TerritoryMap::query()->firstOrCreate(
            ['slug' => 'isonburg'],
            [
                'name' => 'Isonburg Krallığı',
                'width_tiles' => $width,
                'height_tiles' => $height,
                'tile_size' => 32,
                'terrain_path' => $terrainPath,
            ]
        );

        $tileTypeDefs = [
            ['slug' => 'grass', 'name' => 'Çim', 'fill' => '#5a9448', 'stroke' => '#4a7a3a'],
            ['slug' => 'grass-dark', 'name' => 'Koyu Çim', 'fill' => '#4a7a3a', 'stroke' => '#3d6630'],
            ['slug' => 'dirt', 'name' => 'Toprak Yol', 'fill' => '#c4a56a', 'stroke' => '#9a7848'],
            ['slug' => 'stone', 'name' => 'Taş Yol', 'fill' => '#b8b0a4', 'stroke' => '#8a8278'],
            ['slug' => 'water', 'name' => 'Su', 'fill' => '#3a7ca5', 'stroke' => '#2a5f82'],
            ['slug' => 'forest', 'name' => 'Orman', 'fill' => '#2d5a28', 'stroke' => '#1f401c'],
            ['slug' => 'field', 'name' => 'Tarla', 'fill' => '#8b6914', 'stroke' => '#6b5010'],
        ];

        $builderToDbId = [];
        foreach ($tileTypeDefs as $index => $def) {
            $tileType = MapTileType::query()->firstOrCreate([
                'territory_map_id' => $map->id,
                'slug' => $def['slug'],
            ], [
                'name' => $def['name'],
                'fill_color' => $def['fill'],
                'stroke_color' => $def['stroke'],
                'sort_order' => $index,
            ]);
            $builderToDbId[$index + 1] = $tileType->id;
        }

        $builderData = IsenburgTerrainBuilder::build($width, $height)['layers'][0]['data'];
        $terrainData = array_map(
            fn (int $builderId) => $builderToDbId[$builderId] ?? $builderToDbId[1],
            $builderData,
        );

        // A map that already has terrain may have been edited, so it is kept.
        if (empty($map->terrain_data)) {
            $map->update(['terrain_data' => $terrainData]);
        }

        $this->ensureTerritoryMapStub('valiant-shade', [
            'name' => 'Valiant Shade Arazisi',
            'width_tiles' => 40,
            'height_tiles' => 30,
            'terrain_path' => 'maps/valiant-shade/terrain.json',
        ]);

        MapPortal::query()->firstOrCreate([
            'territory_map_id' => $map->id,
            'name' => 'Valiant Shade Arazisi',
            'target_map_slug' => 'valiant-shade',
        ], [
            'grid_x' => 33,
            'grid_y' => 12,
            'width_tiles' => 3,
            'height_tiles' => 5,
            'description' => 'Doğu yolu — lonca arazisine dön',
            'is_active' => true,
        ]);

        $cabinType = BuildingType::query()->firstOrCreate(
            ['slug' => 'valiant-shade-kulube'],
            [
                'name' => 'Valiant Shade Kulübesi',
                'description' => 'Loncanın Isonburg yakınındaki ufak kulübesi. Buradan sola gidilince şehre ulaşılır.',
                'width_tiles' => 2,
                'height_tiles' => 2,
                'icon' => '🛖',
                'category' => 'core',
                'is_unique' => true,
                'is_draggable' => true,
                'is_active' => true,
            ]
        );

        BuildingType::query()->firstOrCreate(
            ['slug' => 'isonburg-kale'],
            [
                'name' => 'Isonburg Kalesi',
                'description' => 'Krallığın merkez yapısı.',
                'width_tiles' => 4,
                'height_tiles' => 4,
                'icon' => '🏰',
                'category' => 'core',
                'is_unique' => true,
                'is_draggable' => true,
                'is_active' => true,
            ]
        );

        $castleType = BuildingType::query()->where('slug', 'isonburg-kale')->first();

        // Buildings are placed only on an empty map; placements made on the site are kept.
        if (MapBuilding::query()->where('territory_map_id', $map->id)->exists()) {
            return;
        }

        MapBuilding::query()->create([
            'territory_map_id' => $map->id,
            'building_type_id' => $cabinType->id,
            'label' => 'Valiant Shade Kulübesi',
            'grid_x' => 27,
            'grid_y' => 19,
            'rotation' => 0,
            'is_active' => true,
        ]);

        if ($castleType) {
            MapBuilding::query()->create([
                'territory_map_id' => $map->id,
                'building_type_id' => $castleType->id,
                'label' => 'Isonburg',
                'grid_x' => 20,
                'grid_y' => 11,
                'rotation' => 0,
                'is_active' => true,
            ]);
        }
    }
}
