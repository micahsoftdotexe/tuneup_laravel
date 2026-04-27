# TuneUp

A work-order management system for an auto repair shop.

Shop staff log in to track customers, their automobiles, and the work being done on them. Each **work order** belongs to a customer and a vehicle, holds line items for **parts** (price + margin × quantity) and **labor**, accepts free-form **notes**, and moves through four stages: `Created → In Progress → Completed → Paid`. Totals roll up automatically using a configurable sales tax rate, and finished orders can be exported as PDF for the customer.

Access is role-based: `employee`, `shopManager`, and `admin`, with granular permissions (create orders, change stage, edit own notes, etc.) enforced per action.

This is the Laravel rewrite of the original Yii 2 application kept at [`../TuneUp`](../TuneUp).

## Migrating from the Yii version

The legacy app stores its data in MariaDB. The Laravel app can pull users, roles, and permissions directly out of that database so existing staff keep their credentials during the cutover.

1. **Start the legacy database.** From the repo root, the bundled `docker-compose.yml` boots a MySQL 8 container seeded with `datadump.sql`:

   ```bash
   docker compose up -d mysql
   ```

2. **Point the Laravel app at it** by setting the `YII_DB_*` keys in `.env`:

   ```env
   YII_DB_HOST=127.0.0.1
   YII_DB_PORT=3306
   YII_DB_DATABASE=tune_up_dev
   YII_DB_USERNAME=mysql
   YII_DB_PASSWORD=mysql
   ```

3. **Run the Laravel migrations** (creates the spatie permission tables and adds the Yii user fields):

   ```bash
   php artisan migrate
   ```

4. **Import users, roles, and permissions:**

   ```bash
   php artisan tuneup:import-users --dry-run   # preview
   php artisan tuneup:import-users             # commit
   ```

   What the command does:
   - Copies every row from Yii's `user` table. Password hashes are copied verbatim — `Hash::check()` verifies them at login regardless of bcrypt cost mismatch.
   - Synthesizes emails as `{username}@tuneup.local` (override with `--email-domain=example.com`). Login is email-based via Fortify; users can update their address later.
   - Recreates Yii's `auth_item` / `auth_item_child` graph as flat spatie roles and permissions. Role inheritance is flattened, so `admin` gets every permission explicitly.
   - Re-running it updates existing users matched by `username` instead of duplicating — safe to run repeatedly.

   Permissions tied to Yii rule classes (`changeStage`, `deleteOwnNote`, `editOwnNote`, `editOwnUser`) are imported, but ownership checks are not yet enforced — those Policies are still TODO.

Required PHP CLI extensions for the import: `pdo_mysql` (legacy source) and whichever driver matches your Laravel DB.
