<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Default expense categories with predefined colors and icons.
     */
    public static array $defaultExpenseCategories = [
        ['name' => 'Groceries',     'color' => '#0f6b52', 'icon' => 'ShoppingCart',   'type' => 'expense', 'sort_order' => 1],
        ['name' => 'Dining Out',    'color' => '#55605b', 'icon' => 'Utensils',       'type' => 'expense', 'sort_order' => 2],
        ['name' => 'Transport',     'color' => '#0f6b52', 'icon' => 'MapPin',         'type' => 'expense', 'sort_order' => 3],
        ['name' => 'Shopping',      'color' => '#55605b', 'icon' => 'ShoppingBag',    'type' => 'expense', 'sort_order' => 4],
        ['name' => 'Utilities',     'color' => '#0f6b52', 'icon' => 'Zap',            'type' => 'expense', 'sort_order' => 5],
        ['name' => 'Rent',          'color' => '#55605b', 'icon' => 'Home',           'type' => 'expense', 'sort_order' => 6],
        ['name' => 'Health',        'color' => '#55605b', 'icon' => 'Heart',          'type' => 'expense', 'sort_order' => 7],
        ['name' => 'Entertainment', 'color' => '#55605b', 'icon' => 'Film',           'type' => 'expense', 'sort_order' => 8],
        ['name' => 'Education',     'color' => '#0f6b52', 'icon' => 'BookOpen',       'type' => 'expense', 'sort_order' => 9],
        ['name' => 'Other',         'color' => '#55605b', 'icon' => 'MoreHorizontal', 'type' => 'expense', 'sort_order' => 10],
    ];

    /**
     * Default income categories with predefined colors and icons.
     */
    public static array $defaultIncomeCategories = [
        ['name' => 'Salary',     'color' => '#0f6b52', 'icon' => 'Briefcase',      'type' => 'income', 'sort_order' => 1],
        ['name' => 'Freelance',  'color' => '#0f6b52', 'icon' => 'Laptop',         'type' => 'income', 'sort_order' => 2],
        ['name' => 'Business',   'color' => '#55605b', 'icon' => 'Building',       'type' => 'income', 'sort_order' => 3],
        ['name' => 'Investment', 'color' => '#55605b', 'icon' => 'TrendingUp',     'type' => 'income', 'sort_order' => 4],
        ['name' => 'Gifts',      'color' => '#55605b', 'icon' => 'Gift',           'type' => 'income', 'sort_order' => 5],
        ['name' => 'Other',      'color' => '#55605b', 'icon' => 'MoreHorizontal', 'type' => 'income', 'sort_order' => 6],
    ];

    /**
     * Run the seeder for the default test user.
     */
    public function run(): void
    {
        $user = \App\Models\User::first();

        if ($user) {
            $this->runForUser($user->id);
            $this->command?->info('Default categories seeded for user: '.$user->email);
        }
    }

    /**
     * Seed default categories for a specific user.
     * Uses firstOrCreate so it's safe to call multiple times.
     */
    public static function runForUser(int $userId): void
    {
        $all = array_merge(self::$defaultExpenseCategories, self::$defaultIncomeCategories);

        foreach ($all as $cat) {
            Category::firstOrCreate(
                ['user_id' => $userId, 'name' => $cat['name'], 'type' => $cat['type']],
                $cat
            );
        }
    }
}
