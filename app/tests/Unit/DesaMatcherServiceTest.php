<?php

namespace Tests\Unit;

use App\Models\Desa;
use App\Services\Wilayah\DesaMatcherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesaMatcherServiceTest extends TestCase
{
    use RefreshDatabase;

    private DesaMatcherService $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new DesaMatcherService;

        Desa::insert([
            ['kode_desa' => '35.13.13.2001', 'nama_desa' => 'Bago', 'is_active' => true],
            ['kode_desa' => '35.13.13.2004', 'nama_desa' => 'Sindet Lami', 'is_active' => true],
            ['kode_desa' => '35.13.13.2009', 'nama_desa' => 'Besuk Agung', 'is_active' => true],
            ['kode_desa' => '35.13.13.2015', 'nama_desa' => 'Alas Kandang', 'is_active' => true],
        ]);
    }

    public function test_matches_exact_compact_contains_and_single_char_fuzzy(): void
    {
        $exact = $this->matcher->match('Desa Bago');
        $this->assertTrue($exact['matched']);
        $this->assertSame('exact', $exact['match_type']);
        $this->assertSame('Bago', $exact['desa']?->nama_desa);

        $compact = $this->matcher->match('Sindetlami');
        $this->assertTrue($compact['matched']);
        $this->assertSame('compact', $compact['match_type']);
        $this->assertSame('Sindet Lami', $compact['desa']?->nama_desa);

        $compact2 = $this->matcher->match('ds. besukagung');
        $this->assertTrue($compact2['matched']);
        $this->assertSame('compact', $compact2['match_type']);
        $this->assertSame('Besuk Agung', $compact2['desa']?->nama_desa);

        $contains = $this->matcher->match('Dusun Krajan Desa Alas Kandang RT 2');
        $this->assertTrue($contains['matched']);
        $this->assertSame('contains', $contains['match_type']);
        $this->assertSame('Alas Kandang', $contains['desa']?->nama_desa);

        $fuzzy = $this->matcher->match('Besuk Agng');
        $this->assertTrue($fuzzy['matched']);
        $this->assertSame('fuzzy', $fuzzy['match_type']);
        $this->assertSame('Besuk Agung', $fuzzy['desa']?->nama_desa);
    }

    public function test_rejects_outside_villages_and_extracts_from_search_queries(): void
    {
        foreach (['Kraksaan', 'Paiton', 'Sidopekso'] as $outside) {
            $res = $this->matcher->match($outside);
            $this->assertFalse($res['matched'], "Seharusnya {$outside} tidak cocok");
            $this->assertSame('none', $res['match_type']);
            $this->assertNull($res['desa']);
        }

        $q1 = $this->matcher->extractFromQuery('kerupuk sindetlami');
        $this->assertSame('Sindet Lami', $q1['known_desa']?->nama_desa);
        $this->assertNull($q1['outside_desa']);
        $this->assertSame('kerupuk', $q1['keyword']);

        $q2 = $this->matcher->extractFromQuery('tukang desa kraksaan');
        $this->assertNull($q2['known_desa']);
        $this->assertSame('Kraksaan', $q2['outside_desa']);
        $this->assertSame('tukang', $q2['keyword']);

        $q3 = $this->matcher->extractFromQuery('desa paiton');
        $this->assertNull($q3['known_desa']);
        $this->assertSame('Paiton', $q3['outside_desa']);
        $this->assertSame('', $q3['keyword']);

        $q4 = $this->matcher->extractFromQuery('ojek desa terdekat');
        $this->assertNull($q4['known_desa']);
        $this->assertNull($q4['outside_desa']);
    }
}
