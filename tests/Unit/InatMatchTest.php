<?php

namespace Tests\Unit;

use App\Services\Biodiversity\SpeciesMerger;
use PHPUnit\Framework\TestCase;

class InatMatchTest extends TestCase
{
    public function test_the_first_result_is_not_taken_when_it_is_another_species(): void
    {
        $results = [
            ['id' => 73887, 'scientific_name' => 'Pantherophis guttatus', 'matched_term' => 'molossus'],
            ['id' => 41254, 'scientific_name' => 'Molossus molossus', 'matched_term' => 'Molossus molossus'],
        ];

        $this->assertSame(41254, SpeciesMerger::pickInatMatch($results, 'Molossus molossus Pallas, 1766')['id']);
    }

    public function test_a_synonym_with_another_genus_keeps_its_epithet(): void
    {
        $results = [['id' => 1289538, 'scientific_name' => 'Dendroma rufa', 'matched_term' => 'Philydor rufum']];

        $this->assertSame(1289538, SpeciesMerger::pickInatMatch($results, 'Philydor rufum')['id']);
    }

    public function test_a_common_name_hit_or_a_higher_rank_is_rejected(): void
    {
        $this->assertNull(SpeciesMerger::pickInatMatch([['id' => 50999, 'scientific_name' => 'Ficus', 'matched_term' => 'Ara']], 'Ara'));
        $this->assertNull(SpeciesMerger::pickInatMatch([['id' => 1, 'scientific_name' => 'Sauria', 'matched_term' => 'Iguana']], 'Iguana iguana'));
        $this->assertNull(SpeciesMerger::pickInatMatch([['id' => 2, 'scientific_name' => 'Leea guineensis', 'matched_term' => 'Aralia excelsa']], 'Aralia excelsa'));
    }
}
