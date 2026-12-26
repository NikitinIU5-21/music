# Legal draft preparation

Drafts are not approved legal documents. Never remove the draft marker automatically.
Run only the reviewed revision using PHP 8.4 CLI on REG.RU.
Create ~/myvocaldiary-private/legal-drafts with mode 0700, separate from the publication directory.
Create ~/myvocaldiary-private/legal-policy-input.json with mode 0600, containing reviewed nonempty string values for PROCESSORS_AND_LOCATIONS, RETENTION_RULES, TRANSFER_RULES, CONSENT_DURATION.
Do not commit this file or actual operator details.
Run /opt/php/8.4/bin/php scripts/generate-legal-drafts.php from the reviewed checkout.
The script reads only the approved public-terms source at `~/www/mysportdiary.ru/legal/terms.html` to reuse the previously approved operator identity, postal address and contact email. It does not write to MySportDiary. The path must exist as a readable regular file (not a symlink); otherwise generation fails closed. Public drafts omit INN and telephone as previously agreed. It outputs the private draft directory and SHA256 hashes, not document contents.
Review all four drafts privately, including advertising wording, minors, actual session cookie attributes, recipients, transfer and retention. A successful test does not establish legal compliance.
Publication requires separately approved final texts and version, registry publication and verification of HTTPS endpoints. Registration activation is separate and requires operational data protection checks and verification that deferred delivery is disabled; real delivery is a later release.
No configuration flags are changed by the generator.
Test: php scripts/legal-draft-test.php.

Current installed release after code-only Installed Apply [#51928070511](https://github.com/NikitinIU5-21/music/actions/runs/51928070511): `37abeb0318a79c3001204a0fe8eeb4bbdcec4a1a`. Preview [#51927547119](https://github.com/NikitinIU5-21/music/actions/runs/51927547119) verified the bundle, with no pending migrations. On 26 December 2026 the operator ran the installed generator and reported successful generation of all four private drafts, with SHA-256 receipts. The private policy input still contains explicitly unresolved policy items; these outputs are not approved for publication. Browser GET checks returned HTTP 503 for registration and all four legal document types (using a test version); no forms were submitted. Review the seven-day `__Host-mvd-resume` cookie, 30-day pending-account cleanup policy (CLI only; scheduling not active), and the terms wording for in-service advertising. See [MASTER-PLAN](../MASTER-PLAN.md). No final documents have been confirmed published.
