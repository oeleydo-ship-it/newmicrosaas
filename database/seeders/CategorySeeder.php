<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Reference data: runs in every environment. Idempotent.
 *
 * Creates missing categories and fills in descriptions, but never overwrites a description an admin has written:
 * an existing description is only replaced when it is empty or still one of the original one-line defaults.
 */
class CategorySeeder extends Seeder
{
    /** name => [description, icon|null] */
    public const CATEGORIES = [
        'AI Tools' => 'AI assistants, writing and image generators, chatbots and model platforms that automate everyday work. Compare large-language-model apps, AI copilots and generative tools by pricing, features and real user reviews.',
        'Developer Tools' => 'APIs, SDKs, code hosting, CI/CD, testing and observability tools for engineering teams. Find the best software to build, ship and monitor code faster, from solo developers to large platform teams.',
        'Productivity' => 'Notes, docs, task managers, calendars and focus apps that help individuals and teams get more done. Compare all-in-one workspaces and lightweight personal productivity tools side by side.',
        'Marketing' => 'SEO, social media, advertising, landing page and campaign tools for growth and marketing teams. Discover software to attract visitors, run campaigns and measure what actually drives revenue.',
        'Finance' => 'Accounting, bookkeeping, expense management and financial planning software for freelancers, startups and growing businesses. Compare tools to keep your books clean and your cash flow visible.',
        'CRM' => 'Customer relationship management (CRM) software to track leads, contacts, deals and sales pipelines. Compare CRMs for startups, sales teams and enterprises by pricing, integrations and ease of use.',
        'Project Management' => 'Project and work management tools to plan, assign, track and ship work together. Compare kanban boards, Gantt charts, sprint planning and team collaboration software.',
        'Cloud Hosting' => 'Cloud servers, platform-as-a-service, serverless and deployment infrastructure for web apps and APIs. Compare hosting providers by performance, developer experience and price.',
        'E-commerce' => 'Online store builders, payment processing, checkout and fulfilment tools for selling products online. Compare e-commerce platforms for everything from a first shop to high-volume brands.',
        'Design' => 'Graphic design, UI/UX, whiteboarding and prototyping tools for designers and non-designers alike. Compare design software for interfaces, social graphics, presentations and brand assets.',
        'Analytics' => 'Web, product and business analytics tools to understand users and make data-driven decisions. Compare privacy-friendly website analytics, product analytics and BI dashboards.',
        'Automation' => 'Workflow automation and integration platforms that connect your apps and remove repetitive work. Compare no-code automation builders, iPaaS tools and AI agents for business processes.',
        'Customer Support' => 'Help desks, live chat, ticketing and knowledge base software for customer service teams. Compare support platforms that help you answer faster and keep customers happy.',
        'Website Builders' => 'No-code and low-code website builders for landing pages, portfolios, blogs and business sites. Compare visual site builders by design flexibility, CMS, SEO features and hosting.',
        'Invoicing' => 'Invoicing, billing and payments software to send professional invoices, accept online payments and get paid faster. Compare invoice generators, recurring billing and subscription management tools.',
        'Email Marketing' => 'Email marketing and newsletter platforms to build lists, design campaigns and automate sequences. Compare email service providers by deliverability, automation features and pricing.',
        'Communication' => 'Team chat, video conferencing and internal communication tools for remote and hybrid teams. Compare messaging and meeting software for everyday collaboration.',
        'HR & Payroll' => 'Human resources, payroll, recruiting and employee management software for growing companies. Compare HR platforms for hiring, onboarding, time off and global payroll.',
        'Forms & Surveys' => 'Online form builders and survey tools to collect leads, feedback, registrations and payments. Compare form software by templates, logic, integrations and response limits.',
        'Security' => 'Password managers, identity and access management and security tools that protect teams and their data. Compare security software for single sign-on, secrets and endpoint protection.',
    ];

    /** The original one-line defaults: still replaceable because no admin has edited them. */
    private const LEGACY_DEFAULTS = [
        'Assistants, generators and models for everyday work.',
        'APIs, SDKs, testing and tooling for engineering teams.',
        'Notes, tasks and focus tools.',
        'SEO, email, social and campaign tools.',
        'Accounting, invoicing and expense tools.',
        'Customer relationship and sales pipeline tools.',
        'Plan, track and ship work together.',
        'Servers, platforms and deployment infrastructure.',
        'Storefronts, payments and fulfilment.',
        'Graphics, UI and prototyping tools.',
        'Product, web and business analytics.',
        'Workflow and integration automation.',
        'Helpdesks, chat and knowledge bases.',
        'No-code and low-code site builders.',
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::CATEGORIES as $name => $description) {
            $order++;
            $category = Category::query()->where('slug', Str::slug($name))->first();

            if ($category === null) {
                Category::query()->create([
                    'slug' => Str::slug($name),
                    'name' => $name,
                    'description' => $description,
                    'sort_order' => $order,
                ]);

                continue;
            }

            $current = trim((string) $category->description);
            if ($current === '' || in_array($current, self::LEGACY_DEFAULTS, true)) {
                $category->forceFill(['description' => $description])->save();
            }
        }
    }
}
