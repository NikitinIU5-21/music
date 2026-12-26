# Deferred delivery release

User decision: registration by email or phone and password, password sign-in and cabinet access before contact confirmation. Preserve confirmation UI and proof mechanisms. Email and Telegram delivery are temporarily unavailable; never simulate delivery or verification. Recovery via unverified contact is unavailable.

Implementation must preserve verified ownership: pending credentials must not steal or reserve verified contacts, ambiguous contact login must not select an arbitrary account, and later proof must be bound to the same intent. Define a safe pending login identity and limited cabinet scope before implementation; do not bypass Auth Core proof checks. Test concurrent claims, existing verified ownership, disabled delivery, later confirmation and recovery rejection. Legal acceptance remains mandatory. Production activation requires reviewed legal documents and successful acceptance tests. No production flags changed by this decision.
