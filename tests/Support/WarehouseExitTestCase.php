<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

abstract class WarehouseExitTestCase extends TestCase
{
    protected User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        /** Ferma i test prima di qualsiasi scrittura se la connessione non è quella isolata in memoria. */
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['activitylog.enabled' => false, 'menu.dashboard_tiles' => []]);
        Mail::fake();
        $this->withoutVite();

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2025_06_14_080152_add_two_factor_columns_to_users_table.php',
            '2025_06_14_101737_create_permission_tables.php',
            '2025_06_14_123747_create_alerts_table.php',
            '2026_07_14_120115_add_dedupe_key_to_alerts_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        foreach (['customers', 'occasional_customers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('company');
            });
        }
        Schema::create('order_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku');
        });
        foreach (['fabrics', 'colors'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('code');
            });
        }
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('occasional_customer_id')->nullable();
            $table->unsignedBigInteger('order_number_id')->nullable();
            $table->string('shipping_zone')->nullable();
            $table->string('reference')->nullable();
            $table->date('ordered_at')->nullable();
            $table->date('delivery_date')->nullable();
        });
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 12, 2);
        });
        Schema::create('order_product_variables', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('fabric_id')->nullable();
            $table->unsignedBigInteger('color_id')->nullable();
            $table->text('color_notes')->nullable();
        });
        (require database_path('migrations/2025_07_22_214125_create_order_item_phase_events_table.php'))->up();
        (require database_path('migrations/2025_07_22_223446_create_view_order_item_phase_qty.php'))->up();

        $this->operator = User::factory()->create();
        $this->operator->givePermissionTo(Permission::create(['name' => 'stock.exit', 'guard_name' => 'web']));
        $this->actingAs($this->operator);
    }

    protected function createRow(string $company = 'Cliente dimostrativo', string $number = '0012'): int
    {
        $customer = DB::table('customers')->insertGetId(['company' => $company]);
        $numberId = DB::table('order_numbers')->insertGetId(['number' => $number]);
        $product = DB::table('products')->insertGetId(['name' => 'Divano dimostrativo', 'sku' => 'TEST-01']);
        $order = DB::table('orders')->insertGetId([
            'customer_id' => $customer, 'order_number_id' => $numberId,
            'shipping_zone' => 'Zona di prova', 'reference' => 'Riferimento dimostrativo',
            'ordered_at' => '2026-11-06', 'delivery_date' => '2026-12-16',
        ]);
        $id = DB::table('order_items')->insertGetId(['order_id' => $order, 'product_id' => $product, 'quantity' => 3, 'unit_price' => 500.25]);
        $fabric = DB::table('fabrics')->insertGetId(['name' => 'Tessuto di prova', 'code' => 'TEST']);
        $color = DB::table('colors')->insertGetId(['name' => 'Blu', 'code' => '8']);
        DB::table('order_product_variables')->insert(['order_item_id' => $id, 'fabric_id' => $fabric, 'color_id' => $color, 'color_notes' => 'Nota dimostrativa']);
        return $id;
    }

    protected function moveToPhase(int $id, int $phase, float $quantity): void
    {
        DB::table('order_item_phase_events')->insert([
            'order_item_id' => $id, 'from_phase' => 0, 'to_phase' => $phase,
            'quantity' => $quantity, 'changed_by' => $this->operator->id,
            'created_at' => '2026-11-19 10:20:00', 'updated_at' => '2026-11-19 10:20:00',
        ]);
    }
}
