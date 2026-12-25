# REG.RU delivery — MyVocalDiary

Issue #8. Separate MyVocalDiary infrastructure; never target MySportDiary paths.
Apply supports BOOTSTRAP only. For read-only Preview of an existing installation, enter the candidate branch HEAD in reviewed_sha and the current installed-release.json target in baseline. The initial default is 655421611d8a1bb2af6fdc6b6da48ae9ff976c77. Verify it before each run. Preview checks the six public hashes against the marker and compares migration history with the candidate. Review pending IDs in the summary. The installed artifact cannot authorize bootstrap Apply. The original empty-schema receipt is not a current database backup. For first installation only, explicitly enter BOOTSTRAP. Registration must remain disabled on the public server until legal and delivery gates are reviewed. Preview means **read-only deployment evidence**, not a public test registration environment.

## Verified earlier milestones

- Commit `b9c1fb384e5986716d6a36c32bb297dcff5fc1af`: migration integration run 51845719195, PHP MySQL smoke 51845719219, deployment checks 51845719173 all successful. Fixture bootstrap applies 17 migrations, repeat applies zero, failed or changed journal blocks execution.
- Composer lock committed at e4ae2618; migration CI 51846023860 and smoke 51846023848 succeeded. Shared Platform pinned to `9ab00424b1ef673dda463e00a9051fa6bfdcdf17`.
- Integration tests now cover deterministic file manifest, package round-trip, tamper detection and the public allowlist. Check latest PR CI before merging; earlier results do not certify the current commit.

## Server and GitHub setup

Server paths (verified during initial manual setup):
- Home: `/var/www/u3753675/data`.
- Public: `~/www/myvocaldiary.ru`; original index.html is preserved before switching.
- Private: `~/myvocaldiary-private` mode 0700, app-config.php mode 0600.
- PHP CLI: `/opt/php/8.4/bin/php`, web PHP 8.4.29; verify both at preflight.
- Database `u3753675_myvocaldiary`, originally empty. A nonempty DB or installed marker blocks BOOTSTRAP.
- Initial preview checkout and vendor under `~/myvocaldiary-private/preview` are used for read-only baseline inventory.

Set dedicated repository Actions secrets: MVD_SSH_HOST, MVD_SSH_PORT, MVD_SSH_USER (u3753675), MVD_SSH_KEY (private deploy key), MVD_SSH_KNOWN_HOSTS (verified full host-key entry, including port notation if nondefault). Independently verify fingerprint against hosting support or a trusted existing connection; do not accept arbitrary ssh-keyscan output. Do not copy private keys into issues, logs or chat. Configure GitHub environment `mvd-production` with deployment restricted to main and required reviewer where the repository plan supports this feature. Environment protection is an external setup gate; workflow input confirmation is not a substitute. The SSH identity is a shared hosting account; the scripts strictly restrict targets to MyVocalDiary, but this is not OS-level separation.

## Execution

1. Merge registration PR and reviewed CI/CD PR in dependency order. Confirm the full SHA of main passed all relevant CI checks.
2. Run **REG.RU Preflight** from main and review results.
3. Run **REG.RU Deploy Preview** from main with that exact SHA. Composer installs from lock. The workflow records release.json (file SHA256s and migration hashes), baseline.json (public file hashes and empty database), bundle.tar.gz (exact approved files), and SHA256SUMS. Source checkout metadata is excluded. No site or DB changes are performed. Artifact retention: seven days. Record run ID and the SHA256 of SHA256SUMS from the job summary.
4. Only after explicit user approval, run **REG.RU Deploy Apply (bootstrap)** on the same main SHA with the successful Preview run ID, digest, and confirmation `APPLY MYVOCALDIARY BOOTSTRAP`. Apply verifies provenance via GitHub API and uses the exact archive from Preview, never a new Composer resolution.
5. The remote script verifies the digest again, extracts into a private temporary directory, validates manifest/baseline and takes filesystem + MySQL named locks. Stages an immutable private release, backs up public files and records the empty database baseline. It applies the 17 reviewed migrations using a persistent journal.
6. Only approved PHP wrappers and two JS files enter the public directory; configuration and application code stay private. Existing destination files cause refusal. Original index.html is moved into the verified private backup. HTTPS checks compare the UI and static assets and confirm registration API returns disabled (503). On success, installed-release.json identifies the release and backup.
7. Manually check the UI in an ordinary browser. Do not enter real personal data while in mock UI mode. Registration remains disabled.

## Failure and recovery

- Never retry automatically after any Apply failure. Check migration journal, private release, backup receipt and installed marker. MySQL DDL is not transactional; an interrupted migration may need manual repair. A backup of an empty DB records the original absence of tables, not a SQL dump. No automated destructive DB rollback is provided.
- If publication/HTTPS check fails in the same PHP process, it attempts to restore landing and removes only newly created known files; DB remains migrated. A process kill or failed restoration needs manual recovery; use the verified backup and compare hashes.
- Bootstrap refuses nonempty databases, managed installations, collisions, changed source/baseline or missing evidence. Subsequent releases require a separate reviewed workflow with DB dump/restore verification, schema drift and migration suffix checks. This workflow must never be repurposed as incremental deployment.
- No live apply/test of this code has yet been confirmed. Secret configuration, successful live preflight/Preview, manual Apply authorization and web PHP permissions remain external gates. This is not a fully activated production service or a public registration test environment.

## Installed Apply — current blocker (Issue #13)

The production Preview run `51861297425` for candidate `8fed537e450150bec7b8c75d93549497650023ee` completed successfully against installed baseline `655421611d8a1bb2af6fdc6b6da48ae9ff976c77`. It reported 27 tables, no pending migrations, and `REGISTRATION_DISABLED`. This is read-only evidence only.

The existing Apply entrypoint `reg-bootstrap-apply.php` is deliberately bootstrap-only: it requires an empty schema and no installed marker. It must not be used against the current installation. The existing backup helper records public files and an empty-schema baseline; it is not a database dump and cannot support an incremental release rollback.

Issue [#13 — safe Installed Apply](https://github.com/NikitinIU5-21/music/issues/13) tracks the required separate workflow and implementation. It must include a verified logical MySQL backup (including applicable schema objects), immutable release staging, pending-only migrations, a recovery plan for non-transactional DDL, controlled publication/rollback, and post-deploy integrity checks. No production Apply is authorized by the successful Preview. Registration stays disabled.
