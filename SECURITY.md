# Security Policy

## Supported Versions

Only the latest release on [WordPress.org](https://wordpress.org/plugins/multisite-language-switcher/)
receives security fixes. Fixes ship as a new patch release, there are no backports to older
branches. Please update before reporting.

| Version | Supported |
| ------- | --------- |
| 3.1.x   | Yes       |
| < 3.1   | No        |

## Reporting a Vulnerability

Please do not open a public issue, pull request or forum thread for a security problem.

Report it privately through
[GitHub Security Advisories](https://github.com/lloc/Multisite-Language-Switcher/security/advisories/new).
If you have no GitHub account, email [re@lloc.de](mailto:re@lloc.de) instead.

Include as much of this as you can:

- the affected version and your WordPress and PHP versions
- the type of issue (XSS, CSRF, SQL injection, privilege escalation, ...)
- the file and line, or the request, that triggers it
- the steps to reproduce, ideally with a proof of concept
- the impact: who can exploit it (anonymous visitor, subscriber, editor, ...) and what they gain

## What Happens Next

- You get an acknowledgement within 7 days.
- I confirm or decline the report and keep you posted in the advisory.
- A confirmed issue gets fixed in a new release. The advisory is published after the
  release, with a CVE where it applies.
- You are credited in the advisory and the changelog, unless you prefer not to be.

Please give me a reasonable time to ship a fix before disclosing anything publicly.
Reports via a coordinated disclosure program such as Patchstack or Wordfence are welcome too.
