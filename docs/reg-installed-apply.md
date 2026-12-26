# REG.RU: installed code-only Apply

> Актуальный статус: Apply #51869084479 успешно установил `30d9aef85a9a9f6aaddf060f6275bc98ae057be1` из Preview #51868332174. Старый кандидат ниже исторический, не использовать его параметры повторно. Упрощение интерфейса — #15. См. [MASTER-PLAN](MASTER-PLAN.md).


This is separate from the bootstrap workflow. **Never invoke bootstrap Apply on
an installed MyVocalDiary.** The installed workflow is manual, main-only,
uses the existing mvd-production environment, mvd-reg-operations concurrency
group, pinned SSH host key, and both existing deployment locks. No MySportDiary
paths, scope or credentials are used.

## First approved candidate

| Field | Value |
|---|---|
| Preview run | 51865062011 |
| Artifact ID | 17879585692 |
| Candidate | f58d26190f35c7d1a912f6b9f37aa391d79206f0 |
| Installed baseline | 655421611d8a1bb2af6fdc6b6da48ae9ff976c77 |
| Artifact ZIP SHA256 | e2aba4bcef044ed385be24744a55e53fdfc4900028386e53181c48623b8db886 |
| Approved SHA256SUMS SHA256 | c60ffe924a423945da6ff1eeba943bc4d82e33a923b81d91953a848986220467 |
| Expected inventory | 27 tables; zero pending migrations; registration disabled |

Preview: https://github.com/NikitinIU5-21/music/actions/runs/51865062011

The artifact expires 2027-01-01 23:35 UTC. Do not repack or regenerate it and
claim it is the approved artifact. After expiry obtain and review a new Preview.
Merge the candidate and this deployment-control change into main preserving
candidate commit ancestry (not squash/rebase). Apply intentionally deploys the
approved ancestor rather than rebuilding the current main checkout; the
candidate predates this workflow. The control scripts come from reviewed main,
not from the old artifact. The workflow is not started by creating this PR.

## Scope and preconditions

Only installed, disabled-registration, 27-table, zero-pending code updates are
supported. Explicit confirmation: `APPLY MYVOCALDIARY CODE ONLY`.
The operator must separately approve any future migration or registration
activation; this workflow cannot perform either. It does not install Composer
dependencies anew or run application maintenance scripts.

Authenticate the successful same-repository Preview workflow run, candidate
SHA, allowed branch, artifact identity and ZIP SHA256. Validate the approved
SHA256SUMS, strict ZIP/tar member allowlist, and each manifest file hash before
SSH. Remotely recheck the package, exact installation marker and six public
hashes, config byte hash and registration-disabled flag, database identity,
27 tables and fully applied migration journal; installed and candidate plans
must match exactly. The database guard uses a read-only transaction; there is
no DDL, DML, migration execution or config update.

Existing Preview has backup_required=true. For this **code-only** update,
retain the previous immutable release and use the existing private backup
directory and verified file-copy helper for the six public bytes and previous
marker. No database snapshot or separate backup service is created because
this path performs no DB data/schema writes. Do not reuse this decision for
migration deployments or enabled registration. The Shared Platform backup
module remains a separate future integration.

## Publication and recovery

Stage the exact files in a new private SHA directory and rehash them before
publication. Verify the old bytes also match the previous release. Prepare
replacement and restoration files on the same filesystem and persist the
previous marker and publication inventory privately before switching anything.
Each public file is replaced by atomic rename; the entire six-file set is not
a globally atomic transaction. Registration stays disabled. Verify exact
HTTPS landing, JS and disabled register response, config digest, and public
hashes; atomically replace installed-release.json last.

Recoverable errors before the marker commit restore only files still matching
the attempted new hashes. Do not overwrite external drift. The old release and
rollback evidence remain in the existing private deployment backup directory.
An abrupt process death can interrupt a multi-file switch (no automatic
recovery). The next run fails closed on public drift, existing stage or marker
mismatch; never retry automatically. Inspect the private update receipt,
previous marker, actual file hashes and installed marker. Manual reconciliation
is required if publication was interrupted or external drift is found. If
failure is reported at COMMITTED, inspect actual marker and hashes before
deciding any recovery. No database restoration is needed for this path.
A future fully atomic release pointer and retention policy are out of scope.

## CI / activation

Python validates synthetic archives (wrong approval, pending migrations,
traversal, symlink, file tamper). PHP fixture tests cover successful code
publication, HTTPS failure rollback, public drift and config guard rollback.
Existing migration CI remains the source of migration journal tests.
Run CI, review and merge before any manual dispatch. This PR authorizes no
production action. Registration remains disabled until separate acceptance.

During preparation the exact ZIP was downloaded read-only and independently validated: both digests matched, its four members and every tar manifest file passed, and the reported baseline contains 27 tables and no pending migrations.
