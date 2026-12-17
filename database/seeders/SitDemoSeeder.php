<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CheckStockDetail;
use App\Models\CheckStockReport;
use App\Models\Company;
use App\Models\Hr\Department;
use App\Models\Hr\Device;
use App\Models\Hr\DeviceEmployee;
use App\Models\Hr\Employee;
use App\Models\Hr\Position;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductType;
use App\Models\TransferSlip;
use App\Models\TransferSlipDetail;
use App\Models\TransferSlipStatus;
use App\Models\User;
use App\Models\Vat;
use App\Models\Warehouse;
use App\Models\Withholding;
use App\Services\Hr\AttendanceIngestor;
use App\Services\InventoryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Explicit, one-time demo fixture. Never call this from DatabaseSeeder. */
final class SitDemoSeeder extends Seeder
{
    private const TAX_NO = 'SIT-DEMO-01';

    public function run(): void
    {
        $db = DB::connection();
        $test = app()->environment('testing') && $db->getDriverName() === 'sqlite' && $db->getDatabaseName() === ':memory:';
        $sit = $db->getDriverName() === 'mysql' && $db->getDatabaseName() === 'kaphongerp_sit'
            && parse_url(config('app.url'), PHP_URL_HOST) === 'erp-sit.luckycontainer.com';
        if (! $test && ! $sit) {
            throw new RuntimeException('This fixture is restricted to KaphongERP SIT and isolated SQLite tests.');
        }

        DB::transaction(function () {
            // Serialize concurrent runs on the existing synthetic operator. Never create logins.
            $operator = User::query()->where('username', 'sit.admin')->lockForUpdate()->sole(['id', 'username']);
            if (Company::withTrashed()->where('tax_no', self::TAX_NO)->exists()) {
                $this->command?->info('SIT demo already present. Existing records left untouched.');

                return;
            }

            $this->referenceData();
            $now = CarbonImmutable::now('Asia/Bangkok');
            $company = Company::create([
                'tax_no' => self::TAX_NO,
                'company_name_en' => 'SIT Demo Logistics',
                'company_name_th' => 'บริษัท โลจิสติกส์ตัวอย่าง (SIT)',
            ]);
            $warehouses = [];
            foreach ([['BKK', 'Bangkok', 'กรุงเทพฯ'], ['LCB', 'Laem Chabang', 'แหลมฉบัง']] as $index => [$code, $en, $th]) {
                // Branch::created normally needs a signed-in web user to create the main warehouse.
                $branch = Branch::withoutEvents(fn () => Branch::create([
                    'company_id' => $company->id, 'branch_code' => 'SIT-'.$code, 'branch_status_id' => 1,
                    'name_en' => 'SIT '.$en, 'name_th' => 'SIT '.$th, 'is_head_office' => $index === 0,
                ]));
                $warehouses[] = Warehouse::create([
                    'branch_id' => $branch->id, 'user_create_id' => $operator->id, 'main_warehouse' => true,
                    'name' => 'SIT คลัง'.$th, 'date_create' => $now->subMonth(), 'warehouse_status_id' => 1,
                ]);
            }

            $products = $this->products($now);
            $this->inventory($operator, $company, $warehouses, $products, $now);
            $this->attendance($company, $warehouses, $now);
        });
    }

    private function referenceData(): void
    {
        // These numeric IDs are used by the ERP's active scopes and InventoryService.
        foreach (['branch_statuses', 'product_statuses', 'warehouse_statuses'] as $table) {
            $this->ensureId($table, 1, 'Active', 'ACT', 'green');
        }
        $this->ensureId('move_types', InventoryService::MOVE_TYPE_STOCK_IN, 'Stock In', '+', 'green');
        $this->ensureId('move_types', InventoryService::MOVE_TYPE_STOCK_OUT, 'Stock Out', '-', 'red');
        $this->ensureId('move_types', InventoryService::MOVE_TYPE_ADJUSTMENT, 'Adjustment', '~', 'orange');
        foreach (['Pending' => 'warning', 'In Transit' => 'info', 'Delivered' => 'success', 'Completed' => 'success', 'Cancelled' => 'danger'] as $name => $color) {
            TransferSlipStatus::firstOrCreate(['name' => $name], [
                'sign' => strtoupper(str_replace(' ', '_', $name)), 'color' => $color,
            ]);
        }
    }

    private function ensureId(string $table, int $id, string $name, string $sign, string $color): void
    {
        $record = DB::table($table)->where('id', $id)->orWhere('name', $name)->get();
        if ($record->isEmpty()) {
            DB::table($table)->insert(compact('id', 'name', 'sign', 'color'));
        } elseif ($record->count() !== 1 || (int) $record->first()->id !== $id || $record->first()->name !== $name) {
            throw new RuntimeException("Conflicting reference data in {$table}. No changes applied.");
        }
    }

    private function products(CarbonImmutable $now): array
    {
        $type = ProductType::firstOrCreate(['name' => 'SIT วัสดุคลังสินค้า']);
        $vat = Vat::firstOrCreate(['name' => 'VAT 7%'], ['price_percent' => 7]);
        $wh = Withholding::firstOrCreate(['name' => 'WH 0%'], ['price_percent' => 0]);
        $products = [];
        foreach ([
            ['BOX', 'กล่องพัสดุ ขนาด M', 'ใบ', 'บรรจุภัณฑ์', 12, 19],
            ['TAPE', 'เทปปิดกล่อง 2 นิ้ว', 'ม้วน', 'บรรจุภัณฑ์', 24, 35],
            ['FILM', 'ฟิล์มยืดพันพาเลท', 'ม้วน', 'บรรจุภัณฑ์', 120, 169],
            ['LABEL', 'ฉลากบาร์โค้ด', 'ม้วน', 'บรรจุภัณฑ์', 62, 95],
            ['GLOVE', 'ถุงมือกันลื่น', 'คู่', 'อุปกรณ์ป้องกัน', 35, 55],
            ['VEST', 'เสื้อกั๊กสะท้อนแสง', 'ตัว', 'อุปกรณ์ป้องกัน', 115, 179],
            ['HELMET', 'หมวกนิรภัย', 'ใบ', 'อุปกรณ์ป้องกัน', 180, 259],
            ['BOOT', 'รองเท้านิรภัย', 'คู่', 'อุปกรณ์ป้องกัน', 520, 790],
        ] as [$sku, $name, $unit, $group, $buy, $sale]) {
            $products[] = Product::create([
                'product_no' => 'SIT-PD-'.$sku, 'sku_number' => 'SIT-'.$sku, 'name' => 'SIT '.$name,
                'product_type_id' => $type->id, 'product_status_id' => 1,
                'product_group_id' => ProductGroup::firstOrCreate(['name' => 'SIT '.$group])->id,
                'unit_name' => $unit, 'buy_price' => $buy, 'sale_price' => $sale,
                'buy_vat_id' => $vat->id, 'sale_vat_id' => $vat->id,
                'buy_withholding_id' => $wh->id, 'sale_withholding_id' => $wh->id,
                'minimum_quantity' => 10, 'maximum_quantity' => 100, 'date_create' => $now->subMonth(),
            ]);
        }

        return $products;
    }

    private function inventory(User $operator, Company $company, array $warehouses, array $products, CarbonImmutable $now): void
    {
        $stock = app(InventoryService::class);
        foreach ($warehouses as $site => $warehouse) {
            foreach ($products as $index => $product) {
                $item = [
                    'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
                    'unit_price' => $product->buy_price, 'sale_price' => $product->sale_price,
                ];
                $stock->stockIn($item + [
                    'quantity' => $index === 7 - $site ? 12 : 60 - $index * 3,
                    'detail' => 'SIT รับสินค้าเข้าคลัง', 'date_activity' => $now->subDays(10),
                ]);
                $stock->stockOut($item + [
                    'quantity' => 3 + $site, 'detail' => 'SIT เบิกสินค้า',
                    'date_activity' => $index === 0 ? $now : $now->subDays($index),
                ]);
            }
        }

        [$from, $to] = $warehouses;
        foreach (['Completed', 'Pending'] as $index => $status) {
            $completed = $status === 'Completed';
            // Both products were issued before this transfer, so running balances stay chronological.
            $product = $products[4 + $index];
            $slip = TransferSlip::create([
                'transfer_slip_number' => 'SIT-TF-00'.($index + 1),
                'transfer_slip_status_id' => TransferSlipStatus::where('name', $status)->sole()->id,
                'company_name' => $company->company_name_th, 'total_quantity' => 5,
                'user_request_id' => $operator->id, 'user_request_name' => $operator->username,
                'date_request' => $now->subDays($completed ? 5 : 3),
                'warehouse_origin_id' => $from->id, 'warehouse_origin_name' => $from->name,
                'warehouse_destination_id' => $to->id, 'warehouse_destination_name' => $to->name,
                'date_deliver' => $completed ? $now->subDays(4) : null,
                'date_receive' => $completed ? $now->subDays(3) : null,
                'user_receive_id' => $completed ? $operator->id : null,
                'user_receive_name' => $completed ? $operator->username : null,
            ]);
            TransferSlipDetail::create([
                'transfer_slip_id' => $slip->id, 'product_id' => $product->id, 'product_name' => $product->name,
                'quantity' => 5, 'unit_name' => $product->unit_name, 'cost_per_unit' => $product->buy_price,
                'cost_total' => 5 * $product->buy_price,
            ]);
            if ($completed) {
                $stock->transferStock([
                    'from_warehouse_id' => $from->id, 'to_warehouse_id' => $to->id,
                    'product_id' => $product->id, 'quantity' => 5, 'transfer_slip_id' => $slip->id,
                    'date_activity' => $now->subDays(3), 'unit_price' => $product->buy_price, 'sale_price' => $product->sale_price,
                ]);
            }
        }

        foreach ($warehouses as $site => $warehouse) {
            $report = CheckStockReport::create([
                'warehouse_id' => $warehouse->id, 'user_create_id' => $operator->id,
                'datetime_create' => $now, 'closed' => $site === 0,
            ]);
            foreach ($products as $product) {
                $balance = $stock->validateStockIntegrity($warehouse->id, $product->id);
                if (! $balance['is_valid']) {
                    throw new RuntimeException('SIT stock ledger does not match the balance.');
                }
                CheckStockDetail::create([
                    'check_stock_report_id' => $report->id, 'user_check_id' => $operator->id,
                    'product_id' => $product->id, 'product_scan_num' => $balance['current_balance'], 'datetime_scan' => $now,
                ]);
            }
        }
    }

    private function attendance(Company $company, array $warehouses, CarbonImmutable $now): void
    {
        $jobs = [];
        foreach ([
            ['WH', 'Warehouse', 'คลังสินค้า', 'Stock Clerk', 'เจ้าหน้าที่คลังสินค้า'],
            ['OPS', 'Operations', 'ปฏิบัติการ', 'Dispatcher', 'เจ้าหน้าที่จัดส่ง'],
            ['QA', 'Quality', 'ควบคุมคุณภาพ', 'Inspector', 'เจ้าหน้าที่ตรวจสอบ'],
        ] as [$code, $en, $th, $title, $titleTh]) {
            $base = ['company_id' => $company->id, 'code' => 'SIT-'.$code, 'active' => true];
            $jobs[] = [
                'department_id' => Department::create($base + ['name_en' => 'SIT '.$en, 'name_th' => 'SIT '.$th])->id,
                'position_id' => Position::create($base + ['title_en' => 'SIT '.$title, 'title_th' => 'SIT '.$titleTh])->id,
            ];
        }

        $names = [['Mali', 'มะลิ'], ['Niran', 'นิรันดร์'], ['Dao', 'ดาว'], ['Mek', 'เมฆ'], ['Ploy', 'พลอย'], ['Ton', 'ต้น']];
        foreach ($warehouses as $site => $warehouse) {
            $location = ['company_id' => $company->id, 'branch_id' => $warehouse->branch_id];
            $device = Device::create($location + [
                'name' => 'SIT Offline '.($site + 1), 'host' => '192.0.2.'.(201 + $site),
                'username' => 'demo', 'password' => Str::random(48), 'active' => false,
                'automatic_sync_enabled' => false, 'timezone' => 'Asia/Bangkok',
            ]);
            $events = [];
            foreach ($jobs as $job => $fields) {
                $index = $site * 3 + $job;
                $code = sprintf('SIT-E%03d', $index + 1);
                $employee = Employee::create($location + $fields + [
                    'employee_code' => $code, 'employment_start_date' => $now->subMonth()->toDateString(),
                    'first_name_en' => $names[$index][0], 'last_name_en' => 'Demo',
                    'first_name_th' => $names[$index][1], 'last_name_th' => 'ตัวอย่าง',
                ]);
                DeviceEmployee::create(['device_id' => $device->id, 'employee_id' => $employee->id, 'external_employee_id' => $code]);
                $scan = ['external_employee_id' => $code, 'method' => 'card'];
                for ($day = 5; $day >= 0; $day--) {
                    $date = $now->subWeekdays($day);
                    $in = $date->setTime(8, 2 + $index * 4);
                    $out = $date->setTime(17, 5 + $index * 3);
                    if ($in <= $now) {
                        $events[] = $scan + ['direction' => 'in', 'occurred_at' => $in];
                    }
                    if ($out <= $now && ! ($day === 1 && $job === 2)) {
                        $events[] = $scan + ['direction' => 'out', 'occurred_at' => $out];
                    }
                }
            }
            $result = app(AttendanceIngestor::class)->ingest($device, $events, 'demo');
            if ($result['inserted'] !== count($events)) {
                throw new RuntimeException('Incomplete SIT attendance fixture.');
            }
        }
    }
}
