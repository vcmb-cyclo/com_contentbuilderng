# Security Policy

## Private testing and public releases

For ordinary, non-sensitive work, [the private RC workflow](docs/private-rc.md) may create an unpublished release draft with a ZIP accessible to collaborators with write access. Source code and CI logs remain public. The exception covers only the draft and its attachment.

- These rules apply to every contributor and AI assistant, including delegated tasks. Read SECURITY.md before release work. They take precedence over older release examples.
- Ordinary non-sensitive work may use public PRs. Keep every release candidate private. Never expose RC tags, packages, draft links or draft notes publicly. A draft or a branch name does not make public Git history private.
- Use GitHub private vulnerability reporting. Handle undisclosed reports, code, tests, commits, PRs, logs and draft notes only in a verified private workspace or advisory fork. Use private CI with restricted logs and artifacts. Stop if confidentiality cannot be verified.
- Build each requested test package from the current source with the official production scripts under build/. Never reuse an earlier ZIP. Share only with authorised testers over a private channel. After publication remove obsolete test artifacts, preserving stable releases and user data.
- Require explicit approval from Gilles for the exact stable version and green CI on the reviewed commit. For security fixes, coordinate publication of source, stable ZIP, Joomla update, changelog, CVEs and credit in one release window. Never disclose a new fix through a public review before the installable update is ready.
- Never put a security fix, or any hint of one, in a public release candidate, pre-release, changelog, release note, commit message, PR title or branch name before the stable update is installable from the Joomla update feed. Attackers read release notes: a public pre-release that Joomla does not offer by default gives them a dated list of weaknesses while site owners have nothing to install. Never ship a security fix piecemeal across successive RCs; hold it privately and release it once, complete, in the stable version.
- In the stable release notes, state each security fix concretely enough for an administrator to judge exposure (affected feature, kind of weakness, impact, fixed version, credit). Never write a vague line such as "Security update", never omit a fix, and answer the reporter of every advisory.
- Only stable numeric versions may be published. Never move a published tag or replace a published ZIP. Verify the public release, SHA-256, Joomla stable feed and download after publication. If any check fails, stop and report it before announcing success.

## Supported Versions

Security fixes are provided for the latest published GitHub release.
Development snapshots and older releases are not supported.

| Version | Supported |
| --- | --- |
| Latest GitHub release | Yes |
| Older releases | No |
| `main` and source archives | No |

## Reporting a Vulnerability

Do not open a public issue for a suspected vulnerability.

Use [GitHub private vulnerability reporting](https://github.com/vcmb-cyclo/com_contentbuilderng/security/advisories/new)
and include:

- the affected ContentBuilder NG, Joomla, PHP and database versions;
- the required configuration and permissions;
- reproducible steps or a minimal proof of concept;
- the expected and observed impact;
- any suggested remediation, if available.

You should receive an acknowledgement within seven days. The maintainers will
then assess the report, keep you informed of material progress and coordinate
disclosure when a fix is available. Reports may be declined when the behavior
is not reproducible, is outside the supported version or does not cross a
security boundary.

Please allow a reasonable remediation period before publishing details.
