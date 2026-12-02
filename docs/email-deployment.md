# Email deployment and verification — Phase 9E

Each installation requires an independent database, application URL, APP_KEY, storage, credentials, and cache/queue isolation. Do not copy production credentials into development or staging. Configure the website name and branding in Site Settings; configure sender and reply-to in Communication Settings. Use a PNG or JPEG uploaded through branding for the inline logo. WebP requires GD support. An unsupported or missing image falls back to the website name.

## Environment configuration

Set APP_URL to the actual installation URL (HTTPS on hosted sites). Local email links point to the local installation and cannot be used from other devices without network access. Set MAIL_MAILER, MAIL_SCHEME, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS and MAIL_FROM_NAME for the installation. Never commit credentials. Use an address authorized by the SMTP provider. Check database sender overrides after database imports.

Development/staging: set MAIL_SAFETY_MODE=redirect and MAIL_SAFETY_RECIPIENT to a trusted test inbox before enabling SMTP or processing a copied database. Alternatively use MAIL_SAFETY_MODE=disabled for environments that should send nothing. Redirected messages can contain customer data and live account links; use synthetic data whenever possible. The lock overrides database settings. Log mode records routing metadata, not email bodies. SMTP diagnostics connect without delivering a test message.

Production: explicitly set MAIL_SAFETY_MODE=normal once ready for real delivery, or omit it if administrators should control delivery through the database. Verify effective mode before enabling traffic. Avoid using the Laravel log mailer for real messages; it can write email bodies and account links to logs. Configure SPF/DKIM/DMARC using the mail provider's domain-specific instructions.

## Upgrade and processes

From the application root, after backing up the database and storage:

```sh
php artisan migrate --force
php artisan db:seed --class=EmailTemplateSeeder --force
php artisan optimize:clear
php artisan queue:restart
php artisan schedule:list
```

The template seeder inserts missing definitions without overwriting custom templates. Verify the persistent public storage link after deployment. Restart long-lived workers after configuration changes. If caching configuration, rebuild it after changing environment values.

For local synchronous CMS form delivery, set CMS_FORM_BACKGROUND_DELIVERY=false. For hosted background delivery, set it to true and run the Laravel scheduler every minute using the hosting account's PHP CLI and the absolute application path. Example cron command (replace both paths; use the PHP binary matching the deployed app):

```cron
* * * * * cd /absolute/path/to/application && /absolute/path/to/php artisan schedule:run >> /dev/null 2>&1
```

Run a supervised queue worker for queued notifications, or a hosting-compatible periodic `php artisan queue:work --stop-when-empty` with overlap protection. The scheduler alone does not drain Laravel's database queue. Verify both processes independently. On Windows development, `php artisan schedule:work` and `php artisan queue:work` can run in separate terminals.

CMS pending deliveries can be processed manually with `php artisan cms:deliver-form-notifications`. Background staff delivery failures retry after 5, 15, and 60 minutes; inspect failed or stuck processing records before attempting recovery. Do not blindly replay messages: SMTP acceptance is not proof of receipt, and interrupted sends can be ambiguous. Verify mail provider logs as needed.

## Release verification

- Run the full automated suite against the dedicated test database, not a hosted or production database.
- Confirm seed reruns preserve edited templates; preview and send draft mail without persisting changes.
- Verify a real development account's verification and reset links; test both MIME alternatives and optional unsubscribe links.
- Submit guest and member support requests, and confirm the staff/guest or member routes appropriate to the form. Verify CMS HTML and plain-text delivery with background processing enabled and disabled.
- Test normal delivery only with controlled addresses; verify redirect removes CC/BCC and suppression modes do not deliver. Check delivery audit statuses and recipient routing.
- Verify optional retries retain unsubscribe links and cannot be sent after opt-out.
- On each hosted installation, verify logo, name, footer, sender and reply-to using a test message, then confirm scheduler and queue operation. Do not enable production delivery until these checks pass.

## Remaining operational limitations

The delivery safety listener applies to Laravel mail, not direct SMTP or third-party API calls outside Laravel. Delivery activity records attempted routing or mail transport acceptance rather than guaranteed receipt. Generic notifications and password reset messages do not all have template-specific delivery logs; restricted modes still generate safety audit entries. CMS processing records are separate from email delivery activity. This phase does not implement bounce tracking, automatic recovery of interrupted CMS processing records, or a new installation wizard.
