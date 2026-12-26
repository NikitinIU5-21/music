# Provider decisions

Approved: use REG.RU email for verification codes and password recovery. No additional paid email service is planned.

REG.RU hosts the application database. SMTP availability, mailbox configuration, delivery callbacks, processing locations and contractual terms must be verified before activation. Do not infer exclusive Russian processing from provider choice alone.

Telegram is planned for phone verification; processing and transfer conditions remain unresolved. No registration flags or publication flags are changed by this decision.


## Operator source
The operator identity, postal address and contact email are reused from the previously approved MySportDiary public legal terms, with the same operator as confirmed by the user. Public MyVocalDiary documents omit INN and telephone. Generator source path: `~/www/mysportdiary.ru/legal/terms.html`; generator must fail closed if this file is absent or a symlink. This is reuse of approved public operator details only, not a transfer of MySportDiary data or configuration.
