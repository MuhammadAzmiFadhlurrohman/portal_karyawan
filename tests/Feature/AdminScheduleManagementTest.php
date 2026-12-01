<?php

namespace Tests\Feature;

use App\Models\MonthlySchedule;
use App\Models\NationalHoliday;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected OfficeLocation $office;
    protected Shift $shiftPagi;
    protected Shift $shiftLibur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->office = OfficeLocation::where('code', 'BDG-HQ')->firstOrFail();
        $this->shiftPagi = Shift::where('code', 'P')->firstOrFail();
        $this->shiftLibur = Shift::where('code', 'L')->firstOrFail();
    }

    public function test_screen_1_renders_monthly_schedule_index(): void
    {
        $response = $this->actingAs($this->admin)->get(route('attendance.schedules', ['view' => 'list']));

        $response->assertOk();
        $response->assertSee('Jadwal Kerja Karyawan');
        $response->assertSee('Generate');
        $response->assertSee('Cari bulan atau tahun...');
    }

    public function test_screen_2_renders_generate_schedule_form(): void
    {
        $response = $this->actingAs($this->admin)->get(route('attendance.schedules', ['view' => 'generate']));

        $response->assertOk();
        $response->assertSee('Generate Jadwal Bulanan');
        $response->assertSee('Semua Karyawan');
        $response->assertSee('Per Karyawan');
        $response->assertSee('Periode');
        $response->assertSee('Shift Default');
        $response->assertSee('Generate Semua');
    }

    public function test_admin_can_generate_monthly_schedule_and_redirects_to_screen_3(): void
    {
        $response = $this->actingAs($this->admin)->post(route('attendance.schedules.generate'), [
            'year' => 2026,
            'month' => 11,
            'scope' => 'all',
            'default_shift_code' => 'P',
            'office_location_id' => $this->office->id,
        ]);

        $response->assertRedirect(route('attendance.schedules', [
            'view' => 'month',
            'year' => 2026,
            'month' => 11,
        ]));

        $this->assertTrue(
            MonthlySchedule::query()->whereYear('date', 2026)->whereMonth('date', 11)->exists()
        );
    }

    public function test_screen_3_renders_monthly_detail_and_employee_table(): void
    {
        // First generate
        $this->actingAs($this->admin)->post(route('attendance.schedules.generate'), [
            'year' => 2026,
            'month' => 11,
            'scope' => 'all',
            'default_shift_code' => 'P',
            'office_location_id' => $this->office->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('attendance.schedules', [
            'view' => 'month',
            'year' => 2026,
            'month' => 11,
        ]));

        $response->assertOk();
        $response->assertSee('Roster Shift: November 2026');
        $response->assertSee('Hari Libur Nasional');
        $response->assertSee('Data Karyawan');
        $response->assertSee('Upload');
        $response->assertSee('Export');
        $response->assertSee('Print Semua');
        $response->assertSee('Print Divisi');
    }

    public function test_admin_can_add_national_holiday_and_updates_schedules(): void
    {
        // Generate workdays for 2026-11
        $user = User::where('username', 'teknisi1')->firstOrFail();
        MonthlySchedule::query()->updateOrCreate(
            ['user_id' => $user->id, 'date' => '2026-11-20'],
            ['shift_id' => $this->shiftPagi->id, 'office_location_id' => $this->office->id]
        );

        $response = $this->actingAs($this->admin)->post(route('attendance.schedules.holidays.store'), [
            'date' => '2026-11-20',
            'name' => 'Hari Libur Uji Coba',
            'year' => 2026,
            'month' => 11,
        ]);

        $response->assertSessionHas('status');

        $this->assertTrue(
            NationalHoliday::query()->whereDate('date', '2026-11-20')->exists()
        );

        $sched = MonthlySchedule::query()->where('user_id', $user->id)->whereDate('date', '2026-11-20')->firstOrFail();
        $this->assertSame($this->shiftLibur->id, $sched->shift_id);
    }

    public function test_screen_5_renders_employee_day_by_day_calendar(): void
    {
        $user = User::where('username', 'teknisi1')->firstOrFail();

        $response = $this->actingAs($this->admin)->get(route('attendance.schedules', [
            'view' => 'user',
            'user_id' => $user->id,
            'year' => 2026,
            'month' => 11,
        ]));

        $response->assertOk();
        $response->assertSee($user->name);
        $response->assertSee('November 2026');
        $response->assertSee('Custom Jadwal Kerja');
        $response->assertSee('Shift Tersedia:');
    }

    public function test_admin_can_update_schedule_cell_via_ajax(): void
    {
        $user = User::where('username', 'teknisi1')->firstOrFail();

        $response = $this->actingAs($this->admin)->postJson(route('attendance.schedules.cell'), [
            'user_id' => $user->id,
            'date' => '2026-11-05',
            'shift_id' => $this->shiftPagi->id,
            'reason' => 'Perubahan uji coba shift',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'shift' => [
                'code' => 'P',
            ],
        ]);

        $this->assertTrue(
            MonthlySchedule::query()
                ->where('user_id', $user->id)
                ->whereDate('date', '2026-11-05')
                ->where('shift_id', $this->shiftPagi->id)
                ->exists()
        );
    }

    public function test_admin_can_set_custom_working_hours_outside_predefined_shifts(): void
    {
        $user = User::where('username', 'teknisi1')->firstOrFail();

        $response = $this->actingAs($this->admin)->postJson(route('attendance.schedules.cell'), [
            'user_id' => $user->id,
            'date' => '2026-11-06',
            'custom_start_time' => '09:30',
            'custom_end_time' => '18:30',
            'reason' => 'Pengaturan jam kerja khusus proyek',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'is_custom' => true,
            'start_time' => '09:30',
            'end_time' => '18:30',
        ]);

        $sched = MonthlySchedule::query()
            ->where('user_id', $user->id)
            ->whereDate('date', '2026-11-06')
            ->firstOrFail();

        $this->assertTrue($sched->isCustomHours());
        $this->assertSame('09:30', $sched->effective_start_time);
        $this->assertSame('18:30', $sched->effective_end_time);
    }

    public function test_admin_can_delete_month_schedules(): void
    {
        // Seed schedule
        MonthlySchedule::query()->create([
            'user_id' => $this->admin->id,
            'date' => '2026-11-01',
            'shift_id' => $this->shiftPagi->id,
        ]);

        $response = $this->actingAs($this->admin)->post(route('attendance.schedules.delete-month'), [
            'year' => 2026,
            'month' => 11,
        ]);

        $response->assertRedirect(route('attendance.schedules'));
        $this->assertDatabaseMissing('monthly_schedules', [
            'user_id' => $this->admin->id,
            'date' => '2026-11-01',
        ]);
    }

    public function test_admin_can_download_template(): void
    {
        $response = $this->actingAs($this->admin)->get(route('attendance.schedules.template', [
            'year' => 2026,
            'month' => 11,
            'division' => 'all',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $content = $response->streamedContent();
        $this->assertStringContainsString('JADWAL PIKET BULANAN - SEMUA DIVISI', $content);
        $this->assertStringContainsString('2026-11-01', $content);
        $this->assertStringContainsString('No,"Nama Karyawan",Kode,Divisi,1,2,3', $content);
        $this->assertStringContainsString('KODE SHIFT:', $content);
    }

    public function test_admin_can_download_xlsx_matrix_template_for_division(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive extension unavailable');
        }

        User::factory()->create(['name' => 'Rafi NOC', 'employee_code' => 'KR74528', 'division' => 'NOC']);

        $response = $this->actingAs($this->admin)->get(route('attendance.schedules.template', [
            'year' => 2026,
            'month' => 12,
            'division' => 'NOC',
            'format' => 'xlsx',
        ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );

        $tmpFile = $response->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpFile) === true);
        $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('JADWAL PIKET BULANAN - NOC', $sharedStrings);
        $this->assertStringContainsString('2026-12-01', $sharedStrings);
        $this->assertStringContainsString('KR74528', $sharedStrings);
        $this->assertStringContainsString('Rafi NOC', $sharedStrings);
        $this->assertStringContainsString('KODE SHIFT:', $sharedStrings);
        $this->assertStringContainsString('<v>31</v>', $sheetXml);
    }

    public function test_admin_can_upload_matrix_piket_csv_including_bjs_alias(): void
    {
        $harry = User::factory()->create(['name' => 'HARRY SETIONO', 'employee_code' => 'KR31444', 'division' => 'NOC']);
        $rafi = User::factory()->create(['name' => 'RAFI RAMDHANI', 'employee_code' => 'KR74528', 'division' => 'NOC']);

        $csv = implode("\n", [
            'JADWAL PIKET BULANAN - NOC,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
            '2026-12-01,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
            ',,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
            'No,Nama Karyawan,Kode,Divisi,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24,25,26,27,28,29,30,31',
            ',Hari,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
            '1,HARRY SETIONO,KR31444,NOC,,S,,,,,,,,,,,,,,,,,,,,,S,S,,,,SB,SB,SB,SB',
            '2,RAFI RAMDHANI,KR74528,NOC,SB,SB,SB,SB,,P,S,S,,,,,,,BJS,S,,,P,,,,,,,,,,,,S',
            ',,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
            'KODE SHIFT:,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
            '   • SB = Subuh (06:00 - 15:00),,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,,',
        ]);

        $tmpFile = tempnam(sys_get_temp_dir(), 'piket_matrix_') . '.csv';
        file_put_contents($tmpFile, $csv);
        $uploaded = new UploadedFile($tmpFile, 'jadwal_noc.csv', 'text/csv', null, true);

        $response = $this->actingAs($this->admin)->post(route('attendance.schedules.upload-piket'), [
            'year' => 2026,
            'month' => 12,
            'file' => $uploaded,
        ]);

        @unlink($tmpFile);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status');

        $shiftSiang = Shift::where('code', 'S')->firstOrFail();
        $shiftSubuh = Shift::where('code', 'SB')->firstOrFail();
        $shiftBjs = Shift::where('code', 'BJ')->firstOrFail();

        // Harry day 2 = S, day 28 = SB
        $harryDay2 = MonthlySchedule::where('user_id', $harry->id)->whereDate('date', '2026-12-02')->firstOrFail();
        $this->assertSame($shiftSiang->id, $harryDay2->shift_id);
        $this->assertTrue((bool) $harryDay2->is_locked);

        $harryDay28 = MonthlySchedule::where('user_id', $harry->id)->whereDate('date', '2026-12-28')->firstOrFail();
        $this->assertSame($shiftSubuh->id, $harryDay28->shift_id);

        // Rafi day 15 = BJS -> BJ, day 6 = P
        $rafiDay15 = MonthlySchedule::where('user_id', $rafi->id)->whereDate('date', '2026-12-15')->firstOrFail();
        $this->assertSame($shiftBjs->id, $rafiDay15->shift_id);

        $rafiDay6 = MonthlySchedule::where('user_id', $rafi->id)->whereDate('date', '2026-12-06')->firstOrFail();
        $this->assertSame($this->shiftPagi->id, $rafiDay6->shift_id);
    }

    public function test_admin_can_upload_matrix_piket_xlsx_binary_file(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive extension unavailable');
        }

        $kelvin = User::factory()->create(['name' => 'KELVIN SULTAN ASHARI', 'employee_code' => 'KR71580', 'division' => 'NOC']);

        $xlsxPath = tempnam(sys_get_temp_dir(), 'piket_matrix_xlsx_') . '.xlsx';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($xlsxPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="NOC" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>');

        // sharedStrings indices: 0=JADWAL, 1=Kode, 2=KR71580, 3=P, 4=BJS
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="5" uniqueCount="5"><si><t>JADWAL PIKET</t></si><si><t>Kode</t></si><si><t>KR71580 </t></si><si><t>P</t></si><si><t>BJS</t></si></sst>');

        // Row 2 has Excel serial date 46357 (2026-12-01); Row 4 has header columns Kode + days 1..15; Row 5 has Kelvin day 5=P (col I), day 15=BJS (col S)
        $sheetXml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c></row>'
            .'<row r="2"><c r="A2"><v>46357</v></c></row>'
            .'<row r="4"><c r="C4" t="s"><v>1</v></c><c r="E4"><v>1</v></c><c r="F4"><v>2</v></c><c r="G4"><v>3</v></c><c r="H4"><v>4</v></c><c r="I4"><v>5</v></c><c r="J4"><v>6</v></c><c r="K4"><v>7</v></c><c r="L4"><v>8</v></c><c r="M4"><v>9</v></c><c r="N4"><v>10</v></c><c r="O4"><v>11</v></c><c r="P4"><v>12</v></c><c r="Q4"><v>13</v></c><c r="R4"><v>14</v></c><c r="S4"><v>15</v></c></row>'
            .'<row r="5"><c r="C5" t="s"><v>2</v></c><c r="I5" t="s"><v>3</v></c><c r="S5" t="s"><v>4</v></c></row>'
            .'</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $uploaded = new UploadedFile(
            $xlsxPath,
            'jadwal_piket_noc.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)->post(route('attendance.schedules.upload-piket'), [
            'year' => 2026,
            'month' => 11, // Deliberately different from 2026-12-01 inside file to prove file date wins
            'file' => $uploaded,
        ]);

        @unlink($xlsxPath);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status');

        $shiftBjs = Shift::where('code', 'BJ')->firstOrFail();

        $day5 = MonthlySchedule::where('user_id', $kelvin->id)->whereDate('date', '2026-12-05')->firstOrFail();
        $this->assertSame($this->shiftPagi->id, $day5->shift_id);

        $day15 = MonthlySchedule::where('user_id', $kelvin->id)->whereDate('date', '2026-12-15')->firstOrFail();
        $this->assertSame($shiftBjs->id, $day15->shift_id);
    }
}
