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
 * Production gets it from migrations 2026_12_18_000300 (first wave) and 2026_12_18_000400 (CATALOG_EXTENDED) on
 * `php artisan migrate`; it is also part of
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

    /**
     * Second wave of the catalog (same row shape as CATALOG). Merged into CATALOG by group in catalog(), so new rows
     * in an existing group become alternatives of that group's earlier products too.
     */
    public const CATALOG_EXTENDED = [
        'crm' => [
            ['Close', 'https://www.close.com', 'The inside sales CRM built for calling and email.', 'Close is a sales CRM with built-in calling, SMS, email sequences and pipeline reporting for small, fast-moving sales teams.', 'paid', ['CRM'], ['sales', 'calling']],
            ['Copper', 'https://www.copper.com', 'The CRM built for Google Workspace.', 'Copper lives inside Gmail and Google Workspace, capturing contacts, emails and deals automatically for relationship-driven teams.', 'paid', ['CRM'], ['sales', 'google-workspace']],
            ['Insightly', 'https://www.insightly.com', 'CRM, marketing automation and service in one platform.', 'Insightly combines CRM, project delivery, marketing automation and a service desk for growing mid-sized businesses.', 'freemium', ['CRM'], ['sales', 'smb']],
            ['Keap', 'https://keap.com', 'CRM and sales automation for small businesses.', 'Keap (formerly Infusionsoft) combines CRM, email marketing, payments and automation so small businesses can follow up with every lead.', 'paid', ['CRM', 'Automation'], ['smb', 'sales']],
            ['Microsoft Dynamics 365', 'https://www.microsoft.com/en-us/dynamics-365', 'Business applications for sales, service, finance and operations.', 'Dynamics 365 is Microsoft\'s suite of CRM and ERP applications with Copilot AI, deeply integrated with Microsoft 365 and Azure.', 'paid', ['CRM'], ['enterprise', 'ai']],
            ['folk', 'https://www.folk.app', 'The lightweight CRM for relationships.', 'folk is a simple, collaborative CRM that enriches contacts automatically and runs personalised outreach campaigns.', 'paid', ['CRM'], ['startup', 'outreach']],
        ],
        'invoicing' => [
            ['Bonsai', 'https://www.hellobonsai.com', 'All-in-one business management for freelancers and agencies.', 'Bonsai handles proposals, contracts, invoices, time tracking and client portals for freelancers and small service agencies.', 'paid', ['Invoicing'], ['freelancers', 'agencies']],
            ['Chargebee', 'https://www.chargebee.com', 'Subscription billing and revenue management.', 'Chargebee automates recurring billing, invoicing, revenue recognition and retention for subscription businesses.', 'paid', ['Invoicing', 'Finance'], ['subscriptions', 'saas']],
            ['Paddle', 'https://www.paddle.com', 'Merchant of record for software companies.', 'Paddle handles payments, subscriptions, global sales tax and invoicing as a merchant of record for SaaS and software sellers.', 'paid', ['Invoicing', 'E-commerce'], ['payments', 'saas']],
            ['Sage Accounting', 'https://www.sage.com', 'Accounting and invoicing software for small businesses.', 'Sage Accounting manages invoices, cash flow, VAT and bank reconciliation for small businesses and their accountants.', 'paid', ['Finance', 'Invoicing'], ['accounting', 'smb']],
        ],
        'project-management' => [
            ['Basecamp', 'https://basecamp.com', 'Project management and team communication in one calm place.', 'Basecamp organises projects with to-dos, message boards, schedules, docs and group chat, at a flat price for unlimited users.', 'paid', ['Project Management'], ['collaboration', 'remote']],
            ['Wrike', 'https://www.wrike.com', 'Versatile work management for complex projects.', 'Wrike gives teams Gantt charts, workload management, custom workflows and request forms for cross-functional project delivery.', 'freemium', ['Project Management'], ['enterprise', 'collaboration']],
            ['Smartsheet', 'https://www.smartsheet.com', 'Spreadsheet-style platform for dynamic work.', 'Smartsheet manages projects, portfolios and processes with a familiar grid, Gantt and card views plus automation and dashboards.', 'paid', ['Project Management'], ['enterprise', 'spreadsheets']],
            ['Teamwork.com', 'https://www.teamwork.com', 'Project management for client work and agencies.', 'Teamwork.com combines projects, time tracking, budgets and resource planning for agencies and client services teams.', 'freemium', ['Project Management'], ['agencies', 'clients']],
            ['Airtable', 'https://www.airtable.com', 'Build apps on a flexible, relational database.', 'Airtable blends spreadsheets and databases so teams can build custom workflows, interfaces and automations without code.', 'freemium', ['Project Management', 'Productivity'], ['no-code', 'database']],
            ['Shortcut', 'https://www.shortcut.com', 'Project management for software teams.', 'Shortcut (formerly Clubhouse) plans and tracks stories, epics and iterations for product and engineering teams.', 'freemium', ['Project Management', 'Developer Tools'], ['agile', 'engineering']],
        ],
        'productivity' => [
            ['Todoist', 'https://todoist.com', 'To-do list and task manager to organise work and life.', 'Todoist captures and organises tasks with projects, labels, natural-language due dates and shared team workspaces.', 'freemium', ['Productivity'], ['tasks', 'personal']],
            ['Craft', 'https://www.craft.do', 'Beautiful docs and notes for thinking and sharing.', 'Craft is a fast document and notes app with nested pages, rich blocks and polished sharing across Apple devices and the web.', 'freemium', ['Productivity'], ['notes', 'docs']],
            ['TickTick', 'https://ticktick.com', 'To-do list, calendar and habit tracker.', 'TickTick combines tasks, calendar views, a Pomodoro timer and habit tracking in one cross-platform productivity app.', 'freemium', ['Productivity'], ['tasks', 'personal']],
        ],
        'communication' => [
            ['Google Meet', 'https://meet.google.com', 'Secure video meetings from Google.', 'Google Meet runs browser-based video meetings with live captions, screen sharing and recording, integrated with Google Workspace.', 'freemium', ['Communication'], ['video', 'meetings']],
            ['Webex', 'https://www.webex.com', 'Video conferencing, calling and webinars by Cisco.', 'Webex provides enterprise video meetings, calling, messaging and webinars with strong security and AI assistant features.', 'freemium', ['Communication'], ['video', 'enterprise']],
            ['Mattermost', 'https://mattermost.com', 'Open-source collaboration for mission-critical work.', 'Mattermost is a self-hostable team chat and workflow platform used by security-conscious engineering and operations teams.', 'freemium', ['Communication'], ['open-source', 'chat']],
            ['Twist', 'https://twist.com', 'Async team communication organised in threads.', 'Twist organises team conversations into channels and threads so remote teams can communicate calmly and asynchronously.', 'freemium', ['Communication'], ['async', 'remote']],
        ],
        'design' => [
            ['Miro', 'https://miro.com', 'The visual workspace for innovation.', 'Miro is an online whiteboard for brainstorming, diagramming, workshops and agile planning with real-time collaboration.', 'freemium', ['Design', 'Productivity'], ['whiteboard', 'collaboration']],
            ['Lucidchart', 'https://www.lucidchart.com', 'Intelligent diagramming for teams.', 'Lucidchart creates flowcharts, org charts, network and UML diagrams collaboratively in the browser.', 'freemium', ['Design'], ['diagrams']],
            ['Whimsical', 'https://whimsical.com', 'Flowcharts, wireframes, mind maps and docs in one place.', 'Whimsical is a fast visual workspace for flowcharts, wireframes, mind maps and docs, with AI-assisted generation.', 'freemium', ['Design'], ['diagrams', 'wireframes']],
            ['Adobe Express', 'https://www.adobe.com/express/', 'Quick and easy content creation from Adobe.', 'Adobe Express creates social graphics, flyers, videos and logos from templates, with Adobe Firefly generative AI built in.', 'freemium', ['Design'], ['graphics', 'templates']],
            ['Pitch', 'https://pitch.com', 'Collaborative presentation software.', 'Pitch lets teams create, collaborate on and share beautiful presentations with templates, analytics and AI generation.', 'freemium', ['Design', 'Productivity'], ['presentations']],
        ],
        'website-builders' => [
            ['Carrd', 'https://carrd.co', 'Simple, free, fully responsive one-page sites.', 'Carrd builds one-page websites, landing pages and portfolios quickly, with an affordable Pro plan for custom domains and forms.', 'freemium', ['Website Builders'], ['landing-pages', 'no-code']],
            ['Ghost', 'https://ghost.org', 'Independent publishing platform for newsletters and memberships.', 'Ghost is an open-source publishing platform with built-in newsletters, paid memberships and SEO for creators and media.', 'paid', ['Website Builders', 'Email Marketing'], ['open-source', 'publishing']],
            ['Duda', 'https://www.duda.co', 'Website builder for agencies and SaaS platforms.', 'Duda is a white-label website builder that agencies and SaaS platforms use to build and manage client websites at scale.', 'paid', ['Website Builders'], ['agencies', 'white-label']],
        ],
        'e-commerce' => [
            ['Stripe', 'https://stripe.com', 'Financial infrastructure for the internet.', 'Stripe offers online payments, checkout, billing, Connect for marketplaces and financial APIs used by millions of businesses.', 'paid', ['E-commerce', 'Finance'], ['payments', 'api']],
            ['Gumroad', 'https://gumroad.com', 'Sell digital products directly to your audience.', 'Gumroad lets creators sell ebooks, courses, memberships and software with simple checkout and built-in audience tools.', 'paid', ['E-commerce'], ['creators', 'digital-products']],
            ['Lemon Squeezy', 'https://www.lemonsqueezy.com', 'Payments, tax and subscriptions for software companies.', 'Lemon Squeezy is a merchant of record for selling software and digital products, handling global tax, subscriptions and licence keys.', 'paid', ['E-commerce', 'Invoicing'], ['payments', 'saas']],
            ['Ecwid', 'https://www.ecwid.com', 'Add an online store to any website.', 'Ecwid by Lightspeed embeds a full online store into an existing website, social profile or marketplace.', 'freemium', ['E-commerce'], ['online-store', 'smb']],
            ['Square Online', 'https://squareup.com/us/en/online-store', 'Free online store integrated with Square POS.', 'Square Online builds an online store synced with Square point of sale, inventory and payments for local businesses.', 'freemium', ['E-commerce'], ['online-store', 'retail']],
        ],
        'email-marketing' => [
            ['ActiveCampaign', 'https://www.activecampaign.com', 'Email marketing and customer experience automation.', 'ActiveCampaign combines email marketing, marketing automation and CRM with advanced segmentation and AI-assisted campaigns.', 'paid', ['Email Marketing', 'Automation'], ['automation', 'smb']],
            ['Klaviyo', 'https://www.klaviyo.com', 'Email and SMS marketing for e-commerce brands.', 'Klaviyo uses customer data from your store to power personalised email, SMS and push campaigns for online retailers.', 'freemium', ['Email Marketing', 'E-commerce'], ['e-commerce', 'sms']],
            ['MailerLite', 'https://www.mailerlite.com', 'Simple email marketing for growing businesses.', 'MailerLite offers a drag-and-drop email editor, automations, landing pages and websites with a generous free plan.', 'freemium', ['Email Marketing'], ['smb', 'newsletters']],
            ['Constant Contact', 'https://www.constantcontact.com', 'Email and digital marketing for small businesses.', 'Constant Contact helps small businesses and nonprofits run email, SMS, social and event marketing from one place.', 'paid', ['Email Marketing'], ['smb', 'nonprofits']],
            ['Substack', 'https://substack.com', 'Launch a paid newsletter and podcast.', 'Substack lets writers publish newsletters, podcasts and video, and turn readers into paid subscribers.', 'free', ['Email Marketing'], ['newsletters', 'creators']],
            ['Campaign Monitor', 'https://www.campaignmonitor.com', 'Email marketing for marketers and agencies.', 'Campaign Monitor creates branded email campaigns and journeys with templates, segmentation and analytics.', 'paid', ['Email Marketing'], ['agencies']],
        ],
        'customer-support' => [
            ['Crisp', 'https://crisp.chat', 'All-in-one customer messaging platform.', 'Crisp brings live chat, a shared inbox, chatbots, a knowledge base and an AI agent together for small support teams.', 'freemium', ['Customer Support'], ['live-chat', 'startup']],
            ['tawk.to', 'https://www.tawk.to', '100% free live chat and help desk.', 'tawk.to provides free live chat, ticketing and a knowledge base, with optional paid add-ons such as hired agents.', 'free', ['Customer Support'], ['live-chat', 'free']],
            ['LiveChat', 'https://www.livechat.com', 'Live chat software for customer service and sales.', 'LiveChat connects websites with customers through fast, customisable chat, with ticketing and integrations for support teams.', 'paid', ['Customer Support'], ['live-chat', 'sales']],
            ['Front', 'https://front.com', 'Customer operations platform with a shared inbox.', 'Front turns email, SMS and chat into a collaborative shared inbox with automation and analytics for customer-facing teams.', 'paid', ['Customer Support', 'Communication'], ['shared-inbox']],
            ['Gorgias', 'https://www.gorgias.com', 'Customer service helpdesk for e-commerce.', 'Gorgias is a help desk for Shopify and e-commerce brands that centralises tickets and automates order-related answers with AI.', 'paid', ['Customer Support', 'E-commerce'], ['e-commerce', 'ai']],
        ],
        'automation' => [
            ['IFTTT', 'https://ifttt.com', 'Connect your apps and devices with simple automations.', 'IFTTT links web services and smart devices with easy if-this-then-that applets for personal and small business automation.', 'freemium', ['Automation'], ['no-code', 'smart-home']],
            ['Pipedream', 'https://pipedream.com', 'Connect APIs, AI and databases with code-level control.', 'Pipedream is a developer-friendly automation platform to build workflows with Node.js or Python steps and 2,000+ integrated apps.', 'freemium', ['Automation', 'Developer Tools'], ['api', 'developers']],
            ['Microsoft Power Automate', 'https://www.microsoft.com/power-platform/products/power-automate', 'Automate workflows and processes across Microsoft 365.', 'Power Automate builds cloud flows, desktop RPA and AI-assisted automations across Microsoft 365 and hundreds of connectors.', 'paid', ['Automation'], ['enterprise', 'rpa']],
            ['Activepieces', 'https://www.activepieces.com', 'Open-source, AI-first automation.', 'Activepieces is an open-source Zapier alternative with a no-code builder, AI pieces and self-hosting support.', 'freemium', ['Automation'], ['open-source', 'no-code']],
        ],
        'analytics' => [
            ['Amplitude', 'https://amplitude.com', 'Digital analytics platform for product teams.', 'Amplitude analyses user behaviour with funnels, retention, experimentation and session replay to grow digital products.', 'freemium', ['Analytics'], ['product-analytics']],
            ['Hotjar', 'https://www.hotjar.com', 'Heatmaps, recordings and surveys for websites.', 'Hotjar shows how visitors use your site through heatmaps, session recordings, feedback widgets and surveys.', 'freemium', ['Analytics'], ['heatmaps', 'ux']],
            ['Fathom Analytics', 'https://usefathom.com', 'Privacy-first website analytics.', 'Fathom is a simple, cookie-free and GDPR-compliant Google Analytics alternative with a single-page dashboard.', 'paid', ['Analytics'], ['privacy', 'web-analytics']],
            ['Heap', 'https://www.heap.io', 'Product analytics with automatic event capture.', 'Heap by Contentsquare captures every user interaction automatically so teams can analyse journeys without manual tracking.', 'freemium', ['Analytics'], ['product-analytics']],
            ['Microsoft Clarity', 'https://clarity.microsoft.com', 'Free heatmaps and session recordings.', 'Microsoft Clarity is a free behaviour analytics tool with heatmaps, session recordings and AI-generated insights.', 'free', ['Analytics'], ['heatmaps', 'free']],
            ['Umami', 'https://umami.is', 'Simple, open-source, privacy-focused analytics.', 'Umami is an open-source, cookie-free web analytics tool you can self-host or use in the cloud.', 'freemium', ['Analytics'], ['open-source', 'privacy']],
        ],
        'forms' => [
            ['SurveyMonkey', 'https://www.surveymonkey.com', 'Online surveys and feedback at scale.', 'SurveyMonkey creates surveys, polls and quizzes with expert templates, AI analysis and benchmarks.', 'freemium', ['Forms & Surveys'], ['surveys']],
            ['Fillout', 'https://www.fillout.com', 'Powerful forms for Notion, Airtable and more.', 'Fillout builds forms, surveys and quizzes that write directly to Notion, Airtable, HubSpot and other tools.', 'freemium', ['Forms & Surveys'], ['no-code', 'integrations']],
            ['Formstack', 'https://www.formstack.com', 'Forms, documents and e-signatures for workflows.', 'Formstack combines online forms, document generation and e-signatures to automate data collection workflows.', 'paid', ['Forms & Surveys'], ['workflows', 'enterprise']],
        ],
        'hosting' => [
            ['Amazon Web Services', 'https://aws.amazon.com', 'The most broadly adopted cloud platform.', 'AWS offers over 200 cloud services including compute, storage, databases, machine learning and networking.', 'paid', ['Cloud Hosting'], ['cloud', 'enterprise']],
            ['Google Cloud', 'https://cloud.google.com', 'Cloud computing, AI and data services from Google.', 'Google Cloud provides compute, Kubernetes, BigQuery, Vertex AI and global networking for building and scaling apps.', 'paid', ['Cloud Hosting'], ['cloud', 'ai']],
            ['Microsoft Azure', 'https://azure.microsoft.com', 'Cloud computing services from Microsoft.', 'Azure offers virtual machines, app services, databases, AI services and hybrid cloud integrated with Microsoft tools.', 'paid', ['Cloud Hosting'], ['cloud', 'enterprise']],
            ['Heroku', 'https://www.heroku.com', 'Platform as a service for building and running apps.', 'Heroku by Salesforce deploys and scales apps with git-based workflows, managed Postgres and an add-on marketplace.', 'paid', ['Cloud Hosting'], ['paas', 'developers']],
            ['Cloudflare', 'https://www.cloudflare.com', 'Connectivity cloud for security, performance and developers.', 'Cloudflare provides CDN, DNS, DDoS protection, Zero Trust security and the Workers serverless platform.', 'freemium', ['Cloud Hosting', 'Security'], ['cdn', 'edge']],
            ['Railway', 'https://railway.com', 'Instant deployments for apps and databases.', 'Railway deploys apps, databases and cron jobs from a repo or template with usage-based pricing and zero configuration.', 'freemium', ['Cloud Hosting'], ['paas', 'developers']],
            ['Fly.io', 'https://fly.io', 'Run full-stack apps close to your users.', 'Fly.io runs apps in lightweight VMs across regions worldwide, with managed Postgres and private networking.', 'paid', ['Cloud Hosting'], ['edge', 'developers']],
            ['Hetzner Cloud', 'https://www.hetzner.com/cloud', 'Affordable cloud servers in Europe and the US.', 'Hetzner Cloud offers low-cost virtual servers, load balancers, volumes and networks with hourly billing.', 'paid', ['Cloud Hosting'], ['vps', 'budget']],
        ],
        'hr' => [
            ['Workday', 'https://www.workday.com', 'Enterprise HR and finance management.', 'Workday provides cloud applications for human capital management, payroll, planning and financials at enterprise scale.', 'paid', ['HR & Payroll'], ['enterprise']],
            ['Remote', 'https://remote.com', 'Global HR, payroll and employer of record.', 'Remote helps companies hire, pay and manage international employees and contractors compliantly through its own entities.', 'freemium', ['HR & Payroll'], ['global', 'eor']],
            ['Personio', 'https://www.personio.com', 'All-in-one HR software for small and medium companies.', 'Personio covers recruiting, HR admin, absence management, performance and payroll preparation for European SMEs.', 'paid', ['HR & Payroll'], ['smb', 'europe']],
            ['Greenhouse', 'https://www.greenhouse.com', 'Hiring software for structured recruiting.', 'Greenhouse is an applicant tracking system with structured interviews, scorecards and onboarding for growing companies.', 'paid', ['HR & Payroll'], ['recruiting', 'ats']],
            ['ADP', 'https://www.adp.com', 'Payroll, HR and tax services.', 'ADP provides payroll processing, HR, benefits administration and tax compliance for businesses of all sizes.', 'paid', ['HR & Payroll'], ['payroll', 'enterprise']],
        ],
        'ai' => [
            ['Microsoft Copilot', 'https://copilot.microsoft.com', 'Your everyday AI companion from Microsoft.', 'Microsoft Copilot is an AI assistant for chat, search, writing and image creation, also built into Windows and Microsoft 365.', 'freemium', ['AI Tools'], ['assistant', 'chatbot']],
            ['Le Chat by Mistral', 'https://chat.mistral.ai', 'AI assistant powered by Mistral models.', 'Le Chat is Mistral AI\'s assistant for chat, web search, document analysis, image generation and coding.', 'freemium', ['AI Tools'], ['assistant', 'chatbot']],
            ['DeepSeek', 'https://www.deepseek.com', 'Open-weight AI models and chat assistant.', 'DeepSeek offers a free AI chat assistant and API built on its open-weight reasoning and language models.', 'freemium', ['AI Tools'], ['assistant', 'open-weights']],
            ['Grok', 'https://grok.com', 'AI assistant by xAI.', 'Grok is xAI\'s conversational AI assistant with real-time search, reasoning modes and image generation.', 'freemium', ['AI Tools'], ['assistant', 'chatbot']],
        ],
        'ai-writing' => [
            ['Jasper', 'https://www.jasper.ai', 'AI content platform for marketing teams.', 'Jasper generates on-brand marketing copy, campaigns and content with brand voice, templates and team workflows.', 'paid', ['AI Tools', 'Marketing'], ['writing', 'copywriting']],
            ['Grammarly', 'https://www.grammarly.com', 'AI writing assistance everywhere you write.', 'Grammarly checks grammar, clarity and tone and offers generative AI rewrites across browsers, desktop apps and documents.', 'freemium', ['AI Tools', 'Productivity'], ['writing', 'grammar']],
            ['Copy.ai', 'https://www.copy.ai', 'AI-powered go-to-market platform.', 'Copy.ai automates sales and marketing content and workflows with AI agents, templates and brand voice.', 'freemium', ['AI Tools', 'Marketing'], ['writing', 'copywriting']],
            ['Writesonic', 'https://writesonic.com', 'AI writer and SEO content platform.', 'Writesonic generates SEO-optimised articles, ads and product descriptions and tracks brand visibility in AI search.', 'freemium', ['AI Tools', 'Marketing'], ['writing', 'seo']],
            ['QuillBot', 'https://quillbot.com', 'AI paraphrasing and writing tools.', 'QuillBot offers a paraphraser, grammar checker, summariser, translator and AI detector for students and professionals.', 'freemium', ['AI Tools'], ['writing', 'paraphrasing']],
            ['DeepL', 'https://www.deepl.com', 'Accurate AI translation and writing.', 'DeepL translates text and documents across 30+ languages and polishes writing with DeepL Write, with an API for developers.', 'freemium', ['AI Tools'], ['translation', 'writing']],
        ],
        'ai-media' => [
            ['Midjourney', 'https://www.midjourney.com', 'AI image generation for imaginative visuals.', 'Midjourney turns text prompts into high-quality, stylised images and is used widely by designers and artists.', 'paid', ['AI Tools', 'Design'], ['image-generation']],
            ['Runway', 'https://runwayml.com', 'AI video generation and editing.', 'Runway creates and edits video with generative AI models, text-to-video, image-to-video and creative tools.', 'freemium', ['AI Tools', 'Design'], ['video-generation']],
            ['ElevenLabs', 'https://elevenlabs.io', 'Realistic AI voice generation.', 'ElevenLabs generates lifelike speech, voice clones, dubbing and sound effects in many languages, with an API.', 'freemium', ['AI Tools'], ['voice', 'text-to-speech']],
            ['Synthesia', 'https://www.synthesia.io', 'AI video generator with digital avatars.', 'Synthesia turns scripts into studio-quality videos with AI avatars and voices in 140+ languages for training and marketing.', 'paid', ['AI Tools'], ['video-generation', 'avatars']],
            ['Leonardo.Ai', 'https://leonardo.ai', 'AI image and video generation for creators.', 'Leonardo.Ai generates images, videos and game assets with fine-tuned models, real-time canvas and editing tools.', 'freemium', ['AI Tools', 'Design'], ['image-generation']],
            ['HeyGen', 'https://www.heygen.com', 'AI video creation with avatars and translation.', 'HeyGen creates spokesperson videos with AI avatars and translates videos with voice cloning and lip sync.', 'freemium', ['AI Tools'], ['video-generation', 'avatars']],
            ['Descript', 'https://www.descript.com', 'Edit video and podcasts by editing text.', 'Descript transcribes media and lets you edit audio and video like a document, with AI voice, filler-word removal and screen recording.', 'freemium', ['AI Tools'], ['video-editing', 'podcasts']],
        ],
        'ai-meetings' => [
            ['Otter.ai', 'https://otter.ai', 'AI meeting notes and transcription.', 'Otter.ai joins meetings to record, transcribe and summarise conversations with action items and searchable notes.', 'freemium', ['AI Tools', 'Productivity'], ['meetings', 'transcription']],
            ['Fireflies.ai', 'https://fireflies.ai', 'AI notetaker for meetings.', 'Fireflies records, transcribes and summarises meetings across Zoom, Meet and Teams, with search and CRM sync.', 'freemium', ['AI Tools', 'Productivity'], ['meetings', 'transcription']],
            ['Fathom', 'https://fathom.video', 'Free AI meeting assistant.', 'Fathom records, transcribes and summarises video calls and syncs notes to your CRM, with a generous free plan.', 'freemium', ['AI Tools', 'Productivity'], ['meetings', 'free']],
            ['tl;dv', 'https://tldv.io', 'AI meeting recorder and notes.', 'tl;dv records Zoom, Meet and Teams calls, generates AI notes and pushes insights to CRMs and workspaces.', 'freemium', ['AI Tools', 'Productivity'], ['meetings']],
        ],
        'ai-coding' => [
            ['GitHub Copilot', 'https://github.com/features/copilot', 'Your AI pair programmer.', 'GitHub Copilot suggests code, answers questions and runs coding agents inside editors, the terminal and GitHub.', 'freemium', ['AI Tools', 'Developer Tools'], ['coding', 'ai']],
            ['Cursor', 'https://cursor.com', 'The AI code editor.', 'Cursor is an AI-first code editor with codebase-aware chat, multi-file edits and autonomous coding agents.', 'freemium', ['AI Tools', 'Developer Tools'], ['coding', 'editor']],
            ['Replit', 'https://replit.com', 'Build apps and sites with AI.', 'Replit is a browser-based development platform where an AI agent builds, runs and deploys full-stack apps.', 'freemium', ['AI Tools', 'Developer Tools'], ['coding', 'no-code']],
            ['Tabnine', 'https://www.tabnine.com', 'Private AI code assistant.', 'Tabnine offers AI code completions and chat that can run privately on-premises for security-conscious teams.', 'paid', ['AI Tools', 'Developer Tools'], ['coding', 'privacy']],
            ['Lovable', 'https://lovable.dev', 'Build software products by chatting with AI.', 'Lovable generates full-stack web apps from natural language with a visual editor, Supabase backend and one-click deploy.', 'freemium', ['AI Tools', 'Developer Tools'], ['app-builder', 'no-code']],
            ['Bolt.new', 'https://bolt.new', 'Prompt, run, edit and deploy full-stack web apps.', 'Bolt.new by StackBlitz builds and runs full-stack apps in the browser from prompts, then deploys them.', 'freemium', ['AI Tools', 'Developer Tools'], ['app-builder', 'no-code']],
            ['v0', 'https://v0.app', 'AI app and UI builder by Vercel.', 'v0 generates React and Next.js interfaces and full apps from prompts and deploys them to Vercel.', 'freemium', ['AI Tools', 'Developer Tools'], ['app-builder', 'ui']],
        ],
        'security' => [
            ['LastPass', 'https://www.lastpass.com', 'Password manager for individuals and businesses.', 'LastPass stores and autofills passwords, passkeys and secure notes with sharing and admin controls for businesses.', 'freemium', ['Security'], ['passwords']],
            ['Dashlane', 'https://www.dashlane.com', 'Password and passkey manager for businesses.', 'Dashlane manages passwords and passkeys with phishing alerts, dark web monitoring and admin policies.', 'paid', ['Security'], ['passwords', 'business']],
            ['NordPass', 'https://nordpass.com', 'Password manager by the makers of NordVPN.', 'NordPass stores passwords, passkeys and credit cards with XChaCha20 encryption and data breach scanning.', 'freemium', ['Security'], ['passwords']],
            ['Proton Pass', 'https://proton.me/pass', 'Open-source, end-to-end encrypted password manager.', 'Proton Pass manages passwords, passkeys and email aliases with Swiss privacy and open-source apps.', 'freemium', ['Security'], ['passwords', 'privacy', 'open-source']],
        ],
        'identity' => [
            ['Okta', 'https://www.okta.com', 'Identity and access management for the enterprise.', 'Okta provides single sign-on, multi-factor authentication, lifecycle management and customer identity for organisations of every size.', 'paid', ['Security'], ['identity', 'sso', 'enterprise']],
            ['Auth0', 'https://auth0.com', 'Authentication and authorization for developers.', 'Auth0 by Okta adds login, social sign-in, MFA and fine-grained authorization to applications through SDKs and APIs.', 'freemium', ['Security', 'Developer Tools'], ['identity', 'authentication']],
            ['Clerk', 'https://clerk.com', 'Complete user management for modern apps.', 'Clerk provides drop-in sign-up, sign-in, user profiles, organisations and billing components for React and Next.js apps.', 'freemium', ['Security', 'Developer Tools'], ['authentication', 'developers']],
            ['Microsoft Entra ID', 'https://www.microsoft.com/en-us/security/business/identity-access/microsoft-entra-id', 'Identity and access management from Microsoft.', 'Microsoft Entra ID (formerly Azure AD) secures access to apps and resources with SSO, MFA and conditional access.', 'freemium', ['Security'], ['identity', 'sso', 'enterprise']],
        ],
        'code-hosting' => [
            ['GitHub', 'https://github.com', 'Where the world builds software.', 'GitHub hosts git repositories with pull requests, issues, Actions CI/CD, Codespaces, security scanning and Copilot.', 'freemium', ['Developer Tools'], ['git', 'ci-cd']],
            ['GitLab', 'https://about.gitlab.com', 'The AI-powered DevSecOps platform.', 'GitLab is a single application for source control, CI/CD, security scanning and deployment, available as SaaS or self-managed.', 'freemium', ['Developer Tools'], ['git', 'devops', 'open-source']],
            ['Bitbucket', 'https://bitbucket.org', 'Git code hosting integrated with Jira.', 'Bitbucket by Atlassian hosts git repositories with pull requests, Pipelines CI/CD and tight Jira integration.', 'freemium', ['Developer Tools'], ['git', 'ci-cd']],
        ],
        'monitoring' => [
            ['Sentry', 'https://sentry.io', 'Application monitoring and error tracking.', 'Sentry captures errors, performance traces, session replays and crashes so developers can find and fix issues fast.', 'freemium', ['Developer Tools', 'Analytics'], ['monitoring', 'errors']],
            ['Datadog', 'https://www.datadoghq.com', 'Observability and security platform for cloud apps.', 'Datadog unifies infrastructure monitoring, APM, logs, synthetics and security for cloud-scale applications.', 'paid', ['Developer Tools', 'Analytics'], ['monitoring', 'observability']],
            ['New Relic', 'https://newrelic.com', 'All-in-one observability platform.', 'New Relic provides APM, infrastructure monitoring, logs, browser and synthetic monitoring with a generous free tier.', 'freemium', ['Developer Tools', 'Analytics'], ['monitoring', 'observability']],
            ['Better Stack', 'https://betterstack.com', 'Uptime monitoring, incident management and logs.', 'Better Stack combines uptime monitoring, status pages, on-call alerting and log management in one platform.', 'freemium', ['Developer Tools'], ['monitoring', 'uptime', 'status-page']],
            ['UptimeRobot', 'https://uptimerobot.com', 'Free website uptime monitoring.', 'UptimeRobot checks websites, ports and keywords every few minutes and alerts you by email, SMS and chat when they go down.', 'freemium', ['Developer Tools'], ['monitoring', 'uptime']],
            ['Pingdom', 'https://www.pingdom.com', 'Website uptime and performance monitoring.', 'Pingdom by SolarWinds monitors uptime, page speed, transactions and real user experience for websites.', 'paid', ['Developer Tools', 'Analytics'], ['monitoring', 'uptime']],
        ],
        'api-tools' => [
            ['Postman', 'https://www.postman.com', 'The collaborative API platform.', 'Postman designs, tests, documents and monitors APIs with collections, environments, mock servers and team workspaces.', 'freemium', ['Developer Tools'], ['api', 'testing']],
            ['Insomnia', 'https://insomnia.rest', 'Open-source API client for REST, GraphQL and gRPC.', 'Insomnia by Kong designs, debugs and tests APIs with collections, environments and git sync.', 'freemium', ['Developer Tools'], ['api', 'open-source']],
            ['Hoppscotch', 'https://hoppscotch.io', 'Open-source API development ecosystem.', 'Hoppscotch is a fast, lightweight, open-source API client for REST, GraphQL and WebSockets in the browser.', 'freemium', ['Developer Tools'], ['api', 'open-source']],
        ],
        'databases' => [
            ['Supabase', 'https://supabase.com', 'The open-source Postgres development platform.', 'Supabase provides a Postgres database, authentication, storage, realtime and edge functions as a Firebase alternative.', 'freemium', ['Developer Tools', 'Cloud Hosting'], ['database', 'postgres', 'open-source']],
            ['Firebase', 'https://firebase.google.com', 'Google\'s app development platform.', 'Firebase offers Firestore, authentication, hosting, cloud functions and analytics to build and run mobile and web apps.', 'freemium', ['Developer Tools', 'Cloud Hosting'], ['database', 'backend']],
            ['MongoDB Atlas', 'https://www.mongodb.com/atlas', 'Multi-cloud document database service.', 'MongoDB Atlas runs managed MongoDB clusters on AWS, Azure and Google Cloud with search and vector search built in.', 'freemium', ['Developer Tools', 'Cloud Hosting'], ['database', 'nosql']],
            ['PlanetScale', 'https://planetscale.com', 'The world\'s fastest relational database platform.', 'PlanetScale runs managed, horizontally scalable MySQL (Vitess) and Postgres with branching and non-blocking schema changes.', 'paid', ['Developer Tools', 'Cloud Hosting'], ['database', 'mysql']],
            ['Neon', 'https://neon.com', 'Serverless Postgres.', 'Neon is serverless Postgres with autoscaling, scale-to-zero and instant database branching for development workflows.', 'freemium', ['Developer Tools', 'Cloud Hosting'], ['database', 'postgres', 'serverless']],
        ],
        'seo' => [
            ['Ahrefs', 'https://ahrefs.com', 'All-in-one SEO toolset.', 'Ahrefs provides backlink analysis, keyword research, rank tracking, site audits and competitor research for SEO teams.', 'paid', ['Marketing'], ['seo', 'backlinks']],
            ['Semrush', 'https://www.semrush.com', 'Online visibility and marketing platform.', 'Semrush covers SEO, PPC, content, social media and competitive research with keyword, backlink and site audit tools.', 'paid', ['Marketing'], ['seo', 'ppc']],
            ['Moz Pro', 'https://moz.com/products/pro', 'SEO software for smarter marketing.', 'Moz Pro offers keyword research, rank tracking, site crawls and link analysis, home of the Domain Authority metric.', 'paid', ['Marketing'], ['seo']],
            ['SE Ranking', 'https://seranking.com', 'SEO platform for agencies and businesses.', 'SE Ranking tracks rankings, audits websites, researches keywords and competitors and builds client reports.', 'paid', ['Marketing'], ['seo', 'agencies']],
            ['Ubersuggest', 'https://neilpatel.com/ubersuggest/', 'Affordable keyword research and SEO tool.', 'Ubersuggest by Neil Patel offers keyword ideas, site audits, backlink data and rank tracking at an affordable price.', 'freemium', ['Marketing'], ['seo', 'keywords']],
            ['Surfer', 'https://surferseo.com', 'SEO content optimisation platform.', 'Surfer analyses top-ranking pages and guides writers with content scores, outlines and AI drafting to rank higher.', 'paid', ['Marketing', 'AI Tools'], ['seo', 'content']],
        ],
        'social-media' => [
            ['Buffer', 'https://buffer.com', 'Social media scheduling for small businesses and creators.', 'Buffer schedules posts, analyses performance and engages audiences across major social networks.', 'freemium', ['Marketing'], ['social-media', 'scheduling']],
            ['Hootsuite', 'https://www.hootsuite.com', 'Social media management platform.', 'Hootsuite schedules content, monitors conversations, runs social listening and reports across social networks for teams.', 'paid', ['Marketing'], ['social-media', 'enterprise']],
            ['Sprout Social', 'https://sproutsocial.com', 'Social media management and listening.', 'Sprout Social combines publishing, engagement, listening, analytics and employee advocacy for brands and agencies.', 'paid', ['Marketing'], ['social-media', 'analytics']],
            ['Later', 'https://later.com', 'Social media scheduling and influencer marketing.', 'Later plans and schedules visual content for Instagram, TikTok and more, with link-in-bio and influencer tools.', 'freemium', ['Marketing'], ['social-media', 'instagram']],
            ['Typefully', 'https://typefully.com', 'Write, schedule and grow on X, LinkedIn and Threads.', 'Typefully is a distraction-free editor to write, schedule and analyse posts and threads across social platforms.', 'freemium', ['Marketing'], ['social-media', 'writing']],
        ],
        'scheduling' => [
            ['Calendly', 'https://calendly.com', 'Scheduling automation platform.', 'Calendly lets people book meetings from your availability, with routing, reminders and calendar integrations.', 'freemium', ['Productivity'], ['scheduling', 'meetings']],
            ['Cal.com', 'https://cal.com', 'Open-source scheduling infrastructure.', 'Cal.com is an open-source Calendly alternative with booking pages, round-robin, workflows and a scheduling API.', 'freemium', ['Productivity'], ['scheduling', 'open-source']],
            ['Acuity Scheduling', 'https://acuityscheduling.com', 'Online appointment scheduling by Squarespace.', 'Acuity Scheduling books appointments, takes payments and sends reminders for service businesses.', 'paid', ['Productivity'], ['scheduling', 'appointments']],
            ['SavvyCal', 'https://savvycal.com', 'Scheduling links people love.', 'SavvyCal lets recipients overlay their own calendar when booking, with ranked availability and polished booking links.', 'paid', ['Productivity'], ['scheduling']],
            ['Doodle', 'https://doodle.com', 'Group scheduling and polls.', 'Doodle finds the best time for group meetings with polls, booking pages and 1:1 scheduling.', 'freemium', ['Productivity'], ['scheduling', 'polls']],
        ],
        'time-tracking' => [
            ['Toggl Track', 'https://toggl.com/track/', 'Effortless time tracking for teams.', 'Toggl Track records time with one click, timeline views and reports for billing, payroll and profitability.', 'freemium', ['Productivity'], ['time-tracking']],
            ['Clockify', 'https://clockify.me', 'Free time tracker and timesheet app.', 'Clockify tracks work hours across projects with timesheets, reports and invoicing, free for unlimited users.', 'freemium', ['Productivity'], ['time-tracking', 'free']],
            ['Harvest', 'https://www.getharvest.com', 'Time tracking and invoicing for teams.', 'Harvest tracks time and expenses, monitors project budgets and turns hours into invoices.', 'paid', ['Productivity', 'Invoicing'], ['time-tracking', 'invoicing']],
            ['RescueTime', 'https://www.rescuetime.com', 'Automatic time tracking and focus insights.', 'RescueTime runs in the background to show where your time goes and helps you protect focus time.', 'freemium', ['Productivity'], ['time-tracking', 'focus']],
        ],
        'e-signature' => [
            ['DocuSign', 'https://www.docusign.com', 'Electronic signatures and agreement management.', 'DocuSign sends, signs and manages agreements electronically with templates, workflows and integrations.', 'paid', ['Productivity'], ['e-signature', 'contracts']],
            ['Dropbox Sign', 'https://sign.dropbox.com', 'Simple e-signatures and API.', 'Dropbox Sign (formerly HelloSign) sends documents for legally binding signatures, with an embeddable e-signature API.', 'freemium', ['Productivity'], ['e-signature', 'api']],
            ['PandaDoc', 'https://www.pandadoc.com', 'Proposals, quotes, contracts and e-signatures.', 'PandaDoc creates, tracks and e-signs proposals, quotes and contracts with templates and CRM integrations.', 'freemium', ['Productivity'], ['e-signature', 'proposals']],
            ['Adobe Acrobat Sign', 'https://www.adobe.com/acrobat/business/sign.html', 'E-signatures from Adobe.', 'Adobe Acrobat Sign sends, signs, tracks and manages signatures in Acrobat, Microsoft 365 and business apps.', 'paid', ['Productivity'], ['e-signature', 'enterprise']],
        ],
        'file-storage' => [
            ['Dropbox', 'https://www.dropbox.com', 'Cloud storage and file sharing.', 'Dropbox stores, syncs and shares files across devices with transfer, backup and AI-powered search features.', 'freemium', ['Productivity'], ['storage', 'file-sharing']],
            ['Box', 'https://www.box.com', 'Secure content management for enterprises.', 'Box manages, shares and secures business content with workflow automation, AI and enterprise-grade compliance.', 'freemium', ['Productivity', 'Security'], ['storage', 'enterprise']],
            ['Google Drive', 'https://workspace.google.com/products/drive/', 'Cloud storage from Google.', 'Google Drive stores and shares files with real-time collaboration in Docs, Sheets and Slides.', 'freemium', ['Productivity'], ['storage', 'file-sharing']],
            ['Microsoft OneDrive', 'https://www.microsoft.com/microsoft-365/onedrive/online-cloud-storage', 'Cloud storage from Microsoft.', 'OneDrive backs up, syncs and shares files and photos, integrated with Windows and Microsoft 365.', 'freemium', ['Productivity'], ['storage', 'file-sharing']],
        ],
        'office-suites' => [
            ['Google Workspace', 'https://workspace.google.com', 'Gmail, Docs, Drive and Meet for business.', 'Google Workspace combines business email, documents, spreadsheets, video meetings and Gemini AI for teams.', 'paid', ['Productivity', 'Communication'], ['office', 'email']],
            ['Microsoft 365', 'https://www.microsoft.com/microsoft-365', 'Word, Excel, Outlook and Teams with Copilot.', 'Microsoft 365 bundles Office apps, Outlook email, OneDrive storage and Teams with AI assistance for home and business.', 'paid', ['Productivity', 'Communication'], ['office', 'email']],
            ['Zoho Workplace', 'https://www.zoho.com/workplace/', 'Integrated email, office suite and collaboration.', 'Zoho Workplace combines Zoho Mail, documents, spreadsheets, presentations and team chat at an affordable price.', 'paid', ['Productivity', 'Communication'], ['office', 'email', 'smb']],
        ],
        'video-hosting' => [
            ['Loom', 'https://www.loom.com', 'Async video messaging for work.', 'Loom records your screen and camera to share quick video messages, with AI summaries and viewer insights.', 'freemium', ['Communication'], ['video', 'async']],
            ['Vimeo', 'https://vimeo.com', 'Video hosting and sharing for businesses.', 'Vimeo hosts, streams and manages video with an ad-free player, live events and video marketing tools.', 'freemium', ['Marketing', 'Communication'], ['video', 'hosting']],
            ['Wistia', 'https://wistia.com', 'Video marketing platform for businesses.', 'Wistia hosts marketing videos with a customisable player, lead capture, webinars and detailed engagement analytics.', 'freemium', ['Marketing'], ['video', 'hosting']],
        ],
        'expenses' => [
            ['Expensify', 'https://www.expensify.com', 'Expense management and corporate cards.', 'Expensify scans receipts, automates expense reports, reimbursements and corporate card reconciliation.', 'freemium', ['Finance'], ['expenses']],
            ['Ramp', 'https://ramp.com', 'Corporate cards and spend management.', 'Ramp combines corporate cards, expense management, bill pay and accounting automation to help companies save.', 'free', ['Finance'], ['expenses', 'corporate-cards']],
            ['Brex', 'https://www.brex.com', 'Spend management and corporate cards.', 'Brex offers global corporate cards, expense management, travel and business banking for startups and enterprises.', 'freemium', ['Finance'], ['expenses', 'corporate-cards']],
        ],
        'courses' => [
            ['Teachable', 'https://teachable.com', 'Create and sell online courses.', 'Teachable lets creators build and sell online courses, coaching and digital downloads with built-in payments.', 'freemium', ['E-commerce'], ['courses', 'creators']],
            ['Thinkific', 'https://www.thinkific.com', 'Online course and community platform.', 'Thinkific builds branded online courses, communities and memberships with an app store and payments.', 'freemium', ['E-commerce'], ['courses', 'communities']],
            ['Kajabi', 'https://kajabi.com', 'All-in-one platform for knowledge businesses.', 'Kajabi combines courses, coaching, podcasts, communities, websites and email marketing for creators.', 'paid', ['E-commerce', 'Website Builders'], ['courses', 'creators']],
            ['Podia', 'https://www.podia.com', 'Sell courses, downloads and webinars.', 'Podia is a simple all-in-one platform for creators to sell courses, digital downloads, webinars and memberships.', 'freemium', ['E-commerce'], ['courses', 'creators']],
        ],
        'headless-cms' => [
            ['Contentful', 'https://www.contentful.com', 'Composable content platform.', 'Contentful is a headless CMS that structures content and delivers it to websites, apps and channels via APIs.', 'freemium', ['Developer Tools', 'Website Builders'], ['cms', 'headless']],
            ['Sanity', 'https://www.sanity.io', 'The content operating system.', 'Sanity is a customisable headless CMS with real-time collaboration, a query language (GROQ) and a React-based studio.', 'freemium', ['Developer Tools', 'Website Builders'], ['cms', 'headless']],
            ['Strapi', 'https://strapi.io', 'Open-source headless CMS.', 'Strapi is an open-source, Node.js headless CMS with a customisable admin panel and REST and GraphQL APIs.', 'freemium', ['Developer Tools', 'Website Builders'], ['cms', 'open-source']],
            ['Storyblok', 'https://www.storyblok.com', 'Headless CMS with a visual editor.', 'Storyblok combines a headless CMS with a visual editor so marketers and developers can build content together.', 'freemium', ['Developer Tools', 'Website Builders'], ['cms', 'headless']],
        ],
        'product-feedback' => [
            ['Canny', 'https://canny.io', 'Customer feedback management.', 'Canny collects feature requests on feedback boards, prioritises them and closes the loop with roadmaps and changelogs.', 'freemium', ['Customer Support', 'Project Management'], ['feedback', 'roadmap']],
            ['Productboard', 'https://www.productboard.com', 'Product management platform.', 'Productboard centralises customer insights, prioritises features and shares roadmaps for product teams.', 'freemium', ['Project Management'], ['product-management', 'roadmap']],
            ['UserVoice', 'https://uservoice.com', 'Product feedback management for enterprises.', 'UserVoice gathers and analyses product feedback from customers and internal teams to inform roadmap decisions.', 'paid', ['Customer Support', 'Project Management'], ['feedback', 'enterprise']],
        ],
        'knowledge-base' => [
            ['Confluence', 'https://www.atlassian.com/software/confluence', 'Team workspace for knowledge and collaboration.', 'Confluence by Atlassian is a wiki for documentation, meeting notes and project plans, integrated with Jira.', 'freemium', ['Productivity'], ['wiki', 'docs']],
            ['GitBook', 'https://www.gitbook.com', 'Technical documentation platform.', 'GitBook publishes product and API documentation with git sync, AI search and a polished reader experience.', 'freemium', ['Productivity', 'Developer Tools'], ['docs', 'wiki']],
            ['Slite', 'https://slite.com', 'AI-powered knowledge base for teams.', 'Slite is a team knowledge base with collaborative docs and AI answers drawn from your company content.', 'freemium', ['Productivity'], ['wiki', 'ai']],
            ['Guru', 'https://www.getguru.com', 'AI enterprise search and knowledge base.', 'Guru connects company knowledge and answers questions in Slack, Teams and the browser with verified AI answers.', 'paid', ['Productivity'], ['wiki', 'ai', 'enterprise']],
        ],
    ];

    /** @return array<string, list<array>> group => rows, CATALOG followed by CATALOG_EXTENDED */
    public static function catalog(): array
    {
        $catalog = self::CATALOG;
        foreach (self::CATALOG_EXTENDED as $group => $rows) {
            $catalog[$group] = array_merge($catalog[$group] ?? [], $rows);
        }

        return $catalog;
    }

    /** @return list<string> slugs of every product in the catalog (a product listed in two groups counts once) */
    public static function slugs(): array
    {
        return array_values(array_unique(array_map(
            fn (array $row) => Str::slug($row[0]),
            array_merge(...array_values(self::catalog())),
        )));
    }

    public function run(): void
    {
        $this->call(CategorySeeder::class);

        $categoryIds = Category::query()->pluck('id', 'name');

        foreach (self::catalog() as $group) {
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
            // Never overwrite a listing that may have been edited or claimed. A same-named listing for another
            // website (a maker's own "Remote" or "Close") is not this product: leave it out of the group entirely.
            return self::sameSite($existing->website_url, $url) ? $existing : null;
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
                'logo_path' => self::brandLogo($slug),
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

    /** Public path of the product's bundled brand icon (public/brand-logos/{slug}.png), or null if none ships. */
    public static function brandLogo(string $slug): ?string
    {
        return is_file(public_path("brand-logos/{$slug}.png")) ? "/brand-logos/{$slug}.png" : null;
    }

    private static function sameSite(?string $a, string $b): bool
    {
        $host = fn (?string $u) => strtolower((string) preg_replace('/^www\./', '', (string) parse_url((string) $u, PHP_URL_HOST)));

        return $host($a) !== '' && $host($a) === $host($b);
    }

    /** @param list<int> $ids */
    private function pinAlternatives(array $ids): void
    {
        $now = now();
        $ids = array_values(array_unique($ids));
        foreach ($ids as $productId) {
            // Append after the alternatives the product already has, so a re-run keeps earlier positions.
            $position = (int) DB::table('product_alternatives')->where('product_id', $productId)->max('position') + 1;
            if (! DB::table('product_alternatives')->where('product_id', $productId)->exists()) {
                $position = 0;
            }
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
