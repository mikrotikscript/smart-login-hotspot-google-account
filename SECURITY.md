# Security Policy

## Reporting a vulnerability

Do not publish credentials, exploitable details, personal data, or production logs in public issues.

Please contact the repository maintainer privately through the contact method shown on the [GitHub profile](https://github.com/mikrotikscript), and include:
- A concise description of the suspected vulnerability.
- The affected component or file.
- Reproduction steps that do not expose real accounts or production data.
- Potential impact.

## Secret handling

Never commit:
- `.env` files or real OAuth client secrets.
- APP_KEY, passwords, API tokens, or MikroTik credentials.
- Private TLS keys or client certificate bundles.
- Production SQLite/database files, exports, logs, or backups containing personal data.
- Google OAuth callback URLs containing authorization codes or state values.

Use placeholders in examples and rotate any credential that may have been exposed.
