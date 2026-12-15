# Security Policy

## Supported Versions

| Version         | Supported          |
| --------------- | ------------------ |
| 2.x             | :white_check_mark: |
| 1.x and older   | :x:                |

Only the latest release of the 2.x line receives security fixes. Upgrade to it before reporting an issue.

## Reporting a Vulnerability

**Do NOT report security vulnerabilities through public GitHub issues.**

Use GitHub private vulnerability reporting: open the repository's **Security** tab and choose
**Report a vulnerability** (https://github.com/methorz/php-profiler/security/advisories/new).

Include the following information:

1. **Description**: A clear description of the vulnerability
2. **Steps to Reproduce**: Detailed steps or a proof of concept
3. **Impact**: What an attacker could achieve by exploiting this vulnerability
4. **Affected Versions**: Which versions are affected
5. **Suggested Fix**: If you have one (optional)

### What to Expect

- **Acknowledgment**: We aim to acknowledge receipt within 48 hours
- **Initial Assessment**: We aim to provide an initial assessment within 7 days
- **Resolution Timeline**: We aim to resolve critical issues within 30 days
- **Disclosure**: We coordinate the disclosure timing with you and publish a GitHub security advisory with the fix

## Security Notes for Users

- **`MysqlQueryExplainer`**: pass trusted SQL only. The query text is sent to the server; the checks for stacked statements and `ANALYZE` limit the damage of a mistake, they do not make untrusted SQL safe. Failures report the SQLSTATE only, never the server message.
- **`FileStorage`**: creates directories with mode 0700 and files with mode 0600, refuses symlinked metric files and writes through a temporary file and a rename. Keep the storage directory outside the web root. Metric files can contain operation names and context values you passed in.
- **`ConsoleFormatter`**: strips control characters from operation, phase and count names and from warnings, so names taken from user input cannot inject terminal escape sequences.
- **`ContextAwareProfiler`**: treats every environment name it does not recognise as production (web: disabled, CLI: 10% sampling).

## Acknowledgments

Contributors who report valid security issues will be acknowledged (with permission) in the release notes.
