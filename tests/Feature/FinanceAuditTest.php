<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Envelope;
use App\Models\Expense;
use App\Models\FinancialGoal;
use App\Models\Income;
use App\Models\RecurringTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class FinanceAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function makeAccount(User $user, array $attributes = []): Account
    {
        return Account::create([
            'user_id' => $user->id,
            'name' => 'Wallet',
            'type' => 'cash',
            'initial_balance' => 1000,
            ...$attributes,
        ]);
    }

    // ─── Ownership checks ────────────────────────────────────────

    public function test_user_cannot_update_or_delete_another_users_recurring_transaction(): void
    {
        $other = User::factory()->create();
        $recurring = RecurringTransaction::create([
            'user_id' => $other->id,
            'name' => 'Rent',
            'amount' => 500,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->user)
            ->patch(route('recurring-transactions.update', $recurring), [
                'name' => 'Hacked',
                'amount' => 1,
                'type' => 'expense',
                'frequency' => 'monthly',
                'next_due_date' => now()->toDateString(),
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->actingAs($this->user)
            ->delete(route('recurring-transactions.destroy', $recurring))
            ->assertForbidden();

        $this->assertDatabaseHas('recurring_transactions', [
            'id' => $recurring->id,
            'name' => 'Rent',
        ]);
    }

    public function test_user_cannot_update_or_delete_another_users_financial_goal(): void
    {
        $other = User::factory()->create();
        $goal = FinancialGoal::create([
            'user_id' => $other->id,
            'name' => 'Emergency Fund',
            'target_amount' => 10000,
        ]);

        $this->actingAs($this->user)
            ->patch(route('financial-goals.update', $goal), [
                'name' => 'Hacked',
                'target_amount' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->user)
            ->delete(route('financial-goals.destroy', $goal))
            ->assertForbidden();

        $this->assertDatabaseHas('financial_goals', [
            'id' => $goal->id,
            'name' => 'Emergency Fund',
        ]);
    }

    public function test_user_cannot_attach_another_users_account_to_expense_or_income(): void
    {
        $otherAccount = $this->makeAccount(User::factory()->create());

        $this->actingAs($this->user)
            ->post(route('expenses.store'), [
                'amount' => 100,
                'date' => now()->toDateString(),
                'account_id' => $otherAccount->id,
            ])
            ->assertSessionHasErrors('account_id');

        $this->actingAs($this->user)
            ->post(route('incomes.store'), [
                'amount' => 100,
                'date' => now()->toDateString(),
                'account_id' => $otherAccount->id,
            ])
            ->assertSessionHasErrors('account_id');

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('incomes', 0);
    }

    public function test_user_cannot_link_or_allocate_another_users_account_to_envelope(): void
    {
        $otherAccount = $this->makeAccount(User::factory()->create());
        $envelope = Envelope::create([
            'user_id' => $this->user->id,
            'name' => 'Vacation',
            'target_amount' => 5000,
        ]);

        $this->actingAs($this->user)
            ->post(route('envelopes.store'), [
                'name' => 'New',
                'target_amount' => 100,
                'account_id' => $otherAccount->id,
            ])
            ->assertSessionHasErrors('account_id');

        $this->actingAs($this->user)
            ->patch(route('envelopes.update', $envelope), [
                'name' => 'Vacation',
                'target_amount' => 5000,
                'account_id' => $otherAccount->id,
            ])
            ->assertSessionHasErrors('account_id');

        $this->actingAs($this->user)
            ->post(route('envelopes.allocate', $envelope), [
                'amount' => 100,
                'from_account_id' => $otherAccount->id,
            ])
            ->assertSessionHasErrors('from_account_id');

        $envelope->refresh();
        $this->assertEquals(0, $envelope->current_amount);
    }

    // ─── Validation ──────────────────────────────────────────────

    public function test_expense_and_income_reject_zero_amount_and_non_image_receipt(): void
    {
        $receipt = UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf');

        $this->actingAs($this->user)
            ->post(route('expenses.store'), [
                'amount' => 0,
                'date' => now()->toDateString(),
                'receipt_photo' => $receipt,
            ])
            ->assertSessionHasErrors(['amount', 'receipt_photo']);

        $this->actingAs($this->user)
            ->post(route('incomes.store'), [
                'amount' => 0,
                'date' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('incomes', 0);
    }

    // ─── Envelope allocation ─────────────────────────────────────

    public function test_allocating_from_wallet_creates_expense_and_withdraw_creates_income(): void
    {
        $account = $this->makeAccount($this->user, ['initial_balance' => 1000]);
        $envelope = Envelope::create([
            'user_id' => $this->user->id,
            'name' => 'Emergency',
            'target_amount' => 5000,
            'account_id' => $account->id,
        ]);

        $this->actingAs($this->user)
            ->post(route('envelopes.allocate', $envelope), [
                'amount' => 250,
                'from_account_id' => $account->id,
            ])
            ->assertRedirect();

        $envelope->refresh();
        $this->assertEquals(250, $envelope->current_amount);
        $this->assertDatabaseHas('expenses', [
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'amount' => 250,
            'category' => 'Savings',
        ]);
        $this->assertEquals(750, $account->fresh()->balance);

        $this->actingAs($this->user)
            ->post(route('envelopes.withdraw', $envelope), ['amount' => 100])
            ->assertRedirect();

        $envelope->refresh();
        $this->assertEquals(150, $envelope->current_amount);
        $this->assertDatabaseHas('incomes', [
            'user_id' => $this->user->id,
            'account_id' => $account->id,
            'amount' => 100,
            'category' => 'Savings',
        ]);
        $this->assertEquals(850, $account->fresh()->balance);
    }

    // ─── Calendar ────────────────────────────────────────────────

    public function test_calendar_returns_only_the_users_income_expense_and_bills(): void
    {
        $other = User::factory()->create();
        $otherAccount = $this->makeAccount($other, ['name' => 'Other Wallet']);
        $this->makeAccount($this->user, ['name' => 'My Wallet']);

        Income::create([
            'user_id' => $this->user->id,
            'amount' => 3000,
            'date' => '2026-12-01',
            'category' => 'Salary',
            'description' => 'December salary',
        ]);
        Expense::create([
            'user_id' => $this->user->id,
            'amount' => 120,
            'date' => '2026-12-05',
            'category' => 'Food',
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Internet',
            'amount' => 999,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-10',
        ]);
        RecurringTransaction::create([
            'user_id' => $this->user->id,
            'name' => 'Inactive bill',
            'amount' => 500,
            'type' => 'expense',
            'frequency' => 'monthly',
            'next_due_date' => '2026-12-11',
            'is_active' => false,
        ]);
        Income::create([
            'user_id' => $other->id,
            'amount' => 99999,
            'date' => '2026-12-02',
            'account_id' => $otherAccount->id,
            'category' => 'Other',
        ]);

        $response = $this->actingAs($this->user)->get(route('calendar'));
        $response->assertOk();

        $props = $response->original->getData()['page']['props'];

        $this->assertCount(3, $props['items']);
        $types = collect($props['items'])->pluck('type')->sort()->values()->all();
        $this->assertEquals(['bill', 'expense', 'income'], $types);
        $this->assertCount(1, $props['accounts']);
        $this->assertEquals('My Wallet', $props['accounts'][0]['name']);
    }

    // ─── Import preview ──────────────────────────────────────────

    public function test_import_page_exposes_csrf_token_meta_for_fetch_requests(): void
    {
        $this->actingAs($this->user)
            ->get(route('import'))
            ->assertOk()
            ->assertSee('name="csrf-token"', false);
    }

    public function test_import_preview_returns_raw_rows_for_mapping_table(): void
    {
        $csv = "date,amount,description\n2026-01-15,-100,Lunch\n2026-01-16,500,Refund";
        $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);

        $this->actingAs($this->user)
            ->post(route('import.preview'), [
                'file' => $file,
                'has_header' => true,
            ])
            ->assertOk()
            ->assertJsonPath('headers', ['date', 'amount', 'description'])
            ->assertJsonPath('sample.0.description', 'Lunch')
            ->assertJsonPath('total', 2);
    }

    public function test_import_preview_without_header_uses_numeric_columns(): void
    {
        $csv = "2026-01-15,-100,Lunch\n2026-01-16,500,Refund";
        $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);

        $this->actingAs($this->user)
            ->post(route('import.preview'), [
                'file' => $file,
                'has_header' => false,
            ])
            ->assertOk()
            ->assertJsonPath('headers', ['0', '1', '2'])
            ->assertJsonPath('sample.0.0', '2026-01-15')
            ->assertJsonPath('sample.0.2', 'Lunch')
            ->assertJsonPath('total', 2);
    }

    public function test_palette_migration_normalizes_legacy_preset_colors(): void
    {
        $category = Category::create([
            'user_id' => $this->user->id,
            'name' => 'Food',
            'type' => 'expense',
            'color' => '#3B82F6',
        ]);
        $goal = FinancialGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Emergency Fund',
            'target_amount' => 10000,
            'color' => '#14b8a6',
        ]);

        $migration = require database_path('migrations/2026_12_19_000001_normalize_legacy_palette_colors.php');
        $migration->up();

        $this->assertSame('#0f6b52', $category->fresh()->color);
        $this->assertSame('#0f6b52', $goal->fresh()->color);
    }

    public function test_cream_beige_palette_migration_updates_stored_colors(): void
    {
        $category = Category::create([
            'user_id' => $this->user->id,
            'name' => 'Food',
            'type' => 'expense',
            'color' => '#0f6b52',
        ]);
        $goal = FinancialGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Emergency Fund',
            'target_amount' => 10000,
            'color' => '#55605b',
        ]);

        $migration = require database_path('migrations/2026_12_22_021400_update_palette_to_cream_beige.php');
        $migration->up();

        $this->assertSame('#3c4d3d', $category->fresh()->color);
        $this->assertSame('#6d7767', $goal->fresh()->color);
    }

    public function test_import_process_uses_preview_file_and_creates_transactions(): void
    {
        $csv = "Date,Description,Amount,Category\n2026-12-18,Lunch,-12.34,Dining\n2026-12-19,Refund,500,Other";
        $file = UploadedFile::fake()->createWithContent('transactions.csv', $csv);

        $this->actingAs($this->user)
            ->post(route('import.preview'), [
                'file' => $file,
                'has_header' => true,
            ])
            ->assertOk();

        $this->actingAs($this->user)
            ->postJson(route('import.process'), [
                'mapping' => [
                    'date' => 'Date',
                    'amount' => 'Amount',
                    'description' => 'Description',
                    'category' => 'Category',
                ],
                'has_header' => true,
            ])
            ->assertOk()
            ->assertJsonPath('imported', 2)
            ->assertJsonPath('total', 2);

        $this->assertDatabaseHas('expenses', [
            'user_id' => $this->user->id,
            'amount' => 12.34,
            'category' => 'Dining',
            'description' => 'Lunch',
        ]);
        $this->assertDatabaseHas('incomes', [
            'user_id' => $this->user->id,
            'amount' => 500,
            'category' => 'Other',
            'description' => 'Refund',
        ]);
    }
}
