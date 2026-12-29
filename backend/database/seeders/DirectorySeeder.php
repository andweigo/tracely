<?php

namespace Database\Seeders;

use App\Models\DocumentCategory;
use App\Models\Office;
use Illuminate\Database\Seeder;

/** Starting offices and document types. Safe for a live system: it creates no accounts. */
class DirectorySeeder extends Seeder
{
    public function run(): void
    {
        $offices = [
            ['id' => 'off-records', 'code' => 'RECORDS', 'name' => 'Records & Registry'],
            ['id' => 'off-osds', 'code' => 'EXEC', 'name' => 'Executive Office'],
            ['id' => 'off-cid', 'code' => 'PROG', 'name' => 'Program Management Office'],
            ['id' => 'off-sgod', 'code' => 'OPS', 'name' => 'Operations & Facilities Unit'],
            ['id' => 'off-budget', 'code' => 'BUDGET', 'name' => 'Budget Unit'],
            ['id' => 'off-acct', 'code' => 'ACCT', 'name' => 'Accounting Unit'],
            ['id' => 'off-hr', 'code' => 'HR', 'name' => 'Human Resource Management Unit'],
            ['id' => 'off-legal', 'code' => 'LEGAL', 'name' => 'Legal Unit'],
            ['id' => 'off-ict', 'code' => 'ICT', 'name' => 'Information & Communications Technology Unit'],
        ];

        foreach ($offices as $office) {
            Office::query()->updateOrCreate(['id' => $office['id']], [...$office, 'is_custom' => false]);
        }

        $categories = [
            [
                'id' => 'cat-1',
                'name' => 'MOOE Liquidation & Cash Advance',
                'code' => 'MOOE-LIQ',
                'declared_by_office_code' => 'ACCT',
                'declared_by_office_name' => 'Accounting Unit',
                'usage_count' => 0,
                'is_verified_global' => true,
            ],
            [
                'id' => 'cat-2',
                'name' => 'Facilities & Maintenance Request',
                'code' => 'FAC-REQ',
                'declared_by_office_code' => 'OPS',
                'declared_by_office_name' => 'Operations & Facilities Unit',
                'usage_count' => 0,
                'is_verified_global' => true,
            ],
            [
                'id' => 'cat-3',
                'name' => 'Authority to Travel (Local)',
                'code' => 'TRAV-LOC',
                'declared_by_office_code' => 'RECORDS',
                'declared_by_office_name' => 'Records & Registry',
                'usage_count' => 0,
                'is_verified_global' => true,
            ],
        ];

        foreach ($categories as $category) {
            DocumentCategory::query()->updateOrCreate(['id' => $category['id']], $category);
        }
    }
}
