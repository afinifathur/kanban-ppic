<?php

namespace Tests\Feature\LostWax;

use App\Models\LostWaxCoatingRack;
use App\Models\LostWaxLayerControlReport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LostWaxLayerControlReportPaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private LostWaxCoatingRack $rack;

    protected function setUp(): void
    {
        parent::setUp();

        $perm = Permission::firstOrCreate(['name' => 'access_layer_control_report']);
        $role = Role::firstOrCreate(['name' => 'admin']);
        $role->givePermissionTo($perm);

        $this->adminUser = User::factory()->create(['email' => 'admin_lcr_page@peroniks.com']);
        $this->adminUser->assignRole($role);

        $this->rack = LostWaxCoatingRack::create([
            'rack_number' => 'RAK-01',
            'status' => 'active',
        ]);
    }

    private function createReports(int $count): array
    {
        $reports = [];
        $baseTime = Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta');

        for ($i = 1; $i <= $count; $i++) {
            $reports[] = LostWaxLayerControlReport::create([
                'report_number' => sprintf('LCR-202612-%04d', $i),
                'rack_id' => $this->rack->id,
                'rack_label_snapshot' => 'RAK-01',
                'entry_date' => '2026-12-01',
                'sand_formula_option' => 'ZIRCON',
                'total_tanjek' => 10,
                'total_pcs' => 100 + $i,
                'fitting_pcs' => 100 + $i,
                'flange_pcs' => 0,
                'confirmed_by' => $this->adminUser->id,
                'confirmed_by_name_snapshot' => $this->adminUser->name,
                'confirmed_at' => $baseTime->copy()->addMinutes($i),
                'created_by' => $this->adminUser->id,
            ]);
        }

        return $reports;
    }

    public function test_01_fifteen_or_fewer_reports_hides_pagination_navigation(): void
    {
        $this->createReports(15);

        $response = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.layer-control-reports.index'))
            ->assertOk()
            ->assertSee('LCR-202612-0015')
            ->assertSee('LCR-202612-0001')
            ->assertDontSee('Menampilkan');

        $this->assertStringNotContainsString('page=2', $response->getContent());
    }

    public function test_02_more_than_fifteen_reports_paginates_newest_first_without_duplication_and_preserves_links_and_filters(): void
    {
        $reports = $this->createReports(20);
        $oldest = $reports[0]; // LCR-202612-0001
        $newest = $reports[19]; // LCR-202612-0020

        // Page 1: displays 15 newest reports (0020..0006), hides 0005..0001
        $page1 = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.layer-control-reports.index', [
                'entry_date' => '2026-12-01',
                'rack_id' => $this->rack->id,
            ]))
            ->assertOk()
            ->assertSee('Menampilkan')
            ->assertSee('1–15')
            ->assertSee('20')
            ->assertSee($newest->report_number)
            ->assertSee('LCR-202612-0006')
            ->assertDontSee('LCR-202612-0005')
            ->assertDontSee($oldest->report_number);

        // Query parameters (entry_date, rack_id) preserved in pagination URLs
        $html1 = $page1->getContent();
        $this->assertStringContainsString('entry_date=2026-12-01', $html1);
        $this->assertStringContainsString('rack_id=' . $this->rack->id, $html1);
        $this->assertStringContainsString('page=2', $html1);

        // Page 2: displays oldest 5 reports (0005..0001), no duplication from page 1
        $page2 = $this->actingAs($this->adminUser)
            ->get(route('lost-wax.layer-control-reports.index', [
                'entry_date' => '2026-12-01',
                'rack_id' => $this->rack->id,
                'page' => 2,
            ]))
            ->assertOk()
            ->assertSee('16–20')
            ->assertSee('20')
            ->assertSee('LCR-202612-0005')
            ->assertSee($oldest->report_number)
            ->assertDontSee($newest->report_number)
            ->assertDontSee('LCR-202612-0006');

        // Detail & Cetak A4 links on page 2 point to the correct oldest report ID
        $page2->assertSee(route('lost-wax.layer-control-reports.show', $oldest), false);
        $page2->assertSee(route('lost-wax.layer-control-reports.print', $oldest), false);
    }
}
