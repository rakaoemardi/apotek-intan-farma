<?php

namespace Tests\Feature;

use App\Models\Medicine;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MedicineBatchNumberTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', $this->app->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_stock_receipts_assign_batch_numbers_per_medicine(): void
    {
        $this->actingAs(User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]));

        $first = $this->createMedicine('TEST-A');
        $second = $this->createMedicine('TEST-B');

        $this->receiveStock($first);
        $this->receiveStock($first);
        $this->receiveStock($second);

        for ($number = 3; $number <= 11; $number++) {
            $this->receiveStock($first);
        }

        $this->receiveStock($second);

        $this->assertSame(
            array_map('strval', range(1, 11)),
            $first->batches()->orderBy('id')->pluck('batch_number')->all()
        );
        $this->assertSame(
            ['1', '2'],
            $second->batches()->orderBy('id')->pluck('batch_number')->all()
        );
    }

    public function test_database_rejects_duplicate_batch_numbers_for_the_same_medicine(): void
    {
        $medicine = $this->createMedicine('TEST-A');
        $batch = [
            'medicine_id' => $medicine->getKey(),
            'batch_number' => '1',
            'expiry_date' => now()->addYear()->toDateString(),
        ];

        DB::table('medicine_batches')->insert($batch);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage(
            'medicine_batches.medicine_id, medicine_batches.batch_number'
        );

        DB::table('medicine_batches')->insert($batch);
    }

    private function createMedicine(string $code): Medicine
    {
        return Medicine::create([
            'medicine_code' => $code,
            'name' => 'Obat '.$code,
        ]);
    }

    private function receiveStock(Medicine $medicine): void
    {
        $this->post(route('batches.store'), [
            'medicine_id' => $medicine->getKey(),
            'received_date' => now()->toDateString(),
            'expiry_date' => now()->addYear()->toDateString(),
            'initial_quantity' => 10,
            'purchase_price' => 1000,
            'selling_price' => 1500,
        ])->assertSessionHasNoErrors()
            ->assertRedirectToRoute('batches.index');
    }
}
