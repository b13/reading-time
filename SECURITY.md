# Security Policy

## Reporting a Vulnerability

Please report security issues to **[security@b13.com](mailto:security@b13.com)**,
not to the public issue tracker and not through any other public channel.

Helpful in a report:

- The extension version and the TYPO3 version
- What an attacker can do, and what access they need to do it
- Steps to reproduce, or a proof of concept
- Whether the issue is already public anywhere

If you would like to encrypt your report, ask us for a key first.

## What to Expect

We read every report and reply to it. You will hear back from us with an
assessment of the finding, and we agree a disclosure date with you before
anything is published.

We do not publish fixed response times. We would rather answer you quickly than
name a deadline we might miss—if a date matters for your own disclosure
process, say so in your report and we will agree one with you.

We publish a fix before we describe the issue, and we credit reporters who want
to be credited.

## Supported Versions

Security fixes go into the current minor release of each supported major
version. There are no backports to majors that have reached their end of
support. The TYPO3 versions the extension supports are declared in
`composer.json`.

## Data This Extension Handles

Worth knowing when you assess the impact of a finding:

- **No personal data.** The extension stores a minute value, a word count, and
  a timestamp per page. It reads page content to count words, and nothing else.
- **Recalculation sends an HTTP request from the server to the site's own
  frontend**, to the URL generated from the site configuration. The request
  carries a token signed with an HMAC derived from the installation's encryption
  key, bound to one page and language, and valid for two minutes. Only a request
  with a valid token bypasses the page cache, and only such a request writes to
  the database. Forging or replaying that token, or making the server request
  another host, is a finding worth reporting.
- **The Recalculate button calls a backend AJAX route** (POST only). It requires
  edit permission on the page, access to its language, and access to the
  reading-time fields, the same as the page properties form.
- **The last calculation result per page and language is cached in
  `var/cache/`**, outside the docroot.

## Scope

In scope: the code in this repository.

Out of scope: vulnerabilities in TYPO3 core (report those to the
[TYPO3 Security Team](https://typo3.org/help/security-advisories)) or in a
third-party extension.
