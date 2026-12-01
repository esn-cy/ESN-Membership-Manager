# Security Policy

## Supported Versions

Security updates are provided for the latest minor release of ESN Membership Manager. Older releases are not actively
maintained.

| Version | Supported          |
|---------|--------------------|
| 3.3.x   | :white_check_mark: |
| < 3.3   | :x:                |

> **Note:** ESN Membership Manager requires **PHP 8.3+**, **Drupal 10.3+ or 11**, and **Omnia 1.9+**. Make sure your
> Drupal core, Omnia, PHP runtime, and Composer dependencies are also kept up to date.

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub issues, discussions, or pull requests.**

If you discover a security vulnerability in ESN Membership Manager, please report it privately using one of the
following methods:

1. **GitHub Security Advisories (Preferred):** Submit a private report
   at [github.com/esn-cy/esn-membership-manager/security/advisories/new](https://github.com/esn-cy/esn-membership-manager/security/advisories/new).
2. **Email:** Send details to [wpa@esncy.org](mailto:wpa@esncy.org) with the subject line
   `[SECURITY] ESN Membership Manager: <brief description>`.

### What to Include

To help us investigate and resolve the issue quickly, please include as much of the following as possible:

- A clear description of the vulnerability and its potential impact.
- The affected ESN Membership Manager version, Omnia version, Drupal version, and PHP version.
- Step-by-step instructions or a proof of concept to reproduce the issue.
- Any relevant configuration details (e.g., which integrations such as Stripe, Didit, Google/Apple Sign-In, Google/Apple
  Wallet, or Weeztix are enabled).
- A suggested fix or mitigation, if you have one.

## Response & Disclosure Process

ESN Membership Manager is maintained by ESN Cyprus volunteers. While response times may vary, we aim to follow this
process:

1. **Acknowledgement:** We will acknowledge receipt of your report within **5 business days**.
2. **Investigation:** We will validate the vulnerability, assess its severity, and keep you updated on our progress.
3. **Remediation:** Once confirmed, we will develop and test a fix and prepare a new release.
4. **Disclosure:** We practice coordinated disclosure. Please allow us reasonable time to release a patch before
   publicly disclosing the vulnerability. Credit will be given to the reporter unless you prefer to remain anonymous.

## Scope

### In Scope

Vulnerabilities in ESN Membership Manager's codebase, including:

- Access control, permissions, and API authentication (e.g., `manage module settings`, `view applications`,
  `edit applications`, `scan cards`, and OAuth2/CSRF-protected `/api/memberships/*` endpoints).
- Applicant and member authentication flows (email verification codes, Sign in with Google, Sign in with Apple, and
  session handling).
- Private file storage and access control (`membership://` stream wrapper, `FileAccessController`, and uploaded
  verification documents or photos).
- Handling of personal data (PII), identity/ESN status verification callbacks (`DiditController`,
  `ESNAccountsController`), and GDPR cleanup/anonymization (`esn_membership_manager.cron_service`).
- Payment and webhook processing (`StripeWebhookController`, `esn_membership_manager.stripe_service`), pass/token
  generation and validation (ESNcards, Free Passes, Guest Passes), and Google/Apple Wallet pass endpoints.
- Handling and storage of module-specific integration credentials (e.g., Didit API keys, Weeztix OAuth tokens,
  Google/Apple Sign-In credentials).

### Out of Scope

- Vulnerabilities in **Drupal core** — please report these to
  the [Drupal Security Team](https://www.drupal.org/drupal-security-team).
- Vulnerabilities in **[Omnia](https://github.com/esn-cy/omnia)** — please report these via
  [Omnia's Security Advisories](https://github.com/esn-cy/omnia/security/advisories/new).
- Vulnerabilities in third-party libraries or services (e.g., `tecnickcom/tcpdf`, `esn/esn_accounts_api`,
  `drupal/views_bulk_operations`, `drupal/simple_oauth`, Stripe, Didit, Weeztix) — please report these upstream to the
  respective maintainers, though feel free to notify us if ESN Membership Manager's usage is directly impacted.
- Issues resulting from misconfigured server environments or exposed credentials outside the module's control.
