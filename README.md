# TuneUp

A work-order management system for an auto repair shop.

Shop staff log in to track customers, their automobiles, and the work being done on them. Each **work order** belongs to a customer and a vehicle, holds line items for **parts** (price + margin × quantity) and **labor**, accepts free-form **notes**, and moves through four stages: `Created → In Progress → Completed → Paid`. Totals roll up automatically using a configurable sales tax rate, and finished orders can be exported as PDF for the customer.

Access is role-based: `employee`, `shopManager`, and `admin`, with granular permissions (create orders, change stage, edit own notes, etc.) enforced per action.

This is the Laravel rewrite of the original Yii 2 application kept at [`../TuneUp`](../TuneUp).

## Migrating from the Yii version

The legacy app stores its data in MariaDB. The Laravel app can pull users, roles, permissions, and shop data directly out of that database so existing records carry over during the cutover.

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

3. **Run the Laravel migrations** (creates the spatie permission tables, the Yii user fields, the `yii_imports` mapping table, and the shop tables):

   ```bash
   php artisan migrate
   ```

4. **Import users, RBAC, and shop data:**

   ```bash
   php artisan tuneup:import --dry-run   # preview
   php artisan tuneup:import             # commit
   ```

   Use `--users-only` or `--shop-only` to run a single section.

   What the command does:
   - **Users.** Copies every row from Yii's `user` table. Password hashes are copied verbatim — `Hash::check()` verifies them at login regardless of bcrypt cost mismatch. Emails are synthesized as `{username}@tuneup.local` (override with `--email-domain=example.com`).
   - **RBAC.** Recreates Yii's `auth_item` / `auth_item_child` graph as flat spatie roles and permissions. Role inheritance is flattened, so `admin` gets every permission explicitly. Permissions tied to Yii rule classes (`changeStage`, `deleteOwnNote`, `editOwnNote`, `editOwnUser`) are imported but ownership checks are not yet enforced — those Policies are still TODO.
   - **Shop data.** Imports `quantity_type`, `customer`, `automobile`, `owns` (→ `customer_automobile` pivot), `order`, `part`, `labor`, `note` in dependency order. Stage ints map to the `OrderStage` enum (1=Created, 2=In Progress, 3=Completed, 4=Paid). The `tax` column is renamed to `tax_rate` (decimal(5,4)).
   - **Mapping.** Every imported row records a `(entity, yii_id, laravel_id)` row in `yii_imports`. That table is what makes the importer **idempotent** — re-runs upsert by legacy id instead of duplicating — and what translates foreign-key references like `note.created_by` → Laravel `users.id`.

5. **Finalize the cutover** once you're satisfied the data matches:

   ```bash
   php artisan tuneup:finalize           # truncate yii_imports
   php artisan tuneup:finalize --drop    # truncate AND drop the mapping table
   ```

   After `--drop` the production schema has no Yii-specific columns or tables left.

Required PHP CLI extensions for the import: `pdo_mysql` (legacy source) and whichever driver matches your Laravel DB.
