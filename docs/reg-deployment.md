# REG.RU deployment

Issue #8. Separate MyVocalDiary infrastructure; never target MySportDiary paths.

## Verified milestone
Commit `b9c1fb384e5986716d6a36c32bb297dcff5fc1af`: migration integration run 51845719195, PHP MySQL smoke 51845719219, deployment checks 51845719173 all successful. Fixture bootstrap applies 17 migrations, repeat applies zero, failed or changed journal blocks execution.

## Remaining gates
- Configure separate MVD SSH secrets and independently verify host fingerprint.
- Run read-only remote preflight from reviewed main.
- Lock dependencies and verify release manifest, installed baseline and schema.
- Implement non-mutating Preview, backup, explicit Apply approval, health checks and rollback/recovery.
- Preserve existing public index.html; no production migration until reviewed and approved.
- Keep public registration disabled until legal and delivery gates pass.

Fixture executor is deliberately restricted to CI and myvocaldiary_test. No production deployment has occurred.

## Bootstrap Preview implementation
- Composer lock committed at e4ae2618; migration CI 51846023860 and smoke 51846023848 succeeded.
- Release manifest and deterministic manifest test added.
- Manual workflow reg-deploy-preview.yml added at c4fd1d3; main only, exact reviewed SHA, pinned SSH host key, no server writes.
- Preview artifacts: release.json, baseline.json, SHA256SUMS; retention seven days.
- Bootstrap rejects a managed release marker, nonempty database, symlinks in public root or missing landing page.
- Existing landing page must be backed up before Apply.
- Remote execution is unverified. SSH secrets, main integration, successful CI for reviewed SHA and actual Preview are outstanding.
- Subsequent-release baseline and schema drift checks, backup and Apply are not implemented.
- Preview does not authorize Apply. Never use fixture migration executor against production.
