<?php

namespace Database\Seeders;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductLink;
use App\Domain\Catalog\Models\Tag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Well-known, real SaaS products (CRM, invoicing, project management, ...) with their official website links, so a
 * fresh directory has a useful catalog and every alternatives page has something to compare against.
 *
 * Production gets it from migration 2026_12_18_000300 on the next `php artisan migrate`; it is also part of
 * DatabaseSeeder and ProductionSeeder, and can be re-run any time: `php artisan db:seed --class=PopularSaasSeeder`.
 * Idempotent: a product that already exists (by slug or website host) is left untouched, so admin edits survive.
 * Products in the same group are pinned to each other as curated alternatives (product_alternatives).
 */
class PopularSaasSeeder extends Seeder
{
    /**
     * group => list of [name, url, tagline, description, pricing_model, categories, tags].
     * Products in one group are each other's alternatives.
     */
    public const CATALOG = [
        'crm' => [
            ['Salesforce', 'https://www.salesforce.com', 'The world\'s #1 AI CRM for sales, service and marketing.', 'Salesforce Sales Cloud is an enterprise CRM for managing leads, accounts, opportunities and forecasts, with a huge app marketplace and deep customisation.', 'paid', ['CRM'], ['enterprise', 'sales', 'ai']],
            ['HubSpot CRM', 'https://www.hubspot.com', 'Free CRM with marketing, sales and service hubs built in.', 'HubSpot gives growing teams a free CRM plus paid hubs for marketing automation, sales engagement, customer service and content management on one platform.', 'freemium', ['CRM', 'Marketing'], ['sales', 'marketing', 'startup']],
            ['Pipedrive', 'https://www.pipedrive.com', 'Sales CRM and pipeline management built for salespeople.', 'Pipedrive is a visual, deal-driven CRM that helps small and mid-sized sales teams track every deal stage, automate follow-ups and forecast revenue.', 'paid', ['CRM'], ['sales', 'pipeline']],
            ['Zoho CRM', 'https://www.zoho.com/crm/', 'Customisable CRM for businesses of every size.', 'Zoho CRM manages leads, contacts and deals with workflow automation, AI assistant Zia and tight integration with the wider Zoho suite.', 'freemium', ['CRM'], ['sales', 'smb']],
            ['Freshsales', 'https://www.freshworks.com/crm/sales/', 'AI-powered CRM by Freshworks for high-velocity sales teams.', 'Freshsales combines contact management, built-in phone and email, and AI-based lead scoring for sales teams that want an all-in-one CRM.', 'freemium', ['CRM'], ['sales', 'ai']],
            ['Attio', 'https://attio.com', 'The AI-native CRM for the next era of companies.', 'Attio is a flexible, data-driven CRM that syncs your email and calendar to build a real-time, customisable view of every relationship.', 'freemium', ['CRM'], ['startup', 'ai']],
        ],
        'invoicing' => [
            ['FreshBooks', 'https://www.freshbooks.com', 'Invoicing and accounting software for small businesses.', 'FreshBooks lets freelancers and small businesses send professional invoices, track time and expenses, accept online payments and run simple accounting.', 'paid', ['Invoicing', 'Finance'], ['freelancers', 'accounting']],
            ['QuickBooks Online', 'https://quickbooks.intuit.com', 'Accounting software for invoicing, expenses and payroll.', 'QuickBooks Online by Intuit handles bookkeeping, invoicing, bill pay, payroll and tax-ready reports for small and medium-sized businesses.', 'paid', ['Finance', 'Invoicing'], ['accounting', 'smb']],
            ['Xero', 'https://www.xero.com', 'Beautiful online accounting software for small businesses.', 'Xero connects your bank, sends invoices, reconciles transactions and integrates with 1,000+ apps for small businesses and their accountants.', 'paid', ['Finance', 'Invoicing'], ['accounting', 'smb']],
            ['Zoho Invoice', 'https://www.zoho.com/invoice/', 'Free invoicing software for small businesses.', 'Zoho Invoice creates professional invoices and quotes, sends payment reminders and accepts online payments, free for small businesses.', 'free', ['Invoicing'], ['freelancers', 'free']],
            ['Invoice Ninja', 'https://invoiceninja.com', 'Open-source invoicing, quotes, payments and time tracking.', 'Invoice Ninja is a source-available invoicing platform you can use hosted or self-host, with quotes, recurring invoices, client portal and 40+ payment gateways.', 'freemium', ['Invoicing'], ['open-source', 'freelancers']],
            ['Wave', 'https://www.waveapps.com', 'Free invoicing and accounting for small businesses.', 'Wave offers free invoicing and accounting software with paid add-ons for online payments, payroll and receipts, aimed at freelancers and very small businesses.', 'freemium', ['Invoicing', 'Finance'], ['free', 'freelancers']],
            ['Stripe Billing', 'https://stripe.com/billing', 'Recurring billing and invoicing for internet businesses.', 'Stripe Billing manages subscriptions, usage-based pricing, invoices and revenue recovery on top of Stripe payments.', 'paid', ['Invoicing', 'E-commerce'], ['payments', 'api', 'subscriptions']],
        ],
        'project-management' => [
            ['Asana', 'https://asana.com', 'Work management platform to organise and track team projects.', 'Asana helps teams plan projects, assign tasks, set goals and automate workflows with lists, boards, timelines and portfolios.', 'freemium', ['Project Management'], ['collaboration', 'teams']],
            ['Trello', 'https://trello.com', 'Visual kanban boards to organise anything with anyone.', 'Trello by Atlassian uses boards, lists and cards to organise projects, with Butler automation and Power-Ups for integrations.', 'freemium', ['Project Management', 'Productivity'], ['kanban', 'collaboration']],
            ['Jira', 'https://www.atlassian.com/software/jira', 'Project tracking for software teams.', 'Jira plans, tracks and releases software with scrum and kanban boards, roadmaps, issue tracking and powerful reporting for agile teams.', 'freemium', ['Project Management', 'Developer Tools'], ['agile', 'engineering']],
            ['monday.com', 'https://monday.com', 'Work OS to run projects and workflows your way.', 'monday.com is a customisable work management platform for projects, CRM, development and operations, with automations and dashboards.', 'freemium', ['Project Management'], ['collaboration', 'no-code']],
            ['ClickUp', 'https://clickup.com', 'One app to replace them all: tasks, docs, goals and chat.', 'ClickUp brings tasks, docs, whiteboards, goals and chat into a single, highly configurable productivity platform.', 'freemium', ['Project Management', 'Productivity'], ['all-in-one', 'collaboration']],
            ['Linear', 'https://linear.app', 'The issue tracking tool you\'ll enjoy using.', 'Linear streamlines issues, projects and product roadmaps for high-performance software teams with a fast, keyboard-first interface.', 'freemium', ['Project Management', 'Developer Tools'], ['engineering', 'startup']],
        ],
        'productivity' => [
            ['Notion', 'https://www.notion.so', 'The connected workspace for docs, wikis and projects.', 'Notion combines notes, docs, wikis, databases and project tracking in one flexible workspace, with Notion AI built in.', 'freemium', ['Productivity'], ['docs', 'wiki', 'ai']],
            ['Evernote', 'https://evernote.com', 'Note-taking app to capture ideas and organise your life.', 'Evernote captures notes, web clips, documents and tasks across devices, with powerful search and organisation.', 'freemium', ['Productivity'], ['notes']],
            ['Coda', 'https://coda.io', 'The all-in-one doc that brings words, data and teams together.', 'Coda blends documents, spreadsheets and apps so teams can build interactive docs with tables, buttons and integrations.', 'freemium', ['Productivity'], ['docs', 'no-code']],
            ['Obsidian', 'https://obsidian.md', 'Private and flexible note-taking app for your thinking.', 'Obsidian is a local-first Markdown knowledge base with backlinks, graph view and a large plugin ecosystem.', 'freemium', ['Productivity'], ['notes', 'markdown']],
        ],
        'communication' => [
            ['Slack', 'https://slack.com', 'Where work happens: channels, huddles and apps.', 'Slack organises team conversations into channels, with huddles, clips, workflow automation and thousands of app integrations.', 'freemium', ['Communication'], ['chat', 'collaboration']],
            ['Microsoft Teams', 'https://www.microsoft.com/microsoft-teams', 'Chat, meetings and collaboration in Microsoft 365.', 'Microsoft Teams brings chat, video meetings, calling and file collaboration together for organisations using Microsoft 365.', 'freemium', ['Communication'], ['chat', 'video', 'enterprise']],
            ['Zoom', 'https://zoom.us', 'Video meetings, webinars and team chat.', 'Zoom Workplace offers reliable video meetings, webinars, phone, team chat and an AI Companion for meeting summaries.', 'freemium', ['Communication'], ['video', 'meetings']],
            ['Discord', 'https://discord.com', 'Voice, video and text communities.', 'Discord hosts community servers with text channels, voice and video chat, widely used by gaming, developer and creator communities.', 'freemium', ['Communication'], ['community', 'chat']],
        ],
        'design' => [
            ['Figma', 'https://www.figma.com', 'Collaborative interface design tool.', 'Figma is a browser-based design and prototyping tool where teams design, prototype and hand off UI together in real time.', 'freemium', ['Design'], ['ui', 'prototyping', 'collaboration']],
            ['Canva', 'https://www.canva.com', 'Design anything: graphics, presentations, videos and more.', 'Canva makes design easy with drag-and-drop templates for social posts, presentations, documents, videos and brand kits.', 'freemium', ['Design', 'Marketing'], ['graphics', 'templates']],
            ['Sketch', 'https://www.sketch.com', 'Professional digital design for Mac.', 'Sketch is a native Mac design toolkit for UI and icon design with real-time collaboration and developer handoff on the web.', 'paid', ['Design'], ['ui', 'mac']],
            ['Penpot', 'https://penpot.app', 'Open-source design and prototyping platform.', 'Penpot is an open-source, web-based design tool for design and code collaboration, built on open standards like SVG and CSS.', 'free', ['Design'], ['open-source', 'ui']],
        ],
        'website-builders' => [
            ['Webflow', 'https://webflow.com', 'Build professional, custom websites visually.', 'Webflow is a visual website builder with a powerful CMS, interactions and hosting, made for designers and marketing teams.', 'freemium', ['Website Builders'], ['no-code', 'cms']],
            ['Wix', 'https://www.wix.com', 'Create a website with drag-and-drop simplicity.', 'Wix is a website builder with hundreds of templates, an AI site generator, e-commerce, bookings and built-in hosting.', 'freemium', ['Website Builders'], ['no-code', 'smb']],
            ['Squarespace', 'https://www.squarespace.com', 'Award-winning templates for websites and online stores.', 'Squarespace offers beautifully designed templates, domains, e-commerce and marketing tools in one all-in-one website platform.', 'paid', ['Website Builders', 'E-commerce'], ['templates', 'smb']],
            ['Framer', 'https://www.framer.com', 'Design and publish real websites right on the canvas.', 'Framer lets designers build responsive, animated websites visually and publish them instantly with a built-in CMS and hosting.', 'freemium', ['Website Builders', 'Design'], ['no-code', 'animation']],
            ['WordPress.com', 'https://wordpress.com', 'Build a site, sell your stuff, start a blog.', 'WordPress.com is managed WordPress hosting with themes, plugins and e-commerce, powered by the world\'s most popular CMS.', 'freemium', ['Website Builders'], ['cms', 'blogging']],
        ],
        'e-commerce' => [
            ['Shopify', 'https://www.shopify.com', 'The commerce platform behind millions of businesses.', 'Shopify lets you start, run and grow an online store with themes, checkout, payments, POS and thousands of apps.', 'paid', ['E-commerce'], ['store', 'payments']],
            ['WooCommerce', 'https://woocommerce.com', 'Open-source e-commerce for WordPress.', 'WooCommerce turns any WordPress site into a fully customisable online store with extensions for payments, shipping and subscriptions.', 'free', ['E-commerce'], ['open-source', 'wordpress']],
            ['BigCommerce', 'https://www.bigcommerce.com', 'Open SaaS e-commerce platform for growing brands.', 'BigCommerce powers B2C and B2B online stores with headless options, multi-storefront and built-in SEO.', 'paid', ['E-commerce'], ['store', 'enterprise']],
        ],
        'email-marketing' => [
            ['Mailchimp', 'https://mailchimp.com', 'Email marketing and automation for growing businesses.', 'Mailchimp builds email campaigns, automations, landing pages and audience segments with analytics and AI-assisted content.', 'freemium', ['Email Marketing', 'Marketing'], ['email', 'automation']],
            ['Kit', 'https://kit.com', 'The creator marketing platform (formerly ConvertKit).', 'Kit helps creators grow and monetise an audience with email newsletters, landing pages, automations and digital product sales.', 'freemium', ['Email Marketing'], ['creators', 'newsletter']],
            ['Brevo', 'https://www.brevo.com', 'Email, SMS and WhatsApp marketing platform.', 'Brevo (formerly Sendinblue) offers email and SMS campaigns, marketing automation, transactional email and a built-in CRM.', 'freemium', ['Email Marketing', 'Marketing'], ['email', 'sms']],
            ['beehiiv', 'https://www.beehiiv.com', 'The newsletter platform built for growth.', 'beehiiv is a newsletter platform with referral programs, an ad network, paid subscriptions and website builder for publishers.', 'freemium', ['Email Marketing'], ['newsletter', 'creators']],
        ],
        'customer-support' => [
            ['Zendesk', 'https://www.zendesk.com', 'AI-powered customer service software.', 'Zendesk provides ticketing, live chat, help center and AI agents so support teams can resolve customer issues across every channel.', 'paid', ['Customer Support'], ['helpdesk', 'ai']],
            ['Intercom', 'https://www.intercom.com', 'AI-first customer service platform.', 'Intercom combines the Fin AI agent, a shared inbox, help center and proactive messaging to support customers at scale.', 'paid', ['Customer Support'], ['live-chat', 'ai']],
            ['Freshdesk', 'https://www.freshworks.com/freshdesk/', 'Customer support software by Freshworks.', 'Freshdesk offers omnichannel ticketing, automation, self-service portals and AI assistance for support teams of any size.', 'freemium', ['Customer Support'], ['helpdesk']],
            ['Help Scout', 'https://www.helpscout.com', 'Shared inbox and help desk for human support.', 'Help Scout gives teams a shared inbox, knowledge base and live chat focused on personal, human customer support.', 'paid', ['Customer Support'], ['helpdesk', 'email']],
        ],
        'automation' => [
            ['Zapier', 'https://zapier.com', 'Automate workflows across 7,000+ apps.', 'Zapier connects your apps with no-code automations (Zaps), AI agents, tables and interfaces to automate business processes.', 'freemium', ['Automation'], ['no-code', 'integrations']],
            ['Make', 'https://www.make.com', 'Visual platform to design and automate workflows.', 'Make (formerly Integromat) builds complex multi-step automations visually, with routers, iterators and 2,000+ app integrations.', 'freemium', ['Automation'], ['no-code', 'integrations']],
            ['n8n', 'https://n8n.io', 'Fair-code workflow automation for technical teams.', 'n8n is a workflow automation tool you can self-host or use in the cloud, mixing visual building with code and AI agents.', 'freemium', ['Automation', 'Developer Tools'], ['open-source', 'ai']],
        ],
        'analytics' => [
            ['Google Analytics', 'https://marketingplatform.google.com/about/analytics/', 'Website and app analytics from Google.', 'Google Analytics 4 measures traffic and engagement across websites and apps with event-based tracking and Google Ads integration.', 'free', ['Analytics'], ['web-analytics', 'free']],
            ['Plausible Analytics', 'https://plausible.io', 'Simple, privacy-friendly Google Analytics alternative.', 'Plausible is a lightweight, open-source, cookie-free web analytics tool that respects visitor privacy and is GDPR compliant.', 'paid', ['Analytics'], ['privacy', 'open-source']],
            ['Mixpanel', 'https://mixpanel.com', 'Product analytics for everyone.', 'Mixpanel tracks user behaviour with events, funnels, retention and cohorts so product teams can see what drives growth.', 'freemium', ['Analytics'], ['product-analytics']],
            ['PostHog', 'https://posthog.com', 'All-in-one, open-source product platform.', 'PostHog combines product analytics, session replay, feature flags, A/B testing and surveys in one open-source platform.', 'freemium', ['Analytics', 'Developer Tools'], ['open-source', 'product-analytics']],
        ],
        'forms' => [
            ['Typeform', 'https://www.typeform.com', 'Conversational forms and surveys people enjoy.', 'Typeform builds engaging one-question-at-a-time forms, quizzes and surveys with logic, integrations and lead capture.', 'freemium', ['Forms & Surveys'], ['forms', 'surveys']],
            ['Jotform', 'https://www.jotform.com', 'Online form builder with 10,000+ templates.', 'Jotform creates forms, surveys, PDFs and apps with payment collection, approvals and hundreds of integrations.', 'freemium', ['Forms & Surveys'], ['forms', 'templates']],
            ['Tally', 'https://tally.so', 'The simplest free form builder.', 'Tally lets you create forms like writing a doc, with unlimited forms and responses on its generous free plan.', 'freemium', ['Forms & Surveys'], ['forms', 'free']],
            ['Google Forms', 'https://www.google.com/forms/about/', 'Free surveys and forms from Google.', 'Google Forms creates surveys and quizzes for free and stores responses directly in Google Sheets.', 'free', ['Forms & Surveys'], ['forms', 'free']],
        ],
        'hosting' => [
            ['Vercel', 'https://vercel.com', 'Frontend cloud to build and deploy the web.', 'Vercel deploys frontend frameworks like Next.js with global edge network, preview deployments, serverless functions and AI SDK.', 'freemium', ['Cloud Hosting', 'Developer Tools'], ['serverless', 'nextjs']],
            ['Netlify', 'https://www.netlify.com', 'Platform for building and deploying web apps.', 'Netlify builds, deploys and hosts modern web projects with continuous deployment, serverless functions and edge features.', 'freemium', ['Cloud Hosting', 'Developer Tools'], ['jamstack', 'serverless']],
            ['DigitalOcean', 'https://www.digitalocean.com', 'Simple cloud infrastructure for developers.', 'DigitalOcean offers droplets (VMs), managed Kubernetes, databases, App Platform and object storage with predictable pricing.', 'paid', ['Cloud Hosting'], ['vps', 'kubernetes']],
            ['Render', 'https://render.com', 'Unified cloud to build and run apps and websites.', 'Render hosts web services, static sites, background workers, cron jobs and managed Postgres with automatic deploys from Git.', 'freemium', ['Cloud Hosting'], ['paas']],
        ],
        'hr' => [
            ['Gusto', 'https://gusto.com', 'Payroll, benefits and HR for small businesses.', 'Gusto automates payroll, tax filings, benefits, onboarding and time tracking for small and medium-sized US businesses.', 'paid', ['HR & Payroll'], ['payroll', 'smb']],
            ['Deel', 'https://www.deel.com', 'Global payroll and compliance for international teams.', 'Deel hires, pays and manages employees and contractors in 150+ countries with built-in compliance and EOR services.', 'paid', ['HR & Payroll'], ['payroll', 'remote']],
            ['BambooHR', 'https://www.bamboohr.com', 'HR software for small and medium businesses.', 'BambooHR centralises employee records, hiring, onboarding, time off and performance management in one HR platform.', 'paid', ['HR & Payroll'], ['hris', 'smb']],
            ['Rippling', 'https://www.rippling.com', 'Unified HR, IT and finance platform.', 'Rippling manages payroll, benefits, devices, apps and spend from one employee system of record.', 'paid', ['HR & Payroll'], ['payroll', 'it']],
        ],
        'ai' => [
            ['ChatGPT', 'https://chatgpt.com', 'AI assistant by OpenAI for writing, coding and research.', 'ChatGPT is a conversational AI assistant that writes, summarises, codes, analyses files and searches the web.', 'freemium', ['AI Tools'], ['ai', 'chatbot', 'llm']],
            ['Claude', 'https://claude.ai', 'AI assistant by Anthropic for thoughtful work.', 'Claude is an AI assistant for writing, analysis, coding and research, with projects, artifacts and long-context understanding.', 'freemium', ['AI Tools'], ['ai', 'chatbot', 'llm']],
            ['Google Gemini', 'https://gemini.google.com', 'Google\'s AI assistant across apps and devices.', 'Gemini is Google\'s multimodal AI assistant for writing, planning, learning and working across Gmail, Docs and more.', 'freemium', ['AI Tools'], ['ai', 'chatbot', 'llm']],
            ['Perplexity', 'https://www.perplexity.ai', 'AI-powered answer engine with cited sources.', 'Perplexity answers questions by searching the web in real time and citing its sources, with deep research modes.', 'freemium', ['AI Tools'], ['ai', 'search']],
        ],
        'security' => [
            ['1Password', 'https://1password.com', 'Password manager for families and businesses.', '1Password stores passwords, passkeys and secrets securely, with team sharing, SSO integration and developer secrets management.', 'paid', ['Security'], ['passwords']],
            ['Bitwarden', 'https://bitwarden.com', 'Open-source password manager.', 'Bitwarden is an open-source, end-to-end encrypted password manager for individuals and businesses, with self-hosting available.', 'freemium', ['Security'], ['passwords', 'open-source']],
            ['Okta', 'https://www.okta.com', 'Identity and access management for the enterprise.', 'Okta provides single sign-on, multi-factor authentication and lifecycle management for workforce and customer identity.', 'paid', ['Security'], ['sso', 'identity', 'enterprise']],
        ],
    ];

    /** @return list<string> slugs of every product in the catalog */
    public static function slugs(): array
    {
        return array_values(array_map(
            fn (array $row) => Str::slug($row[0]),
            array_merge(...array_values(self::CATALOG)),
        ));
    }

    public function run(): void
    {
        $this->call(CategorySeeder::class);

        $categoryIds = Category::query()->pluck('id', 'name');

        foreach (self::CATALOG as $group) {
            $ids = [];
            foreach ($group as [$name, $url, $tagline, $description, $pricing, $categories, $tags]) {
                $product = $this->upsert($name, $url, $tagline, $description, $pricing, $categories, $tags, $categoryIds->all(), $group);
                if ($product !== null) {
                    $ids[] = $product->id;
                }
            }
            $this->pinAlternatives($ids);
        }
    }

    /**
     * @param  list<string>  $categories
     * @param  list<string>  $tags
     * @param  array<string, int>  $categoryIds
     * @param  list<array>  $group
     */
    private function upsert(string $name, string $url, string $tagline, string $description, string $pricing, array $categories, array $tags, array $categoryIds, array $group): ?Product
    {
        $slug = Str::slug($name);
        $host = strtolower((string) preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));

        $existing = Product::query()->where('slug', $slug)->first();
        if ($existing !== null) {
            return $existing; // never overwrite a listing that may have been edited or claimed
        }

        // Several products share a host (zoho.com, freshworks.com, atlassian.com): match on the full URL then.
        $sameUrl = Product::query()->where('website_url', $url)->first();
        if ($sameUrl !== null) {
            return $sameUrl;
        }

        // Alternatives: the other products of the same group (max 3, ListingSchema allows 3).
        $alternatives = array_values(array_slice(array_filter(
            array_map(fn (array $row) => $row[0], $group),
            fn (string $n) => $n !== $name,
        ), 0, 3));

        $product = DB::transaction(function () use ($name, $slug, $url, $tagline, $description, $pricing, $categories, $tags, $categoryIds, $alternatives) {
            $product = Product::query()->create([
                'name' => $name,
                'slug' => $slug,
                'tagline' => $tagline,
                'description' => $description,
                'website_url' => $url,
                'status' => ProductStatus::Published,
                'pricing_model' => $pricing,
                'product_type' => in_array('AI Tools', $categories, true) ? 'ai_tool' : 'saas',
                'alternatives_to' => $alternatives,
                'published_at' => now(),
                'last_verified_at' => now(),
            ]);

            ProductLink::query()->create([
                'product_id' => $product->id,
                'label' => 'Website',
                'url' => $url,
                'type' => 'website',
            ]);

            $product->syncCategories(array_values(array_filter(array_map(fn ($c) => $categoryIds[$c] ?? null, $categories))));
            $product->syncTags(collect($tags)->map(fn ($t) => Tag::query()->firstOrCreate(['slug' => Str::slug($t)], ['name' => $t])->id)->all());

            return $product;
        });

        return $product;
    }

    /** @param list<int> $ids */
    private function pinAlternatives(array $ids): void
    {
        $now = now();
        foreach ($ids as $productId) {
            $position = 0;
            foreach ($ids as $altId) {
                if ($altId === $productId) {
                    continue;
                }
                DB::table('product_alternatives')->insertOrIgnore([
                    'product_id' => $productId,
                    'alternative_product_id' => $altId,
                    'position' => $position++,
                    'curated_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
