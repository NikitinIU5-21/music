# First release: registration and login

> Актуальный статус 26.12.2026: объединённый код установлен, Apply #51869084479 успешен. Реальная доставка отложена, регистрация выключена, юридические документы не опубликованы. См. [MASTER-PLAN](MASTER-PLAN.md). Ниже — исторические контрольные точки.

Deliver a closed REG.RU test site before implementing calendar or student relationships. Scope: landing, registration, login, role selection, minimal profile, logout. Password minimum 8. Email or phone; deferred email verification remains a requirement. No CRM, billing, calendar or audio features in this release. Complete necessary auth security and persistence, build responsive UI, run CI, deploy test Preview, manually accept on phone and desktop, fix defects, then request approval for production. No real personal data until security and privacy gates pass. Do not expand Shared Platform beyond immediate consumer needs.

## Контрольная точка 25.12.2026

Целевой стек PHP/MySQL на REG.RU; файлы в будущем на Dell. Render отменён. Shared Platform c3a1ac9. CI #147 (51790822009) подтвердил регистрацию, Consent Core, подтверждение email/телефона с имитацией доставки, вход, отзыв сессий, восстановление пароля и лимиты входа. Ограниченный кабинет добавлен на уровне интерфейса. Не подтверждены сквозные HTTP/браузерные сценарии, редактирование профиля, утвержденные юридические тексты и соответствие их digest, реальные каналы доставки и жизненный цикл ПД. Развертывание и инфраструктура не затронуты.


### HTTPS integration checkpoint — 2026-12-25
CI #189 (run 51795051114, commit cd1736407576617398077b0a065edee80a57d80c) passed component and HTTPS lifecycle tests using synthetic data and a loopback TLS proxy. Registration, CSRF, onboarding, contact confirmation, login, logout and password recovery are covered. Browser acceptance, profile editing, final legal documents, real delivery and lifecycle controls remain outstanding. No production infrastructure changes.

### Profile checkpoint — 2026-12-25
Shared Platform PR #157 merged at `84a1094e23e19f2110ad8acbf8c7685b4cd7fcab`. MyVocalDiary integrates shared display-name editing for onboarding and authenticated accounts; requested role remains read-only. HTTPS lifecycle tests passed in CI #203 (51796188974), including guest rejection, validation, account isolation and persistence across activation/login. Browser acceptance remains outstanding. Next: product legal documents, delivery configuration and lifecycle readiness. No infrastructure changes or production deployment.

## Legal integration checkpoint — 2026-12-25
HTTPS smoke run 51797506269 passed at 266f3fe. Four legal drafts, guarded publication command and informational links are implemented; synthetic HTTP tests cover privacy/cookie bytes and missing versions without additional mandatory consent. Publication command itself and browser acceptance remain untested. Real texts, retention, delivery, lifecycle and production gates remain open. No infrastructure changes.

### Personal data lifecycle checkpoint
Shared Platform pinned to ef3f8cf. Own consent history and authenticated JSON export implemented in cabinet. Deletion request freezes account and invalidates sessions; disabled by default via accountDeletionRequestsEnabled. Trusted AccountErasure adapter cleans consent and product role before final Auth erasure. HTTP privacy tests passed (51800349873); full synthetic erasure test pending (51800436287). No production activation. Retention/holds, backup inventory, durable barrier, operator approval and browser acceptance remain gates.

Erasure regression 51800436287 found residual onboarding sessions; d97d43e removes them inside final transaction. Registration claims have no subject FK and expire after 600 seconds; shared PdoRegistrationCleanup purges expired claims/onboarding in bounded batches. Do not delete by contact digest (may affect other applicants). Maintenance activation and retention verification remain release gates.

## Release 0.1 acceptance checklist
- [x] Synthetic HTTPS registration, login, recovery, profile and privacy endpoints (51800349873).
- [x] Synthetic full erasure regression (51800642122).
- [x] Latest CI 51801827354 passed with four-document gate (599d5b1) and guest CSRF renewal code (1f1abd4); browser behavior still requires manual acceptance.
- [ ] Desktop and mobile browser: landing, registration validation, legal links, onboarding, confirmation, login, profile, history, export, logout, recovery.
- [ ] Verify approved legal document publication and exact digests; only terms and personal-data consent require checkboxes.
- [ ] Configure and verify real contact delivery; no real data before privacy/security approval.
- [ ] Confirm retention, backup inventory, write barrier and cleanup policy before enabling deletion requests or erasure.
- [ ] Test deployment and explicit user acceptance before student relationships/calendar.

## Delivery decision — 2026-12-25
Paid SMS excluded entirely. Email verification/recovery via REG.RU SMTP; phone verification via Telegram Bot API, using a short-lived single-use opaque deep-link challenge bound to the onboarding session and requested normalized phone. Require private chat, contact.user_id equal to message.from.id, and exact normalized phone match; never accept forwarded or manually supplied contacts. Telegram identity alone is not phone proof. Consume challenge atomically, rate-limit, authenticate webhook, avoid logging contact/token, and complete activation in original browser. Recovery must independently prove the verified phone through the same mechanism. Email fallback for users without Telegram. No provider credentials or deployment changes in this iteration. Shared Platform owns reusable proof adapter; product owns UX. Do not enable phone registration until integration tests pass.

### Shared notification transport
Reuse Notification Core for SMTP and Telegram Bot API across authentication and future calendar/teacher messages. Auth owns proof and recovery; notification transport owns recipient bindings, templates, queue, retry, history and preferences. Separate bot credentials per application. Future booking, cancellation, rescheduling, reminders, homework and subscription events are deferred to their respective releases. No paid SMS or promotional consent inferred from contact verification.


### Telegram registration implementation (2026-12-25)
Telegram is enabled by default; public registration remains gated by approved legal documents and private configuration. Platform pin: `9ab00424b1ef673dda463e00a9051fa6bfdcdf17`. The application now has issue_telegram/confirm_telegram endpoints, a session-bound challenge, authenticated webhook, and explicit return-to-browser confirmation. Email OTP is email-only. Required private settings: telegramProofKey, telegramBotId, telegramBotUsername, telegramBotToken, telegramWebhookSecret. Migration 037 is required. No paid SMS. Live bot, end-to-end tests, Telegram recovery, notification recipient binding and manual acceptance remain outstanding. No infrastructure changes or deployment performed.

### Telegram recovery — 2026-12-25

Product recovery service, session-bound HTTP endpoints and UI are implemented. Synthetic PHP/MySQL tests cover proof, wrong browser binding, replay, reset and old/new password login. CI 51813414188 passed at 24a9e477865889a2358279aa17917191d3be0681. Live bot, browser acceptance and notification recipient linking remain open. No infrastructure changes or production enablement.

### Notification recipient binding

Reuse Shared Platform Notification Core PdoTelegramStore and TelegramLink. Phone proof is not notification opt-in. Active account, explicit linking and password reauthentication are required. Route notification linking start tokens separately from Auth phone proof; TelegramLink currently uses the same unprefixed 64-hex start payload, so do not dispatch blindly to both handlers. Keep chat identifiers encrypted, scope by application and bot, support unlink, and defer lesson messages until Calendar release. No second bot or paid SMS required.

### Telegram notification binding acceptance evidence — 2026-12-25

Product adapter, authenticated API and profile controls implemented. Shared Notification Core remains the owner of recipient binding. Synthetic MySQL lifecycle and erasure checks passed (runs 51817116821, 51817299216). HTTPS API lifecycle passed at 3b2b14fab248c059bf20b912119580629461f0c8 (run 51818062021), including guest/onboarding rejection, password reauthentication, link, claim fixture, confirmation, status and unlink. Claim fixture bypasses actual Telegram HTTP delivery; real webhook, transport, browser acceptance, delivery failure recovery and export coverage remain release gates. No production deployment or infrastructure change.

### Privacy and webhook verification

Personal export schema v2 includes active Telegram recipient bindings; account isolation tests passed in run 51818587968. Webhook bot identity check and negative HTTPS tests passed in run 51819150329. Actual delivery remains unverified. If a notification claim succeeds but sending its code fails, a new link is required after the issuance cooldown; retrying the same claimed link does not guarantee delivery. Do not treat HTTP 503 alone as reliable retry. Production remains gated.
