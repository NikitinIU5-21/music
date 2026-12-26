# MyVocalDiary legal documents — preparation and release

The four files in this directory are draft source texts for:
- `terms.txt` — User Agreement;
- `privacy.txt` — Personal Data Processing Policy;
- `personal_data_consent.txt` — separate personal-data consent;
- `cookies.txt` — Cookie Policy.

The user approved preparing the four documents and confirmed reuse of the same operator details as the approved MySportDiary legal documents. The operator is **Никитин Кирилл Игоревич**, an individual applying the professional income tax (НПД), without individual-entrepreneur status. Public documents use the approved correspondence address and contact email from `~/www/mysportdairy.ru/legal/terms.html`; do not include INN or personal telephone. Do not copy private operator details into this public repository.

## Generation
Run only on REG.RU with PHP 8.4 CLI. The generator reads the operator name, address and email from the existing approved MySportDiary public legal terms. It fails closed if the source is missing, unreadable or a symlink.

Create `~/myvocaldiary-private/legal-policy-input.json` with mode 0600. The proposed first-release policy values are documented in `policy-input.example.json`; these are project decisions, not a substitute for checking actual infrastructure and the live retention configuration.

Create the private draft directory with mode 0700, then run:
`/opt/php/8.4/bin/php scripts/generate-legal-drafts.php`

The generator writes four files marked `НЕ ДЛЯ ПУБЛИКАЦИИ` under `~/myvocaldiary-private/legal-drafts/draft-...` with mode 0600 and SHA-256 receipts. It does not publish documents and does not change application flags.

## Approved first-release scope
- Registration by email OR phone; one contact is sufficient.
- Initial role is exactly one of `teacher` or `student`.
- One account may later contain both email and phone.
- Pending accounts re-enter through the ordinary login form; no separate continuation button or flow.
- Pending account access is limited to account/contact status and confirmation information.
- Email/Telegram code delivery and contact activation are disabled in this release.
- Google/Apple login, Telegram delivery, MVSEP audio processing and Dell media storage are not active as part of this registration Bootstrap. Do not describe planned integrations as active processors.
- Ordinary in-app advertising may be displayed. Direct advertising messages and optional advertising profiling are not included.
- Minors participate with a legal representative wherever required by law.

## Publication blockers
Before publication, verify:
1. REG.RU contract and actual data-processing location/terms.
2. Actual Dell storage location and activation state before any user files are stored there.
3. Actual cleanup schedule and retention of pending accounts and security logs; the 30-day pending-account cleanup is currently a manual policy and its automatic schedule is not active.
4. Actual session-cookie attributes and session expiration against the deployed PHP configuration.
5. The final legal wording against the current Russian-law requirements, including minors and the user's role as a self-employed individual.

Do not remove the draft marker automatically. Do not reuse the previous v1_0 digests: the old source texts were deleted during the user's clean Production reset. These new texts require a new version and new hashes after review. Publication requires explicit user approval, exact-byte verification, Consent Registry publication, and successful checks of all four HTTPS routes. Registration activation is a separate guarded Apply and must occur only after legal publication and operational checks.

Test: `php scripts/legal-draft-test.php`.
