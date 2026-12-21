<?php

/*
| Title and description for public pages that have no `seo` prop of their own, by Inertia component. SeoMeta prints
| them in the server HTML; without an entry a page would carry the homepage's title and description.
| Keep the titles equal to each page's <Head title>.
*/
return [
    'Auth/Login' => ['title' => 'Log in', 'description' => 'Log in to submit products, vote, review, and manage your listings.'],
    'Auth/Register' => ['title' => 'Register', 'description' => 'Create a free account to submit your product, join the community, and save your site scans.'],
    'Auth/ForgotPassword' => ['title' => 'Forgot Password', 'description' => 'Request a link to reset your password.'],
    'Blog/Index' => ['title' => 'Blog — Guides, Comparisons & AI SaaS Insights', 'description' => 'Read curated AI and SaaS tool roundups, software comparisons, founder guides, and product launch insights.'],
    'Collections/Index' => ['title' => 'Collections', 'description' => 'Curated lists of AI and SaaS products, put together by the community.'],
    'Compare/Index' => ['title' => 'Compare AI SaaS Products', 'description' => 'Pick AI and SaaS products and compare their features, pricing and reviews side by side.'],
    'Launches/Index' => ['title' => 'Product Launches', 'description' => 'See the AI and SaaS products launching now and coming up next, and vote for your favourites.'],
    'Pricing' => ['title' => 'Pricing', 'description' => 'Plans for product makers: live social proof popups, uptime monitoring, SEO audits and sponsored placements.'],
    'Products/Deals' => ['title' => 'Deals & Perks — Micro-SaaS Discounts & Promo Codes', 'description' => 'Indie micro-SaaS promo codes, lifetime deals, and founder discounts from products in the directory.'],
    'Static/About' => ['title' => 'About', 'description' => 'What this directory is for, how listings are reviewed, and how makers can take part.'],
    'Static/Contact' => ['title' => 'Contact', 'description' => 'Questions, corrections or feedback about a listing or the site? Send us a message.'],
    'Static/Privacy' => ['title' => 'Privacy Policy', 'description' => 'What personal data this site collects, why, and the choices you have.'],
    'Static/Terms' => ['title' => 'Terms of Service', 'description' => 'The rules for using this site, submitting products and taking part in the community.'],
    'Submit/Index' => ['title' => 'Submit your product', 'description' => 'Add your AI or SaaS product to the directory: paste its address, review the listing, and send it in.'],
    'Tools/ContrastChecker' => ['title' => 'Free WCAG Color Contrast Checker', 'description' => 'Check the contrast ratio between text and background colours against WCAG AA and AAA, right in your browser.'],
    'Tools/Index' => ['title' => 'Free website tools', 'description' => 'Free tools for makers: uptime and SEO checks, a whole-site scan, a UTM campaign URL builder and a WCAG colour contrast checker.'],
    'Tools/SeoChecker' => ['title' => 'Free SEO Checker: audit any page', 'description' => 'Free SEO checker: more than 30 checks on titles, headings, indexing, speed, structured data and social cards, with a score and fixes.'],
    'Tools/UptimeChecker' => ['title' => 'Website Uptime Checker: is it down?', 'description' => 'Free uptime checker: see instantly if a website is up or down, with HTTP status code and response time.'],
    'Tools/UtmBuilder' => ['title' => 'Free UTM Builder: campaign URL generator', 'description' => 'Build campaign URLs with UTM parameters in your browser. Keeps your existing query string and copies the link in one click.'],
    'Errors/NotFound' => ['title' => 'Page not found', 'description' => 'This page does not exist or has moved.'],
];
