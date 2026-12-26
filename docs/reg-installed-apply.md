# REG.RU: installed code-only Apply

> Current reviewed Preview: run [#51936488433](https://github.com/NikitinIU5-21/music/actions/runs/51936488433), candidate `938d2d00c0ef87123fdfa8003f6c0a29428b4803`, installed baseline `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`. Preview succeeded; no Apply was run. See [Issue #19](https://github.com/NikitinIU5-21/music/issues/19).

This workflow is separate from bootstrap Apply. **Never invoke bootstrap Apply on an installed MyVocalDiary.** The installed workflow is manual, main-only, uses the existing `mvd-production` environment, `mvd-reg-operations` concurrency group, pinned SSH host key, and both existing deployment locks. No MySportDiary paths, scope or credentials are used.

## Current installed baseline and flags

| Field | Verified Preview result |
|---|---|
| Preview run | 51936488433 |
| Artifact ID | 17907362283 |
| Candidate | 938d2d00c0ef87123fdfa8003f6c0a29428b4803 |
| Installed baseline | 37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a |
| Artifact ZIP SHA256 | 6b0d6c9ef163f8c82e6a96d9eb9a0ad4aa953e559a5c395d1245da5e48db89d7 |
| Tables / pending migrations | 27 / 0 |
| Backend registration | Enabled |
| Live registration UI | Disabled |
| Legal documents published | Yes; four registry documents, version 1.0 |

The legal publication flag is expected to be true: the owner explicitly approved publication, the registry was updated, and subsequent read-only checks returned HTTP OK with matching SHA-256 for `terms`, `privacy`, `personal_data_consent`, and `cookies`. Do not reset this flag or republish the documents as part of code-only Apply. Email/Telegram delivery is a separate capability and is not enabled by this deployment.

The Preview artifact contains exactly four report files: `SHA256SUMS`, `release.json`, `baseline.json`, and `bundle.tar.gz`. The inventory reports six public entrypoint files and their hashes:
`index.php`, `legal.php`, `register.php`, `registration-client.js`, `registration-ui.js`, and `telegram-webhook.php`.
The report's `pending` list is empty and `backup_required` is true. Artifact retention is seven days; obtain a fresh Preview if it expires or any candidate, baseline, or server inventory changes.

## Scope and preconditions

This is a code-only update: no database migrations, schema/data writes, config changes, registration-flag changes, legal-document publication, delivery activation, or account-deletion activation.

Backend registration may be either enabled or disabled. The Apply code validates that `registrationEnabled`, `liveRegistrationUi`, and `legalDocumentsPublished` are booleans, then captures the exact `app-config.php` SHA-256 and rechecks it throughout publication. This allows an already-enabled backend registration state without changing it; configuration drift still fails closed. It does not turn on the live registration UI or delivery.

Authenticate the successful same-repository Preview workflow run, candidate SHA, allowed branch, artifact identity and ZIP SHA256. Validate the approved SHA256SUMS, strict ZIP/tar member allowlist, and each manifest file hash before SSH. Remotely recheck the package, exact installation marker and six public hashes, config byte hash, database identity, 27 tables and fully applied migration journal; installed and candidate plans must match exactly. The database guard uses a read-only transaction; there is no DDL, DML, migration execution or config update.

Existing Preview has `backup_required=true`. For this code-only update, retain the previous immutable release and use the existing private backup directory and verified file-copy helper for the six public bytes and previous marker. No database snapshot or separate backup service is created because this path performs no DB data/schema writes. Do not reuse this decision for migration deployments. The Shared Platform backup module remains a separate future integration.

## Publication and recovery

Stage the exact files in a new private SHA directory and rehash them before publication. Verify the old bytes also match the previous release. Prepare replacement and restoration files on the same filesystem and persist the previous marker and publication inventory privately before switching anything. Each public file is replaced by atomic rename; the entire six-file set is not a globally atomic transaction. Verify exact HTTPS landing, JS and register response, config digest, and public hashes; atomically replace `installed-release.json` last.

Recoverable errors before the marker commit restore only files still matching the attempted new hashes. Do not overwrite external drift. The old release and rollback evidence remain in the existing private deployment backup directory. An abrupt process death can interrupt a multi-file switch (no automatic recovery). The next run fails closed on public drift, existing stage or marker mismatch; never retry automatically. Inspect the private update receipt, previous marker, actual file hashes and installed marker. Manual reconciliation is required if publication was interrupted or external drift is found. If failure is reported at COMMITTED, inspect actual marker and hashes before deciding any recovery. No database restoration is needed for this path.

## CI / activation

PHP fixture tests cover successful code publication, HTTPS failure rollback, public drift, configuration drift rollback, and acceptance of both boolean backend-registration states while rejecting malformed feature flags. Python validates synthetic archives (wrong approval, pending migrations, traversal, symlink, file tamper). Existing migration CI remains the source of migration journal tests.

Run CI, review and merge before any manual dispatch. The workflow requires explicit confirmation `APPLY MYVOCALDIARY CODE ONLY` and an exact Preview artifact digest. This PR authorizes no production action; Apply still requires separate explicit approval.