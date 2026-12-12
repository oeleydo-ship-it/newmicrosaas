<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Reference data: runs in every environment. Idempotent. */
class CategorySeeder extends Seeder
{
    public const CATEGORIES = [
        'AI Tools' => 'Assistants, generators and models for everyday work.',
        'Developer Tools' => 'APIs, SDKs, testing and tooling for engineering teams.',
        'Productivity' => 'Notes, tasks and focus tools.',
        'Marketing' => 'SEO, email, social and campaign tools.',
        'Finance' => 'Accounting, invoicing and expense tools.',
        'CRM' => 'Customer relationship and sales pipeline tools.',
        'Project Management' => 'Plan, track and ship work together.',
        'Cloud Hosting' => 'Servers, platforms and deployment infrastructure.',
        'E-commerce' => 'Storefronts, payments and fulfilment.',
        'Design' => 'Graphics, UI and prototyping tools.',
        'Analytics' => 'Product, web and business analytics.',
        'Automation' => 'Workflow and integration automation.',
        'Customer Support' => 'Helpdesks, chat and knowledge bases.',
        'Website Builders' => 'No-code and low-code site builders.',
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::CATEGORIES as $name => $description) {
            Category::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'description' => $description, 'sort_order' => ++$order],
            );
        }
    }
}
