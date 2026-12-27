# Maintenance Gate — isolated integration candidate

Test branch only, not a deployable release. Runtime requires explicit `maintenanceGateRoot`: private, canonical, mode 0700, stable across releases and outside backup/restore paths. Missing, invalid, busy or closed gate denies DB admission. No automatic provisioning or authorization is available to HTTP/worker runtime.

Covered: register.php (all actions before session and PDO), legal.php, telegram-webhook.php, pending account cleanup, approved legal publication, and synthetic notification claim. index.php only renders static HTML and does not access the database. Existing exit-based HTTP responses keep the PHP-held lease until request shutdown; no background tasks are permitted to continue beyond admission.

CI explicitly provisions a synthetic gate and verifies opening; verifies missing-root denial, executes isolated DDL followed by simulated interruption, verifies HTTP GET/POST/legal/webhook and CLI cleanup denial, explicitly recovers, rejects a failed verification, verifies no fixture table and unchanged account count, then reopens and runs the existing full HTTPS lifecycle. No live database, files, release or flags are changed.

Still required before any deployment: inventory all operational DB entrypoints (backup, legal bootstrap, installed preview/apply, initial migration and restore), approval binding and order with existing deployment lock, private REG.RU gate root and filesystem/permissions/concurrency validation, final dependency lock and normal CI installation after platform merge. Do not deploy this test branch or merge it as-is. Related: Shared Platform #170 / #171.
