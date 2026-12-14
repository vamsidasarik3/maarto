# Maarto Module-Wise Deployment & Release Management

## 1. Architecture Overview

Maarto deploys **selective module releases** by assembling an isolated release branch from `main` and merging **only** the approved `feature/<module>` branch—never merging `develop` into `main`.

- **Registry:** `config/deployment-modules.php`
- **CLI Entrypoint:** `./deploy.sh`
- **Modular Scripts:** `scripts/deploy/{common,git-release,backup,remote-deploy,health-check,rollback}.sh`
- **Laravel Commands:** `deploy:modules`, `deploy:migrate-module`, `deploy:health-check`

---

## 2. Branching Strategy

| Branch | Purpose |
|---|---|
| `main` | Production-ready code (protected on GitHub) |
| `develop` | Combined integration/development branch |
| `feature/authentication` | Admin & customer authentication |
| `feature/user-management` | Admin users, RBAC, customer management, settings, logs |
| `feature/notifications` | Notification infrastructure |
| `feature/payment` | Payment gateway (in development) |
| `feature/products` | Product catalog |
| `feature/services` | Service marketplace |
| `feature/orders` | Order management |
| `feature/bookings` | Service bookings |
| `feature/referrals` | Referral program |
| `feature/wallet` | Customer wallet |

---

## 3. Daily Workflow: Deploy Authentication Without Unfinished Payment

1. **Develop modules on their own branches:**
   - Authentication work is committed and pushed to `feature/authentication`.
   - Payment Gateway work continues separately on `feature/payment`.
2. **Preview the Authentication release plan:**
   ```bash
   ./deploy.sh plan authentication
   ```
3. **Deploy only Authentication (Staging -> Auto-Verify -> Production):**
   ```bash
   ./deploy.sh authentication
   ```
   What happens automatically:
   - Verifies clean working tree and fetches `origin`.
   - Creates `release/authentication-<timestamp>` from `origin/main`.
   - Merges **only** `origin/feature/authentication` (never `develop` or `feature/payment`).
   - Runs `php -l` syntax checks and `php artisan test`.
   - Pushes the release branch & tag `v-authentication-<timestamp>` to GitHub.
   - Backs up Staging DB + code + `.env`, deploys to `/var/www/maarto-staging`, runs **only** `authentication` migrations (`deploy:migrate-module`), and runs health checks.
   - Backs up Production DB + code + `.env`, deploys the **exact same validated release** to `/var/www/maarto`, runs **only** `authentication` migrations, and runs health checks.
4. **Payment stays untouched:** Because `feature/payment` was never merged into `release/authentication-*`, Payment code and migrations are completely excluded from Production.

---

## 4. Server Setup (Staging & Production)

On your Linux server (one-time setup):

```bash
sudo mkdir -p /var/www/maarto/{releases,shared/storage/{app/public,framework/{cache,sessions,views},logs},backups/{database,application,config}}
sudo mkdir -p /var/www/maarto-staging/{releases,shared/storage/{app/public,framework/{cache,sessions,views},logs},backups/{database,application,config}}

sudo chown -R deploy:www-data /var/www/maarto /var/www/maarto-staging
sudo chmod -R 775 /var/www/maarto/shared/storage /var/www/maarto-staging/shared/storage
sudo chmod 700 /var/www/maarto/backups /var/www/maarto-staging/backups
```

- Place production `.env` at `/var/www/maarto/shared/.env` (`chmod 600`).
- Place staging `.env` at `/var/www/maarto-staging/shared/.env` (`chmod 600`).
- Point Nginx/Apache `root` / `DocumentRoot` to:
  - Production: `/var/www/maarto/current/public`
  - Staging: `/var/www/maarto-staging/current/public`

---

## 5. GitHub & SSH Setup

1. Generate a dedicated deploy SSH key (`ssh-keygen -t ed25519 -f ~/.ssh/maarto_deploy_ed25519`).
2. Add the public key to `~/.ssh/authorized_keys` for `deploy` on Staging and Production.
3. Populate `~/.ssh/known_hosts` with `ssh-keyscan -H <server-host> >> ~/.ssh/known_hosts`.
4. Copy `config/deploy.env.example` to `config/deploy.env` and set your hosts/URLs.
5. On GitHub, enable **Branch Protection** on `main` (require PRs / disallow force-push).

---

## 6. CLI Reference

```bash
./deploy.sh list                              # List all configured modules
./deploy.sh plan authentication               # Preview branch, dependencies, migrations
./deploy.sh authentication                    # Full pipeline: staging -> production
./deploy.sh authentication --staging-only     # Deploy & validate on staging only
./deploy.sh authentication --production-only  # Promote validated staging release to prod
./deploy.sh rollback production               # Atomic symlink rollback on production
./deploy.sh rollback staging                  # Atomic symlink rollback on staging
./deploy.sh status                            # Show latest release per environment
./deploy.sh logs 100                          # Tail deployment logs
./deploy.sh releases production               # List production release history
```

---

## 7. Database Recovery Procedure (Explicit)

`./deploy.sh rollback` **only** rolls back application code symlinks—it **never** auto-restores a database dump so post-deployment customer/payment transactions are never lost.

To restore a pre-deployment database backup manually:
1. Identify the backup from `./deploy.sh releases production` or `/var/www/maarto/backups/database/`.
2. Enable maintenance mode: `php /var/www/maarto/current/artisan down`
3. Restore the compressed dump:
   ```bash
   gzip -dc /var/www/maarto/backups/database/production-YYYYMMDD-HHMMSS.sql.gz | mysql -u <db_user> -p <db_name>
   ```
4. Bring the app back up: `php /var/www/maarto/current/artisan up`
