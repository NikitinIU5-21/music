# MyVocalDiary password policy

Approved 2026-12-23: minimum 8 characters. Supersedes the previous proposed 15-character minimum for MyVocalDiary only.

Implementation pending: extend Shared Platform Auth Core with explicit per-application policy, preserving default 15 and existing hashes. Apply consistently to registration, reset and password change; count Unicode code points, retain maximum byte limit, no truncation. Test 7 rejected, 8 accepted, default 15 unchanged. Require rate limiting and compromised/common password screening before production; eight-character password-only authentication is weaker than the recommended 15-character minimum. Do not bypass Auth Core or enable production registration until reviewed. Current smoke CI tests primitives only, not this policy.
