# AGENTS.md — Data layer (`app/Core/Database`)

## Scope

Entities, relations, migrations, queries. Applies to `app/Core/Database/**` and any `app/Modules/*/Database` or `*/Queries` code touching Cycle ORM. PHP style rules live elsewhere.

## Entities

- Base class: `Cycle\ActiveRecord\ActiveRecord`. Mapping is attributes only (`#[Entity]`, `#[Table]`, `#[Column]`, relation attrs) — no mapping files, no schema arrays.
- Typed public properties with defaults. Nullable column ⇒ nullable property + `= null`.
- `#[Entity(repository: ...)]` when the entity needs a custom repository (`Repositories/UserRepository.php`, `BucketRepository.php`).
- Timestamps via behaviors, never hand-set: `#[Behavior\CreatedAt(field:'createdAt', column:'created_at')]`, `UpdatedAt`, `SoftDelete`.
- Soft delete = `#[Behavior\SoftDelete]` **plus** `use Flute\Core\Database\Scope\SoftDeletes;` — the trait is what hides deleted rows on the root query.
- An entity over the size cap moves accessors into traits under `Database/Concerns/` (`HandlesUserCosmetics`, `HandlesUserPresentation`), never under `Entities/`: every file there is read as an entity class.
- Status columns: `#[Column(type: 'enum(active,disabled,notinstalled)', default: 'notinstalled')]` (see `Entities/Module.php`, `Theme.php`, `NavbarItem.php`, `PromoCode.php`).
- JSON columns: `#[Column(type:'json', nullable:true, typecast:'json')]` — `Typecast/JsonTypecast.php` decodes gracefully (bad JSON ⇒ `[]`). Never `json_decode` in a getter.
- A `json` column is native JSON on MySQL and text on MariaDB: MySQL returns it re-spaced (`{"fee": 0}`) and with its keys reordered. A `LIKE` over such a column leaves room after the colon (`%"key":%"v"%`), and a test compares the decoded value, never the stored string. CI runs on MySQL 8; the local stand is MariaDB.
- Indexes declared on the entity: `#[Table(indexes: [new Index(columns:['login'], unique: true), ...])]`.
- Naming: property `camelCase` ⇒ column `snake_case`; relation property is the plural/singular noun (`$roles`, `$socialNetworks`), not `xxxRelation`.
- Never on an entity: request/session access, container lookups for services, permission checks, HTTP responses, view rendering. Small derived accessors (`getAvatarFrame()`) are fine; business workflows belong in services.

```
❌ #[Column(type:'string')] public $status;                 // untyped, no enum
✅ #[Column(type:'enum(active,disabled)', default:'active')] public string $status = 'active';
❌ public function createdAtNow() { $this->createdAt = new DateTimeImmutable(); }
✅ #[Behavior\CreatedAt(field:'createdAt', column:'created_at')]
```

## Relations

- Declare with `#[BelongsTo]`, `#[HasMany]`, `#[HasOne]`, `#[ManyToMany(target:..., through:...)]`. Give explicit `innerKey`/`outerKey` when two relations point at the same target (`User::$blocksGiven` vs `$blocksReceived`).
- `cascade: true` only for rows owned by the parent (tokens, devices, pivot rows). Never cascade into shared dictionaries (roles catalog, currencies, payment gateways).
- Lazy by default. Eager-load explicitly per query: `load()` = fetch relation data; `with()` = JOIN for filtering/sorting. Filtering on a relation requires `with()`.
- N+1 rule: if the loop after the query touches `$entity->relation`, the query must `load()` it.

```
❌ foreach (rep(User::class)->select()->fetchAll() as $u) { count($u->roles); }
✅ foreach (rep(User::class)->select()->load('roles')->fetchAll() as $u) { count($u->roles); }
❌ ->where('blocksReceived.isActive', true)                 // no join declared
✅ ->with('blocksReceived')->load('roles')->where('blocksReceived.isActive', true)
```

## Migrations

- Generate only: `php flute generate:migration`. It prompts for the target (`[global: storage/migrations]` or a module), compiles the schema from entity attributes, diffs it against the live DB, and writes `up()`/`down()`. Reports "no changes" when in sync. Without a prompt: `--global` or `--module=<Name>`. There is no default — an empty answer (or a piped run with neither option) fails and writes nothing. `--global` carries only tables of entities outside `app/Modules` (module drift is left to the module); `--module=<Name>` carries only that module's tables and works for a module that is **not installed** here (its entity directory is added to the schema for the run).
- Locations: core ⇒ `app/Core/Database/Migrations/` (`CoreMigrations::DIR`, swapped whole by an engine update); the site's own ⇒ `storage/migrations/` (`CoreMigrations::SITE_DIR`, `--global` output), read together with the core directory; the install baseline ⇒ the untracked `storage/app/baseline-migrations/` (site data, outside every swapped dir, read by no later run); module ⇒ `app/Modules/<Name>/database/migrations/` (resolved by `MigrationLocator`).
- A core migration generated with `--global` lands in `storage/migrations/`: move it to `app/Core/Database/Migrations/` before committing, or no release ships it (`CoreMigrationNamesTest` fails on a tracked file there). A core file name never changes once released: the migrations table keys on the name and its timestamp, a renamed file runs again.
- Filename is generated — do not rename: `20260803.170000_0_0_default_create_ai_schedules.php`.
- The generator writes every difference it finds, including drift in tables you did not touch (`json` ↔ `longText` on about twenty tables, a `studio_comments` foreign key). Keep only your tables in the file. Only when the generated name was taken from such a drifted table, name the file and its class after your own change, keeping the timestamp prefix (`20261009.140131_0_0_default_change_money_columns_to_decimal.php`).
- Never hand-write schema DDL, never edit an applied migration, never change a column by editing an old file. Add a new migration.
- **An update ships a migration for every entity change.** A new copy of a module is put in place inside the request that may already have loaded its old entity classes, and reflection keeps reading those. `ModuleMigrator::carryMigrations()` notes such a module and `apply()` then runs its shipped migrations only: an entity diff read from the old classes would write a migration that takes back what the release changed (a column widened to `text` came back as `varchar`). `apply()` also drops the opcode cache of the entity files before a diff.
- **A module migration touches only the module's tables.** Module install/update (`ModuleMigrator::apply()` → `EntityMigrationGenerator`) and `generate:migration` with a module target pass `scopeDirs` to `generateMigrationDiff()`: the whole schema still compiles (relations to core entities), but `Support/ScopeMigrationTables` marks every entity outside the module dirs read-only, so core drift is logged as a `database` warning and never written or applied. Core drift is fixed only by a global `generate:migration`.
- **A json column on MariaDB is not a diff.** MariaDB keeps `json` as `longtext` and reports it so; `Support\KeepStoredJson` runs right before `GenerateMigrations` and declares such a column the way the database holds it, so a module install or `generate:migration` no longer writes a migration that only alters the same json columns again. Any other change of the column still reaches the migration.
- **Tables are utf8mb4 whatever the database default is.** A hosting often creates the database as latin1; `Support\TableCharset::repair()` changes that default before the installer builds tables, and a migration converts the prefixed tables of older sites.
- **No auto-DDL at boot.** Cycle's `SyncTables` was removed (`Concerns/HandlesSchemaCompilation.php`, `EntityMigrationGenerator.php`). A new entity without a generated+applied migration silently no-ops: inserts go nowhere and reads return empty, with no error.
- Both directions must work: every `up()` needs a real `down()`. Verify with `php flute migrate` then `php flute migrate:rollback`. `runMigrations()` undoes the migrations a failed batch applied through their `down()` (MySQL commits DDL, the transaction does not); an empty `down()` means nothing to undo and the row stays. The migration that failed inside `up()` is never recorded, yet on MySQL the DDL it ran stays: `ModuleMigrator::apply()` reports that as `ModuleUpdateNotUndoneException`. An engine update refuses a package whose new migration declares no `down()`.
- Apply/inspect: `php flute migrate`, `migrate:status`, `migrate:rollback`.
- Data backfills: separate migration from the schema change; idempotent; no entity/ORM calls inside — use the DBAL query builder against explicit column names.
- Seed data (permissions, navbar, RBAC) belongs in `Database/Seeders/*` + `php flute db:seed`, not in migrations.

- The module list a schema is built from: the cache (`flute.modules.alldb`), and when a build finds it empty, the `modules` table — in a web request too (`HandlesEntityDirs::getInstalledModuleKeys($compiling)`). A per-request load of the stored schema never asks the database. Before this a web build after `cache:clear` stored a schema without module entities ("Undefined schema" until a CLI rebuild); `tests/Integration/Core/SchemaModuleDirsWebCompileTest`.
- The ORM schema compile (`compileSchema()`) never reads the table structure: it builds through `Support/DeclaredSchemaDatabases` (`Driver::withoutSchemaIntrospection()` of the vendored Cycle fork), because `ResetTables` discards it anyway — a full install saved ~2000 queries on the first request after a schema reset; the result is identical (`tests/Integration/Core/DeclaredSchemaCompileTest`). Migration diffs (`GeneratesMigrationDiff`) build their own `Registry` on the live databases and must keep reading the structure.
- The compiled schema is two files: `storage/app/orm_schema.php` (the array, source of truth; the directory is `DatabaseConnection::schemaDirectory()` — `ORM_SCHEMA_DIRECTORY` overrides it, a test run sets it to its own) and `orm_schema.state.php` (the `Cycle\ORM\Schema` built from it, restored without loading every entity class). The second is rebuilt when missing, older, or built from another array file: it carries the stamp (`mtime:size:inode`) of the array it was read from, so a state written by a request that had read the array just before a recompile replaced it is not served (that was the "Undefined schema <new entity>" cured by `touch storage/app/orm_schema.php` — no longer needed); before rebuilding, the array file is dropped from this process's opcache. Whatever rewrites the first unlinks the second. A schema with entity inheritance is never restored (the state file returns `false`). A build that lacks roles the stored schema has (another module set on shared `storage/`, a stale copy of the code) never drops them: the stored roles are kept, and only an entity whose file is newer than `orm_schema.php` is taken from the build (`overlayEditedEntities()`), so an edited column lands without hand-editing the file.

## Queries

- A query lives in a repository (`app/Core/Database/Repositories`) or a read-model query class (`app/Core/Modules/Admin/Packages/*/Queries/*ListQuery.php`). Screens/pages/controllers declare and render — they do not build selects.
- Reuse the canonical query instead of re-deriving a predicate (`UserRepository::blockedUsersQuery()`).
- Pagination is mandatory for lists: `count()` for the total, then `orderBy()->limit()->offset()` from the parsed `TableState`.
- Whitelist sort and filter fields — map public key ⇒ entity field, fall back to a default; never pass request input into `orderBy()`.
- Direction must be normalized to `ASC`/`DESC`, never interpolated.
- Search: parameterized `where('name','like',$like)` in a closure group; no string concatenation into SQL.
- Raw SQL only through `db()`/`dbal()` with bound parameters, and only when the ORM and the query builder genuinely cannot express it. No backticks or `DELETE … LIMIT`: the installer offers PostgreSQL — quote identifiers with `getDriver()->getQueryCompiler()->quoteIdentifier()`.
- Adding a filterable/sortable column ⇒ add the matching `#[Table(indexes:)]` entry and generate a migration in the same change.

```
❌ ->orderBy($request->input('sort'), $request->input('dir'))
✅ $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt'; $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';
❌ ->where('name like "%'.$q.'%"')
✅ ->where(fn($qb) => $qb->where('name','like',$like)->orWhere('key','like',$like))
```

## Scoping traps

- `rep(User::class)->select()` is overridden: it applies the soft-delete scope **and** `where('isTemporary', false)`. Temporary users are invisible in every repository list.
- `User::findByPK()` / `User::findAll()` / `User::query()` (ActiveRecord statics) go through the `SoftDeletes` trait only — they **do** return temporary users. Same id, different visibility depending on entry point.
- Escape hatches: `rep(User::class)->withTrashed()` (no soft-delete scope, no `isTemporary` filter), `User::withTrashed()`, `User::onlyTrashed()`.
- Cycle's root loader does not mount the source scope automatically — an entity with `#[Behavior\SoftDelete]` but without the `SoftDeletes` trait leaks deleted rows into lists and counts.
- Soft-delete scope stores the entity *field* (`deletedAt`), not the column — filter with `deletedAt`, not `deleted_at`.
- Counting a paginated list: `count()` on a query carrying `with()` joins can inflate the total — count on the un-joined build or use distinct.

## Transactions and integrity

- Every `save()` / `saveOrFail()` of the process shares one entity manager (`Cycle\ActiveRecord\Facade`). It is `Support\RecoveringEntityManager`, installed by `DatabaseConnection::ormIntoContainer()`: when a save fails and the rollback to its savepoint fails too (a deadlock already ended the transaction), the unit of work is dropped, so the next save is not refused with "Can't schedule entity storing. Transaction began." — no caller resets it by hand (`tests/Integration/Core/EntityManagerRecoveryTest`). `save()` answers a refused write with `false`; the manager logs the reason to the `database` channel. Where the id or the row is used right after, call `saveOrFail()`.
- Persist via `transaction($entity)->run()` / `transaction($entities, 'delete')->run()`; `ActiveRecord::transact(fn() => ...)` for a multi-entity unit of work.
- Writers that can meet (two buyers, two game servers posting at once): `Support\Deadlocks::retried(fn() => …, attempts: 4)` runs the work in a transaction and again when the database turned it away — MySQL codes 1213 (deadlock), 1205 (lock wait), 1020 (row changed since read), 1305 (savepoint gone with the deadlocked transaction), read from the driver's `errorInfo`, never from the message. Inside an outer transaction it runs once (only the outermost can start over). `Deadlocks::again(fn() => …)` is the same retry without the transaction around it — for one autocommitted statement or work that opens its own transaction. The work holds nothing it cannot repeat (mail, HTTP). One helper for core and modules — no module-local copies (`tests/Unit/Core/Database/DeadlocksTest.php`).
- Must be atomic: balance/currency changes plus their `BalanceHistory`/invoice row; promo code redemption plus usage row; bulk role/permission mutations; anything writing 2+ tables that must agree.
- Never save entity A, then entity B, outside one transaction when B records the fact that A changed.
- Prefer DB constraints over application checks: unique indexes for uniqueness (`login`, `email`, `uri`), NOT NULL for required columns, FKs for ownership. Application checks race; indexes do not.
- Money is never a float column: amounts `decimal(10,2)`, exchange rates `decimal(18,8)`, percents `decimal(5,2)`. The property stays `float`; arithmetic goes through `Payments\Services\Minor` (`app/Core/Modules/Payments/Services/AGENTS.md`). Changing a column's type converts live values — count what the conversion changes first, and stop the migration on a value the new type cannot hold (`app/Core/Database/Migrations/20261009.140131_*`).

## Checklist

- [ ] Entity change ⇒ `php flute generate:migration` run, migration file committed, `migrate` + `migrate:rollback` verified.
- [ ] New filter/sort column ⇒ index declared in `#[Table(indexes:)]` and included in that migration.
- [ ] Every relation touched after fetch is `load()`ed; relation filters use `with()`.
- [ ] List query paginated, sort/filter whitelisted, no request input reaching SQL.
- [ ] Multi-table writes wrapped in one transaction.
- [ ] New table with a column naming a user ⇒ decided in `Privacy\Jobs\EraseUserDataJob` (`PII_TABLES` = rows deleted, `DETACHED` = row kept and the column nulled; a NOT NULL reference stays on the scrubbed user shell) and, when the person is entitled to the rows, exported by `Privacy\Support\TableSections`; guarded by `PrivacyCoreTablesIntegrationTest`.
- [ ] Scope entry point deliberate: repository `select()` vs ActiveRecord static (temporary/trashed rows).
- [ ] Any durable fact that contradicts this file corrected here in the same change.
