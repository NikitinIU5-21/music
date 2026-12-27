# Maintenance Gate — isolated integration candidate

Test branch only, not a deployable release. Runtime requires explicit `maintenanceGateRoot`: private, canonical, mode 0700, stable across releases and outside backup/restore paths. Missing, invalid, busy or closed gate denies DB admission. No automatic provisioning or authorization is available to HTTP/worker runtime.

Covered: register.php (all actions before session and PDO), legal.php, telegram-webhook.php, pending account cleanup, approved legal publication, and synthetic notification claim. index.php only renders static HTML and does not access the database. Existing exit-based HTTP responses keep the PHP-held lease until request shutdown; no background tasks are permitted to continue beyond admission.

CI explicitly provisions a synthetic gate and verifies opening; verifies missing-root denial, executes isolated DDL followed by simulated interruption, verifies HTTP GET/POST/legal/webhook and CLI cleanup denial, explicitly recovers, rejects a failed verification, verifies no fixture table and unchanged account count, then reopens and runs the existing full HTTPS lifecycle. No live database, files, release or flags are changed.

The isolated migration executor now requires an explicit approved plan digest and a Maintenance Gate operation. CI verifies the exact candidate has the same 17 migration hashes as the committed dependency before using it. Ordering: shared/exclusive filesystem gate first, then MySQL advisory lock; contention rejects without DDL. Each completed, failed or no-op operation stays closed until a separate verification. The fixture checks the 27-table inventory and exact applied journal, with explicit recovery of corrupted synthetic journal entries. This is not a production migration or restore implementation; the installed Code-only Apply stays unchanged.

Still required before any deployment: inventory all operational DB entrypoints (backup, legal bootstrap, installed preview/apply, initial migration and restore), approval binding and order with existing deployment lock, private REG.RU gate root and filesystem/permissions/concurrency validation, final dependency lock and normal CI installation after platform merge. Do not deploy this test branch or merge it as-is. Related: Shared Platform #170 / #171.


## Bootstrap Apply integration checkpoint (2026-12-27)

The test branch now wraps the actual Bootstrap Apply path in the filesystem Gate:
- The private maintenance-gate directory is created under the canonical mode-0700 application-private root, outside release and web roots. The runtime config receives this exact root.
- First installation explicitly provisions a closed gate and reopens the initialization operation only after the clean Bootstrap baseline is rechecked. An incomplete existing gate is rejected; an interrupted closed operation is never auto-recovered.
- The approved Bootstrap operation ID is deterministically bound to the reviewed target SHA and Preview digest. The authorizer is scoped to the exact initialization/apply/recovery/reopen actions for that operation. HTTP/worker runtime has no maintenance authorization.
- Lock order is now application Gate (exclusive) → filesystem deployment lock → MySQL GET_LOCK. The complete DDL, migration journal, legal registry/files, runtime configuration and public publication execute while admission is closed.
- The Apply no longer runs DB-backed HTTP smoke checks while the Gate is closed. It verifies the local schema/journal, legal registry/files, runtime flags, installed marker and public file hashes before reopening. HTTP smoke checks run only after reopening; if they fail, a separate approved operation closes the Gate again and the Apply fails.
- reg-bootstrap-gate-test.php tests initial provisioning, runtime admission, interrupted DDL, refusal to auto-reopen on re-entry, explicit recovery, verified reopening and fail-closed behavior when the state file is missing.

CI evidence on candidate commit a132ad6baf059298553410295c276ce013ea8910: REG deployment checks passed, PHP MySQL smoke passed, and REG migration integration passed. Logs explicitly show BOOTSTRAP_MAINTENANCE_GATE_TEST_OK and MIGRATION_TEST_OK after installing exact Shared Platform PR #171 commit 67269dc in the isolated CI workspace. The normal Composer dependency lock is unchanged; this is not a production dependency release.

### Remaining before any deployment

- Bootstrap Preview and Installed Preview still need shared Gate leases when a Gate already exists, so their read-only inventory cannot observe an in-progress DDL window.
- Define and test the operator-facing explicit recovery workflow for an interrupted Bootstrap Apply; no automatic recovery is permitted.
- Verify shared/exclusive filesystem locking, file identity, permissions and process-crash behavior on REG.RU across PHP-FPM and CLI. Synthetic CI does not establish host behavior.
- Merge/release the platform dependency only after PR #171 and Issue #170 gates are accepted; then update the normal Composer lock and run the complete release CI against that immutable release.
- There is still no production restore/cutover path. Do not describe the isolated Shared Platform restore test as REG.RU restore support.

The branch remains test-only. No REG.RU SSH, live database, production filesystem, Apply, migration or deployment was performed.


## Preview and code-only Apply admission checkpoint (2026-12-27)

- Bootstrap Preview now runs without a Gate only for the pre-install state where the private gate root does not yet exist. If the root exists, it acquires a shared lease before opening the database connection; a closed, incomplete or unsafe gate denies Preview.
- Installed Preview now loads the generated runtime configuration and acquires RuntimeAdmission's shared lease before opening its database connection and reading schema/journal inventory.
- Installed Code-only Apply now also acquires a shared lease before the existing filesystem deployment lock and MySQL advisory lock. It remains code-only, rejects pending migrations, and never provisions, recovers or reopens the Gate. Both deployment paths use the same lock order: Gate first, then deployment lock, then MySQL lock.
- CI regression tests assert Installed Preview/Apply use the runtime configuration and acquire the Gate before the deployment lock. The Bootstrap Gate fixture also verifies pre-install Preview, open-gate Preview, closed-gate denial and explicit-recovery admission.

CI evidence on branch head 7fc2ab73dfa0b55a4d53285adb2d477b5d8339cd: REG deployment checks, REG migration integration and PHP MySQL smoke all passed. The migration integration log includes BOOTSTRAP_MAINTENANCE_GATE_TEST_OK and MIGRATION_TEST_OK. The exact platform PR #171 commit is installed only in the isolated CI workspace; the normal Composer lock remains unchanged.


## Final read-only preflight admission checkpoint (2026-12-27)

The remote REG preflight now also takes a shared Gate lease around its database identity and table-count inventory whenever the private Gate root exists. Before first-install provisioning, the absent root preserves the existing read-only preflight behavior. The Gate is acquired before the PDO connection; unsafe, incomplete or closed roots fail closed.

Passing CI on candidate commit 24ffb996802af4d502741292d05ee5df0bd08dac: REG deployment checks, REG migration integration and PHP MySQL smoke. Logs show PHP syntax validation for reg-preflight.php and both BOOTSTRAP_MAINTENANCE_GATE_TEST_OK and MIGRATION_TEST_OK.
