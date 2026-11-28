<?php

namespace Tests\Feature\NutriIA;

use App\Models\Food;
use App\Models\SmaeSubgroup;
use Database\Seeders\FoodSeeder;
use Database\Seeders\SmaeSubgroupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmaeCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
    }

    public function test_subgroups_match_smae_table_2(): void
    {
        $this->assertSame(18, SmaeSubgroup::where('is_combined', false)->count());
        $this->assertSame(4, SmaeSubgroup::where('is_combined', true)->count());

        $aoaB = SmaeSubgroup::findOrFail('AOA_B');
        $this->assertEquals([55, 7, 3, 0], [$aoaB->kcal, $aoaB->protein_g, $aoaB->fat_g, $aoaB->carbs_g]);
        $this->assertSame(['AOA_MB', 'AOA_B', 'AOA_M', 'AOA_A'], SmaeSubgroup::findOrFail('AOA')->memberCodes());
    }

    public function test_food_catalog_is_loaded(): void
    {
        $this->assertSame(164, Food::count());
        $this->assertSame(21, Food::where('region', 'yucateco')->count());
        // Ningún alimento apunta a un grupo combinado: siempre a un subgrupo real.
        $this->assertSame(0, Food::whereIn('smae_subgroup_code', ['AOA', 'ACE', 'LEC', 'CER'])->count());
    }

    public function test_seeders_can_run_twice_without_duplicates(): void
    {
        $this->seed([SmaeSubgroupSeeder::class, FoodSeeder::class]);
        $this->assertSame(164, Food::count());
    }
}
