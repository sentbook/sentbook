# Security policy

Sentbook stores email delivery metadata and provider API keys, so we take security reports seriously.

## Supported versions

Sentbook is in early development and has no release yet. Until 1.0.0, only the latest release (once one exists) and the `main` branch receive security fixes.

## Reporting a vulnerability

**Do not open a public issue, discussion or pull request for a security problem.**

Report it privately through GitHub's private vulnerability reporting:
<https://github.com/sentbook/sentbook/security/advisories/new>

Please include:

- the affected version or commit;
- a description of the problem and its impact;
- steps to reproduce, ideally with a minimal proof of concept;
- any suggested fix.

**Never include real data:** no API keys, email addresses, message identifiers, logs or database dumps from a real installation. Use synthetic values.

## What to expect

- We aim to acknowledge a report within 7 days.
- We will keep you informed about the assessment and the fix.
- We will coordinate the disclosure date with you and credit you in the advisory unless you prefer to remain anonymous.

## Scope

In scope: the Sentbook application, its container images, its installation files and its documentation.

Out of scope: vulnerabilities in email providers' APIs, in third-party dependencies (please report those upstream; tell us if Sentbook is affected), and problems that require an already compromised host or administrator account.

## Security model

The threat model and security requirements are described in the [technical specification](Sentbook-Technical-Specification.md), sections 9 to 12.
