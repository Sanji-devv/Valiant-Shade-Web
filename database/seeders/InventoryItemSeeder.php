<?php

namespace Database\Seeders;

use App\ValiantShade\Services\InventoryService;
use Illuminate\Database\Seeder;

class InventoryItemSeeder extends Seeder
{
    public function __construct(protected InventoryService $inventoryService) {}

    /**
     * Fills the inventory only while it has never been used; existing items are kept.
     */
    public function run(): void
    {
        $this->inventoryService->ensureSampleDataSeeded();
    }
}
