# Hostinger deployment without SSH

This release is prepared for PHP 8.3+, an empty dedicated MySQL database and
`https://fair-sandybrown-kangaroo-55.hostingersite.com`. The final domain can be
changed later. FTP certificate verification failed, so use hPanel File Manager;
do not disable certificate checks or transmit credentials using plain FTP.

## Protected public_html layout for Git deployment

The existing installation can be migrated to the following layout when Git
deployment is restricted to `public_html`. This is a separate procedure from the
original two-ZIP first installation below.

```text
public_html/
  .htaccess                  # blocks the protected app, dotfiles and .git
  index.php                  # loads yesenterprise-app and sets public_path here
  build/, css/, js/, media/   # only intended public assets
  yesenterprise-app/
    .htaccess                # Require all denied
    .env                     # existing production environment; NEVER in Git
    app/, bootstrap/, config/, database/, lang/, resources/, routes/
    vendor/                  # built production dependencies, included in release
    storage/                 # existing private uploads/runtime; NEVER in Git
```

HTTP protection does not prevent PHP from reading its own environment or storage.
It does depend on Apache enforcing `.htaccess`. Do not copy secrets below the
document root until the actual hosting URL passes the protection checks.

### Prepare the production snapshot

From the repository in PowerShell:

```powershell
.\scripts\Deploy-Website.ps1 -PrepareGitRelease
```

This builds production Composer dependencies and frontend assets, verifies live
MySQL using TLS, and refuses to prepare a release if database migrations are
pending. It does not use FTP, push Git commits, seed the database, change an admin
account, or upload anything. Output is in the private local deployments folder:

- `git-release/`: the snapshot for a dedicated `production` Git branch, not `main`.
- `.deploy-protection.zip`: Apache protection files and harmless access probes.
- `.deploy-cutover.zip`: only the new public entry point.
- `.deploy-maintenance.php`: a temporary maintenance response for the migration.
- `git-release-report.json`: build/provenance and read-only database checks.

Publish only `git-release/` to the production branch, never its parent folder.
The snapshot intentionally contains no environment file, SQL dump, storage,
owner-uploaded media, or local credential/build input. Original source/vendor
`.gitignore` files are omitted so they cannot accidentally exclude built
dependencies or assets. Generated provider manifests remain included; server
config/route caches are ignored.

### Check Hostinger's data preservation before touching the live directory

Native Git deployment must retain files that are not tracked by the deployment
branch. Do not assume every hosting deployment implementation does this.

1. Keep live auto-deployment disabled and back up the existing site/database.
2. Select an empty disposable staging subfolder, such as
   `public_html/yesenterprise-stage`, and deploy the prepared `production` branch
   there first. Do not prepopulate it: Hostinger's legacy Git flow requires an
   empty destination for the first deployment. Never clear the live directory
   to satisfy that requirement.
3. Confirm the deployed `yesenterprise-app/.htaccess` contains
   `Require all denied`. In that protected directory, create an `.env` containing
   only non-secret test values (`APP_DEBUG=false`), and a dummy file in
   `storage/app/private/`. Verify direct HTTP requests to the existing private
   files return 403 before using any production credentials.
4. Redeploy twice, checking after each deployment that both dummy files remain
   intact in File Manager and private-path requests still return 403.
5. If either file disappears, **stop**. Do not deploy into the live directory or
   enable auto-deployment: that host's Git integration cannot safely preserve
   runtime data with this layout. Use a preservation-aware updater instead.

This staging preservation probe does not need production credentials or a working
database. Its homepage can fail with the dummy environment; check retention in
File Manager and private-path denial separately.

Hostinger's [Git documentation](https://docs.hostinger.com/websites/git) describes
the empty-directory requirement for its legacy deployment flow and automatic
deployments being enabled by default for GitHub connections. Confirm the actual
hPanel configuration rather than assuming auto-deployment is disabled.

The release updates tracked supplier/default media; do not manually modify those
files on hosting. Owner-uploaded media belongs in `media/uploads`, which is
excluded from the production branch. Admin catalogue edits remain in MySQL and
are not overwritten or reseeded.

### Git-only migration without File Manager uploads

This is the preferred one-time migration when the existing app is the sibling
`yesenterprise-app` outside `public_html`. It uses Git for every deployed file
and HTTPS for authenticated server-side operations. The existing environment,
storage and uploads are never committed or uploaded from a workstation.

After committing source changes, prepare and publish both release branches:

```powershell
.\scripts\Deploy-Website.ps1 -PrepareGitRelease -PublishGitRelease -BootstrapGitRelease
```

The `bootstrap` snapshot contains the complete production dependencies/assets,
both protection files, nine harmless physical probes and the one-time migration
endpoint. Its public entry point still loads the original sibling application.
The `production` snapshot loads the protected application instead. Both snapshots
exclude environment files, storage and owner uploads.

1. Deploy the updated `production` branch into the existing staging destination.
   Keep automatic deployment disabled. The authenticated `stage-init` operation
   creates nonsecret environment/private-storage/owner-upload probes server-side,
   without File Manager or copying production secrets:

   ```powershell
   $archive = 'C:\private\original-private.zip'
   $stage = 'https://fair-sandybrown-kangaroo-55.hostingersite.com/yesenterprise-stage'
   .\scripts\Deploy-Website.ps1 -MigrateGitLayout -MigrationAction stage-init -EnvironmentArchive $archive -Url $stage
   ```

   Redeploy staging twice, running `stage-check` after each:

   ```powershell
   .\scripts\Deploy-Website.ps1 -MigrateGitLayout -MigrationAction stage-check -EnvironmentArchive $archive -Url $stage
   ```

   All three probes must remain unchanged. Staging refuses all live migration
   operations. Do not use `main` for either deployment.
2. In hPanel, select `bootstrap` and the live `public_html` destination. Deploy
   only if hPanel supports the existing nonempty directory without clearing it.
   If it requires an empty directory, stop; do not delete live files.
3. Run the authenticated status check using the **original confidential private
   installation ZIP**, which contains the unchanged production application key:

   ```powershell
   $archive = 'C:\private\original-private.zip'
   .\scripts\Deploy-Website.ps1 -MigrateGitLayout -MigrationAction status -EnvironmentArchive $archive
   ```

   The archive is read locally; neither it nor the key is sent to Git or the
   endpoint. Requests use purpose-specific HMAC signatures with short-lived,
   single-use nonces over verified HTTPS. The endpoint refuses staging paths,
   arbitrary filesystem paths and symlinks.
4. Run the preparation operation:

   ```powershell
   .\scripts\Deploy-Website.ps1 -MigrateGitLayout -MigrationAction prepare -EnvironmentArchive $archive
   ```

   It verifies actual private-file HTTP 403 responses before copying secrets,
   puts both apps into owned maintenance, drains existing requests, and creates
   a trusted-TLS database backup in the private local deployments folder.
   Server-side bounded batches back up the existing environment/storage and
   public owner uploads, and copy private runtime into the protected app.
   Every source, backup and copied file is checked by SHA-256. No database
   migrations, imports, resets, seeds, new admins or key regeneration occur.
   Server backups/checkpoints remain in the original private app's
   `storage/app/private/git-layout-migration`; the original app is retained.
5. Only after preparation reports `ready`, select `production` in hPanel and
   deploy it to the same live destination. Both maintenance markers and all
   runtime data must remain untracked and preserved.
6. Complete cutover:

   ```powershell
   .\scripts\Deploy-Website.ps1 -MigrateGitLayout -MigrationAction finish -EnvironmentArchive $archive
   ```

   This requires the protected production entry point, rechecks all runtime and
   owner-upload hashes **after** Git deployment, removes only stale server
   config/route caches and the migration's own maintenance markers, and verifies
   HTTPS pages/private-path denial. The endpoint then disables itself permanently
   for this migration. Test the existing admin and authorized private downloads.

Failed operations report an error and do not automatically reopen the site.
Inspect status and resume preparation for interrupted copy/verification phases.
Before completion, cancel without File Manager:

```powershell
.\scripts\Deploy-Website.ps1 -MigrateGitLayout -MigrationAction cancel -EnvironmentArchive $archive
```

Cancellation restores the saved legacy entry point and removes only owned
maintenance markers, retaining backups. Completed migrations require a separate
data-aware rollback: never replace newer submissions/uploads with old backups.
Keep automatic deployment disabled until the migrated site is verified.

### Optional manual migration of the live installation

After staging preservation succeeds:

The procedure below also requires hPanel to support deploying into the existing,
nonempty live directory without clearing it. If it reports that the destination
must be empty, stop: do not delete or move live files to force initialization.
A separately verified staging-promotion or preservation-aware update procedure
is required before live migration.

1. Back up the existing private app (including hidden `.env`), its storage, public
   uploads, and database. Keep those backups outside the web-accessible area.
2. Upload `.deploy-protection.zip` into `public_html` and extract it, replacing
   the root `.htaccess` and creating the protected app's `.htaccess`. The existing
   public entry point still uses the original sibling app at this point.
3. The archive also creates non-secret `deployment-access-probe/check.*` files
   inside the protected app. These avoid mistaking a missing file or a proxy's
   dotfile-only block for directory protection. Do not put production values in
   those files. Run:

   ```powershell
   .\scripts\Deploy-Website.ps1 -VerifyProtection
   ```

   This requires healthy HTTPS pages and actual HTTP 403 responses for private
   environment, source, vendor, logs and Git paths, plus existing PHP, JSON,
   PDF/image, CSS/JavaScript and text probes. A missing-file 404 is not proof that
   the directory is protected. Stop on any failure.
4. Upload the supplied maintenance response into the **original sibling app's**
   `storage/framework/maintenance.php`. Confirm `/en` returns 503 before copying.
5. Copy the original `yesenterprise-app` directory into `public_html`, merging
   into the protected folder without removing its protection. Include hidden
   `.env` and all storage, keeping the original sibling as a recovery copy.
   Do not regenerate `APP_KEY`, recreate the admin, or import first-install SQL.
6. While maintenance remains active, deploy the `production` branch into
   `public_html` through hPanel. It must preserve the copied environment and
   storage just as the staging test proved. Do not deploy the source-only `main`.
   The release entry point loads the newly protected app. If testing a manual
   cutover first, `.deploy-cutover.zip` provides that same entry point.
7. Remove stale `bootstrap/cache/config.php` and `bootstrap/cache/routes-v7.php`
   from the **new protected app**, if present. Leave its fresh provider manifests.
   Verify the environment and storage still match the originals, then remove
   only the migration's maintenance marker from the new app.
8. Run `-VerifyProtection` again. Test the existing production admin login,
   multilingual pages, photos, and private resume downloads through the admin.
   Do not enable auto-deployment until these checks pass.

Do not delete the original recovery copy until the migrated installation is
verified. Never restore an old database backup over newer submissions. If rolling
back after new uploads arrive, preserve the current storage/uploads before
changing the entry point.

For routine Git releases, rebuild the production snapshot and publish it to the
same production branch without force-pushing:

```powershell
# After committing source changes; this explicitly authorizes a production push.
.\scripts\Deploy-Website.ps1 -PrepareGitRelease -PublishGitRelease
```

This clones or initializes a separate production working copy, carries over
source-repository author/signing/hooks settings, commits the built snapshot and
pushes normally. It never switches or rewrites the source working tree, never
force-pushes, and refuses dirty source or a branch tracking runtime data. Keep
hosting auto-deployment disabled during the initial migration. A successful Git
push alone does not prove that hosting deployed successfully; verify hPanel,
HTTPS and data preservation afterwards.

Source-only commits to `main`
should not trigger hosting deployment. Git does not run Laravel migrations or
clear server-generated config/route caches: migration-bearing releases require
a separate backed-up maintenance/migration deployment, and this preparation
command deliberately blocks them.

## Release files

### Git releases with database migrations

For an installation already using the protected production layout, the explicit
maintenance workflow supports migration-bearing releases without FTP, SSH or
File Manager uploads. Commit all source first. Keep automatic deployment disabled;
the operator deploys each production commit from hPanel.

```powershell
.\scripts\Deploy-Website.ps1 -PrepareGitMaintenance
```

This builds the complete release privately, then publishes **only a maintenance
stage** to `production`, retaining the previous application code and adding the
release controller. It does not change the live database. Deploy that commit in
Hostinger. Use the private output folder printed by preparation:

```powershell
.\scripts\Deploy-Website.ps1 -ContinueGitRelease 'C:\private\deployments\git-update-...'
```

Continuation authenticates over verified HTTPS using a random release-scoped
token (only its hash enters Git). It creates an owned Laravel maintenance marker,
checks `/en`, `/admin` and `/up` return maintenance, and drains in-flight requests.
It then takes a full verified-TLS database backup, applies the pending migrations
using the isolated release build, checks record counts and migration history,
and preserves any content/photo field backups privately. Only then does it
publish the complete `production` release. It does not broadly reseed.
Failed or incomplete dumps retain a `.partial` suffix and cannot authorize
migration. Continuation requires unchanged committed website source; committed
deployment-tool corrections may differ from the prepared source commit.

Deploy that second commit in Hostinger; the persistent marker keeps the site
closed even if the entry point is updated before other files. Then run:

```powershell
.\scripts\Deploy-Website.ps1 -FinishGitRelease 'C:\private\deployments\git-update-...'
```

Finish verifies the complete deployed file hashes in batches, plus the unchanged
environment and owner-upload hashes. It clears only obsolete config/route caches,
removes only this release's maintenance marker, and verifies HTTPS health and
private-path protection. Finished authorization cannot re-enter maintenance.
No endpoint accepts arbitrary commands, SQL, files or paths.

If any step fails, keep maintenance active and inspect the private output/PHP
logs. Do not edit the private state to bypass a mismatch or restore the old code
over a partially migrated database. MySQL DDL is not transactionally rolled back;
a partial migration needs reviewed recovery from the pre-migration backup.
If record counts change before maintenance begins, review those new records
before preparing another release. Environment, runtime and uploads remain
untracked; never commit the private output folder or its token.

The generated release folder is under the owner's local secret directory.

| File | Destination / purpose |
| --- | --- |
| `yesenterprise-private.zip` | Extract **outside** `public_html`; contains Laravel, production dependencies and the production `.env` |
| `yesenterprise-public.zip` | Extract **inside** `public_html`; contains only public assets and the entry point |
| `yesenterprise-database.sql` | Import into the dedicated empty database with phpMyAdmin; never upload to a public folder |
| `release-report.json` | Local checksums and verification summary; not a server configuration file |

Treat the private ZIP and SQL as confidential. Do not share them publicly.
The SQL contains only the clean schema/catalogue and one authorized administrator,
not development users, enquiries, resumes, sessions, jobs or logs. The admin uses
the email/password supplied privately, stored in the SQL only as a password hash.
Media publication approvals were explicitly confirmed for this release.

## Upload

1. In hPanel, select the temporary-domain website and open File Manager with
   access to all website files, not a view restricted to `public_html`.
2. Confirm the deployment location is empty. Do not overwrite or delete
   unexpected existing content; download a backup and resolve it first.
3. At the directory containing `public_html`, upload and extract
   `yesenterprise-private.zip`. It creates a sibling directory named
   `yesenterprise-app`.
4. Inside `public_html`, upload and extract `yesenterprise-public.zip`. The files
   must be directly in `public_html`, not in another nested directory.
5. Remove the two uploaded ZIP files through File Manager after extraction,
   especially the public ZIP. Keep the local copies securely.
6. Check the resulting layout, including hidden files:

   ```text
   website-root/
     yesenterprise-app/
       .env
       .htaccess
       artisan
       app/
       bootstrap/
       config/
       database/
       lang/
       resources/
       routes/
       storage/
       vendor/
     public_html/
       .htaccess
       index.php
       assets/
       build/
       css/
       fonts/
       js/
       licenses/
       media/
       vendor/
       ...public CSS/JavaScript files
   ```

   If File Manager cannot create the private sibling directory, **stop**. Do not
   place this credential-bearing initial release into an unprotected public
   folder. Arrange private directory access, or use the separately verified
   protected Git migration procedure above.

The packaged public entry point already loads the private application from this
layout and sets Laravel's public path correctly. No symlinks or browser-accessible
installer scripts are required. Storage and bootstrap cache directories must be
writable by the hosting PHP account; start with owner-writable 755 directories
and 644 files, `.env` 600. Do not use 777 permissions.

## Database import

1. Open phpMyAdmin for the dedicated database named in the private configuration.
2. Confirm it contains **zero tables**. This import is for a fresh installation,
   not an upgrade or merge into another website's database.
3. Import `yesenterprise-database.sql` from the local release folder.
4. Confirm import succeeds. The database should contain 507 products, one admin
   user, and zero submissions/sessions/jobs before the first website visit.
5. Verify `yesenterprise-app/.env` has the correct hosting database values using
   File Manager's private editor. Do not paste its contents into chat or support
   screenshots.

The production environment has a fresh application key, debug disabled,
HTTPS-only encrypted sessions, indexing enabled and synchronous delivery.
No queue worker or cron is required for current enquiry notifications.
Do not change or regenerate the application key after users begin submitting
information.

## Verify before declaring launch complete

- Enable/confirm HTTPS and Force HTTPS in hPanel. PHP errors must not be displayed.
- Open `/en`, `/gu` and `/hi`; check catalogue, photos, galleries and mobile layout.
- Open `/up`, `/sitemap.xml` and `/robots.txt`. Robots should exclude `/admin` and
  `/private` and point to the HTTPS sitemap. The `.htaccess` explicitly routes
  robots through Laravel even though a static file exists.
- Confirm `/.env`, `/composer.json`, `/storage/logs/laravel.log` and
  `/yesenterprise-app/.env` are unavailable publicly. Do not publish diagnostic
  `phpinfo`, database-import or installation scripts.
- Log in at `/admin` using the production account. Confirm dashboard, editors
  and photo uploads work. New uploads continue to require independent approval.
- Submit one clearly identified test enquiry through Contact with consent.
  Confirm it appears in admin and reaches the configured Gmail inbox.
- Test a fictional career application; verify only an authenticated administrator
  can download its document.

Gmail SMTP credentials are configured, but authentication from the preparation
machine disconnected and was **not verified**. The definitive delivery check
must be performed from the hosting server. If delivery fails, the site preserves
the enquiry with a truthful pending status; inspect private logs and use the
admin retry after fixing SMTP. Do not claim that email succeeded merely because
the enquiry was saved.

The Gmail account is used as both sender and enquiry recipient, as requested.
It uses `smtp.gmail.com` with STARTTLS on port 587 (or implicit TLS on port 465
if selected in the private configuration) and a Google App Password.

## Change to the final domain

1. Attach the final domain to the same website directory and enable its HTTPS.
2. Edit `APP_URL` and `MAIL_EHLO_DOMAIN` in the private `.env`.
3. Keep `SESSION_DOMAIN=null` unless an intentional cross-subdomain policy is
   needed. Users must log in again on the new domain.
4. The release has no cached configuration/routes/views with preparation-machine
   paths. If configuration caching is enabled later, clear/rebuild it when
   changing the domain.
5. Verify canonical URLs, language alternates, sitemap, admin and email delivery.
6. Set up a permanent redirect from the old domain if Hostinger permits it, then
   submit the new sitemap in Google Search Console.

## Backups

Back up the production database, private `.env`/application key, private resumes
and owner-uploaded media before updates. Restrict backup access and keep backups
outside the public webroot. Follow the approved retention policy for submissions.
This first-installation SQL must not be reimported into a populated live database.

## Automated updates without SSH

After the first installation, run the PowerShell script from the repository:

```powershell
# Preview: verifies connections, builds assets and lists changes; no remote writes.
.\scripts\Deploy-Website.ps1

# Deploy files and pending Laravel migrations, then check the live HTTPS site.
.\scripts\Deploy-Website.ps1 -Apply
```

Requirements:

- Python 3.10+, Docker Desktop and Node/npm. Use the existing development
  `yesenterprise-app` Docker image; build it with `docker compose build app`
  if it does not exist. Restore frontend dependencies with `npm ci` in `website`
  if the frontend build reports they are missing.
- The private credentials file has `MYSQL` and `FTP` sections with the same
  `host`/`hostname`, `port`, `database`, `username`, `password` and `directory`
  fields used for the initial package. SMTP/admin sections are not used for updates.
- FTPS must use a certificate-matching hostname and explicit TLS on port 21.
  Credentials and file transfers are encrypted; there is no certificate-bypass
  or plain-FTP option.
- Hostinger Remote MySQL must allow the deploying computer's public IP. Allow
  only that IP, not **Any Host**. The database connection must support TLS with
  a trusted, hostname-matching certificate. Remote MySQL authentication was
  successfully verified during preparation; it may need updating if your IP changes.
- The initial layout remains `yesenterprise-app` beside `public_html`, and the
  FTP account can access both directories. This script updates an existing
  installation, not an empty or differently arranged hosting account.

The script builds the frontend and production Composer dependencies locally.
It compares file hashes and uploads changed code/assets; it reuses live vendor
files when `composer.lock` is unchanged. Existing media files are never overwritten,
and owner uploads are excluded. It does not prune unknown remote files.

The production `.env`, application key, admin account, sessions, resumes and
storage are preserved. No seeder, `migrate:fresh`, database reset or new admin
creation is run. Changes made through admin remain authoritative; editing seed
JSON locally is not an instruction to overwrite the live catalogue.

An Apply deployment:

1. Verifies FTPS and MySQL TLS, migration history and the existing private layout.
2. Saves copies of replaced files in the owner's private local deployment folder.
3. Creates a temporary 503 maintenance page before changing runtime files.
4. Takes a full database backup when migrations are pending; failed backups stop
   deployment before any migration.
5. Uploads changed files using temporary names and rename, with `index.php` last.
6. Runs pending Laravel migrations from the local container against remote MySQL,
   checking that user/product/submission counts did not unexpectedly change.
7. Removes only recognized Laravel config/route caches, records hashes, and
   removes its own maintenance marker.
8. Verifies `/up` and `/en` over HTTPS. Email delivery is not tested automatically.

Run one deployment at a time. Do not edit production source files through File
Manager while an update is running.

Backups and logs are written under a `deployments` subdirectory beside the
private credentials file. Database backups and cache copies can contain sensitive
information: keep them confidential and never upload them to `public_html`.
Temporary local credentials and build containers are cleaned up.

If deployment fails during upload/migration, the script leaves maintenance active
and reports failure. Review the private logs. Restore affected files from
`files-before.zip` if appropriate, then remove **only**
`yesenterprise-app/storage/framework/maintenance.php` through File Manager after
checking the application. Do not delete an unrelated maintenance marker.
Database rollback is deliberately not automatic: restoring a database can lose
live submissions and needs a deliberate recovery decision.

If the script reports that uploads/migrations completed but HTTPS health checks
failed, verify the site immediately; do not assume it is healthy. Deployments
should use backward-compatible migrations. Dependency updates may transfer many
vendor files and keep the site in maintenance longer than ordinary CSS/code changes.

To use another secret file or the final domain:

```powershell
.\scripts\Deploy-Website.ps1 -Apply `
    -SecretsFile "C:\path\to\private\passwords.txt" `
    -Url "https://your-final-domain.example"
```

`-Url` controls post-deployment checks, not production configuration. Update the
private live `.env` and domain/HTTPS settings as described above when changing
domains. The update script never copies a local `.env` over production secrets.
