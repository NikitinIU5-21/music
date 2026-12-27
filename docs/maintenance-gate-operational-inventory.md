# Maintenance Gate operational entrypoint inventory

Audit of `test/shared-platform-maintenance-integration` at `6c498ef7552e944f09e8ef56a0db3dde508e0bf7`. This is a source inventory only; no REG.RU SSH session, filesystem probe, database connection, deployment or restore was performed.

## Current database entrypoints

| Entry point | Database effect | Existing protection | Gate status |
|---|---|---|---|
| `register.php` | Registration, login, account/session and profile operations | `RuntimeAdmission::withRuntime` in the test branch | Shared runtime lease covered by CI |
| `legal.php` | Reads published legal documents from DB | `RuntimeAdmission::withRuntime` in the test branch | Shared runtime lease covered by CI |
| `telegram-webhook.php` | Telegram link/contact proof updates | `RuntimeAdmission::withRuntime` in the test branch | Shared runtime lease covered by CI |
| Pending-account cleanup CLI | Deletes expired provisional accounts | `RuntimeAdmission::withRuntime` in the test branch | Shared runtime lease covered by CI |
| Approved legal publication | Writes legal registry during Bootstrap Apply | Runs inside deployment lock | Not yet Gate-wrapped |
| `migrateBootstrap()` | Creates journal and executes the 17 approved MySQL DDL migrations | MySQL deployment advisory lock and exact Preview migration plan | Synthetic fixture executor is Gate-wrapped; production Bootstrap Apply is not |
| Installed Preview | Read-only installed files, schema and migration-journal inventory | GitHub workflow concurrency; remote read-only operation | Must take a shared Gate lease so it cannot inspect a partially changed schema |
| Installed Apply | Code-only publication; requires no pending migrations and rejects changed DB inventory | GitHub workflow concurrency, local `flock`, MySQL deployment advisory lock, repeated read-only inventory checks | Does not run DDL; keep its established contract. It should not provision or reopen the Gate |
| Bootstrap Preview | Read-only empty-schema and filesystem checks | GitHub workflow concurrency; remote read-only operation | Must take a shared Gate lease if Gate already exists; first-install state is separately handled |
| Bootstrap Apply | Initial legal writes, migration journal and schema DDL, publication | Preview digest, explicit confirmation, GitHub workflow concurrency, deployment `flock` and MySQL `GET_LOCK` | Critical production path still needs Gate integration |
| Bootstrap file backup | Copies public bootstrap files and records an empty-schema baseline; it is not a full database backup | Called by approved bootstrap orchestration; deployment lock | No restore/cutover path exists here; keep backup within the same maintenance operation if it is part of DDL Apply |
| Restore/cutover | No production restore entrypoint found in this repository | None | Do not claim restore is Gate-protected; isolated restore tests in Shared Platform are synthetic only |

## Required integration sequence

1. **Bootstrap Apply is the only current production DDL path.** Wrap the whole approved maintenance window in the Gate, including legal registry writes, schema migrations, journal verification and any associated backup/publication work that can expose the new application.
2. **Acquire locks in one documented order:** application-wide exclusive Gate first, then the existing filesystem deployment lock, then MySQL `GET_LOCK`. Release in reverse order. No path may acquire the deployment lock and then wait for the Gate.
3. Bind Gate authorization to the exact approved Preview digest, reviewed target SHA, baseline, application ID, operation ID and explicit Apply confirmation. A digest by itself is not authorization. Runtime and workers must never receive provision/recover/reopen authority.
4. Provision the private Gate control directory once, outside the web root, release trees and backup/restore replacement paths. The current Bootstrap runtime config template does **not** yet include `maintenanceGateRoot`; runtime admission therefore is not production-ready until this is supplied and the private directory is verified on the host.
5. The first-install flow must not publish an open runtime before schema, legal data, installed marker and HTTP smoke checks are consistent. Split pre-open DB/filesystem checks from post-open public HTTP smoke checks; do not make a DB-backed HTTP probe while the Gate is intentionally closed.
6. Installed Preview should take a shared Gate lease around its read-only DB inventory. Installed Code-only Apply remains code-only and must continue to reject any pending migrations; it must not become an alternate DDL path.
7. No full production database backup/restore/cutover implementation is present. Design and test that as a separate consumer workflow before enabling restore on REG.RU.

## Host validation still required

- Verify that REG.RU's actual PHP runtime and CLI processes see the same local filesystem inode and that `flock` exclusion works across PHP-FPM/CLI processes.
- Create and validate a dedicated canonical mode-0700 directory under the private application root; control files must be regular single-link mode-0600 files and excluded from backup restore sets.
- Test simultaneous web requests, Telegram webhook, scheduled cleanup and deployment processes while an exclusive operation is held.
- Test forced process termination and host restart semantics on the actual host. CI process-crash tests do not establish REG.RU filesystem durability.
- Validate a complete isolated database restore and a separately approved production cutover plan before any restore operation.

## Decision

The synthetic Gate and migration CI passing does not authorize deployment. Keep the test branch and production untouched until Bootstrap Apply, Preview admission, host locking and authorization are integrated and verified. Do not merge this test branch as-is.


## Follow-up implementation status (2026-12-27)

The Bootstrap Apply row above is superseded for the test branch: the actual Apply entrypoint now acquires the application-wide exclusive Gate before the deployment filesystem lock and MySQL advisory lock. It performs the approved DDL, journal, legal publication and file publication under that exclusive lease. It reopens only after local DB/schema, legal registry/files, runtime configuration, installed marker and public file hashes pass verification; DB-backed HTTP smoke runs after reopening. If HTTP smoke fails, the Apply attempts a separate approved close operation and leaves admission closed. The runtime config now points to the private gate root.

Isolated evidence on candidate commit a132ad6baf059298553410295c276ce013ea8910: REG deployment checks, PHP MySQL smoke and REG migration integration passed. The migration job installed Shared Platform PR #171 at exact commit 67269dcad1e7e0131aa0db08d836425306ec63f0 only in its temporary CI workspace and reported BOOTSTRAP_MAINTENANCE_GATE_TEST_OK plus MIGRATION_TEST_OK.

Still open: Bootstrap Preview and Installed Preview shared admission; an operator-facing explicit recovery workflow; real REG.RU cross-process filesystem/lock validation; promotion of the dependency after the platform PR is accepted and released; and any real restore/cutover path. The current branch is not production-ready and has not been deployed.


### Preview / code-only deployment follow-up

Bootstrap Preview now takes a shared lease before connecting to MySQL whenever the private Gate root exists; before first provisioning only, it may perform the read-only empty-schema Preview without a Gate. Installed Preview reads app-config-runtime.php and holds the shared lease for its entire inventory. Installed Code-only Apply likewise holds a shared lease before acquiring the existing deployment locks, so it cannot overlap an exclusive Bootstrap DDL operation. It still cannot run migrations or reopen the Gate.

The CI test branch verifies these call paths and the Bootstrap Preview open/closed behavior. Current passing candidate head: 7fc2ab73dfa0b55a4d53285adb2d477b5d8339cd (REG deployment checks, REG migration integration and PHP MySQL smoke). No production deployment has been run.


### REG preflight follow-up

The remote preflight's database identity/table-count read now uses a shared Gate lease whenever the private Gate root exists, and obtains that lease before opening the PDO connection. The no-Gate path is retained only for first-install preflight before Bootstrap provisions the Gate. Unsafe/incomplete/closed Gate state denies the inventory.

Latest code candidate with passing REG deployment checks, REG migration integration and PHP MySQL smoke: 24ffb996802af4d502741292d05ee5df0bd08dac. The branch remains test-only and dependency-blocked on Shared Platform PR #171.
