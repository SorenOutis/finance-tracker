<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\FeatureFlag;
use App\Models\User;
use App\Services\Admin\FeatureFlagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_receipt_upload_on_expense_create_stores_on_private_local_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $file = UploadedFile::fake()->image('receipt.jpg');

        $this->actingAs($this->user)
            ->post(route('expenses.store'), [
                'amount' => 42.50,
                'date' => now()->toDateString(),
                'category' => 'Food',
                'description' => 'Lunch',
                'receipt_photo' => $file,
            ])
            ->assertRedirect();

        $expense = Expense::where('user_id', $this->user->id)->firstOrFail();

        $this->assertNotNull($expense->receipt_photo_path);
        Storage::disk('local')->assertExists($expense->receipt_photo_path);
        Storage::disk('public')->assertMissing($expense->receipt_photo_path);
        $this->assertSame(route('expenses.receipt.show', $expense), $expense->receipt_url);
    }

    public function test_receipt_upload_endpoint_stores_on_local_disk_and_returns_authenticated_url(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $expense = Expense::create([
            'user_id' => $this->user->id,
            'amount' => 25.00,
            'date' => now()->toDateString(),
            'category' => 'Transport',
        ]);

        $file = UploadedFile::fake()->image('taxi.jpg');

        $response = $this->actingAs($this->user)
            ->post(route('expenses.receipt', $expense), [
                'receipt_photo' => $file,
            ])
            ->assertOk();

        $expense->refresh();

        $this->assertNotNull($expense->receipt_photo_path);
        Storage::disk('local')->assertExists($expense->receipt_photo_path);
        Storage::disk('public')->assertMissing($expense->receipt_photo_path);
        $response->assertJson([
            'receipt_url' => route('expenses.receipt.show', $expense),
        ]);
    }

    public function test_receipt_show_route_enforces_authentication_and_ownership(): void
    {
        Storage::fake('local');

        $other = User::factory()->create();
        $expense = Expense::create([
            'user_id' => $this->user->id,
            'amount' => 19.99,
            'date' => now()->toDateString(),
            'category' => 'Supplies',
        ]);

        $path = UploadedFile::fake()->image('invoice.jpg')->store('receipts/'.$expense->id, 'local');
        $expense->update(['receipt_photo_path' => $path]);

        $this->get(route('expenses.receipt.show', $expense))
            ->assertRedirect(route('login'));

        $this->actingAs($other)
            ->get(route('expenses.receipt.show', $expense))
            ->assertForbidden();

        $this->actingAs($this->user)
            ->get(route('expenses.receipt.show', $expense))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_deleting_receipt_and_expense_removes_file_from_local_disk(): void
    {
        Storage::fake('local');

        $expense = Expense::create([
            'user_id' => $this->user->id,
            'amount' => 10.00,
            'date' => now()->toDateString(),
            'category' => 'Coffee',
        ]);

        $firstPath = UploadedFile::fake()->image('first.jpg')->store('receipts/'.$expense->id, 'local');
        $expense->update(['receipt_photo_path' => $firstPath]);

        $this->actingAs($this->user)
            ->delete(route('expenses.receipt-destroy', $expense))
            ->assertOk()
            ->assertJson(['success' => true]);

        Storage::disk('local')->assertMissing($firstPath);
        $this->assertNull($expense->fresh()->receipt_photo_path);

        $secondPath = UploadedFile::fake()->image('second.jpg')->store('receipts/'.$expense->id, 'local');
        $expense->update(['receipt_photo_path' => $secondPath]);

        $this->actingAs($this->user)
            ->delete(route('expenses.destroy', $expense))
            ->assertRedirect();

        Storage::disk('local')->assertMissing($secondPath);
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    }

    public function test_simulator_store_respects_financial_simulator_feature_flag(): void
    {
        FeatureFlag::updateOrCreate(
            ['key' => 'financial_simulator'],
            ['name' => 'Financial Simulator', 'enabled' => false]
        );
        app(FeatureFlagService::class)->forget('financial_simulator');

        $this->actingAs($this->user)
            ->post(route('simulator.store'), ['months' => 12])
            ->assertNotFound();

        FeatureFlag::where('key', 'financial_simulator')->update(['enabled' => true]);
        app(FeatureFlagService::class)->forget('financial_simulator');

        $this->actingAs($this->user)
            ->post(route('simulator.store'), ['months' => 12])
            ->assertOk();
    }

    public function test_suggest_category_endpoint_works_via_controller(): void
    {
        $this->actingAs($this->user)
            ->postJson(route('suggest-category'), ['description' => 'Starbucks coffee', 'type' => 'expense'])
            ->assertOk()
            ->assertJsonStructure(['suggestion']);

        $this->actingAs($this->user)
            ->postJson(route('suggest-category'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description']);
    }
}
