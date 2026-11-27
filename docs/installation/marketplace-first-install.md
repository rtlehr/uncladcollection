# First marketplace installation (phase 1)

Use a fresh dedicated database and an independent .env with a unique APP_KEY. Keep the web root private until configuration and testing are finished. This procedure does not replace the existing Collection deployment workflow.

1. Set APP_NAME, APP_URL, APP_ENV and dedicated database credentials. Set APP_DEBUG=false, MAIL_MAILER=log, AI_ASSET_ASSISTANT_ENABLED=false, AI_ASSET_FALLBACK_ENABLED=false, SEARCH_INTELLIGENCE_ENABLED=false. Do not copy Collection Stripe, mail, AI or storage credentials. These switches do not constitute a complete feature isolation audit; keep staging inaccessible to the public.
2. Install locked Composer dependencies. Run `php artisan migrate:status` and confirm the target database. Run `php artisan migrate` (use `--force` only on a verified production target). Do not use migrate:fresh or migrate --seed.
3. Run `php artisan marketplace:install` in an interactive SSH terminal. Confirm the displayed database and URL, then enter a unique administrator identity and strong password. The command refuses existing users or an existing general.site_name setting; migrations themselves insert baseline branding and homepage settings. Do not run the generic DatabaseSeeder for a new Mercantile instance.
4. Review branding, public pages, help, licensing, categories, advertising, AI, payments and mail before enabling public access. These are not fully decoupled in phase 1; generic core installation omits Collection public/help exports, taxonomy, licenses and AI content/providers deliberately. The template uses existing image-marketplace navigation and theme defaults.
5. Keep the Laravel project outside public_html. Configure the server to expose only application/public (or a verified equivalent) in a separate deployment step. Do not run scripts/post-deploy.sh blindly: it removes storage/app before replacing it with a symlink. Back up and migrate existing media first.

The repository's main-branch GitHub workflow targets existing Hostinger secrets and is unchanged. Deploy to staging first; do not merge to main until both sites have been checked.

Delete the byte-identical misplaced duplicate with `git rm app/Support/SupportReportingService.php`. Keep app/Services/Support/SupportReportingService.php unchanged.
