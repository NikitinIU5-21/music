# Legal draft preparation

Drafts are not approved legal documents. Never remove the draft marker automatically.
Run only the reviewed revision using PHP 8.4 CLI on REG.RU.
Create ~/myvocaldiary-private/legal-drafts with mode 0700, separate from the publication directory.
Create ~/myvocaldiary-private/legal-policy-input.json with mode 0600, containing reviewed nonempty string values for PROCESSORS_AND_LOCATIONS, RETENTION_RULES, TRANSFER_RULES, CONSENT_DURATION.
Do not commit this file or actual operator details.
Run /opt/php/8.4/bin/php scripts/generate-legal-drafts.php from the reviewed checkout.
The script reads the existing MySportDiary terms without writing to that application. It outputs the private draft directory and SHA256 hashes, not document contents.
Review all four drafts privately, including advertising wording, minors, actual session cookie attributes, recipients, transfer and retention. A successful test does not establish legal compliance.
Publication requires separately approved final texts and version, registry publication and verification of HTTPS endpoints. Registration activation is separate and requires verification of contact delivery and operational data protection controls.
No configuration flags are changed by the generator.
Test: php scripts/legal-draft-test.php.
