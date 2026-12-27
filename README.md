# TimonConfigs WordPress website

Current implementation: **Core 1.4.1 / theme 0.18.0** sells one package, VIP Lifetime (€80 once), through WooCommerce with Stripe and PayPal. ArraySubs is optional and only needed while an earlier subscription is still running. TimonConfigs connects Discord identities, verifies paid membership and manages its assigned Discord roles. The native `TC_Billing_*` checkout and its webhook endpoints were retired in Core 1.1.3; earlier billing guides describe historical releases and must not be used to configure the current checkout.

Core 1.1.8 fixes undefined revocation/grant constants introduced in 1.1.7, protects profile rendering from subscription dependency errors, preserves Monthly cancellation controls after a Lifetime purchase, and ignores moderation audit entries older than the newest grant. English billing fields retain gateway-required validation and country refresh behavior. Core 1.1.9 removes TimonConfigs reCAPTCHA from checkout, including its widget, Google requests and classic/Store API payment gates, as requested by the owner. No reCAPTCHA keys are required. See the [critical-error hotfix and recovery guide](docs/HOTFIX_CORE_1.1.8.md), [member roles and reCAPTCHA setup](docs/VIP_DISCORD_CHECKOUT_ROLES_CAPTCHA_1.1.7.md), and [English checkout/Stripe wallet configuration](docs/STRIPE_WALLETS_CHECKOUT_EN_1.1.4.md).

Core 1.1.10 serializes role updates per member, prevents older workers from overwriting newer synchronization, and queues reconciliation when subscription data or freshly verified Discord membership changes. A previously verified member temporarily between roles sees “Membership update pending” without repeating OAuth; download authorization still requires the configured role and eligible paid access. Immediate cancellation removes Monthly after WooCommerce/ArraySubs confirms it; cancellation of future renewals preserves the paid period. See [membership synchronization and cancellation](docs/MEMBERSHIP_SYNC_1.1.10.md).

Core 1.1.11/theme0.14.4 adds a Rank Math metadata adapter that preserves authored values, focuses Home on XIM Matrix Apex Legends, and improves the existing Contact community section for Cronus Zen Discord. It also excludes private member pages and mapped WooCommerce utility pages from provider and core XML sitemaps. Reviewed Rank Math imports and the [SEO audit](docs/SEO_AUDIT_2026-10-30.md) distinguish reported homepage indexing from query rankings; production settings and Google positions remain unverified. Importing an SEO settings JSON does not itself submit or rank the site.

Stripe/PayPal credentials, wallet availability, real recurring cancellation and webhook delivery require verification in the installed gateways and provider accounts. Local tests and a GitHub push do not establish a Hostinger deployment or completed payment acceptance. Existing orders, financial history, seller details and EUR prices (€29.99 Monthly / €80 Lifetime) remain preserved for earlier members; only Lifetime is sold since Core 1.4.0.

Core 1.1.12/theme 0.15.0 adds real game/device collection pages such as `/xim-matrix-apex-legends/` and `/cronus-zen-call-of-duty/`, a clean `/free-configs/` page, and semantic game/device searches. Existing authored pages and protected files are preserved; empty combinations stay noindex. Open the dashboard once after installing both packages. See [collection URLs and update steps](docs/COLLECTION_URLS_1.1.12.md).

Core 1.1.13/theme 0.15.1 sends Owner uploads through an authenticated frontend endpoint, preserves existing Owner/nonce checks, reports HTTP transport failures accurately and checks actual server upload limits. GPC/ZNBK/TXT bytes and protected downloads remain unchanged. See the [Owner upload hotfix and update steps](docs/OWNER_UPLOAD_HOTFIX_1.1.13.md).

Theme 0.16.0 adds the crimson Apex-inspired identity, adapted community emblem, responsive hero artwork, pausable reduced-motion-aware atmosphere and optional Media Library import with image metadata. Authored branding/content and Rank Math ownership are preserved. See the [Crimson theme update guide](docs/CRIMSON_APEX_THEME_0.16.0.md).

Theme 0.16.1 isolates the desktop checkout panels from gateway hook elements, keeping billing details and payment aligned while preserving native WooCommerce updates and the mobile layout. See the [checkout layout update guide](docs/CHECKOUT_DESKTOP_LAYOUT_0.16.1.md).

Core 1.2.1/theme 0.17.1 checks for new member text posts every minute and automatically publishes full review cards, migrates the older 15-minute schedule, and reports bot readiness in Reviews → Discord vouches. See [automatic inline vouches](docs/AUTOMATIC_INLINE_VOUCHES_1.2.1.md). Core 1.2.0/theme 0.17.0 imports attributable text feedback from the configured Discord vouches channel, removes public demo testimonials, adds inspected video descriptions/poster alternatives and provider-aware video schema, and links catalogue cards to public release details. See the [Discord vouches, media and SEO update guide](docs/DISCORD_VOUCHES_MEDIA_SEO_1.2.0.md) and [catalogue SEO plan](docs/CONFIG_CATALOG_SEO_2026-11-05.md).

Core 1.3.0 prepares 46 reviewed SEO profiles and writes native Rank Math title, description and focus keyword fields in bounded administrator sessions, with recoverable backups and later editorial corrections preserved. See [per-page Rank Math metadata](docs/RANK_MATH_PAGES_1.3.0.md) and the [copy spreadsheet](docs/seo/timonconfigs-page-metadata-2026-11-06.csv).

Theme 0.17.2 fixes full collection introduction rendering with Rank Math and aligns the asset cache version with the theme package. Core 1.3.1 applies the reviewed Apex SEO PDF to Home, the Apex game archive and both Apex/device collections. It upgrades unchanged starter introductions and managed native Rank Math fields while preserving authored introductions and manually edited or restored SEO fields. See the [Apex SEO update](docs/APEX_SEO_PDF_1.3.1.md) and [current metadata spreadsheet](docs/seo/timonconfigs-page-metadata-2026-11-10.csv).

Core 1.3.2 restores the actual protected file library in My Downloads, aligns its Matrix TXT selection with release pages, and sends native download requests through the public website origin before page redirects. Hosts restricting member access to wp-admin no longer intercept newly rendered download forms. Signed links retain session, membership, expiry and single-use checks; output buffers fail safely instead of hanging. See the [private download update](docs/PRIVATE_DOWNLOAD_DELIVERY_1.3.2.md).

Theme 0.17.3 makes pasted Discord message, channel and invite URLs clickable in Guide and Values dialogs after access is checked. Links open in a separate tab; Values storage, copying and TXT exports keep their original text. See the [Discord content links update](docs/CONFIG_DISCORD_LINKS_0.17.3.md).

Core 1.3.3 adds finite 30-day Owner-granted Monthly access for all Discord members and verified paid-role recovery after rejoining the server. Manual access remains separate from billing, with paid Monthly/Lifetime taking priority. See the [manual Monthly and rejoin guide](docs/MANUAL_MONTHLY_AND_REJOIN_1.3.3.md).

Core 1.4.0/theme 0.18.0 retires the Monthly plan across pages, settings, the member panel, legal texts and SEO, keeps paid access of earlier members, and adds optional snow, a Santa hat on the logo, payment thumbnails in the footer and seven interface languages chosen by visitor country. See the [single package, winter and language guide](docs/LIFETIME_ONLY_WINTER_LANGUAGES_1.4.0.md).

Core 1.4.1 completes the visitor translations (member area, downloads, checkout, full-page messages, dates, country names, tab titles), fixes sentences that contain links, and finishes an update by itself: the first visit clears the page cache and WP-Cron switches the stored content. See [TRANSLATIONS_AND_AUTOMATIC_UPGRADE_1.4.1](docs/TRANSLATIONS_AND_AUTOMATIC_UPGRADE_1.4.1.md).

Custom WordPress theme and business plugin for `timonconfigs.com`.

## Components

- `wp-content/themes/timonconfigs` — premium marketing theme with Home, Pricing, Games, VIP plan landings, video showcase, FAQ, Contact, policy pages, config catalogue templates, block patterns, responsive navigation, and SEO metadata.
- `wp-content/plugins/timonconfigs-core` — WooCommerce/ArraySubs membership bridge, editable catalogue/CMS/SEO, private multi-file management, Discord OAuth/role checks, member pages and protected session-bound downloads.

The production site needs WordPress 6.5+ and PHP 8.1+. No Node.js server is required at runtime.

## Local installation

### Docker (recommended)

With Docker available, run:

```bash
bash tools/setup-local-wordpress.sh
```

This starts WordPress 6.8.3 with PHP 8.2 and MariaDB 11.4 on port `8080`, activates the theme and plugin, and creates the storefront, support, video, and policy pages plus navigation. HTTP checks skip existing unpublished editorial pages; other route errors fail setup. The explicit legal publication update runs when an administrator next opens the dashboard, including replacing WordPress's default draft Privacy Policy. The disposable local administrator is `timonadmin` with password `local-preview-only`. These credentials are local-only and must never be reused on staging or production.

Stop the services without deleting their database:

```bash
docker compose -f docker-compose.local.yml down
```

### Existing WordPress installation

1. Install WordPress in a local or staging environment.
2. Copy both directories into the matching `wp-content` directories.
3. Activate **TimonConfigs Core**, then activate **TimonConfigs**.
4. Open **Tools → TimonConfigs setup** and run the explicit installer. It creates missing pages, fills genuinely empty content with native blocks, seeds seven game collections and three unpublished Apex draft structures, and refreshes permalinks. Existing authored content, statuses, and assigned menus are preserved.
5. Set a static front page in **Settings → Reading**.
6. Create and assign Primary and Footer menus in **Appearance → Menus**.
7. Install and configure WooCommerce and the required Stripe/PayPal gateways, then map the Lifetime product ID under **Settings → TimonConfigs Woo + Discord**. Configure private Discord credentials using the [current setup and recovery guide](docs/HOTFIX_CORE_1.1.8.md). **Settings → TimonConfigs** provides read-only website links for Ticket Tool; external checkout destinations are retired.
8. Edit **Pages → Home** to reorder its ten native TimonConfigs sections or change their heading/hero/benefit content. Shared prices, links, branding, and fallbacks remain in **Appearance → Customize → TimonConfigs site content**.
9. Manage collections under **Configs → Games / Devices / Platforms**, and add release details in the Config Gutenberg editor. Keep unverified releases as drafts; empty/coming-soon collections are noindex and excluded from the core sitemap.
10. Add FAQs, videos, and approved reviews in their dedicated Gutenberg menus. Every sample review is visibly labelled Demo Content and excluded from rating schema. Videos support native MP4/VTT and click-to-load YouTube, with inline playback by default and an optional per-entry modal.
11. Edit page and collection search/social fields in the **Search and social metadata** panel. If AIOSEO or another supported SEO provider is active, use that provider's title/social settings; the theme suppresses its own duplicates.
12. Open the dashboard as an administrator to apply this release's authorized legal publication. **Settings → Legal documents** edits actual seller details and republishes the three policies. This deliberate replacement is separate from the general installer, which continues to preserve authored pages.

Do not put Discord OAuth secrets, tokens, or premium downloads in the theme, Media Library, repository, or public web root.

## Validation

Run:

```bash
bash tests/verify-project.sh
find wp-content -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/checkout-presentation-integration.php
php tests/woo-discord-moderation-integration.php
php tests/woo-role-lifecycle-integration.php
```

The second command requires PHP CLI. A full WordPress staging smoke test remains required before deployment.


## Visual reference and inline media (theme 0.10.5 / Core 0.8.6)

The storefront follows the supplied mockup composition while retaining the real offer and omitting unverified statistics and invented reviews. The recreated wordmark and seven game covers are replaceable; use **Appearance → Customize** to provide final licensed production assets. Set the official logo under Site Identity when available.

Home and Video Showcase share player cards. MP4 downloads and YouTube embeds begin on explicit interaction. Playback remains within the card by default; a video editor may choose the optional accessible modal. Public showcase videos are not premium download storage.

If the homepage shows WordPress's welcome post after installing the packages, activate **TimonConfigs Core**, run **Tools → TimonConfigs setup**, then select the intended published Home under **Settings → Reading → A static page**. Assign Primary/Footer menus and clear the host's page cache. Theme 0.7.2 also renders the premium storefront when Reading still uses latest posts; an administrator-only notice explains any remaining setup. Authored static Home content and a separate posts page remain supported. See [homepage fix](docs/HOME_FIX_0.7.1.md).

Fresh installations invent no testimonials. Discord member text messages can be published automatically as attributed review cards; manually authored reviews remain editable under **Reviews**. An absent rating is not replaced with invented stars. Hero and pricing starter patterns are available in the block inserter together with the CTA and FAQ patterns.

Run the browser checks against the Docker WordPress with Playwright and Chromium available:

```bash
node tests/storefront-browser.cjs
```

Set `TC_TEST_URL` for a staging URL and `CHROMIUM_PATH` for another Chromium executable. Tests interact with search, menus, FAQ, and the public video player; they do not purchase products or modify memberships.

Run `node tools/capture-storefront.cjs` to capture the current Home at 1440, 1024, 768, 390, and 320 px with the real local fonts. Measured reference comparisons and unresolved original-asset/live-site limitations are documented in `docs/DESIGN_CORRECTION_0.6.md`.

See [CMS guide](docs/CMS_GUIDE.md), [installation and update steps](docs/INSTALL_UPDATE.md), and [observed URL results](docs/URL_STATUS.md). Full route/SEO/CMS browser checks run with `node tests/website-browser.cjs`; integration tests run with `docker compose -f docker-compose.local.yml run --rm -T cli wp eval-file - < tests/<name>-integration.php` for `catalog`, `seo`, `video`, `site`, `blocks`, `editorial`, and `checkout`. The checkout suite performs validation only and never starts a purchase. Run `node tests/video-browser.cjs` for focused inline/modal playback tests.

After building the release ZIPs, run `bash tests/release-installation.sh` to install and activate the actual packages in a separate, disposable WordPress. It uses cached Docker images and an internal network, checks the fresh content model and repeat installation, then removes its own test resources. It never uses the existing local database. Optional arguments select another theme ZIP and Core ZIP, in that order.

## Member library

Read [member dashboard update](docs/MEMBER_DASHBOARD_0.9.md), [member-library handoff](docs/MEMBER_LIBRARY_0.8.md) and [PR #1 review](docs/PR_1_REVIEW.md). Private uploads use a separate Docker volume outside the web root. The explicit setup provisions Profile and My Downloads in addition to the original fourteen pages. OAuth is **off** until actual client/guild/role configuration and isolated HTTPS staging tests; no secrets are bundled. Existing purchases and Discord role IDs are preserved; new purchases use separately configured website checkout.

New focused suites are `discord`, `private-files`, and `downloads` integration files. `tests/member-catalog-integration.php` uses service doubles and requires `--skip-plugins=timonconfigs-core`; flush rewrites with the real plugin after isolated presentation tests if needed. Browser tests are `tests/private-files-browser.cjs` and `tests/member-area-browser.cjs`; `node tests/download-stream.cjs` verifies delivery bytes and descriptor integrity. These mutate only disposable localhost data. No actual provider consent or purchase is automated.

`node tools/capture-theme-screenshot.cjs` creates the real 1200x900 WordPress screenshot and separately retains untouched full-page captures; its compact-preview mode is documented in the tool/report.

Historical upload recovery (superseded by the current Core release): [Core 0.8.6 / theme 0.10.5](docs/OWNER_UPLOAD_RECOVERY_0.8.6.md). Install both packages for Windows GPC/TXT support and a form that preserves selected files after temporary Discord verification failures.
