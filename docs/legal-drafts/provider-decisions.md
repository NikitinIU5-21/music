# MyVocalDiary — legal document decisions

As of 26.12.2026 the user approved the four legal texts and confirmed reuse of the same operator details as the approved MySportDiary public legal documents.

The four final, ready-to-publish texts are stored directly in `docs/legal-published/`:
- `terms.txt`
- `privacy.txt`
- `personal_data_consent.txt`
- `cookies.txt`

This directory is the single source of truth. No legal-document generator, templates, operator-data JSON or private source copy is part of the release process.

## Operator and product scope
- Operator: Никитин Кирилл Игоревич, individual applying НПД, without IP status.
- Public address and email are copied into the final documents from the previously approved MySportDiary public legal terms.
- INN and personal telephone are omitted.
- Registration by email OR phone; one contact is sufficient.
- Initial role is teacher or student.
- Pending accounts return through the ordinary login form.
- Email/Telegram delivery codes are disabled in Bootstrap #1.
- Planned integrations (Google/Apple, Telegram Bot API, MVSEP, Dell file storage) are not represented as active processors in the first-release documents.
- Ordinary in-app advertising may appear; direct marketing messages are excluded.

## First-release operational statements
- Application and database are hosted on REG.RU.
- Dell file storage is not used in Bootstrap #1.
- Pending accounts are subject to a 30-day cleanup target; until a scheduled job is configured, cleanup is manual.
- Pending and ordinary server sessions are limited to one hour and 24 hours respectively.
- PHP CLI defaults are not treated as effective web cookie settings; application code sets Secure, HttpOnly, SameSite=Strict, Path=/ and no Domain for the session cookie. Runtime HTTP behavior is checked after deployment.

## Publication process
Bootstrap reads the four static files from `docs/legal-published/`, verifies exact SHA-256 values, copies them to the private REG.RU legal directory and publishes their versions/digests to Consent Registry. CI checks the files and digest constants. Any later change is a direct edit of the corresponding text file plus version and hash update.
